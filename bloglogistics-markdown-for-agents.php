<?php
/**
 * Plugin Name:       BlogLogistics Markdown for Agents
 * Plugin URI:        https://github.com/bloglogisticsdev/bloglogistics-markdown-for-agents
 * Description:       Advertises, validates, live-verifies, and safely edits user-curated Markdown companion files and llms.txt, with admin health checks, .htaccess compatibility and optional Agent Connect.
 * Version:           2.8.0
 * Requires at least: 7.0
 * Requires PHP:      8.3
 * Author:            BlogLogistics
 * Author URI:        https://www.bloglogistics.com/
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:        https://github.com/bloglogisticsdev/bloglogistics-markdown-for-agents
 * Text Domain:       bloglogistics-markdown-for-agents
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'BLOGLOGISTICS_MFA_VERSION', '2.8.0' );
define( 'BLOGLOGISTICS_MFA_SLUG', 'bloglogistics-markdown-for-agents' );
define( 'BLOGLOGISTICS_MFA_FILE', __FILE__ );
define( 'BLOGLOGISTICS_MFA_DIR', plugin_dir_path( __FILE__ ) );
define( 'BLOGLOGISTICS_MFA_REPO_URL', 'https://github.com/bloglogisticsdev/bloglogistics-markdown-for-agents/' );
define( 'BLOGLOGISTICS_MFA_UPDATE_MANIFEST_URL', 'https://updates.bloglogistics.com/plugins/bloglogistics-markdown-for-agents.json' );

define( 'BLOGLOGISTICS_MFA_SETTINGS_OPTION', 'bloglogistics_mfa_settings' );
define( 'BLOGLOGISTICS_MFA_VERSION_OPTION', 'bloglogistics_mfa_version' );

$bloglogistics_mfa_puc = BLOGLOGISTICS_MFA_DIR . 'vendor/plugin-update-checker/plugin-update-checker.php';

if ( file_exists( $bloglogistics_mfa_puc ) ) {
    if ( ! class_exists( \YahnisElsts\PluginUpdateChecker\v5\PucFactory::class, false ) ) {
        require_once $bloglogistics_mfa_puc;
    }

    require_once BLOGLOGISTICS_MFA_DIR . 'includes/class-bloglogistics-markdown-for-agents-updater.php';

    if ( class_exists( \YahnisElsts\PluginUpdateChecker\v5\PucFactory::class, false ) && class_exists( 'BlogLogistics_Markdown_For_Agents_Updater', false ) ) {
        BlogLogistics_Markdown_For_Agents_Updater::init( [
            'repo_url'    => BLOGLOGISTICS_MFA_UPDATE_MANIFEST_URL,
            'plugin_file' => BLOGLOGISTICS_MFA_FILE,
            'slug'        => BLOGLOGISTICS_MFA_SLUG,
        ] );
    }
}

require_once BLOGLOGISTICS_MFA_DIR . 'includes/class-bloglogistics-markdown-for-agents.php';

register_activation_hook( __FILE__, [ 'BL_Markdown_For_Agents', 'activate' ] );
BL_Markdown_For_Agents::init();

require_once BLOGLOGISTICS_MFA_DIR . 'includes/agent-connect/admin.php';
add_action( 'plugins_loaded', [ 'BL_MFA_AC_Admin', 'boot' ], 20 );
add_action( 'admin_post_bloglogistics_mfa_agent_connect_save', [ 'BL_MFA_AC_Admin', 'save' ] );

require_once BLOGLOGISTICS_MFA_DIR . 'includes/agent-connect/dns-aid.php';
add_action( 'admin_init', [ 'BL_MFA_AC_DNS', 'schedule' ] );
add_action( BL_MFA_AC_DNS::CRON, [ 'BL_MFA_AC_DNS', 'sync' ] );
add_action( 'wp_ajax_bloglogistics_mfa_dns_check', [ 'BL_MFA_AC_DNS', 'ajax' ] );
register_deactivation_hook( __FILE__, [ 'BL_MFA_AC_DNS', 'unschedule' ] );
