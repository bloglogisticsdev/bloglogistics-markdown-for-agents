<?php
/** DNS-AID diagnostics and opt-in static resource index maintenance. GPL-3.0-or-later. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class BL_MFA_AC_DNS {
    public const CRON = 'bloglogistics_mfa_dns_index_sync';
    public const MANAGED = 'bloglogistics_mfa_dns_managed';
    public const RESULT = 'bloglogistics_mfa_dns_sync_result';
    public const CACHE = 'bloglogistics_mfa_dns_checks';
    private const MAX = 262144;

    public static function domain(): string {
        $host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
        $domain = preg_replace( '/^www\./', '', $host );
        if ( ! BL_MFA_AC_Admin::supported_site() || ! is_string( $domain ) || strlen( $domain ) > 240 || filter_var( $domain, FILTER_VALIDATE_IP ) || ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/D', $domain ) ) { return ''; }
        return $domain;
    }
    private static function root(): ?string {
        $root = realpath( BL_Markdown_For_Agents::agent_connect_public_root() );
        return $root && is_dir( $root ) ? rtrim( $root, DIRECTORY_SEPARATOR ) : null;
    }
    public static function directory(): ?string {
        $root = self::root();
        if ( ! $root ) { return null; }
        $dir = $root . '/agent-discovery';
        // Never follow a symlink or write to an administrator-supplied arbitrary path.
        return is_dir( $dir ) && ! is_link( $dir ) && realpath( $dir ) === $dir ? $dir : null;
    }
    private static function read_index( string $file ): ?object {
        clearstatcache( true, $file );
        if ( is_link( $file ) || ! is_file( $file ) || ! is_readable( $file ) || filesize( $file ) > self::MAX ) { return null; }
        $raw = @file_get_contents( $file, false, null, 0, self::MAX + 1 );
        return is_string( $raw ) && strlen( $raw ) <= self::MAX ? self::decode( $raw ) : null;
    }
    private static function decode( string $raw ): ?object {
        $v = json_decode( $raw, false, 64 );
        if ( ! is_object( $v ) || ! is_string( $v->name ?? null ) || trim( $v->name ) === '' || ! is_array( $v->agents ?? null ) || ! is_array( $v->resources ?? null ) ) { return null; }
        foreach ( $v->resources as $r ) {
            if ( ! is_object( $r ) || ! is_string( $r->name ?? null ) || ! is_string( $r->url ?? null ) || ! is_string( $r->type ?? null ) ) { return null; }
            $u = wp_parse_url( $r->url );
            if ( ! is_array( $u ) || ! in_array( $u['scheme'] ?? '', [ 'https', 'http' ], true ) || empty( $u['host'] ) || isset( $u['user'] ) || isset( $u['pass'] ) ) { return null; }
        }
        return $v;
    }
    private static function resource( string $name, string $path, string $type ): object {
        return (object) [ 'name' => $name, 'url' => home_url( $path ), 'type' => $type ];
    }
    private static function agent_resources(): array {
        return [
            self::resource( 'API Catalog', '/.well-known/api-catalog', 'application/linkset+json' ),
            self::resource( 'OpenAPI specification', '/.well-known/openapi.json', 'application/json' ),
            self::resource( 'MCP Server Card', '/.well-known/mcp/server-card.json', 'application/json' ),
            self::resource( 'Agent Skills Discovery', '/.well-known/agent-skills/index.json', 'application/json' ),
            self::resource( 'Agentic Resource Discovery', '/.well-known/ai-catalog.json', 'application/json' ),
            self::resource( 'Personal Agent Protocol', '/.well-known/poppy.json', 'application/json' ),
            self::resource( 'Agent Connect documentation', '/.well-known/bloglogistics-agent-docs.md', 'text/markdown' ),
        ];
    }
    private static function base_resources( object $index ): array {
        $root = self::root();
        $resources = [ self::resource( 'Website', '/', 'text/html' ) ];
        if ( $root && is_file( $root . '/index.md' ) && ! is_link( $root . '/index.md' ) ) { $resources[] = self::resource( 'Homepage Markdown', '/index.md', 'text/markdown' ); }
        // Preserve an existing sitemap entry (including plugin-specific sitemap URLs).
        $has_sitemap = false;
        foreach ( $index->resources as $r ) {
            if ( in_array( strtolower( $r->type ), [ 'application/xml', 'text/xml' ], true ) && str_contains( strtolower( $r->url ), 'sitemap' ) ) { $has_sitemap = true; break; }
        }
        if ( ! $has_sitemap && $root && is_file( $root . '/sitemap.xml' ) && ! is_link( $root . '/sitemap.xml' ) ) {
            $resources[] = self::resource( 'Website sitemap', '/sitemap.xml', 'application/xml' );
        } elseif ( ! $has_sitemap && function_exists( 'wp_sitemaps_get_server' ) && function_exists( 'get_sitemap_url' ) && wp_sitemaps_get_server()->sitemaps_enabled() ) {
            $url = get_sitemap_url( 'index' );
            if ( is_string( $url ) && $url !== '' ) { $resources[] = (object) [ 'name' => 'Website sitemap', 'url' => $url, 'type' => 'application/xml' ]; }
        }
        if ( $root && is_file( $root . '/llms.txt' ) && ! is_link( $root . '/llms.txt' ) ) { $resources[] = self::resource( 'Markdown directory', '/llms.txt', 'text/plain' ); }
        return $resources;
    }
    /** Keep owner-curated resources, agents and unknown top-level fields. Only remove exact module-generated entries. */
    public static function merge( object $index, array $previous ): array {
        $known = self::agent_resources();
        $wanted = BL_MFA_AC_Admin::active() ? $known : [];
        if ( ! BL_MFA_AC_Admin::enabled( 'mcp' ) ) { $wanted = array_values( array_filter( $wanted, static fn( $r ) => $r->name !== 'MCP Server Card' ) ); }
        $wanted = array_merge( self::base_resources( $index ), $wanted );
        $old = array_merge( $known, array_filter( $wanted, static fn( $r ) => in_array( $r->name, [ 'Website', 'Homepage Markdown', 'Markdown directory' ], true ) ), array_map( static fn( $r ) => (object) $r, $previous ) );
        $existing = [];
        $managed = [];
        foreach ( $index->resources as $r ) {
            $is_managed = false;
            foreach ( $old as $o ) { if ( $r == $o ) { $is_managed = true; break; } }
            if ( $is_managed ) {
                $keep = false;
                foreach ( $wanted as $w ) { if ( $r == $w ) { $keep = true; $managed[] = (array) $w; break; } }
                // A sitemap added by us is retained while it remains in the index.
                if ( ! $keep && $r->name === 'Website sitemap' ) { $keep = true; }
                if ( ! $keep ) { continue; }
            }
            $existing[] = $r;
        }
        $urls = array_fill_keys( array_map( static fn( $r ) => $r->url, $existing ), true );
        foreach ( $wanted as $r ) {
            if ( ! isset( $urls[ $r->url ] ) ) { $existing[] = $r; $urls[ $r->url ] = true; $managed[] = (array) $r; }
        }
        $index->resources = array_values( $existing );
        return [ $index, array_values( $managed ) ];
    }
    private static function report( string $status, string $message ): array {
        $result = [ 'status' => $status, 'message' => $message, 'time' => time() ];
        update_option( self::RESULT, $result, false );
        return $result;
    }
    public static function sync(): array {
        if ( ! BL_MFA_AC_Admin::enabled( 'dns_manage' ) ) { return [ 'status' => 'off', 'message' => __( 'Automatic maintenance is off.', 'bloglogistics-markdown-for-agents' ) ]; }
        if ( ! self::domain() || is_multisite() || BL_MFA_AC_Admin::legacy_active() || 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) { return self::report( 'warning', __( 'Index maintenance requires a single HTTPS site at the origin root, with no standalone Agent Connect conflict.', 'bloglogistics-markdown-for-agents' ) ); }
        $dir = self::directory();
        if ( ! $dir || ! is_writable( $dir ) ) { return self::report( 'warning', __( 'The agent-discovery directory is missing, unsafe or not writable. No file changed.', 'bloglogistics-markdown-for-agents' ) ); }
        $file = $dir . '/index.json';
        clearstatcache( true, $file );
        if ( is_link( $file ) || ( file_exists( $file ) && ! is_file( $file ) ) ) { return self::report( 'warning', __( 'The discovery index is not a regular file. No file changed.', 'bloglogistics-markdown-for-agents' ) ); }
        $exists = is_file( $file );
        $raw = $exists && filesize( $file ) <= self::MAX ? @file_get_contents( $file, false, null, 0, self::MAX + 1 ) : false;
        $index = $exists ? ( is_string( $raw ) && strlen( $raw ) <= self::MAX ? self::decode( $raw ) : null ) : (object) [ 'name' => get_bloginfo( 'name' ) . ' agent discovery index', 'agents' => [], 'resources' => [] ];
        if ( ! $index ) { return self::report( 'warning', __( 'The existing index is invalid or too large. It has not been overwritten.', 'bloglogistics-markdown-for-agents' ) ); }
        $before = wp_json_encode( $index );
        $previous = get_option( self::MANAGED, [] );
        [ $index, $managed ] = self::merge( $index, is_array( $previous ) ? $previous : [] );
        $json = wp_json_encode( $index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        if ( ! is_string( $json ) || strlen( $json ) + 1 > self::MAX ) { return self::report( 'warning', __( 'The generated index exceeds the safe size limit. No file changed.', 'bloglogistics-markdown-for-agents' ) ); }
        if ( $exists && $before === wp_json_encode( $index ) ) {
            update_option( self::MANAGED, $managed, false );
            return self::report( 'ok', __( 'Discovery index is already up to date.', 'bloglogistics-markdown-for-agents' ) );
        }
        if ( $exists ) {
            $saved = BL_Markdown_For_Agents::agent_connect_write_index( $file, $json . "\n", hash( 'sha256', $raw ) );
            if ( is_wp_error( $saved ) ) { return self::report( 'warning', $saved->get_error_message() ); }
        } else {
            // Publish a complete new file without replacing a file created concurrently.
            $temp = @tempnam( $dir, '.bl-mfa-index-' );
            if ( ! $temp ) { return self::report( 'warning', __( 'Could not create the discovery index.', 'bloglogistics-markdown-for-agents' ) ); }
            $ok = dirname( $temp ) === $dir && @file_put_contents( $temp, $json . "\n", LOCK_EX ) === strlen( $json ) + 1 && @chmod( $temp, 0644 ) && @link( $temp, $file );
            @unlink( $temp );
            if ( ! $ok ) { return self::report( 'warning', __( 'Could not safely publish a new discovery index. No existing file was replaced.', 'bloglogistics-markdown-for-agents' ) ); }
        }
        update_option( self::MANAGED, $managed, false );
        delete_transient( self::CACHE );
        return self::report( 'ok', __( 'Discovery index updated. Purge any CDN cache for the index if needed.', 'bloglogistics-markdown-for-agents' ) );
    }
    public static function schedule(): void {
        if ( BL_MFA_AC_Admin::enabled( 'dns_manage' ) && ! is_multisite() && self::domain() ) {
            if ( ! wp_next_scheduled( self::CRON ) ) { wp_schedule_event( time() + 3600, 'hourly', self::CRON ); }
        } elseif ( wp_next_scheduled( self::CRON ) ) { self::unschedule(); }
    }
    public static function unschedule(): void { wp_clear_scheduled_hook( self::CRON ); }

    /** Query a validating public resolver, not the host's potentially non-validating stub. */
    private static function lookup( string $name, int $type ): array {
        $query = http_build_query( [ 'name' => $name, 'type' => $type, 'do' => 'true', 'cd' => 'false' ], '', '&', PHP_QUERY_RFC3986 );
        foreach ( [ 'https://cloudflare-dns.com/dns-query?', 'https://dns.google/resolve?' ] as $resolver ) {
            $r = wp_safe_remote_get( $resolver . $query, [ 'headers' => [ 'Accept' => 'application/dns-json' ], 'timeout' => 3, 'redirection' => 0, 'limit_response_size' => 65536, 'sslverify' => true ] );
            if ( is_wp_error( $r ) || wp_remote_retrieve_response_code( $r ) !== 200 ) { continue; }
            $d = json_decode( wp_remote_retrieve_body( $r ), true );
            if ( ! is_array( $d ) || ! in_array( $d['Status'] ?? null, [ 0, 3 ], true ) ) { continue; }
            return [ 'available' => true, 'ad' => true === ( $d['AD'] ?? false ), 'answers' => array_values( array_filter( (array) ( $d['Answer'] ?? [] ), static fn( $a ) => is_array( $a ) && ( $a['type'] ?? null ) === $type && is_string( $a['data'] ?? null ) ) ) ];
        }
        return [ 'available' => false, 'ad' => false, 'answers' => [] ];
    }
    /** Parse the usual RFC 9460 presentation format and RFC 3597 generic wire hex. */
    public static function parse_svcb( string $data ): ?array {
        if ( preg_match( '/^\\\\#\s+(\d+)\s+([a-f0-9\s]+)$/iD', trim( $data ), $m ) ) {
            $hex = preg_replace( '/\s+/', '', $m[2] );
            if ( strlen( $hex ) !== (int) $m[1] * 2 || strlen( $hex ) < 6 || strlen( $hex ) > 131070 ) { return null; }
            $wire = hex2bin( $hex );
            if ( false === $wire ) { return null; }
            $n = strlen( $wire ); $i = 2; $labels = []; $terminated = false;
            $priority = unpack( 'n', substr( $wire, 0, 2 ) )[1];
            while ( $i < $n ) {
                $len = ord( $wire[$i++] );
                if ( $len === 0 ) { $terminated = true; break; }
                if ( $len > 63 || $i + $len > $n ) { return null; }
                $labels[] = substr( $wire, $i, $len ); $i += $len;
            }
            if ( ! $terminated ) { return null; }
            $params = []; $last = -1;
            while ( $i < $n ) {
                if ( $i + 4 > $n ) { return null; }
                $h = unpack( 'nkey/nlen', substr( $wire, $i, 4 ) ); $i += 4;
                if ( $h['key'] <= $last || $i + $h['len'] > $n ) { return null; }
                $last = $h['key']; $v = substr( $wire, $i, $h['len'] ); $i += $h['len'];
                if ( $last === 0 ) {
                    if ( strlen( $v ) % 2 ) { return null; }
                    $params['mandatory'] = implode( ',', array_map( static fn( $k ) => [ 1 => 'alpn', 3 => 'port' ][$k] ?? 'key'.$k, unpack( 'n*', $v ) ) );
                } elseif ( $last === 1 ) {
                    $alpn = []; $j = 0;
                    while ( $j < strlen( $v ) ) { $l = ord( $v[$j++] ); if ( ! $l || $j+$l > strlen( $v ) ) { return null; } $alpn[] = substr( $v, $j, $l ); $j += $l; }
                    $params['alpn'] = implode( ',', $alpn );
                } elseif ( $last === 3 ) {
                    if ( strlen( $v ) !== 2 ) { return null; }
                    $params['port'] = (string) unpack( 'n', $v )[1];
                } else { $params['key'.$last] = '(wire value)'; }
            }
            return [ 'priority' => $priority, 'target' => strtolower( implode( '.', $labels ) ), 'params' => $params ];
        }
        if ( ! preg_match( '/^\s*(\d+)\s+(\S+)(?:\s+(.*))?$/D', $data, $m ) || (int) $m[1] > 65535 ) { return null; }
        $params = [];
        $rest = trim( $m[3] ?? '' );
        while ( $rest !== '' ) {
            if ( ! preg_match( '/^([a-zA-Z0-9-]+)(?:=(?:"([^"\\\\]*)"|([^\s"\\\\]+)))?(?:\s+|$)/', $rest, $p, PREG_UNMATCHED_AS_NULL ) ) { return null; }
            $key = strtolower( $p[1] );
            if ( array_key_exists( $key, $params ) ) { return null; }
            $params[$key] = $p[2] ?? $p[3] ?? '';
            $rest = ltrim( substr( $rest, strlen( $p[0] ) ) );
        }
        return [ 'priority' => (int) $m[1], 'target' => strtolower( rtrim( $m[2], '.' ) ), 'params' => $params ];
    }
    public static function matches( ?array $r, string $target ): bool {
        if ( ! $r || $r['priority'] < 1 || $r['target'] !== $target ) { return false; }
        $p = $r['params'];
        $mandatory = explode( ',', $p['mandatory'] ?? '' ); sort( $mandatory );
        $alpn = explode( ',', $p['alpn'] ?? '' );
        return $mandatory === [ 'alpn', 'port' ] && in_array( 'h2', $alpn, true ) && in_array( 'http/1.1', $alpn, true ) && ( $p['port'] ?? '' ) === '443';
    }
    private static function row( string $label, string $status, string $detail ): array { return compact( 'label', 'status', 'detail' ); }
    private static function check_index( string $url, ?object $local ): array {
        $res = wp_safe_remote_get( $url, [ 'timeout' => 5, 'redirection' => 0, 'limit_response_size' => self::MAX + 1, 'sslverify' => true, 'headers' => [ 'Accept' => 'application/json' ] ] );
        if ( is_wp_error( $res ) ) { return [ 'unknown', __( 'Could not verify HTTPS from this server.', 'bloglogistics-markdown-for-agents' ) ]; }
        $code = wp_remote_retrieve_response_code( $res );
        if ( $code !== 200 ) { return [ 'warning', sprintf( __( 'HTTP %d; expected 200. Redirects are not followed.', 'bloglogistics-markdown-for-agents' ), $code ) ]; }
        $raw = wp_remote_retrieve_body( $res );
        $index = strlen( $raw ) <= self::MAX ? self::decode( $raw ) : null;
        if ( ! $index ) { return [ 'warning', __( 'HTTPS responds, but the discovery JSON is invalid.', 'bloglogistics-markdown-for-agents' ) ]; }
        if ( ! preg_match( '~^application/(?:json|[a-z0-9.+-]+\+json)(?:\s*;|$)~i', (string) wp_remote_retrieve_header( $res, 'content-type' ) ) ) { return [ 'warning', __( 'JSON is valid, but the HTTP Content-Type is not JSON.', 'bloglogistics-markdown-for-agents' ) ]; }
        if ( $local && $index != $local ) { return [ 'warning', __( 'Public JSON differs from the local index. Check the document root or CDN cache.', 'bloglogistics-markdown-for-agents' ) ]; }
        return [ 'ok', __( 'Valid discovery JSON over verified HTTPS.', 'bloglogistics-markdown-for-agents' ) ];
    }
    public static function check(): array {
        $domain = self::domain(); $rows = [];
        if ( ! $domain ) { return [ 'domain' => '', 'time' => time(), 'rows' => [] ]; }
        $host = 'agents.' . $domain;
        $dir = self::directory(); $local = $dir ? self::read_index( $dir . '/index.json' ) : null;
        $rows[] = self::row( __( 'Discovery directory', 'bloglogistics-markdown-for-agents' ), $dir ? 'ok' : 'warning', 'agent-discovery/' );
        $root = self::root();
        foreach ( [ 'acme-challenge', 'pki-validation' ] as $validation ) {
            $present = $root && is_dir( $root . '/.well-known/' . $validation );
            $rows[] = self::row( '.well-known/' . $validation, $present ? 'ok' : 'unknown', $present ? __( 'Directory present (local check only).', 'bloglogistics-markdown-for-agents' ) : __( 'Not present; your certificate provider may create it when needed.', 'bloglogistics-markdown-for-agents' ) );
        }
        $rows[] = self::row( __( 'Local discovery index', 'bloglogistics-markdown-for-agents' ), $local ? 'ok' : 'warning', $local ? sprintf( __( '%d resources', 'bloglogistics-markdown-for-agents' ), count( $local->resources ) ) : __( 'Missing, unreadable or invalid.', 'bloglogistics-markdown-for-agents' ) );
        $a = self::lookup( $host, 1 );
        if ( ! $a['answers'] ) { $aaaa = self::lookup( $host, 28 ); } else { $aaaa = [ 'available' => true, 'answers' => [] ]; }
        $resolved = (bool) ( $a['answers'] || $aaaa['answers'] );
        $rows[] = self::row( __( 'Agents hostname', 'bloglogistics-markdown-for-agents' ), $resolved ? 'ok' : ( $a['available'] && $aaaa['available'] ? 'warning' : 'unknown' ), $resolved ? $host : __( 'No address verified. A proxied CNAME appears as addresses in public DNS.', 'bloglogistics-markdown-for-agents' ) );
        foreach ( [ '_index._agents.' . $domain, '_index._agents.www.' . $domain ] as $name ) {
            $d = self::lookup( $name, 64 ); $kind = 'SVCB';
            if ( $d['available'] && ! $d['answers'] ) {
                $alternative = self::lookup( $name, 65 );
                if ( $alternative['answers'] ) { $d = $alternative; $kind = 'HTTPS'; }
                elseif ( ! $alternative['available'] ) { $d['available'] = false; }
            }
            $match = false;
            foreach ( $d['answers'] as $rr ) { if ( self::matches( self::parse_svcb( $rr['data'] ), $host ) ) { $match = true; break; } }
            $rows[] = self::row( $name, $match ? 'ok' : ( $d['available'] ? 'warning' : 'unknown' ), $d['answers'] ? ( $match ? '' : __( 'Different from the suggested configuration: ', 'bloglogistics-markdown-for-agents' ) ) . $kind . ': ' . implode( ' | ', array_slice( array_column( $d['answers'], 'data' ), 0, 4 ) ) : ( $d['available'] ? __( 'No SVCB or HTTPS record found.', 'bloglogistics-markdown-for-agents' ) : __( 'DNS lookup inconclusive.', 'bloglogistics-markdown-for-agents' ) ) );
            $rows[] = self::row( __( 'DNSSEC', 'bloglogistics-markdown-for-agents' ) . ': ' . $name, $d['answers'] ? ( $d['ad'] ? 'ok' : 'warning' ) : 'unknown', $d['answers'] ? ( $d['ad'] ? __( 'Authenticated by a validating resolver (AD flag).', 'bloglogistics-markdown-for-agents' ) : __( 'Resolver did not authenticate this answer. Check DNSSEC at your provider and registrar.', 'bloglogistics-markdown-for-agents' ) ) : __( 'No positive discovery answer to authenticate.', 'bloglogistics-markdown-for-agents' ) );
        }
        foreach ( [ '/', '/index.json' ] as $path ) {
            $url = 'https://' . $host . $path;
            [ $status, $detail ] = $resolved ? self::check_index( $url, $local ) : [ 'unknown', __( 'Hostname not verified; HTTPS not checked.', 'bloglogistics-markdown-for-agents' ) ];
            $rows[] = self::row( $url, $status, $detail );
        }
        $result = [ 'domain' => $domain, 'time' => time(), 'rows' => $rows ];
        set_transient( self::CACHE, $result, 6 * HOUR_IN_SECONDS );
        return $result;
    }
    public static function ajax(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( null, 403 ); }
        check_ajax_referer( 'bloglogistics_mfa_dns_check', 'nonce' );
        // A short guard reduces duplicate scans; no external requests on normal site visits.
        if ( get_transient( self::CACHE . '_busy' ) ) { wp_send_json_error( [ 'message' => __( 'A DNS check is already running. Try again shortly.', 'bloglogistics-markdown-for-agents' ) ], 429 ); }
        set_transient( self::CACHE . '_busy', 1, 90 );
        try { $result = self::check(); } finally { delete_transient( self::CACHE . '_busy' ); }
        wp_send_json_success( $result );
    }
    public static function render(): void {
        $d = self::domain();
        echo '<h2>' . esc_html__( 'DNS for AI Discovery (DNS-AID)', 'bloglogistics-markdown-for-agents' ) . '</h2>';
        if ( ! $d ) { echo '<p>' . esc_html__( 'DNS-AID checks require a public domain at the site origin root.', 'bloglogistics-markdown-for-agents' ) . '</p>'; return; }
        $host = 'agents.' . $d;
        $result = get_option( self::RESULT, [] );
        if ( BL_MFA_AC_Admin::enabled( 'dns_manage' ) && ! empty( $result['message'] ) ) { echo '<p><strong>' . esc_html__( 'Index maintenance:', 'bloglogistics-markdown-for-agents' ) . '</strong> ' . esc_html( $result['message'] ) . ' (' . esc_html( wp_date( 'Y-m-d H:i', (int) $result['time'] ) ) . ')</p>'; }
        echo '<p>' . esc_html__( 'Checks run automatically when this tab has no recent result, or when requested below. They never change DNS.', 'bloglogistics-markdown-for-agents' ) . '</p>';
        $cache = get_transient( self::CACHE );
        if ( ! is_array( $cache ) || ( $cache['domain'] ?? '' ) !== $d ) { $cache = null; }
        echo '<div id="bl-mfa-dns-results" aria-live="polite"></div><p><button type="button" class="button" id="bl-mfa-dns-check">' . esc_html__( 'Check DNS and public index', 'bloglogistics-markdown-for-agents' ) . '</button> <span id="bl-mfa-dns-status" role="status"></span></p>';
        // Keep the DNS hostname distinct from the filesystem document root.
        echo '<div class="bl-mfa-setup-panel"><h3>' . esc_html__( 'Set up your discovery subdomain (cPanel example)', 'bloglogistics-markdown-for-agents' ) . '</h3>';
        echo '<p>' . esc_html__( 'The subdomain is named agents. The separate folder it serves is named agent-discovery. These names are intentionally different.', 'bloglogistics-markdown-for-agents' ) . '</p>';
        echo '<ol class="bl-mfa-setup-steps"><li>' . esc_html__( 'In cPanel, open Domains and choose Create A New Domain.', 'bloglogistics-markdown-for-agents' ) . '</li>';
        echo '<li>' . esc_html__( 'Enter the following subdomain:', 'bloglogistics-markdown-for-agents' ) . ' <code>' . esc_html( $host ) . '</code></li>';
        echo '<li>' . esc_html__( 'Clear the option to share the document root with the main domain. For a main site in public_html, set the separate document root to:', 'bloglogistics-markdown-for-agents' ) . ' <code>/public_html/agent-discovery/</code> ' . esc_html__( 'If cPanel already displays /public_html/ as the prefix, enter only agent-discovery in the field. For other hosting layouts, use agent-discovery inside the main website document root.', 'bloglogistics-markdown-for-agents' ) . '</li>';
        echo '<li>' . esc_html__( 'Create the subdomain. Add the CNAME record shown below at your DNS provider and ensure the subdomain has a valid HTTPS certificate.', 'bloglogistics-markdown-for-agents' ) . '</li>';
        echo '<li>' . esc_html__( 'Enable automatic discovery index maintenance above and save, or provide your own index.json. Configure your web server to serve index.json as the directory index, without directory listing. Verify both public URLs below return the same JSON, then add the SVCB records.', 'bloglogistics-markdown-for-agents' ) . '</li></ol>';
        echo '<dl class="bl-mfa-setup-values"><dt>' . esc_html__( 'Subdomain', 'bloglogistics-markdown-for-agents' ) . '</dt><dd><code>' . esc_html( $host ) . '</code></dd><dt>' . esc_html__( 'Document root folder', 'bloglogistics-markdown-for-agents' ) . '</dt><dd><code>agent-discovery</code></dd><dt>' . esc_html__( 'Discovery file (relative to main website root)', 'bloglogistics-markdown-for-agents' ) . '</dt><dd><code>agent-discovery/index.json</code></dd><dt>' . esc_html__( 'Public discovery URLs', 'bloglogistics-markdown-for-agents' ) . '</dt><dd><a target="_blank" rel="noopener noreferrer" href="' . esc_url( 'https://' . $host . '/' ) . '">' . esc_html( 'https://' . $host . '/' ) . '</a><br><a target="_blank" rel="noopener noreferrer" href="' . esc_url( 'https://' . $host . '/index.json' ) . '">' . esc_html( 'https://' . $host . '/index.json' ) . '</a></dd></dl>';
        echo '<p class="description">' . esc_html__( 'If your subdomain already works, do not recreate it. The plugin does not create subdomains, folders, certificates or DNS records. Other hosting control panels may use different field names.', 'bloglogistics-markdown-for-agents' ) . '</p></div>';
        echo '<details><summary>' . esc_html__( 'How to configure DNS-AID in Cloudflare', 'bloglogistics-markdown-for-agents' ) . '</summary>';
        echo '<p>' . esc_html__( 'Use the following records in your authoritative DNS zone after configuring the agents subdomain in your hosting control panel. The CNAME name is agents, not agent-discovery. Verify HTTPS and the discovery index before publishing the SVCB records. Do not overwrite existing records for other services.', 'bloglogistics-markdown-for-agents' ) . '</p>';
        $www = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
        $records = "CNAME  agents  " . $www . "  (Proxied)\nSVCB   _index._agents      1 " . $host . '. mandatory="alpn,port" alpn="h2,http/1.1" port="443"' . "\nSVCB   _index._agents.www  1 " . $host . '. mandatory="alpn,port" alpn="h2,http/1.1" port="443"';
        echo '<textarea id="bl-mfa-dns-records" class="large-text code" readonly rows="4" aria-label="' . esc_attr__( 'Suggested DNS records', 'bloglogistics-markdown-for-agents' ) . '">' . esc_textarea( $records ) . '</textarea><p><button type="button" class="button" id="bl-mfa-dns-copy">' . esc_html__( 'Copy DNS records', 'bloglogistics-markdown-for-agents' ) . '</button> <span id="bl-mfa-dns-copy-status" role="status"></span></p>';
        echo '<p>' . esc_html__( 'Use Auto TTL or your provider default. For SVCB, the priority is 1 and the target is the agents hostname. The WWW record is an additional compatibility record. The CNAME assumes the canonical website hostname resolves to your hosting service. Verify DNSSEC with your DNS provider and registrar; do not change existing DS records blindly.', 'bloglogistics-markdown-for-agents' ) . '</p>';
        echo '<p>' . esc_html__( 'This is the BlogLogistics DNS-AID deployment pattern, not a universal requirement. DNS-AID remains an Internet-Draft. Other valid configurations may be reported as different from this pattern.', 'bloglogistics-markdown-for-agents' ) . ' <a href="https://datatracker.ietf.org/doc/draft-mozleywilliams-dawn-dnsaid/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'DNS-AID specification', 'bloglogistics-markdown-for-agents' ) . '</a></p></details>';
        echo '<p><a href="' . esc_url( 'https://' . $host . '/index.json' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open public discovery index', 'bloglogistics-markdown-for-agents' ) . '</a></p>';
        wp_enqueue_script( 'bl-mfa-dns-aid', plugins_url( 'assets/agent-connect-dns.js', BLOGLOGISTICS_MFA_FILE ), [], BLOGLOGISTICS_MFA_VERSION, true );
        wp_localize_script( 'bl-mfa-dns-aid', 'BLMFADNS', [ 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'bloglogistics_mfa_dns_check' ), 'cache' => $cache,
            'labels' => [ 'ok' => __( 'Verified', 'bloglogistics-markdown-for-agents' ), 'warning' => __( 'Review', 'bloglogistics-markdown-for-agents' ), 'unknown' => __( 'Not verified', 'bloglogistics-markdown-for-agents' ), 'checking' => __( 'Checking DNS and HTTPS...', 'bloglogistics-markdown-for-agents' ), 'error' => __( 'The check could not be completed. Try again.', 'bloglogistics-markdown-for-agents' ), 'last' => __( 'Last checked:', 'bloglogistics-markdown-for-agents' ), 'copied' => __( 'Copied.', 'bloglogistics-markdown-for-agents' ), 'copyError' => __( 'Select and copy the records manually.', 'bloglogistics-markdown-for-agents' ) ] ] );
    }
}
