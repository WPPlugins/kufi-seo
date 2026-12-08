<?php
/**
 * REST routes for the editor box and the builder panel.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'kufi-seo/v1',
			'/post/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => 'kufi_seo_rest_save_post',
				'permission_callback' => fn( WP_REST_Request $r ) => current_user_can( 'edit_post', (int) $r['id'] ),
				'args'                => array(
					'meta' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'kufi-seo/v1',
			'/score',
			array(
				'methods'             => 'GET',
				'callback'            => 'kufi_seo_rest_score_input',
				'permission_callback' => fn() => current_user_can( 'edit_posts' ),
				'args'                => array(
					'ids' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'kufi-seo/v1',
			'/keyword',
			array(
				'methods'             => 'GET',
				'callback'            => 'kufi_seo_rest_keyword',
				'permission_callback' => fn() => current_user_can( 'edit_posts' ),
				'args'                => array(
					'kw'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'exclude' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
			)
		);
	}
);

/**
 * Save SEO fields from the builder panel.
 *
 * @param WP_REST_Request $r Request.
 */
function kufi_seo_rest_save_post( WP_REST_Request $r ): WP_REST_Response {
	$id   = (int) $r['id'];
	$meta = (array) $r->get_param( 'meta' );
	if ( ! get_post( $id ) ) {
		return new WP_REST_Response( array( 'message' => __( 'Not found.', 'kufi-seo' ) ), 404 );
	}
	kufi_seo_save_post_meta( $id, $meta );
	return new WP_REST_Response( array( 'meta' => kufi_seo_post_meta( $id ) ), 200 );
}

/**
 * What the SEO box needs to score posts that have no score yet (pages filled in by scripts or imports).
 *
 * @param WP_REST_Request $r Request.
 */
function kufi_seo_rest_score_input( WP_REST_Request $r ): WP_REST_Response {
	require_once KUFI_SEO_DIR . '/inc/editor.php';
	$out = array();
	foreach ( array_slice( array_unique( array_map( 'absint', explode( ',', (string) $r->get_param( 'ids' ) ) ) ), 0, 50 ) as $id ) {
		$post = get_post( $id );
		if ( ! $post instanceof WP_Post || ! array_key_exists( $post->post_type, kufi_seo_post_types() ) || ! current_user_can( 'edit_post', $id ) ) {
			continue;
		}
		$builder = function_exists( 'kufi_has_layout' ) && class_exists( 'KUFI_Page' ) && kufi_has_layout( $id );
		$out[]   = array(
			'config'  => kufi_seo_box_config( $post ),
			'html'    => $builder ? KUFI_Page::render( $id ) : $post->post_content,
			'builder' => $builder,
		);
	}
	return new WP_REST_Response( $out, 200 );
}

/**
 * Other posts that already target a focus keyword.
 *
 * @param WP_REST_Request $r Request.
 */
function kufi_seo_rest_keyword( WP_REST_Request $r ): WP_REST_Response {
	$kw = trim( sanitize_text_field( (string) $r->get_param( 'kw' ) ) );
	if ( mb_strlen( $kw ) < 2 ) {
		return new WP_REST_Response( array(), 200 );
	}
	$q   = kufi_seo_query(
		array(
			'post_type'        => array_keys( kufi_seo_post_types() ),
			'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page'   => 20,
			'post__not_in'     => array( (int) $r->get_param( 'exclude' ) ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
			'no_found_rows'    => true,
			'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => '_kufi_seo_keywords',
					'value'   => $kw,
					'compare' => 'LIKE',
				),
			),
		)
	);
	$out      = array();
	$low      = mb_strtolower( $kw );
	$exclude  = (int) $r->get_param( 'exclude' );
	$siblings = $exclude && function_exists( 'kufi_ml_translations' ) ? array_map( 'intval', (array) kufi_ml_translations( $exclude ) ) : array();
	foreach ( $q->posts as $p ) {
		if ( in_array( $p->ID, $siblings, true ) ) {
			continue;
		}
		$first = mb_strtolower( trim( explode( ',', kufi_seo_meta( $p->ID, 'keywords' ) )[0] ) );
		if ( $first !== $low || ! current_user_can( 'edit_post', $p->ID ) ) {
			continue;
		}
		$out[] = array(
			'id'    => $p->ID,
			'title' => get_the_title( $p ),
			'edit'  => (string) get_edit_post_link( $p->ID, 'raw' ),
		);
		if ( count( $out ) >= 5 ) {
			break;
		}
	}
	return new WP_REST_Response( $out, 200 );
}
