<?php
/**
 * Uninstall cleanup for BlogLogistics Markdown for Agents.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'bloglogistics_mfa_settings' );
delete_option( 'bloglogistics_mfa_version' );
delete_option( 'bloglogistics_mfa_llms_detected' );
delete_option( 'bloglogistics_mfa_last_scan' );
delete_option( 'bloglogistics_mfa_htaccess_status' );
delete_option( 'bloglogistics_mfa_htaccess_notice_pending' );
delete_option( 'bloglogistics_mfa_health' );
delete_option( 'bloglogistics_mfa_private_backups_migrated' );

delete_post_meta_by_key( 'bloglogistics_markdown_url' );
delete_post_meta_by_key( 'bloglogistics_markdown_disabled' );
delete_metadata( 'user', 0, 'bloglogistics_mfa_items_per_page', '', true );

delete_option( 'bloglogistics_mfa_agent_connect' );

wp_clear_scheduled_hook( 'bloglogistics_mfa_dns_index_sync' );
delete_option( 'bloglogistics_mfa_dns_managed' );
delete_option( 'bloglogistics_mfa_dns_sync_result' );
delete_transient( 'bloglogistics_mfa_dns_checks' );
delete_transient( 'bloglogistics_mfa_dns_checks_busy' );
