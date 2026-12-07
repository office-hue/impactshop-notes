<?php

function sharity_ngo_admin_advice_review_text(mixed $value, int $maxBytes): bool
{
    return is_string($value) && trim($value) !== '' && strlen($value) <= $maxBytes
        && preg_match('//u', $value) === 1 && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 0;
}

function sharity_ngo_admin_advice_review_source(mixed $value): bool
{
    if (!is_string($value) || strlen($value) > 512 || preg_match('/[\x00-\x20\x7F\\\\]/', $value) !== 0
        || !filter_var($value, FILTER_VALIDATE_URL)) {
        return false;
    }
    $parts = parse_url($value);
    return ($parts['scheme'] ?? null) === 'https' && !isset($parts['user']) && !isset($parts['pass'])
        && (!isset($parts['port']) || $parts['port'] === 443)
        && preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/i', $parts['host'] ?? '') === 1
        && !preg_match('/\.(?:localhost|local|internal|onion)\z/i', $parts['host']);
}

function sharity_ngo_admin_advice_review_payload(array $payload): ?array
{
    $answer = $payload['answer'] ?? null;
    $rawSources = $payload['sources'] ?? null;
    $recommendation = $payload['recommendation'] ?? null;
    $decision = $recommendation['decision'] ?? null;
    $reason = $recommendation['reason'] ?? null;
    if (count($payload) !== 3 || !sharity_ngo_admin_advice_review_text($answer, 12000)
        || !is_array($rawSources) || !array_is_list($rawSources) || count($rawSources) > 8
        || !is_array($recommendation) || count($recommendation) !== 2
        || !in_array($decision, ['accept', 'revise'], true) || !sharity_ngo_admin_advice_review_text($reason, 2000)) {
        return null;
    }
    $sources = [];
    foreach ($rawSources as $source) {
        if (!is_array($source) || count($source) !== 2 || !sharity_ngo_admin_advice_review_text($source['title'] ?? null, 200)
            || !sharity_ngo_admin_advice_review_source($source['url'] ?? null)) {
            return null;
        }
        $sources[] = ['title' => $source['title'], 'url' => $source['url']];
    }
    return ['answer' => $answer, 'sources' => $sources, 'recommendation' => ['decision' => $decision, 'reason' => $reason]];
}

function sharity_ngo_admin_advice_latest_review(mysqli $db, string $table, string $id): ?array
{
    return sharity_ngo_admin_advice_rows($db, "SELECT revision, digest, payload, state FROM {$table}
        WHERE case_id = ? ORDER BY revision DESC LIMIT 1 FOR UPDATE", [$id])[0] ?? null;
}

/** Trusted coordinator call after domain audit, output review and the JARVIS recommendation. */
function sharity_ngo_admin_advice_record_review(string $id, int $previous, array $payload): array
{
    $normalized = sharity_ngo_admin_advice_review_payload($payload);
    if ($normalized === null || $previous < 0 || $previous >= 2147483647) {
        return ['status' => 'invalid'];
    }
    $encoded = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $digest = hash('sha256', $encoded);
    return sharity_ngo_admin_advice_delivery_transaction($id, static function (mysqli $db, array $tables, array $case) use ($id, $previous, $encoded, $digest): array {
        $current = sharity_ngo_admin_advice_latest_review($db, $tables['reviews'], $id);
        $revision = $previous + 1;
        if ($current !== null && (int) $current['revision'] === $revision && hash_equals($current['digest'], $digest)) {
            return ['status' => 'recorded', 'revision' => $revision, 'digest' => $digest];
        }
        if ($case['state'] !== 'submitted' || (int) ($current['revision'] ?? 0) !== $previous
            || ($current !== null && $current['state'] !== 'rework')) {
            return ['status' => 'conflict'];
        }
        sharity_ngo_admin_advice_query($db, "INSERT INTO {$tables['reviews']}
            (case_id, revision, digest, payload, state) VALUES (?, ?, ?, ?, 'pending')", [$id, $revision, $digest, $encoded]);
        return ['status' => 'recorded', 'revision' => $revision, 'digest' => $digest];
    });
}

function sharity_ngo_admin_advice_operator(): int
{
    $operator = (int) get_current_user_id();
    $configured = sharity_ngo_admin_positive_id(get_option('sharity_ngo_admin_advice_operator'));
    return $operator > 0 && $operator === $configured && current_user_can('sharity_ngo_advice_decide') ? $operator : 0;
}

/** Trusted coordinator readback. The operator's draft and recommendation stay private. */
function sharity_ngo_admin_advice_decision_readback(string $id): array
{
    return sharity_ngo_admin_advice_delivery_transaction($id, static function (mysqli $db, array $tables) use ($id): array {
        $review = sharity_ngo_admin_advice_latest_review($db, $tables['reviews'], $id);
        if ($review === null || !hash_equals($review['digest'], hash('sha256', $review['payload']))) {
            return ['status' => 'not_found'];
        }
        return ['status' => $review['state'], 'revision' => (int) $review['revision'], 'digest' => $review['digest']];
    });
}

function sharity_ngo_admin_advice_decision_nonce(string $id, int $revision, string $digest, string $decision): string
{
    return 'sharity-ngo-advice:' . $id . ':' . $revision . ':' . $digest . ':' . $decision;
}

function sharity_ngo_admin_advice_operator_recent(int $operator): bool
{
    $sessionToken = wp_get_session_token();
    if ($sessionToken === '') {
        return false;
    }
    $sessionHash = hash('sha256', $sessionToken);
    // The site authentication owner supplies this proof from successful strong authentication.
    // The form, a WordPress nonce, and the cookie issue time cannot supply it.
    $proof = apply_filters('sharity_ngo_advice_recent_auth', null, $operator, $sessionHash);
    $now = time();
    return is_array($proof) && ($proof['user_id'] ?? null) === $operator && ($proof['strong'] ?? null) === true
        && is_string($proof['session_hash'] ?? null) && hash_equals($sessionHash, $proof['session_hash'])
        && is_int($proof['auth_time'] ?? null) && $proof['auth_time'] <= $now && $proof['auth_time'] >= $now - 300;
}

function sharity_ngo_admin_advice_decide(string $id, int $revision, string $digest, string $decision, string $nonce): string
{
    $operator = sharity_ngo_admin_advice_operator();
    if ($operator === 0 || $revision < 1 || !preg_match('/\A[a-f0-9]{64}\z/', $digest)
        || !in_array($decision, ['approve', 'revise', 'reject'], true)
        || !wp_verify_nonce($nonce, sharity_ngo_admin_advice_decision_nonce($id, $revision, $digest, $decision))
        || !sharity_ngo_admin_advice_operator_recent($operator)) {
        return 'forbidden';
    }
    $state = ['approve' => 'approved', 'revise' => 'rework', 'reject' => 'rejected'][$decision];
    $result = sharity_ngo_admin_advice_delivery_transaction($id, static function (mysqli $db, array $tables, array $case, string $options) use ($id, $revision, $digest, $decision, $nonce, $state, $operator): array {
        $review = sharity_ngo_admin_advice_latest_review($db, $tables['reviews'], $id);
        if ($case['state'] !== 'submitted' || $review === null || $review['state'] !== 'pending'
            || (int) $review['revision'] !== $revision || !hash_equals($review['digest'], $digest)
            || !hash_equals($digest, hash('sha256', $review['payload']))) {
            return ['status' => 'conflict'];
        }
        $thread = $db->thread_id;
        $configured = sharity_ngo_admin_positive_id(sharity_ngo_admin_advice_persisted_option($db, $options, 'sharity_ngo_admin_advice_operator'));
        if ($configured !== $operator || sharity_ngo_admin_advice_operator() !== $operator
            || !wp_verify_nonce($nonce, sharity_ngo_admin_advice_decision_nonce($id, $revision, $digest, $decision))
            || !sharity_ngo_admin_advice_operator_recent($operator)
            || $db !== sharity_ngo_admin_advice_db() || $db->thread_id !== $thread) {
            return ['status' => 'forbidden'];
        }
        sharity_ngo_admin_advice_query($db, "UPDATE {$tables['reviews']} SET state = ?, reviewer_id = ?, decided_at = UTC_TIMESTAMP()
            WHERE case_id = ? AND revision = ?", [$state, $operator, $id, $revision]);
        if ($state === 'rejected') {
            sharity_ngo_admin_advice_query($db, "UPDATE {$tables['cases']} SET state = 'closed' WHERE id = ?", [$id]);
        }
        return ['status' => $state];
    });
    return $result['status'];
}

function sharity_ngo_admin_advice_review_page(): void
{
    if (sharity_ngo_admin_advice_operator() === 0) {
        wp_die('Az oldalhoz nincs hozzáférés.', '', ['response' => 403]);
    }
    $id = is_string($_GET['case'] ?? null) ? wp_unslash($_GET['case']) : '';
    try {
        $view = sharity_ngo_admin_advice_delivery_transaction($id, static function (mysqli $db, array $tables, array $case) use ($id): array {
            $review = sharity_ngo_admin_advice_latest_review($db, $tables['reviews'], $id);
            if ($review === null || !hash_equals($review['digest'], hash('sha256', $review['payload']))) {
                return ['status' => 'not_found'];
            }
            return ['status' => 'found', 'review' => $review, 'ngo_id' => $case['ngo_id']];
        });
    } catch (Throwable $failure) {
        $view = ['status' => 'unavailable'];
    }
    echo '<div class="wrap"><h1>JARVIS – Civil Admin döntés</h1>';
    if ($view['status'] !== 'found') {
        echo '<p>A kért választervezet jelenleg nem érhető el.</p></div>';
        return;
    }
    $review = $view['review'];
    $payload = json_decode($review['payload'], true, 16, JSON_THROW_ON_ERROR);
    echo '<p>NGO: ' . esc_html((string) $view['ngo_id']) . ' · Válaszverzió: ' . esc_html((string) $review['revision']) . '</p>';
    echo '<h2>Választervezet</h2><p>' . nl2br(esc_html($payload['answer'])) . '</p>';
    echo '<h2>Források</h2><ul>';
    foreach ($payload['sources'] as $source) {
        echo '<li><a href="' . esc_url($source['url'], ['https']) . '" rel="noreferrer">' . esc_html($source['title']) . '</a></li>';
    }
    echo '</ul><h2>JARVIS javaslata</h2><p>' . ($payload['recommendation']['decision'] === 'accept' ? 'Elfogadás' : 'Módosítás') . '</p>';
    echo '<p>' . esc_html($payload['recommendation']['reason']) . '</p>';
    if ($review['state'] !== 'pending') {
        $labels = ['approved' => 'Jóváhagyva', 'rework' => 'Visszaadva módosításra', 'rejected' => 'Elutasítva', 'delivered' => 'Átadva az NGO-nak'];
        echo '<p>' . esc_html($labels[$review['state']] ?? '') . '</p></div>';
        return;
    }
    if (!sharity_ngo_admin_advice_operator_recent(sharity_ngo_admin_advice_operator())) {
        $target = add_query_arg(['page' => 'sharity-ngo-advice', 'case' => $id], admin_url('admin.php'));
        echo '<p><a href="' . esc_url(wp_login_url($target, true)) . '">Újrahitelesítés a döntéshez</a></p></div>';
        return;
    }
    foreach (['approve' => 'Jóváhagyás', 'revise' => 'Visszaadás módosításra', 'reject' => 'Elutasítás'] as $decision => $label) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        foreach (['action' => 'sharity_ngo_advice_decide', 'case' => $id, 'revision' => $review['revision'],
                  'digest' => $review['digest'], 'decision' => $decision] as $name => $value) {
            echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '">';
        }
        wp_nonce_field(sharity_ngo_admin_advice_decision_nonce($id, (int) $review['revision'], $review['digest'], $decision));
        echo '<p><button type="submit" class="button">' . esc_html($label) . '</button></p></form>';
    }
    echo '</div>';
}

add_action('admin_menu', static function (): void {
    if (get_option('sharity_ngo_admin_advice_review_enabled') === '1' && sharity_ngo_admin_advice_operator() > 0) {
        $page = add_menu_page('JARVIS – Civil Admin', 'JARVIS – Civil Admin', 'sharity_ngo_advice_decide', 'sharity-ngo-advice', 'sharity_ngo_admin_advice_review_page');
        add_action('load-' . $page, static function (): void {
            nocache_headers();
            header('Referrer-Policy: no-referrer');
        });
    }
});

add_action('admin_post_sharity_ngo_advice_decide', static function (): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('A döntés csak az űrlapról küldhető be.', '', ['response' => 405]);
    }
    $input = static fn(string $name): string => is_string($_POST[$name] ?? null) ? wp_unslash($_POST[$name]) : '';
    $id = $input('case');
    try {
        $revision = sharity_ngo_admin_positive_id($input('revision')) ?? 0;
        $status = sharity_ngo_admin_advice_decide($id, $revision, $input('digest'), $input('decision'), $input('_wpnonce'));
    } catch (Throwable $failure) {
        $status = 'unavailable';
    }
    if (!in_array($status, ['approved', 'rework', 'rejected'], true)) {
        wp_die('A döntés nem rögzíthető. Olvasd vissza az aktuális válaszverziót.', '', ['response' => match ($status) {
            'forbidden' => 403,
            'not_found', 'disabled' => 404,
            'conflict' => 409,
            default => 503,
        }]);
    }
    wp_safe_redirect(add_query_arg(['page' => 'sharity-ngo-advice', 'case' => $id], admin_url('admin.php')), 303);
    exit;
});
