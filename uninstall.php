<?php
/**
 * Removes plugin data on delete, only when the site owner opted in.
 *
 * @package KufiSEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$kufi_seo_settings = get_option( 'kufi_seo_settings', array() );
if ( empty( $kufi_seo_settings['uninstall_purge'] ) ) {
	return;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}kufi_seo_redirects" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}kufi_seo_404" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_kufi\\_seo\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE '\\_kufi\\_seo\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
foreach ( array( 'kufi_seo_settings', 'kufi_seo_db_version', 'kufi_seo_cache_ver', 'kufi_seo_redirect_map', 'kufi_seo_redirect_count', 'kufi_seo_indexnow_last', 'kufi_seo_flush', 'kufi_seo_activated' ) as $kufi_seo_opt ) {
	delete_option( $kufi_seo_opt );
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_kufi\\_seo\\_%' OR option_name LIKE '\\_transient\\_timeout\\_kufi\\_seo\\_%' OR option_name LIKE 'kufi\\_seo\\_imported\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
