<?php

declare(strict_types=1);

// Local, synthetic dispatch boundary: no WordPress server, DB or HTTP.
define('ABSPATH', __DIR__);

final class WP_REST_Request
{
    private $method;

    public function __construct(string $method)
    {
        $this->method = $method;
    }

    public function get_method(): string
    {
        return $this->method;
    }
}

final class WP_REST_Response
{
    public $body;
    public $status;
    public $headers = [];

    public function __construct(array $body, int $status)
    {
        $this->body = $body;
        $this->status = $status;
    }

    public function header(string $name, string $value): void
    {
        $this->headers[$name] = $value;
    }
}

function add_filter(string $hook, callable $callback, int $priority, int $acceptedArgs): void
{
    $GLOBALS['nickname_fixture_filters'][] = [$hook, $callback, $priority, $acceptedArgs];
}

function check_nickname_fence(bool $passed, string $case): void
{
    if (!$passed) {
        throw new RuntimeException($case);
    }
}

require dirname(__DIR__) . '/wp-content/mu-plugins/impactshop-profile-nickname-write-fence.php';

$filters = $GLOBALS['nickname_fixture_filters'] ?? [];
check_nickname_fence(count($filters) === 1, 'Registers one filter, no other hooks');
[$hook, $fence, $priority, $acceptedArgs] = $filters[0];
check_nickname_fence($hook === 'rest_dispatch_request' && $priority === PHP_INT_MAX && $acceptedArgs === 3, 'Runs at the final dispatch hook');
$profile = '/impact/v1/identity/profile';

// Historical, #326 and rebuilt layouts are all prevented from reaching the writer.
$writes = 0;
foreach (['legacy writer', '#326 writer', 'fallback writer', 'different callback'] as $name) {
    $callback = static function () use (&$writes) {
        $writes++;
    };
    $result = $fence(null, new WP_REST_Request('POST'), $profile);
    if ($result === null) {
        $callback();
    }
    check_nickname_fence($result instanceof WP_REST_Response && $result->status === 503, $name . ' blocked');
    check_nickname_fence($result->body['code'] === 'impactshop_profile_nickname_paused', 'Stable, non-personal error code');
    check_nickname_fence(str_contains($result->headers['Cache-Control'], 'no-store'), 'Uncacheable response');
    check_nickname_fence($result->headers['Vary'] === 'Cookie', 'Cookie variance');
}
check_nickname_fence($writes === 0, 'No writer called');

$prior = new stdClass();
foreach ([
    ['GET', $profile],
    ['HEAD', $profile],
    ['OPTIONS', $profile],
    ['PATCH', $profile],
    ['POST', $profile . '/extra'],
    ['POST', '/impact/v1/identity/restore'],
    ['POST', '/impact/v1/identity/code/generate'],
    ['GET', '/impact/v1/identity/refresh-nonce'],
    ['POST', '/sharity/v1/pseudo/vacation'],
    ['POST', '/sharity/v1/pseudo/vacation/end'],
] as [$method, $route]) {
    check_nickname_fence($fence($prior, new WP_REST_Request($method), $route) === $prior, $method . ' ' . $route . ' left alone');
}
echo "profile nickname write fence: PASS\n";
