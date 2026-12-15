<?php
/**
 * Plugin Name: Impact Shop Program Terms
 * Description: Stores reviewed affiliate program terms for the WordPress operator.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

const IMPACTSHOP_PROGRAM_TERMS_OPTION = 'impactshop_program_terms_v1';

final class Impactshop_Program_Terms_Error extends RuntimeException
{
}

function impactshop_program_terms_date(mixed $value): ?int
{
    if (!is_string($value) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/', $value)) {
        return null;
    }
    $stamp = strtotime($value);
    return $stamp !== false && gmdate('Y-m-d\TH:i:s\Z', $stamp) === $value ? $stamp : null;
}

function impactshop_program_terms_event(mixed $event): ?array
{
    $fields = [
        'id' => '~\A[a-f0-9]{64}\z~',
        'providerKey' => '~\A[a-z0-9][a-z0-9_-]{0,39}\z~',
        'programRef' => '~\A[A-Za-z0-9][A-Za-z0-9._:/-]{0,159}\z~',
        'publisherSiteId' => '~\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z~',
        'partnerKey' => '~\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z~',
        'market' => '~\A[A-Z]{2}\z~',
        'kind' => '~\A(?:pause|termination|commission_pct)\z~',
    ];
    if (!is_array($event) || array_diff_key($event, $fields + array_flip(['effectiveFrom', 'effectiveUntil', 'basisPoints']))) {
        return null;
    }
    $normalized = [];
    foreach ($fields as $field => $pattern) {
        $value = $event[$field] ?? null;
        if (!is_string($value) || preg_match($pattern, $value) !== 1) {
            return null;
        }
        $normalized[$field] = $value;
    }

    $start = impactshop_program_terms_date($event['effectiveFrom'] ?? null);
    if ($start === null) {
        return null;
    }
    $normalized['effectiveFrom'] = $event['effectiveFrom'];
    if (array_key_exists('effectiveUntil', $event)) {
        $end = impactshop_program_terms_date($event['effectiveUntil']);
        if ($end === null || $end <= $start) {
            return null;
        }
        $normalized['effectiveUntil'] = $event['effectiveUntil'];
    }

    if ($normalized['kind'] === 'commission_pct') {
        $points = $event['basisPoints'] ?? null;
        if (!is_int($points) || $points < 0 || $points > 10000) {
            return null;
        }
        $normalized['basisPoints'] = $points;
    } elseif (array_key_exists('basisPoints', $event)) {
        return null;
    }
    return $normalized;
}

function impactshop_program_terms_payload(string $json): ?array
{
    $payload = json_decode($json, true, 16);
    if (!is_array($payload) || count($payload) !== 3 || ($payload['schemaVersion'] ?? null) !== 1) {
        return null;
    }
    $revision = $payload['expectedRevision'] ?? null;
    if (!is_string($revision) || preg_match('/\A(?:absent|[a-f0-9]{64})\z/', $revision) !== 1) {
        return null;
    }
    $event = impactshop_program_terms_event($payload['event'] ?? null);
    return $event === null ? null : ['schemaVersion' => 1, 'expectedRevision' => $revision, 'event' => $event];
}

function impactshop_program_terms_state(?string $value): array
{
    if ($value === null) {
        return ['revision' => 'absent', 'events' => []];
    }
    $snapshot = json_decode($value, true, 16);
    if (!is_array($snapshot) || count($snapshot) !== 2 || ($snapshot['schemaVersion'] ?? null) !== 1
        || !is_array($snapshot['events'] ?? null) || !array_is_list($snapshot['events'])) {
        throw new Impactshop_Program_Terms_Error('invalid_snapshot');
    }
    $events = [];
    foreach ($snapshot['events'] as $entry) {
        $event = impactshop_program_terms_event($entry);
        if ($event === null || isset($events[$event['id']])) {
            throw new Impactshop_Program_Terms_Error('invalid_snapshot');
        }
        $events[$event['id']] = $event;
    }
    return ['revision' => hash('sha256', $value), 'events' => $events];
}

function impactshop_program_terms_plan(?string $before, array $payload): array
{
    $state = impactshop_program_terms_state($before);
    $event = $payload['event'];
    $revision = $state['revision'];
    $events = $state['events'];
    if (isset($events[$event['id']])) {
        if ($events[$event['id']] !== $event) {
            throw new Impactshop_Program_Terms_Error('event_conflict');
        }
        return ['status' => 'unchanged', 'revision' => $revision, 'value' => $before];
    }
    if (!hash_equals($revision, $payload['expectedRevision'])) {
        throw new Impactshop_Program_Terms_Error('revision_conflict');
    }
    $events[$event['id']] = $event;
    $value = json_encode(['schemaVersion' => 1, 'events' => array_values($events)], JSON_THROW_ON_ERROR);
    return ['status' => 'applied', 'revision' => hash('sha256', $value), 'value' => $value];
}

function impactshop_program_terms_option(): ?array
{
    global $wpdb;
    $previous = $wpdb->suppress_errors(true);
    try {
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT option_id, option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name = %s",
            IMPACTSHOP_PROGRAM_TERMS_OPTION
        ), ARRAY_A);
        if ($wpdb->last_error !== '') {
            throw new Impactshop_Program_Terms_Error('option_read_failed');
        }
    } finally {
        $wpdb->suppress_errors($previous);
    }
    if ($row !== null && ($row['option_name'] !== IMPACTSHOP_PROGRAM_TERMS_OPTION || $row['autoload'] !== 'off')) {
        throw new Impactshop_Program_Terms_Error('option_preimage_mismatch');
    }
    return $row;
}

function impactshop_program_terms_replace(?array $before, string $value): bool
{
    global $wpdb;
    $query = $before === null
        ? $wpdb->prepare(
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            IMPACTSHOP_PROGRAM_TERMS_OPTION,
            $value
        )
        : $wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_id = %d AND BINARY option_name = %s
               AND BINARY option_value = %s AND autoload = 'off'",
            $value,
            (int) $before['option_id'],
            IMPACTSHOP_PROGRAM_TERMS_OPTION,
            $before['option_value']
        );
    $previous = $wpdb->suppress_errors(true);
    try {
        $affected = $wpdb->query($query);
    } finally {
        $wpdb->suppress_errors($previous);
    }
    if ($affected === 1) {
        wp_cache_delete(IMPACTSHOP_PROGRAM_TERMS_OPTION, 'options');
        if ($before === null) {
            wp_cache_delete('notoptions', 'options');
        }
    }
    $confirmed = impactshop_program_terms_option();
    if (($confirmed['option_value'] ?? null) !== $value
        || ($before !== null && ($confirmed['option_id'] ?? null) !== $before['option_id'])) {
        throw new Impactshop_Program_Terms_Error($affected === 1 ? 'readback_mismatch' : 'option_write_conflict');
    }
    return $affected === 1;
}

function impactshop_program_terms_authorized(array $event, array $approved): bool
{
    $keys = ['providerKey', 'programRef', 'publisherSiteId', 'partnerKey', 'market'];
    foreach ($approved as $binding) {
        if (!is_array($binding) || count($binding) !== count($keys)) {
            continue;
        }
        foreach ($keys as $key) {
            if (($binding[$key] ?? null) !== $event[$key]) {
                continue 2;
            }
        }
        return true;
    }
    return false;
}

function impactshop_program_terms_apply(string $input, array $approved): array
{
    $payload = strlen($input) <= 4096 ? impactshop_program_terms_payload($input) : null;
    if ($payload === null) {
        throw new Impactshop_Program_Terms_Error('invalid_payload');
    }
    if (!impactshop_program_terms_authorized($payload['event'], $approved)) {
        throw new Impactshop_Program_Terms_Error('binding_not_approved');
    }
    $row = impactshop_program_terms_option();
    $plan = impactshop_program_terms_plan($row['option_value'] ?? null, $payload);
    $changed = $plan['status'] === 'applied' && impactshop_program_terms_replace($row, $plan['value']);
    return ['schemaVersion' => 1, 'status' => $changed ? 'applied' : 'unchanged', 'revision' => $plan['revision']];
}

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('impactshop program-terms status', static function (array $args, array $flags): void {
        if ($args !== [] || $flags !== []) {
            WP_CLI::error('unexpected_arguments');
        }
        try {
            $row = impactshop_program_terms_option();
            $state = impactshop_program_terms_state($row['option_value'] ?? null);
            WP_CLI::line(json_encode([
                'schemaVersion' => 1,
                'status' => $row === null ? 'absent' : 'ready',
                'revision' => $state['revision'],
                'eventCount' => count($state['events']),
            ], JSON_THROW_ON_ERROR));
        } catch (Throwable) {
            WP_CLI::error('status_unavailable');
        }
    });
    WP_CLI::add_command('impactshop program-terms apply', static function (array $args, array $flags): void {
        if ($args !== [] || $flags !== []) {
            WP_CLI::error('unexpected_arguments');
        }
        try {
            $input = stream_get_contents(STDIN, 4097);
            if ($input === false) {
                throw new Impactshop_Program_Terms_Error('invalid_payload');
            }
            $approved = defined('IMPACTSHOP_PROGRAM_TERMS_APPROVED_BINDINGS')
                ? constant('IMPACTSHOP_PROGRAM_TERMS_APPROVED_BINDINGS') : [];
            $receipt = impactshop_program_terms_apply($input, is_array($approved) ? $approved : []);
            WP_CLI::line(json_encode($receipt, JSON_THROW_ON_ERROR));
        } catch (Impactshop_Program_Terms_Error $error) {
            WP_CLI::error($error->getMessage());
        } catch (Throwable) {
            WP_CLI::error('apply_unavailable');
        }
    });
}
