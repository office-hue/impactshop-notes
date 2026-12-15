<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
define('WP_CLI', true);

final class WP_CLI
{
    public static array $commands = [];
    public static string $lastLine = '';

    public static function add_command(string $name, callable $command): void
    {
        self::$commands[$name] = $command;
    }

    public static function line(string $line): void
    {
        self::$lastLine = $line;
    }
}

function wp_cache_delete(string $key, string $group): void
{
    $GLOBALS['cacheDeletes'][] = [$key, $group];
}

require __DIR__ . '/../wp-content/mu-plugins/impactshop-program-terms.php';

$checks = 0;
function check_terms(bool $condition, string $reason): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($reason);
    }
    $checks++;
}

$pause = [
    'id' => str_repeat('a', 64),
    'providerKey' => 'dognet',
    'programRef' => 'dognet:fixture',
    'publisherSiteId' => 'fixture-site',
    'partnerKey' => 'fixture-store',
    'market' => 'HU',
    'kind' => 'pause',
    'effectiveFrom' => '2026-12-16T08:00:00Z',
];
$payload = ['schemaVersion' => 1, 'expectedRevision' => 'absent', 'event' => $pause];
$parse = static fn(array $candidate) => impactshop_program_terms_payload(json_encode($candidate, JSON_THROW_ON_ERROR));
check_terms($parse($payload) === $payload, 'first reviewed pause and physically absent preimage');
check_terms($parse($payload + ['mailId' => 'private']) === null, 'extra envelope field');
check_terms($parse(array_replace($payload, ['expectedRevision' => 'example-rev'])) === null, 'noncanonical revision');
check_terms($parse(array_replace($payload, ['schemaVersion' => '1'])) === null, 'noncanonical schema');
check_terms($parse(array_replace($payload, ['expectedRevision' => str_repeat('b', 64)])) !== null, 'physical revision hash');
check_terms(impactshop_program_terms_payload('{') === null, 'malformed JSON');

foreach ([
    'arbitrary rate on pause' => $pause + ['basisPoints' => 200],
    'null rate on nonrate event' => $pause + ['basisPoints' => null],
    'category outside first contract' => $pause + ['category' => 'fixture-category'],
    'Gmail data' => $pause + ['body' => 'private'],
    'earlier ending' => $pause + ['effectiveUntil' => '2026-12-15T08:00:00Z'],
    'equal ending' => $pause + ['effectiveUntil' => '2026-12-16T08:00:00Z'],
    'invalid date' => array_replace($pause, ['effectiveFrom' => '2026-02-31T08:00:00Z']),
    'different timezone representation' => array_replace($pause, ['effectiveFrom' => '2026-12-16T08:00:00+00:00']),
    'unsupported kind' => array_replace($pause, ['kind' => 'resume']),
    'mixed-case event ID' => array_replace($pause, ['id' => str_repeat('A', 64)]),
] as $reason => $event) {
    check_terms($parse(array_replace($payload, ['event' => $event])) === null, $reason);
}

$commission = array_replace($pause, ['kind' => 'commission_pct', 'effectiveUntil' => '2026-12-17T08:00:00Z']);
check_terms(impactshop_program_terms_event($commission) === null, 'missing commission');
foreach ([0, 10000] as $boundary) {
    check_terms(impactshop_program_terms_event($commission + ['basisPoints' => $boundary]) !== null, 'valid commission boundary');
}
foreach ([-1, 10001, '500', 500.0, null] as $bad) {
    check_terms(impactshop_program_terms_event($commission + ['basisPoints' => $bad]) === null, 'reject noncanonical commission');
}
check_terms(impactshop_program_terms_event(array_replace($pause, ['kind' => 'termination'])) !== null, 'termination without a rate');

$first = impactshop_program_terms_plan(null, $payload);
check_terms($first['status'] === 'applied' && $first['revision'] === hash('sha256', $first['value']), 'revision is exact bytes');
check_terms(impactshop_program_terms_plan($first['value'], $payload) === array_replace($first, ['status' => 'unchanged']), 'retry after a lost response');
$second = array_replace($payload, ['event' => array_replace($pause, ['id' => str_repeat('b', 64)])]);
foreach ([
    'revision_conflict' => [$first['value'], $second],
    'event_conflict' => [$first['value'], array_replace($payload, ['event' => array_replace($pause, ['kind' => 'termination'])])],
    'invalid_snapshot' => ['{"schemaVersion":2,"events":[]}', $payload],
] as $failure => [$before, $input]) {
    try {
        impactshop_program_terms_plan($before, $input);
        throw new LogicException('Expected ' . $failure);
    } catch (RuntimeException $error) {
        check_terms($error->getMessage() === $failure, 'refuse ' . $failure);
    }
}
$next = impactshop_program_terms_plan($first['value'], array_replace($second, ['expectedRevision' => $first['revision']]));
check_terms(array_values(impactshop_program_terms_state($next['value'])['events']) === [$pause, $second['event']], 'append only the new event');

$wpdb = new class {
    public string $options = 'fixture_options';
    public string $last_error = '';
    public bool $suppressed = false;
    public ?array $row = null;
    public int $reads = 0;
    public int $writes = 0;

    public function suppress_errors(bool $next): bool
    {
        $previous = $this->suppressed;
        $this->suppressed = $next;
        return $previous;
    }

    public function prepare(string $sql, mixed ...$parameters): array
    {
        return [$sql, $parameters];
    }

    public function get_row(array $prepared, string $format): ?array
    {
        $this->reads++;
        check_terms($prepared[1] === [IMPACTSHOP_PROGRAM_TERMS_OPTION] && $this->suppressed, 'one exact private read');
        return $this->row;
    }

    public function query(array $prepared): int
    {
        $this->writes++;
        [$sql, $parameters] = $prepared;
        check_terms($this->suppressed, 'no error payloads');
        if (str_starts_with($sql, 'INSERT ')) {
            check_terms($parameters[0] === IMPACTSHOP_PROGRAM_TERMS_OPTION && str_contains($sql, "'off'"), 'nonautoloaded exact insert');
            if ($this->row !== null) {
                return 0;
            }
            $this->row = ['option_id' => '18', 'option_name' => $parameters[0], 'option_value' => $parameters[1], 'autoload' => 'off'];
            return 1;
        }
        [$value, $id, $name, $expected] = $parameters;
        check_terms(str_contains($sql, 'BINARY option_value') && $name === IMPACTSHOP_PROGRAM_TERMS_OPTION, 'byte CAS for the exact key');
        if ($this->row === null || (int) $this->row['option_id'] !== $id || $this->row['option_value'] !== $expected) {
            return 0;
        }
        $this->row['option_value'] = $value;
        return 1;
    }
};

check_terms(impactshop_program_terms_option() === null, 'absent physical row');
$inspect = WP_CLI::$commands['impactshop program-terms status'];
$inspect([], []);
check_terms(json_decode(WP_CLI::$lastLine, true) === [
    'schemaVersion' => 1, 'status' => 'absent', 'revision' => 'absent', 'eventCount' => 0,
], 'operator can read the original absence');
impactshop_program_terms_replace(null, $first['value']);
check_terms($cacheDeletes === [[IMPACTSHOP_PROGRAM_TERMS_OPTION, 'options'], ['notoptions', 'options']], 'narrow cache invalidation');
$before = impactshop_program_terms_option();
impactshop_program_terms_replace($before, $next['value']);
check_terms($wpdb->row['option_value'] === $next['value'] && !$wpdb->suppressed, 'verified physical update');
$inspect([], []);
check_terms(json_decode(WP_CLI::$lastLine, true) === [
    'schemaVersion' => 1, 'status' => 'ready', 'revision' => $next['revision'], 'eventCount' => 2,
], 'status emits no partner, publisher or rate data');
try {
    impactshop_program_terms_replace($before, $first['value']);
    throw new LogicException('Expected stale physical preimage to be rejected');
} catch (RuntimeException $error) {
    check_terms($error->getMessage() === 'option_write_conflict' && $wpdb->row['option_value'] === $next['value'], 'stale preimage preserves newer state');
}

$wpdb->row = null;
$bindings = [array_intersect_key($pause, array_flip(['providerKey', 'programRef', 'publisherSiteId', 'partnerKey', 'market']))];
$input = json_encode($payload, JSON_THROW_ON_ERROR);
$beforeCalls = [$wpdb->reads, $wpdb->writes];
foreach ([
    [],
    [array_replace($bindings[0], ['publisherSiteId' => 'different-site'])],
    [array_replace($bindings[0], ['programRef' => 'dognet:other'])],
    [array_replace($bindings[0], ['providerKey' => 'cj'])],
    [array_replace($bindings[0], ['partnerKey' => 'different-partner'])],
    [array_replace($bindings[0], ['market' => 'SK'])],
] as $badBindings) {
    try {
        impactshop_program_terms_apply($input, $badBindings);
        throw new LogicException('Expected tenant binding failure');
    } catch (Impactshop_Program_Terms_Error $error) {
        check_terms($error->getMessage() === 'binding_not_approved', 'binding mismatch fails closed');
    }
}
check_terms($beforeCalls === [$wpdb->reads, $wpdb->writes], 'unapproved payload never reaches WordPress options');
$receipt = impactshop_program_terms_apply($input, $bindings);
check_terms($receipt === ['schemaVersion' => 1, 'status' => 'applied', 'revision' => $first['revision']], 'apply only after exact approval');
$writeCount = $wpdb->writes;
$replayed = impactshop_program_terms_apply($input, $bindings);
check_terms($replayed === array_replace($receipt, ['status' => 'unchanged']) && $wpdb->writes === $writeCount, 'same-event replay never writes');
check_terms(isset(WP_CLI::$commands['impactshop program-terms apply']) && count(WP_CLI::$commands) === 2, 'two private CLI entry points');

printf("Impact Shop program terms: %d checks passed\n", $checks);
