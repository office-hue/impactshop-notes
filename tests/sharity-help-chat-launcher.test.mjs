import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { runInNewContext } from 'node:vm';
import { test } from 'node:test';

const plugin = fileURLToPath(new URL('../wp-content/mu-plugins/sharity-help-chat-launcher.php', import.meta.url));
const phpFixture = String.raw`
$context = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
define('ABSPATH', '/fixture/');
if (!empty($context['rest'])) { define('REST_REQUEST', true); }
$_SERVER['HTTP_HOST'] = $context['host'] ?? 'app.sharity.hu';
$_SERVER['REQUEST_METHOD'] = $context['method'] ?? 'GET';
$_SERVER['REQUEST_URI'] = $context['uri'] ?? '/';
$_COOKIE['wordpress_logged_in_fixture'] = 'fixture-cookie-must-not-leak';
$hooks = [];
function add_action($name, $callback, $priority) {
    $GLOBALS['hooks'][] = [$name, $callback, $priority];
}
function get_option($key, $default) {
    if ($key !== 'sharity_help_chat_launcher_enabled') { throw new RuntimeException($key); }
    return $GLOBALS['context']['flag'] ?? $default;
}
function home_url($path) { return ($GLOBALS['context']['home'] ?? 'https://app.sharity.hu') . $path; }
function is_ssl() { return $GLOBALS['context']['ssl'] ?? true; }
function is_admin() { return $GLOBALS['context']['admin'] ?? false; }
function wp_doing_ajax() { return $GLOBALS['context']['ajax'] ?? false; }
function wp_is_json_request() { return $GLOBALS['context']['json'] ?? false; }
function is_feed() { return $GLOBALS['context']['feed'] ?? false; }
function is_embed() { return $GLOBALS['context']['embed'] ?? false; }
function is_404() { return $GLOBALS['context']['notFound'] ?? false; }
function is_preview() { return $GLOBALS['context']['preview'] ?? false; }
function is_customize_preview() { return $GLOBALS['context']['customize'] ?? false; }
function wp_parse_url($url, $component) { return parse_url($url, $component); }
function is_page($slugs) { return in_array($GLOBALS['context']['page'] ?? '', $slugs, true); }
function is_singular() { return isset($GLOBALS['context']['postStatus']); }
function get_post_status() { return $GLOBALS['context']['postStatus']; }
function esc_url($url) { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }
function wp_print_inline_script_tag($script) { echo '<script>', $script, '</script>'; }
require $argv[1];
if ($hooks !== [['wp_footer', 'sharity_help_chat_launcher_render', 30]]) { exit(7); }
call_user_func($hooks[0][1]);
`;

function render(context) {
    return execFileSync('php', ['-r', phpFixture, plugin, JSON.stringify(context)], { encoding: 'utf8' });
}

const frameBase = 'https://sharity.hu/segitseg/beagyazott/';

test('default-off and excludes non-frontend or non-canonical requests', () => {
    assert.equal(render({}), '');
    for (const context of [
        { flag: '0' }, { flag: true }, { flag: 'yes' },
        { ssl: false }, { host: 'sharity.hu' }, { host: 'app.sharity.hu.example' },
        { home: 'https://app.sharity.hu/impactshop-staging' }, { uri: '/impactshop-staging/profil/' },
        { method: 'POST' }, { admin: true }, { ajax: true }, { json: true }, { rest: true },
        { feed: true }, { embed: true }, { notFound: true }, { preview: true }, { customize: true },
        { uri: '/wp-login.php' }, { uri: '/wp-json/v1' }, { uri: '//app.sharity.hu/profil/' },
        { uri: '/go-deal/fixture' }, { uri: '/%2fprofil/' },
    ]) {
        assert.equal(render({ flag: '1', ...context }), '', JSON.stringify(context));
    }
});

test('selects only the three fixed frame URLs with no request or WordPress values', () => {
    for (const [context, mode] of [
        [{ uri: '/impactshop/?id=fixture-id' }, 'vasarlas'],
        [{ uri: '/vasarlas/ajanlatok/' }, 'vasarlas'],
        [{ uri: '/?page_id=fixture-id', page: 'vasarlasi-seged' }, 'vasarlas'],
        [{ uri: '/profil/mentett/?nonce=fixture-nonce' }, 'profil'],
        [{ uri: '/?page_id=fixture-id', page: 'profil' }, 'profil'],
        [{ uri: '/fiokom/' }, 'profil'],
        [{ uri: '/egyedi/', postStatus: 'private' }, 'profil'],
        [{ uri: '/impact-challenge/?next=/profil/&id=fixture-id' }, 'altalanos'],
        [{ uri: '/impactshop-hirek/' }, 'altalanos'],
        [{ uri: '/' }, 'altalanos'],
    ]) {
        const html = render({ flag: '1', ...context });
        assert.deepEqual([...html.matchAll(/data-frame-url="([^"]+)"/g)].map((match) => match[1]), [frameBase + mode]);
        assert.match(html, /id="sharity-help-chat-launcher" hidden/);
        assert.doesNotMatch(html, /fixture-|postMessage|<iframe\b|\bsrc=|document\.cookie|location\./i);
    }
});

function runLauncher(html, supported) {
    const calls = [];
    const frames = [];
    const button = {
        addEventListener(type, handle) {
            assert.equal(type, 'click');
            this.click = handle;
        },
        setAttribute(name, value) { this[name] = value; },
    };
    const panel = {
        hidden: true,
        appendChild(node) { frames.push(node); },
        replaceChildren() { frames.splice(0); },
    };
    const launcher = {
        hidden: true,
        dataset: { frameUrl: html.match(/data-frame-url="([^"]+)"/)[1] },
        querySelector(selector) {
            assert.equal(selector, 'button');
            return button;
        },
    };
    const document = {
        getElementById(id) { return id === 'sharity-help-chat-launcher' ? launcher : panel; },
        createElement(tag) {
            assert.equal(tag, 'iframe');
            const frame = {
                style: {},
                setAttribute(name, value) { this[name] = value; },
                set src(url) {
                    assert.equal(this.credentialless, true);
                    assert.equal(this.referrerPolicy, 'no-referrer');
                    assert.equal(this.sandbox, 'allow-scripts allow-same-origin');
                    calls.push(url);
                },
            };
            return frame;
        },
    };
    runInNewContext(html.match(/<script>([\s\S]+)<\/script>/)[1], {
        document,
        HTMLIFrameElement: { prototype: supported ? { credentialless: false } : {} },
    });
    return { button, calls, frames, launcher, panel };
}

test('creates a cookie-isolated frame only on open and removes it on close', () => {
    const html = render({ flag: '1', uri: '/profil/' });
    const unsupported = runLauncher(html, false);
    assert.equal(unsupported.launcher.hidden, true);
    assert.equal(unsupported.button.click, undefined);
    assert.deepEqual(unsupported.calls, []);

    const { button, calls, frames, launcher, panel } = runLauncher(html, true);
    assert.equal(launcher.hidden, false);
    assert.equal(panel.hidden, true);
    assert.deepEqual(calls, []);
    assert.deepEqual(frames, []);

    button.click();
    assert.deepEqual(calls, [frameBase + 'profil']);
    assert.equal(frames.length, 1);
    assert.equal(frames[0].title, 'Sharity segítség');
    assert.equal(panel.hidden, false);
    assert.equal(button['aria-expanded'], 'true');

    button.click();
    assert.equal(frames.length, 0);
    assert.equal(panel.hidden, true);
    assert.equal(button['aria-expanded'], 'false');
    assert.deepEqual(calls, [frameBase + 'profil']);
});
