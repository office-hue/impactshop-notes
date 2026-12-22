<?php
declare(strict_types=1);

$hooks = $routes = $options = [];
class WP_REST_Request
{
    public function __construct(private string $body = '', private string $mime = 'application/json', private string $match = '') {}
    public function get_body(): string { return $this->body; }
    public function get_header(string $name): string { return $name === 'if-match' ? $this->match : $this->mime; }
}
class WP_REST_Response
{
    public function __construct(public ?array $body, public int $status) {}
    public array $headers = [];
    public function header(string $name, string $value): void { $this->headers[$name] = $value; }
}
function wp_get_environment_type(): string { return $GLOBALS['environment'] ?? 'production'; }
function get_option(string $name, mixed $default = false): mixed { return $GLOBALS['options'][$name] ?? $default; }
function add_action(string $name, callable $cb): void { $GLOBALS['hooks'][$name][] = $cb; }
function add_filter(string $name, callable $cb, mixed ...$ignored): void {}
function register_rest_route(string $ns, string $path, array $route): void
{
    if (isset($GLOBALS['routes'][$path])) throw new RuntimeException('Duplicate route registration');
    $GLOBALS['routes'][$path] = $route;
}
function check_report_stage(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
    $GLOBALS['checks']++;
}
$checks = 0;
define('ABSPATH', __DIR__ . '/');
define('DB_NAME', 'test_sharity_ngo_report_native');
$package = $argv[1] ?? null;
if (!is_string($package) || !is_file($package)) {
    fwrite(STDERR, "Pass the generated isolated WordPress MU package path.\n");
    exit(2);
}
require $package;
$register = $hooks['rest_api_init'];
foreach ($register as $cb) $cb();
check_report_stage(count($routes) === 8, 'Off registration');
check_report_stage(sharity_ngo_report_route(new WP_REST_Request(), 'list')->status === 404, 'Off handler');
$config = ['database'=>'test_sharity_ngo_report_native', 'participants'=>[[42,1],[43,2]], 'mode'=>'report_stage'];
$options = ['sharity_ngo_admin_representation_enabled'=>'pilot','sharity_ngo_report_stage'=>$config];
foreach (['sharity_prod', 'sharityh_ngo_preview', 'test_sharity_ngo_reportX', '', "test_sharity_ngo_report\n"] as $database) {
    $options['sharity_ngo_report_stage']['database'] = $database;
    check_report_stage(sharity_ngo_report_stage_config() === null, 'Database boundary');
}
$options['sharity_ngo_report_stage'] = $config;
$options['sharity_ngo_admin_representation_enabled'] = '1';
check_report_stage(sharity_ngo_report_stage_config() === null, 'Non-pilot boundary');
$options['sharity_ngo_admin_representation_enabled'] = 'pilot';
$options['sharity_ngo_report_stage']['participants'][1][0] = 42;
check_report_stage(sharity_ngo_report_stage_config() === null, 'Duplicate NGO boundary');
$options['sharity_ngo_report_stage'] = $config;
$routes = [];
foreach ($register as $cb) $cb();
check_report_stage(count($routes) === 12, 'Enabled route count');
$base = '/ngo-admin/reports';
$cases = $base . '/(?P<ngo_id>[1-9][0-9]*)/cases';
$detail = $cases . '/(?P<report_id>[a-f0-9]{32})';
foreach ([$base=>['GET'], $cases=>['GET','POST'], $detail=>['GET','PATCH'], $detail.'/submit'=>['POST']] as $path=>$methods) {
    check_report_stage(array_column($routes[$path] ?? [], 'methods') === $methods, 'Exact route methods');
}
$payload = ['report_id'=>str_repeat('a',32), 'period'=>'2026-10', 'narrative'=>"Első sor\r\nMásodik sor"];
$request = static fn(array $body, string $mime = 'application/json') => new WP_REST_Request(json_encode($body, JSON_THROW_ON_ERROR), $mime);
$parsed = sharity_ngo_report_payload($request($payload), 'create');
check_report_stage($parsed['narrative'] === "Első sor\nMásodik sor", 'Narrative normalization');
check_report_stage(sharity_ngo_report_payload($request($payload, 'text/plain'), 'create') === null, 'JSON content type');
foreach ([['ngo_id'=>42], ['period'=>'2026-13'], ['report_id'=>'bad'], ['narrative'=>str_repeat('x', 8192)],
    ['narrative'=>"a\x00b"], ['narrative'=>[]]] as $change) {
    check_report_stage(sharity_ngo_report_payload($request($change + $payload), 'create') === null, 'Malformed input');
}
check_report_stage(sharity_ngo_report_payload($request(['version'=>1]), 'submit') === ['version'=>1], 'Submit version');
check_report_stage(sharity_ngo_report_payload($request(['version'=>'1']), 'submit') === null, 'Strict version');
check_report_stage(sharity_ngo_report_payload($request(['version'=>1,'state'=>'submitted']), 'submit') === null, 'Server state');
$row = $payload + ['version'=>'2', 'state'=>'submitted', 'created_at'=>'now', 'submitted_at'=>'now',
    'grant_hash'=>'private', 'create_digest'=>'private'];
check_report_stage(sharity_ngo_report_project($row, false) === [
    'report_id'=>$payload['report_id'], 'period'=>'2026-10', 'version'=>2, 'state'=>'submitted',
    'created_at'=>'now', 'submitted_at'=>'now',
], 'Private list projection');
check_report_stage(sharity_ngo_report_project($row, true)['narrative'] === $payload['narrative'], 'Owner detail');
check_report_stage(!isset(sharity_ngo_report_project($row, true)['grant_hash']), 'Grant privacy');
$pdfPath = $argv[2] ?? null;
if (is_string($pdfPath)) {
    $pdf = file_get_contents($pdfPath);
    check_report_stage(is_string($pdf) && hash('sha256', $pdf) === SHARITY_NGO_REPORT_W1_PDF_SHA256, 'Pinned native PDF');
    check_report_stage(!sharity_ngo_report_w1_enabled(), 'W1 off by default');
    define('SHARITY_NGO_REPORT_W1_SYNTHETIC', true);
    check_report_stage(!sharity_ngo_report_w1_enabled(), 'W1 production cannot turn on');
    check_report_stage(sharity_ngo_report_route(new WP_REST_Request(), 'evidence_list')->status === 404, 'W1 direct handler gated');
    $environment = 'staging';
    $routes = [];
    foreach ($register as $cb) $cb();
    check_report_stage(count($routes) === 16, 'W1 adds exactly four route patterns');
    foreach (['/evidence' => ['GET'], '/evidence/(?P<slot>[1-3])' => ['PUT', 'GET'],
        '/draft' => ['POST', 'GET'], '/draft/approve' => ['POST']] as $suffix => $methods) {
        check_report_stage(array_column($routes[$detail . $suffix], 'methods') === $methods, 'W1 route methods');
    }
    $upload = static fn(string $bytes, string $etag = '"1"', string $mime = 'application/octet-stream') =>
        sharity_ngo_report_w1_upload(new WP_REST_Request($bytes, $mime, $etag));
    check_report_stage($upload($pdf) === ['version' => 1, 'bytes' => $pdf, 'sha256' => SHARITY_NGO_REPORT_W1_PDF_SHA256], 'PDF exact bytes');
    check_report_stage($upload($pdf, '"1"', 'application/pdf')->status === 415, 'Raw transport header required');
    check_report_stage($upload(str_repeat('x', 3 * 1024 * 1024 + 1))->status === 413, 'File size bound');
    check_report_stage($upload("%PDF-1.4\ntruncated")->status === 422, 'Invalid PDF envelope');
    foreach (['', '*', '"0"', 'W/"1"', '"01"', '"4294967295"', '"1", "2"'] as $etag) {
        check_report_stage($upload($pdf, $etag)->status === 422, 'Weak, missing or malformed version denied');
    }
    $id = str_repeat('a', 32);
    $create = ['version' => 2, 'request_id' => $id];
    check_report_stage(sharity_ngo_report_w1_payload($request($create), false) !== null, 'Draft creation input');
    foreach ([['ngo_id' => 42], ['version' => '2'], ['request_id' => strtoupper($id)], ['request_id' => $id . "\n"]] as $invalid) {
        check_report_stage(sharity_ngo_report_w1_payload($request($invalid + $create), false) === null, 'Invalid draft input');
    }
    $scope = [42, 7, str_repeat('b', 64), $id];
    $source = ['slot' => 1, 'revision' => 1, 'sha256' => SHARITY_NGO_REPORT_W1_PDF_SHA256,
        'size_bytes' => strlen($pdf), 'file_key' => $id];
    $fixtureReport = ['version' => 2, 'period' => '2026-10', 'narrative' => SHARITY_NGO_REPORT_W1_FIXTURE_STATEMENT];
    $draft = sharity_ngo_report_w1_draft($id, $fixtureReport, [1 => $source], $scope);
    check_report_stage($draft['sources'] === [['label' => 'E1', 'location' => '1. oldal, 3. sor']]
        && $draft['evidence'] === [['slot' => 1, 'revision' => 1]], 'Pinned source and revision');
    check_report_stage(sharity_ngo_report_w1_evidence_view($source) === [
        'slot' => 1, 'revision' => 1, 'mime' => 'application/pdf', 'size_bytes' => strlen($pdf),
    ], 'Private storage address and digest excluded');
    $approve = ['draft_id' => $id, 'version' => 2, 'review_digest' => $draft['review_digest']];
    check_report_stage(sharity_ngo_report_w1_payload($request($approve), true) !== null, 'Approval input');
    check_report_stage(sharity_ngo_report_w1_payload($request($approve + ['narrative' => 'injected']), true) === null, 'Approval accepts no replacement text');
    check_report_stage(sharity_ngo_report_w1_draft($id, $fixtureReport, [], $scope) === null, 'Missing evidence fails closed');
    check_report_stage(sharity_ngo_report_w1_draft($id, $fixtureReport, [1 => ['sha256' => str_repeat('0', 64)] + $source], $scope) === null,
        'Other PDF cannot back the fixed replay');
    check_report_stage($draft['review_digest'] !== sharity_ngo_report_w1_draft($id, $fixtureReport, [1 => ['revision' => 2] + $source], $scope)['review_digest'],
        'Source revision invalidates review digest');
    check_report_stage($draft['review_digest'] !== sharity_ngo_report_w1_draft($id, ['version' => 3] + $fixtureReport, [1 => $source], $scope)['review_digest'],
        'Case version invalidates review digest');
    check_report_stage($draft['review_digest'] !== sharity_ngo_report_w1_draft($id, $fixtureReport, [1 => $source], [43, ...array_slice($scope, 1)])['review_digest'],
        'Representation binds review digest');
    check_report_stage(sharity_ngo_report_w1_draft($id, ['period' => '2026-11'] + $fixtureReport, [1 => $source], $scope) === null,
        'Pinned PDF cannot support the replay for another period');
    check_report_stage(sharity_ngo_report_w1_draft($id, ['narrative' => 'Másik szintetikus NGO-közlés.'] + $fixtureReport,
        [1 => $source], $scope) === null, 'Pinned PDF cannot stand in for the NGO statement');
    $download = new Sharity_NGO_Advice_Download($pdf, 'application/pdf', 1);
    check_report_stage($download->bytes === $pdf && $download->headers['Cache-Control'] === 'private, no-store'
        && $download->headers['X-Content-Type-Options'] === 'nosniff'
        && str_starts_with($download->headers['Content-Disposition'], 'attachment;'), 'Binary privacy headers');
}
printf("WP packaged stage contract: %d checks OK\n", $checks);
