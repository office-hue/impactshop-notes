<?php
/** Operator-only enrollment of one verified organization. Does not bootstrap WordPress. */
declare(strict_types=1);

require_once __DIR__ . '/jysk-ngo-catalog-enroll.php';

final class SharityNgoCatalogEnrollment
{
    private const PREFIX = 'sharity_ngo_enrollment_';
    private const SOURCE = 'operator_enrollment';
    private const TABLE = 'sharity_ngo_operator_reservations';

    public function __construct(
        private mysqli $db,
        private string $database,
        private string $prefix,
        private string $endpoint
    )
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $prefix)
            || $this->row('SELECT DATABASE() AS db')['db'] !== $database) {
            throw new RuntimeException('wrong_database_target');
        }
        if ($endpoint === '' || !$this->db->set_charset('utf8mb4')) {
            throw new RuntimeException('invalid_enrollment_connection');
        }
    }

    private function query(string $sql, array $parameters = []): mysqli_result|bool
    {
        $result = $this->db->execute_query($sql, $parameters ?: null);
        if ($result === false) {
            throw new RuntimeException('enrollment_sql_failed');
        }
        return $result;
    }

    private function row(string $sql, array $parameters = []): ?array
    {
        return $this->query($sql, $parameters)->fetch_assoc();
    }

    private function table(string $suffix): string
    {
        return $this->prefix . $suffix;
    }

    private static function nameKey(string $name): string
    {
        $name = mb_strtolower(trim(html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $name = iconv('UTF-8', 'ASCII//TRANSLIT', $name);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($name === false ? '' : $name)));
    }

    private static function siteKey(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return preg_replace('/^www\./', '', $host) . rtrim((string) parse_url($url, PHP_URL_PATH), '/');
    }

    private static function taxNumber(string $value): string
    {
        return preg_replace('/[\s-]+/u', '', $value) ?? '';
    }

    private static function taxCore(string $value): ?string
    {
        $number = self::taxNumber($value);
        return preg_match('/^[0-9]{8}(?:[0-9]{3})?$/D', $number) ? substr($number, 0, 8) : null;
    }

    private function candidate(array $input): array
    {
        $ngo = $input['organization'] ?? null;
        if (!is_array($ngo) || array_diff(array_keys($ngo), ['taxNumber','name','slug','website_url','city','category_label'])
            || !is_string($ngo['taxNumber'] ?? null) || !is_string($ngo['slug'] ?? null)
            || !is_string($ngo['name'] ?? null) || !is_string($ngo['website_url'] ?? null)
            || !preg_match('/^[0-9]{11}$/D', self::taxNumber($ngo['taxNumber']))
            || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $ngo['slug']) || strlen($ngo['slug']) > 128
            || self::nameKey($ngo['name']) === '' || mb_strlen($ngo['name']) > 200
            || !self::publicText($ngo['name'])
            || !filter_var($ngo['website_url'], FILTER_VALIDATE_URL) || parse_url($ngo['website_url'], PHP_URL_SCHEME) !== 'https'
            || parse_url($ngo['website_url'], PHP_URL_USER) !== null || parse_url($ngo['website_url'], PHP_URL_PASS) !== null) {
            throw new RuntimeException('invalid_organization');
        }
        foreach (['city','category_label'] as $field) {
            if (isset($ngo[$field]) && (!is_string($ngo[$field]) || mb_strlen($ngo[$field]) > 191 || !self::publicText($ngo[$field]))) {
                throw new RuntimeException('invalid_public_field');
            }
        }
        $ngo['taxNumber'] = self::taxNumber($ngo['taxNumber']);
        return $ngo;
    }

    private static function publicText(string $value): bool
    {
        return trim($value) !== '' && !preg_match('/[<>\x00-\x1f\x7f]/', $value);
    }

    private static function checkedFile(array $input, string $kind): string
    {
        $file = $input[$kind] ?? [];
        $path = $file['path'] ?? '';
        if (!is_string($path) || !is_file($path) || is_link($path)
            || !is_string($file['sha256'] ?? null) || !hash_equals($file['sha256'], hash_file('sha256', $path))) {
            throw new RuntimeException('source_snapshot_mismatch');
        }
        return $path;
    }

    private function ensureTransactionalStorage(): void
    {
        foreach (['sharity_ngo_catalog','sharity_ngo_campaign_flags',JyskNgoEnrollment::RESERVATION_TABLE,self::TABLE] as $table) {
            $status = $this->row('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',
                [$this->table($table)]);
            if (strtolower((string) ($status['ENGINE'] ?? '')) !== 'innodb') {
                throw new RuntimeException('enrollment_requires_innodb');
            }
        }
    }

    private function ensureSchema(array $references): void
    {
        $this->ensureTransactionalStorage();
        $columns = $this->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
            AND (COLUMN_NAME LIKE '%ngo%id%' OR COLUMN_NAME LIKE '%ngo%slug%' OR COLUMN_NAME LIKE '%beneficiary%')
            ORDER BY TABLE_NAME,COLUMN_NAME")->fetch_all(MYSQLI_ASSOC);
        $expected = array_map(static fn(array $column): string => $column['TABLE_NAME'] . '.' . $column['COLUMN_NAME'], $columns);
        if (array_keys($references) !== $expected
            || ($references[$this->table('impact_ledger') . '.ngo_slug'] ?? null) !== 'canonical-slug') {
            throw new RuntimeException('reference_inventory_drift');
        }
        foreach ($references as $column => $classification) {
            if (!preg_match('/^[a-zA-Z0-9_]+\.[a-zA-Z0-9_]+$/D', $column)
                || !in_array($classification, ['canonical','canonical-slug','different-namespace'], true)) {
                throw new RuntimeException('invalid_reference_inventory');
            }
        }
    }

    private function assertUnclaimed(array $current, array $ngo): void
    {
        if (self::nameKey((string) ($current['name'] ?? '')) === self::nameKey($ngo['name'])
            || ($current['slug'] ?? null) === $ngo['slug']
            || self::siteKey((string) ($current['website_url'] ?? '')) === self::siteKey($ngo['website_url'])
            || self::taxCore((string) ($current['taxNumber'] ?? '')) === self::taxCore($ngo['taxNumber'])) {
            throw new RuntimeException('organization_identity_already_present');
        }
    }

    private static function assertCardHistory(array $input, array $ngo): void
    {
        $source = array_key_exists('cardHistorySource', $input) ? $input['cardHistorySource'] : 'totals';
        if ($source === 'totals') {
            if (array_key_exists('authorityEvidence', $input)) {
                throw new RuntimeException('card_history_authority_mismatch');
            }
            $history = JyskNgoEnrollment::jsonFile(self::checkedFile($input, 'cardHistory'));
            if ($history !== ['slug'=>$ngo['slug'], 'existingTotals'=>false]) {
                throw new RuntimeException('card_historical_identity_not_clear');
            }
            return;
        }

        if ($source !== 'owner-confirmed-new' || array_key_exists('cardHistory', $input)
            || ($input['authorityEvidence']['sha256'] ?? null) !== ($input['authorityEvidenceSha256'] ?? null)) {
            throw new RuntimeException('card_history_authority_mismatch');
        }
        $evidenceBytes = file_get_contents(self::checkedFile($input, 'authorityEvidence'));
        if ($evidenceBytes === false || !hash_equals($input['authorityEvidenceSha256'], hash('sha256', $evidenceBytes))) {
            throw new RuntimeException('source_snapshot_mismatch');
        }
        $evidence = json_decode($evidenceBytes, true, 64, JSON_THROW_ON_ERROR);
        if (($evidence['decision'] ?? null) !== 'owner-confirmed-new'
            || !is_string($evidence['approvalEvent'] ?? null)
            || !preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $evidence['approvalEvent'])
            || ($evidence['organization']['taxNumber'] ?? null) !== $ngo['taxNumber']
            || ($evidence['organization']['name'] ?? null) !== $ngo['name']
            || ($evidence['organization']['slug'] ?? null) !== $ngo['slug']
            || ($evidence['organization']['website_url'] ?? null) !== $ngo['website_url']) {
            throw new RuntimeException('card_history_authority_mismatch');
        }
    }

    private function nextId(array $input, array $ngo): int
    {
        $this->ensureSchema($input['references'] ?? []);
        $observed = strtotime((string) ($input['verifiedAt'] ?? ''));
        if (!$observed || $observed > time() || $observed < time() - 600
            || !preg_match('/^[a-f0-9]{64}$/D', (string) ($input['authorityEvidenceSha256'] ?? ''))) {
            throw new RuntimeException('fresh_verified_input_required');
        }
        $installed = file_get_contents(self::checkedFile($input, 'runtime'));
        if (!str_contains($installed, 'impactshop_vb2026_registered_card_identities')
            || !str_contains($installed, 'catalog_reserved_identity_conflict_id_')
            || preg_match('/define\s*\(\s*[\x27"]IMPACTSHOP_NGO_CATALOG_RECOVERY[\x27"]\s*,\s*true/i', $installed)) {
            throw new RuntimeException('supported_catalog_runtime_required');
        }

        $used = [];
        $csv = fopen(self::checkedFile($input, 'csv'), 'rb');
        try {
            $header = fgetcsv($csv, null, ',', '"', '');
            if (!is_array($header)) {
                throw new RuntimeException('catalog_csv_malformed');
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            $fields = array_flip($header);
            if (!isset($fields['Azonosító'], $fields['Név'], $fields['Státusz'])) {
                throw new RuntimeException('catalog_csv_schema_mismatch');
            }
            $activeCount = 0;
            while (($row = fgetcsv($csv, null, ',', '"', '')) !== false) {
                if (count($row) === 1 && ($row[0] === null || trim($row[0]) === '')) {
                    continue;
                }
                $id = trim((string) ($row[$fields['Azonosító']] ?? ''));
                if (!ctype_digit($id) || (int) $id < 1 || (int) $id > JyskNgoEnrollment::MAX_ID
                    || isset($used[(int) $id]) || self::nameKey((string) ($row[$fields['Név']] ?? '')) === '') {
                    throw new RuntimeException('catalog_csv_identity_conflict');
                }
                $used[(int) $id] = true;
                $activeCount += (int) (trim((string) ($row[$fields['Státusz']] ?? '')) === 'Aktív');
                $this->assertUnclaimed(['name'=>$row[$fields['Név']],
                    'website_url'=>$row[$fields['Honlap'] ?? -1] ?? '',
                    'taxNumber'=>$row[$fields['Adószám'] ?? -1] ?? ''], $ngo);
            }
        } finally {
            fclose($csv);
        }
        $targetActive = (int) $this->row('SELECT COUNT(*) AS entries FROM ' . $this->table('sharity_ngo_catalog')
            . " WHERE is_active=1 AND slug_source<>'operator_enrollment'")['entries'];
        if ($activeCount < max(25, (int) floor($targetActive * 0.35))) {
            throw new RuntimeException('catalog_csv_incomplete');
        }
        $directory = JyskNgoEnrollment::jsonFile(self::checkedFile($input, 'directory'));
        if (!$directory || !array_is_list($directory)) {
            throw new RuntimeException('card_directory_incomplete');
        }
        foreach ($directory as $current) {
            if (!is_array($current) || !is_string($current['name'] ?? null)) {
                throw new RuntimeException('card_directory_invalid');
            }
            $this->assertUnclaimed($current, $ngo);
            $used[(int) ($current['ngo_id'] ?? 0)] = true;
        }
        // The active directory excludes historical and unapproved Card slugs.
        self::assertCardHistory($input, $ngo);
        $options = $this->table('options');
        foreach (['impactshop_ngo_card_approved_slugs', 'impactshop_ngo_card_pending_slugs'] as $name) {
            $stored = $this->row("SELECT option_value FROM {$options} WHERE BINARY option_name=?", [$name]);
            if (!$stored) {
                continue;
            }
            $cardSlugs = @unserialize($stored['option_value'], ['allowed_classes'=>false]);
            if (!is_array($cardSlugs)) {
                throw new RuntimeException('card_approval_source_invalid');
            }
            foreach ($cardSlugs as $slug => $details) {
                $this->assertUnclaimed(['slug'=>$slug, 'name'=>is_array($details) ? ($details['name'] ?? '') : ''], $ngo);
            }
        }
        $catalog = $this->table('sharity_ngo_catalog');
        foreach ($this->query("SELECT sharity_ngo_id,slug,name,website_url FROM {$catalog}")->fetch_all(MYSQLI_ASSOC) as $row) {
            $this->assertUnclaimed($row, $ngo);
            $used[(int) $row['sharity_ngo_id']] = true;
        }
        $existingReservations = $this->query('SELECT payload FROM ' . $this->table(JyskNgoEnrollment::RESERVATION_TABLE)
            . ' UNION ALL SELECT payload FROM ' . $this->table(self::TABLE))->fetch_all(MYSQLI_ASSOC);
        foreach ($existingReservations as $row) {
            $record = json_decode($row['payload'], true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($record['entries'] ?? null) || !$record['entries']) {
                throw new RuntimeException('reservation_invalid');
            }
            foreach ($record['entries'] as $entry) {
                if (!is_array($entry) || !is_int($entry['ngo_id'] ?? null)) {
                    throw new RuntimeException('reservation_invalid');
                }
                $entry['taxNumber'] = $record['taxNumber'] ?? '';
                $this->assertUnclaimed($entry, $ngo);
                $used[$entry['ngo_id']] = true;
            }
        }
        foreach ($this->query('SELECT DISTINCT sharity_ngo_id FROM ' . $this->table('sharity_ngo_campaign_flags'))->fetch_all(MYSQLI_ASSOC) as $row) {
            $used[(int) $row['sharity_ngo_id']] = true;
        }
        foreach ($input['references'] as $reference => $classification) {
            [$table, $column] = explode('.', $reference);
            if ($classification === 'canonical') {
                foreach ($this->query("SELECT DISTINCT `{$column}` AS id FROM `{$table}` WHERE `{$column}` IS NOT NULL")->fetch_all(MYSQLI_ASSOC) as $row) {
                    $used[(int) $row['id']] = true;
                }
            }
            if ($classification === 'canonical-slug'
                && $this->row("SELECT 1 AS found FROM `{$table}` WHERE BINARY `{$column}`=? LIMIT 1", [$ngo['slug']])) {
                throw new RuntimeException('historical_slug_reference');
            }
        }
        $id = JyskNgoEnrollment::MAX_ID;
        while (isset($used[$id]) && $id > 0) {
            $id--;
        }
        if ($id < 1) {
            throw new RuntimeException('canonical_id_space_exhausted');
        }
        return $id;
    }

    public function plan(array $input): array
    {
        if (($input['target'] ?? null) !== $this->target()) {
            throw new RuntimeException('plan_target_mismatch');
        }
        $ngo = $this->candidate($input);
        $this->query('START TRANSACTION READ ONLY');
        try {
            $plan = ['version'=>1,'input'=>$input,'ngo_id'=>$this->nextId($input, $ngo),
                'operatorSha256'=>hash_file('sha256', __FILE__)];
            return $plan + ['digest'=>JyskNgoEnrollment::digest($plan)];
        } finally {
            $this->query('ROLLBACK');
        }
    }

    private function verifyPlan(array $plan): void
    {
        $value = $plan;
        unset($value['digest']);
        if (($plan['version'] ?? null) !== 1 || !is_int($plan['ngo_id'] ?? null)
            || $plan['ngo_id'] < 1 || $plan['ngo_id'] > JyskNgoEnrollment::MAX_ID
            || ($plan['input']['target'] ?? null) !== $this->target()
            || ($plan['operatorSha256'] ?? null) !== hash_file('sha256', __FILE__)
            || !is_string($plan['digest'] ?? null) || !hash_equals(JyskNgoEnrollment::digest($value), $plan['digest'])) {
            throw new RuntimeException('plan_integrity_mismatch');
        }
    }

    private function target(): array
    {
        // The operator owns this dedicated connection. An admin adapter must
        // open a separate connection before calling the transaction boundary.
        return ['database'=>$this->database, 'prefix'=>$this->prefix, 'endpoint'=>$this->endpoint];
    }

    private function readStatus(array $plan): array
    {
        $this->verifyPlan($plan);
        $ngo = $this->candidate($plan['input']);
        $row = $this->row('SELECT payload FROM ' . $this->table(self::TABLE) . ' WHERE reservation_key=?',
            [self::PREFIX . $ngo['taxNumber']]);
        if ($row === null) {
            return ['status'=>'not-applied','ngo_id'=>$plan['ngo_id']];
        }
        $record = json_decode($row['payload'], true, 64, JSON_THROW_ON_ERROR);
        $binding = ['ngo_id'=>$plan['ngo_id'],'name'=>$ngo['name'],'slug'=>$ngo['slug'],'website_url'=>$ngo['website_url']];
        if (($record['planDigest'] ?? null) !== $plan['digest'] || ($record['entries'] ?? null) !== [$binding]
            || ($record['taxNumber'] ?? null) !== $ngo['taxNumber'] || !in_array($record['state'] ?? null, ['active','retired'], true)) {
            throw new RuntimeException('reservation_binding_drift');
        }
        $catalog = $this->table('sharity_ngo_catalog');
        $flags = $this->table('sharity_ngo_campaign_flags');
        $expected = $record['state'] === 'active' ? 1 : 0;
        $actual = $this->row("SELECT c.name,c.slug,c.slug_source,c.website_url,c.city,c.category_label,c.source_row_hash,c.is_active,
            f.allow_public_listing,f.allow_user_selection,f.is_featured,f.is_race_visible,f.campaign_state,f.display_priority
            FROM {$catalog} c JOIN {$flags} f ON f.sharity_ngo_id=c.sharity_ngo_id AND f.campaign_key='vb2026'
            WHERE c.sharity_ngo_id=?", [$plan['ngo_id']]);
        if (!$actual || $actual['name'] !== $ngo['name'] || $actual['slug'] !== $ngo['slug'] || $actual['website_url'] !== $ngo['website_url']
            || $actual['source_row_hash'] !== JyskNgoEnrollment::digest($ngo) || $actual['slug_source'] !== self::SOURCE
            || $actual['city'] !== ($ngo['city'] ?? null) || $actual['category_label'] !== ($ngo['category_label'] ?? null)
            || (int) $actual['is_active'] !== $expected || (int) $actual['allow_public_listing'] !== $expected
            || (int) $actual['allow_user_selection'] !== $expected || (int) $actual['is_featured'] !== 0
            || (int) $actual['is_race_visible'] !== 0 || (int) $actual['display_priority'] !== 1000 + $plan['ngo_id']
            || $actual['campaign_state'] !== ($expected ? 'active' : 'retired')) {
            throw new RuntimeException('catalog_or_flags_binding_drift');
        }
        return ['status'=>$record['state'],'ngo_id'=>$plan['ngo_id'],'slug'=>$ngo['slug']];
    }

    public function status(array $plan): array
    {
        $this->query('START TRANSACTION READ ONLY');
        try {
            return $this->readStatus($plan);
        } finally {
            $this->query('ROLLBACK');
        }
    }

    public function apply(array $plan, string $approval, bool $retire): array
    {
        $this->verifyPlan($plan);
        if (!hash_equals($plan['digest'], $approval)) {
            throw new RuntimeException('exact_plan_approval_required');
        }
        $lock = 'ngo-enroll:' . substr(hash('sha256', $this->database . ':' . $this->prefix), 0, 40);
        if ((int) $this->row('SELECT GET_LOCK(?,0) AS acquired', [$lock])['acquired'] !== 1) {
            throw new RuntimeException('catalog_writer_busy');
        }
        $transaction = false;
        try {
            $this->ensureTransactionalStorage();
            $this->query('START TRANSACTION');
            $transaction = true;
            $existing = $this->readStatus($plan);
            if (($retire && $existing['status'] === 'retired') || (!$retire && $existing['status'] === 'active')) {
                return $existing;
            }
            $ngo = $this->candidate($plan['input']);
            $id = $plan['ngo_id'];
            $catalog = $this->table('sharity_ngo_catalog');
            $flags = $this->table('sharity_ngo_campaign_flags');
            $reservations = $this->table(self::TABLE);
            $key = self::PREFIX . $ngo['taxNumber'];
            $now = gmdate('Y-m-d H:i:s');
            if ($retire) {
                if ($existing['status'] !== 'active') {
                    throw new RuntimeException('active_binding_required');
                }
                $previous = $this->row("SELECT payload FROM {$reservations} WHERE reservation_key=? FOR UPDATE", [$key])['payload'];
                $record = json_decode($previous, true, 64, JSON_THROW_ON_ERROR);
                $record['state'] = 'retired';
                $record['retiredAt'] = gmdate('c');
                $this->query("UPDATE {$catalog} SET is_active=0,source_status_label='Inaktív',updated_at=?
                    WHERE sharity_ngo_id=? AND slug_source=? AND is_active=1 AND source_row_hash=?",
                    [$now,$id,self::SOURCE,JyskNgoEnrollment::digest($ngo)]);
                if ($this->db->affected_rows !== 1) {
                    throw new RuntimeException('catalog_retirement_conflict');
                }
                $this->query("UPDATE {$flags} SET allow_public_listing=0,allow_user_selection=0,campaign_state='retired',updated_at=?
                    WHERE campaign_key='vb2026' AND sharity_ngo_id=? AND campaign_state='active'
                      AND allow_public_listing=1 AND allow_user_selection=1 AND is_featured=0 AND is_race_visible=0", [$now,$id]);
                if ($this->db->affected_rows !== 1) {
                    throw new RuntimeException('flags_retirement_conflict');
                }
                $this->query("UPDATE {$reservations} SET payload=? WHERE reservation_key=? AND BINARY payload=?", [
                    json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),$key,$previous]);
                if ($this->db->affected_rows !== 1) {
                    throw new RuntimeException('reservation_retirement_conflict');
                }
            } else {
                if ($existing['status'] !== 'not-applied' || $this->nextId($plan['input'], $ngo) !== $id) {
                    throw new RuntimeException('plan_preimage_drift');
                }
                $this->query("INSERT INTO {$catalog} (sharity_ngo_id,slug,slug_source,name,city,category_label,
                    website_url,is_active,source_status_label,source_last_synced_at,source_row_hash,created_at,updated_at)
                    VALUES (?,?,?,?,?,?,?,1,'Aktív',?,?,?,?)", [$id,$ngo['slug'],self::SOURCE,$ngo['name'],
                    $ngo['city'] ?? null,$ngo['category_label'] ?? null,$ngo['website_url'],$now,JyskNgoEnrollment::digest($ngo),$now,$now]);
                $this->query("INSERT INTO {$flags} (campaign_key,sharity_ngo_id,is_featured,is_race_visible,allow_public_listing,
                    allow_user_selection,display_priority,campaign_state,updated_at) VALUES ('vb2026',?,0,0,1,1,?,'active',?)",
                    [$id,1000 + $id,$now]);
                $record = ['version'=>1,'planDigest'=>$plan['digest'],'appliedAt'=>gmdate('c'),'state'=>'active',
                    'taxNumber'=>$ngo['taxNumber'],'entries'=>[['ngo_id'=>$id,'name'=>$ngo['name'],'slug'=>$ngo['slug'],'website_url'=>$ngo['website_url']]]];
                $this->query("INSERT INTO {$reservations} (reservation_key,payload) VALUES (?,?)", [
                    $key,json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            }
            try {
                $this->query('COMMIT');
            } catch (Throwable $e) {
                throw new RuntimeException('commit_uncertain_run_status_on_new_connection', 0, $e);
            }
            $transaction = false;
            return ['status'=>'committed-readback-required','ngo_id'=>$id];
        } finally {
            if ($transaction) {
                try { $this->query('ROLLBACK'); } catch (Throwable $e) {}
            }
            try { $this->query('SELECT RELEASE_LOCK(?)', [$lock]); } catch (Throwable $e) {}
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $mode = $argv[1] ?? '';
        if (!in_array($mode, ['plan','status','apply','retire'], true)
            || $argc !== (in_array($mode, ['apply','retire'], true) ? 4 : 3)) {
            throw new RuntimeException('invalid_command');
        }
        $host = getenv('SHARITY_NGO_DB_HOST');
        $user = getenv('SHARITY_NGO_DB_USER');
        $password = getenv('SHARITY_NGO_DB_PASSWORD');
        $database = getenv('SHARITY_NGO_DB_NAME');
        $prefix = getenv('SHARITY_NGO_DB_PREFIX');
        $port = filter_var(getenv('SHARITY_NGO_DB_PORT'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>65535]]);
        if (!$host || !$user || $password === false || !$database || !$prefix || $port === false) {
            throw new RuntimeException('protected_connection_environment_required');
        }
        $db = new mysqli($host, $user, $password, $database, $port);
        $operator = new SharityNgoCatalogEnrollment($db, $database, $prefix, $host . ':' . $port);
        $input = JyskNgoEnrollment::jsonFile($argv[2]);
        $result = match ($mode) {
            'plan' => $operator->plan($input),
            'status' => $operator->status($input),
            'apply','retire' => $operator->apply($input, $argv[3], $mode === 'retire'),
        };
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
    } catch (Throwable $e) {
        $reason = $e instanceof RuntimeException && preg_match('/^[a-z0-9_]+$/D', $e->getMessage())
            ? $e->getMessage() : 'enrollment_failed';
        fwrite(STDERR, json_encode(['status'=>'blocked','reason'=>$reason]) . "\n");
        exit(1);
    }
}
