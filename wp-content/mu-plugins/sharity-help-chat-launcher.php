<?php
/**
 * Plugin Name: Sharity Help Chat Launcher
 * Description: Opens the anonymous Sharity help frame from the public app footer.
 */

defined('ABSPATH') || exit;

add_action('wp_footer', 'sharity_help_chat_launcher_render', 30);

function sharity_help_chat_launcher_target(): ?string
{
    if (get_option('sharity_help_chat_launcher_enabled', '0') !== '1'
        || !is_ssl()
        || rtrim(home_url('/'), '/') !== 'https://app.sharity.hu'
        || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'app.sharity.hu'
        || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
        || is_admin() || wp_doing_ajax() || wp_is_json_request()
        || (defined('REST_REQUEST') && REST_REQUEST)
        || is_feed() || is_embed() || is_404() || is_preview() || is_customize_preview()) {
        return null;
    }

    $request = (string) ($_SERVER['REQUEST_URI'] ?? '');
    if (!str_starts_with($request, '/') || str_starts_with($request, '//')) {
        return null;
    }

    $path = (string) wp_parse_url($request, PHP_URL_PATH);
    $section = strtolower(rawurldecode(explode('/', ltrim($path, '/'), 2)[0]));
    if (strpbrk($section, '/\\?#') !== false
        || in_array($section, ['wp-admin', 'wp-login.php', 'wp-json', 'xmlrpc.php', 'impactshop-staging', 'go', 'go-deal'], true)) {
        return null;
    }

    $personal = ['profil', 'fiok', 'fiokom', 'szivugyeim', 'wallet', 'mentett-ajanlatok'];
    $shopping = ['impactshop', 'vasarlas', 'vasarlasi-seged'];
    if (in_array($section, $personal, true) || is_page($personal)
        || (is_singular() && get_post_status() === 'private')) {
        return 'https://sharity.hu/segitseg/beagyazott/profil';
    }
    if (in_array($section, $shopping, true) || is_page($shopping)) {
        return 'https://sharity.hu/segitseg/beagyazott/vasarlas';
    }
    return 'https://sharity.hu/segitseg/beagyazott/altalanos';
}

function sharity_help_chat_launcher_render(): void
{
    $target = sharity_help_chat_launcher_target();
    if ($target === null) {
        return;
    }
    ?>
    <div id="sharity-help-chat-launcher" hidden data-frame-url="<?php echo esc_url($target); ?>">
        <button type="button" aria-expanded="false" aria-controls="sharity-help-chat-panel">Segítség</button>
        <div id="sharity-help-chat-panel" hidden></div>
    </div>
    <?php
    wp_print_inline_script_tag(<<<'JS'
    (() => {
        const launcher = document.getElementById('sharity-help-chat-launcher');
        if (!launcher || !('credentialless' in HTMLIFrameElement.prototype)) return;

        const button = launcher.querySelector('button');
        const panel = document.getElementById('sharity-help-chat-panel');
        button.addEventListener('click', () => {
            if (!panel.hidden) {
                panel.hidden = true;
                panel.replaceChildren();
                button.setAttribute('aria-expanded', 'false');
                return;
            }

            const frame = document.createElement('iframe');
            frame.title = 'Sharity segítség';
            frame.credentialless = true;
            frame.referrerPolicy = 'no-referrer';
            frame.setAttribute('sandbox', 'allow-scripts allow-same-origin');
            frame.style.width = '100%';
            frame.style.height = 'min(70vh, 38rem)';
            frame.style.border = '0';
            frame.src = launcher.dataset.frameUrl;
            panel.appendChild(frame);
            panel.hidden = false;
            button.setAttribute('aria-expanded', 'true');
        });
        launcher.hidden = false;
    })();
    JS);
}
