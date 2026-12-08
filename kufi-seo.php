<?php
/**
 * Plugin Name: Kufi SEO
 * Plugin URI: https://saadcorp.com/kufi
 * Description: Search and AI visibility for WordPress: titles, descriptions, social cards, schema, XML sitemaps, redirects, robots.txt and AI crawler controls, llms.txt and live content analysis. Works with any theme; built into the Kufi page builder.
 * Version: 2.0.6
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: Saadcorp
 * Author URI: https://saadcorp.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kufi-seo
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

define( 'KUFI_SEO_VERSION', '2.0.6' );
define( 'KUFI_SEO_FILE', __FILE__ );
define( 'KUFI_SEO_DIR', __DIR__ );
define( 'KUFI_SEO_URL', plugin_dir_url( __FILE__ ) );

require KUFI_SEO_DIR . '/inc/settings.php';
require KUFI_SEO_DIR . '/inc/helpers.php';
require KUFI_SEO_DIR . '/inc/meta.php';
require KUFI_SEO_DIR . '/inc/head.php';
require KUFI_SEO_DIR . '/inc/schema.php';
require KUFI_SEO_DIR . '/inc/breadcrumbs.php';
require KUFI_SEO_DIR . '/inc/sitemaps.php';
require KUFI_SEO_DIR . '/inc/robots.php';
require KUFI_SEO_DIR . '/inc/indexnow.php';
require KUFI_SEO_DIR . '/inc/redirects.php';
require KUFI_SEO_DIR . '/inc/kufi.php';

if ( is_admin() ) {
	require KUFI_SEO_DIR . '/inc/admin.php';
	require KUFI_SEO_DIR . '/inc/health.php';
	require KUFI_SEO_DIR . '/inc/editor.php';
}
require KUFI_SEO_DIR . '/inc/rest.php';
require KUFI_SEO_DIR . '/inc/import.php';

register_activation_hook( __FILE__, 'kufi_seo_activate' );
register_deactivation_hook( __FILE__, 'kufi_seo_deactivate' );

/** Create tables, keys and rewrite rules. */
function kufi_seo_activate(): void {
	kufi_seo_install_tables();
	$s = get_option( 'kufi_seo_settings' );
	if ( ! is_array( $s ) ) {
		add_option( 'kufi_seo_settings', array( 'indexnow_key' => kufi_seo_new_indexnow_key() ), '', true );
	} elseif ( empty( $s['indexnow_key'] ) ) {
		$s['indexnow_key'] = kufi_seo_new_indexnow_key();
		update_option( 'kufi_seo_settings', $s );
	}
	add_option( 'kufi_seo_activated', time(), '', false );
	kufi_seo_add_rewrites();
	flush_rewrite_rules( false );
	if ( ! wp_next_scheduled( 'kufi_seo_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'kufi_seo_daily' );
	}
}

/** Remove rewrite rules and the daily job; data stays. */
function kufi_seo_deactivate(): void {
	wp_clear_scheduled_hook( 'kufi_seo_daily' );
	flush_rewrite_rules( false );
}

add_action(
	'plugins_loaded',
	function () {
		if ( get_option( 'kufi_seo_db_version' ) !== KUFI_SEO_VERSION ) {
			kufi_seo_install_tables();
		}
	}
);
