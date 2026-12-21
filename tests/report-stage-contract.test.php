<?php
declare(strict_types=1);

$hooks = $routes = $options = [];
class WP_REST_Request
{
    public function __construct(private string $body = '', private string $mime = 'application/json') {}
    public function get_body(): string { return $this->body; }
    public function get_header(string $name): string { return $this->mime; }
}
class WP_REST_Response
{
    public function __construct(public array $body, public int $status) {}
    public function header(string $name, string $value): void {}
}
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
printf("WP packaged stage contract: %d checks OK\n", $checks);
