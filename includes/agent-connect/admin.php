<?php
/** Optional Agent Connect module settings and lifecycle. GPL-3.0-or-later. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class BL_MFA_AC_Admin {
    public const OPTION = 'bloglogistics_mfa_agent_connect';
    private const DEFAULTS = [ 'enabled' => false, 'mcp' => true, 'webmcp' => true, 'respect_exclusions' => false, 'dns_manage' => false ];

    public static function settings(): array {
        $stored = get_option( self::OPTION, [] );
        return array_replace( self::DEFAULTS, is_array( $stored ) ? array_intersect_key( $stored, self::DEFAULTS ) : [] );
    }
    public static function enabled( string $key = 'enabled' ): bool {
        return ! empty( self::settings()[ $key ] );
    }
    public static function legacy_active(): bool {
        // Check after all ordinary plugins have loaded. Never register a second endpoint owner.
        return class_exists( 'BLAC_Public', false ) || class_exists( 'BLAC_Content', false );
    }
    public static function supported_site(): bool {
        // The existing protocol routes are origin-root paths, not subdirectory routes.
        return in_array( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), [ '', '/' ], true );
    }
    public static function active(): bool {
        return self::enabled() && ! self::legacy_active() && self::supported_site();
    }
    private static function load_public(): void {
        require_once __DIR__ . '/public.php';
    }
    public static function boot(): void {
        if ( ! self::active() ) { return; }
        self::load_public();
        add_action( 'init', [ 'BL_MFA_AC_Public', 'mark' ], 0 );
        add_action( 'template_redirect', [ 'BL_MFA_AC_Public', 'route' ], -100 );
        add_action( 'wp_head', [ 'BL_MFA_AC_Public', 'head' ], 5 );
        if ( self::enabled( 'webmcp' ) ) {
            add_action( 'wp_enqueue_scripts', [ 'BL_MFA_AC_Public', 'script' ] );
        }
    }
    public static function include_path( string $path ): bool {
        if ( ! self::enabled( 'respect_exclusions' ) ) { return true; }
        static $excluded = null;
        if ( null === $excluded ) {
            $excluded = [];
            // Query only when an agent content request is made or the admin tab is opened.
            $ids = get_posts( [ 'post_type' => [ 'post', 'page' ], 'post_status' => 'any', 'numberposts' => -1,
                'fields' => 'ids', 'meta_key' => 'bloglogistics_markdown_disabled', 'suppress_filters' => true ] );
            foreach ( $ids as $id ) {
                if ( ! get_post_meta( $id, 'bloglogistics_markdown_disabled', true ) ) { continue; }
                foreach ( [ BL_Markdown_For_Agents::agent_connect_expected_url( (int) $id ), get_post_meta( $id, 'bloglogistics_markdown_url', true ) ] as $url ) {
                    $p = BL_MFA_AC_Content::origin_path( $url );
                    if ( $p ) { $excluded[ $p ] = true; }
                }
            }
        }
        return ! isset( $excluded[ $path ] );
    }
    public static function save(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to manage Agent Connect.', 'bloglogistics-markdown-for-agents' ) ); }
        check_admin_referer( 'bloglogistics_mfa_agent_connect_save' );
        $settings = [];
        foreach ( self::DEFAULTS as $key => $default ) {
            $settings[ $key ] = isset( $_POST[ $key ] ) && '1' === $_POST[ $key ];
        }
        // Retain the existing boolean storage, but expose two explicit llms.txt policies.
        $settings['respect_exclusions'] = isset( $_POST['content_policy'] ) && 'combined' === $_POST['content_policy'];
        // Saving an enabled setting is an explicit administrator decision to expose listed documents.
        update_option( self::OPTION, $settings, false );
        BL_MFA_AC_DNS::schedule();
        if ( $settings['dns_manage'] ) { BL_MFA_AC_DNS::sync(); }
        delete_transient( BL_MFA_AC_DNS::CACHE );
        wp_safe_redirect( add_query_arg( [ 'page' => BLOGLOGISTICS_MFA_SLUG, 'tab' => 'agent-connect', 'ac_saved' => '1' ], admin_url( 'admin.php' ) ) );
        exit;
    }
    public static function render(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to manage Agent Connect.', 'bloglogistics-markdown-for-agents' ) ); }
        $d = 'bloglogistics-markdown-for-agents';
        $settings = self::settings();
        echo '<h2>' . esc_html__( 'Agent Connect', 'bloglogistics-markdown-for-agents' ) . '</h2>';
        echo '<p>' . esc_html__( 'Read-only search, document retrieval and agent discovery for the public Markdown companions listed in llms.txt. No paid services or automatically generated editorial content.', 'bloglogistics-markdown-for-agents' ) . '</p>';
        if ( isset( $_GET['ac_saved'] ) && '1' === $_GET['ac_saved'] ) {
            echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Settings saved. Purge affected page and CDN caches after changes.', 'bloglogistics-markdown-for-agents' ) . '</p></div>';
        }
        if ( self::legacy_active() ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The standalone Agent Connect plugin is active. The bundled module will not register its endpoints or scripts until the standalone plugin is deactivated. Save your settings first, then deactivate the standalone plugin and verify the endpoints.', 'bloglogistics-markdown-for-agents' ) . '</p></div>';
        }
        if ( ! self::supported_site() ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Agent Connect requires a site whose public home URL is at the origin root. Subdirectory routing is not supported; the module will remain inactive.', 'bloglogistics-markdown-for-agents' ) . '</p></div>';
        }
        echo '<p><strong>' . esc_html__( 'Bundled module status:', 'bloglogistics-markdown-for-agents' ) . '</strong> ' . ( self::active() ? esc_html__( 'Active', 'bloglogistics-markdown-for-agents' ) : esc_html__( 'Inactive', 'bloglogistics-markdown-for-agents' ) ) . '</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bloglogistics_mfa_agent_connect_save">';
        wp_nonce_field( 'bloglogistics_mfa_agent_connect_save' );
        $options = [
            'enabled' => [ __( 'Enable Agent Connect', 'bloglogistics-markdown-for-agents' ), __( 'Publish search, the read-only document API, API catalog, OpenAPI, Agent Skills, ARD and Poppy website discovery. Only enable if every included document is intended for anonymous public access.', 'bloglogistics-markdown-for-agents' ) ],
            'mcp' => [ __( 'Enable MCP server', 'bloglogistics-markdown-for-agents' ), __( 'Expose the stateless read-only MCP server and its discovery cards. Requires Agent Connect. Disabling removes MCP from the ARD manifest and documentation.', 'bloglogistics-markdown-for-agents' ) ],
            'webmcp' => [ __( 'Enable WebMCP', 'bloglogistics-markdown-for-agents' ), __( 'Register read-only browser tools where the browser supports WebMCP. Requires Agent Connect.', 'bloglogistics-markdown-for-agents' ) ],
            'dns_manage' => [ __( 'Automatically maintain the DNS-AID discovery index', 'bloglogistics-markdown-for-agents' ), __( 'Optional. Update agent-discovery/index.json when settings change and hourly via WordPress cron. Existing custom resources and agents are preserved. Requires the directory to be set up first. Does not modify DNS, llms.txt or Markdown files.', 'bloglogistics-markdown-for-agents' ) ],
        ];
        echo '<table class="form-table" role="presentation"><tbody>';
        foreach ( $options as $key => $labels ) {
            echo '<tr><th scope="row"><label for="blmfa-ac-' . esc_attr( $key ) . '">' . esc_html( $labels[0] ) . '</label></th><td><input type="checkbox" id="blmfa-ac-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="1" ' . checked( ! empty( $settings[ $key ] ), true, false ) . '><p class="description">' . esc_html( $labels[1] ) . '</p></td></tr>';
        }
        echo '<tr><th scope="row">' . esc_html__( 'Agent Connect content inclusion policy', 'bloglogistics-markdown-for-agents' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Agent Connect content inclusion policy', 'bloglogistics-markdown-for-agents' ) . '</legend>';
        echo '<label><input type="radio" name="content_policy" value="llms" ' . checked( empty( $settings['respect_exclusions'] ), true, false ) . '> <strong>' . esc_html__( 'Use llms.txt publication policy (default)', 'bloglogistics-markdown-for-agents' ) . '</strong></label><p class="description">' . esc_html__( 'Include all eligible Markdown documents listed in llms.txt, regardless of individual page or post discovery settings.', 'bloglogistics-markdown-for-agents' ) . '</p><br>';
        echo '<label><input type="radio" name="content_policy" value="combined" ' . checked( ! empty( $settings['respect_exclusions'] ), true, false ) . '> <strong>' . esc_html__( 'Use llms.txt and WordPress discovery exclusions', 'bloglogistics-markdown-for-agents' ) . '</strong></label><p class="description">' . esc_html__( 'Include eligible Markdown documents listed in llms.txt, except those associated with pages or posts where Markdown discovery has been disabled.', 'bloglogistics-markdown-for-agents' ) . '</p>';
        echo '<p>' . esc_html__( 'Both options always use llms.txt. Neither modifies llms.txt, deletes files or restricts direct access to static Markdown files.', 'bloglogistics-markdown-for-agents' ) . '</p></fieldset></td></tr></tbody></table>';
        submit_button();
        echo '</form>';
        echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Publication policy: llms.txt is the public allowlist. Agent Connect reads local files directly, so server or CDN access restrictions are not inherited. Never list private or restricted files. Authentication and agent registration are not implemented.', 'bloglogistics-markdown-for-agents' ) . '</p></div>';
        BL_MFA_AC_DNS::render();
        if ( ! self::supported_site() ) { return; }
        self::load_public();
        $snapshot = BL_MFA_AC_Content::snapshot();
        $counts = [
            __( 'Index available', 'bloglogistics-markdown-for-agents' ) => $snapshot['available'] ? __( 'Yes', 'bloglogistics-markdown-for-agents' ) : __( 'No', 'bloglogistics-markdown-for-agents' ),
            __( 'Listed documents', 'bloglogistics-markdown-for-agents' ) => $snapshot['listed'],
            __( 'Indexed documents', 'bloglogistics-markdown-for-agents' ) => count( $snapshot['documents'] ),
            __( 'Missing or unreadable', 'bloglogistics-markdown-for-agents' ) => $snapshot['missing'],
            __( 'Skipped or excluded', 'bloglogistics-markdown-for-agents' ) => $snapshot['skipped'],
            __( 'Limit reached', 'bloglogistics-markdown-for-agents' ) => $snapshot['limited'] ? __( 'Yes', 'bloglogistics-markdown-for-agents' ) : __( 'No', 'bloglogistics-markdown-for-agents' ),
        ];
        echo '<h2>' . esc_html__( 'Local content health', 'bloglogistics-markdown-for-agents' ) . '</h2><p>' . esc_html__( 'A fresh local snapshot, not a live HTTP verification. Reload this tab to refresh. Changes to listed files are read on demand.', 'bloglogistics-markdown-for-agents' ) . '</p><div class="bl-mfa-health-grid">';
        foreach ( $counts as $label => $value ) {
            echo '<div class="bl-mfa-health-card bl-mfa-card-na"><span class="bl-mfa-card-label">' . esc_html( $label ) . '</span><strong>' . esc_html( (string) $value ) . '</strong></div>';
        }
        echo '</div>';
        if ( ! self::active() ) { return; }
        $paths = [
            'Search for Agents' => '/.well-known/search?q=wordpress', 'Health' => '/.well-known/bloglogistics-api/health', 'Document directory' => '/.well-known/bloglogistics-api/documents',
            'API catalog' => '/.well-known/api-catalog', 'OpenAPI' => '/.well-known/openapi.json', 'Agent Skills' => '/.well-known/agent-skills/index.json',
            'ARD' => '/.well-known/ai-catalog.json', 'Poppy' => '/.well-known/poppy.json', 'Documentation' => '/.well-known/bloglogistics-agent-docs.md',
        ];
        if ( self::enabled( 'mcp' ) ) { $paths['MCP server card'] = '/.well-known/mcp/server-card.json'; }
        echo '<h2>' . esc_html__( 'Public endpoint tests', 'bloglogistics-markdown-for-agents' ) . '</h2><p>' . esc_html__( 'Open these in a browser to inspect actual public responses. The MCP transport itself requires POST; the server card is a GET discovery endpoint.', 'bloglogistics-markdown-for-agents' ) . '</p><table class="widefat striped"><tbody>';
        foreach ( $paths as $label => $path ) {
            echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><a target="_blank" rel="noopener noreferrer" href="' . esc_url( home_url( $path ) ) . '"><code>' . esc_html( $path ) . '</code></a></td></tr>';
        }
        echo '</tbody></table><p><a target="_blank" rel="noopener noreferrer" href="' . esc_url( 'https://isitagentready.com/' . BL_MFA_AC_Public::host() ) . '">' . esc_html__( 'Run Agent Readiness scan', 'bloglogistics-markdown-for-agents' ) . '</a></p>';
    }
}
