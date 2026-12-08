<?php
/**
 * IndexNow: tells Bing, Yandex, Seznam, Naver and other participating engines
 * about new and updated URLs right away.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/** IndexNow is on, the site is public and runs on a real domain. */
function kufi_seo_indexnow_on(): bool {
	if ( ! kufi_seo_get( 'indexnow' ) || kufi_seo_site_hidden() || ! kufi_seo_front_active() || '' === (string) kufi_seo_get( 'indexnow_key' ) ) {
		return false;
	}
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	return ! ( 'localhost' === $host || preg_match( '/\.(local|test|localhost|invalid|example)$/', $host ) || filter_var( $host, FILTER_VALIDATE_IP ) );
}

add_action(
	'parse_request',
	function () {
		$key = (string) kufi_seo_get( 'indexnow_key' );
		if ( '' === $key || ! kufi_seo_get( 'indexnow' ) ) {
			return;
		}
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && str_starts_with( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		if ( $path === $key . '.txt' ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			echo esc_html( $key );
			exit;
		}
	},
	0
);

add_action(
	'transition_post_status',
	function ( $new, $old, $post ) {
		if ( 'publish' !== $new || ! $post instanceof WP_Post || ! kufi_seo_indexnow_on() ) {
			return;
		}
		if ( ! array_key_exists( $post->post_type, kufi_seo_post_types() ) || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( get_transient( 'kufi_seo_in_' . $post->ID ) ) {
			return;
		}
		set_transient( 'kufi_seo_in_' . $post->ID, 1, 5 * MINUTE_IN_SECONDS );
		add_action( 'shutdown', fn() => kufi_seo_indexnow_submit( array( (string) get_permalink( $post ) ) ) );
	},
	20,
	3
);

/**
 * Send URLs to IndexNow (fire and forget).
 *
 * @param string[] $urls URLs on this site.
 */
function kufi_seo_indexnow_submit( array $urls ): bool {
	$urls = array_values( array_filter( $urls ) );
	if ( ! $urls || ! kufi_seo_indexnow_on() ) {
		return false;
	}
	$key  = (string) kufi_seo_get( 'indexnow_key' );
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	wp_remote_post(
		'https://api.indexnow.org/indexnow',
		array(
			'blocking' => false,
			'timeout'  => 3,
			'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'     => wp_json_encode(
				array(
					'host'        => $host,
					'key'         => $key,
					'keyLocation' => home_url( '/' . $key . '.txt' ),
					'urlList'     => array_slice( $urls, 0, 1000 ),
				)
			),
		)
	);
	update_option(
		'kufi_seo_indexnow_last',
		array(
			'time' => time(),
			'url'  => $urls[0],
		),
		false
	);
	return true;
}
