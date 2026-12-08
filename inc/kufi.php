<?php
/**
 * Kufi builder integration: Breadcrumbs element and the SEO panel.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		if ( ! function_exists( 'kufi_register_element' ) || ! function_exists( 'kufi_field' ) ) {
			return;
		}
		kufi_register_element(
			'breadcrumbs',
			array(
				'label'  => __( 'Breadcrumbs', 'kufi-seo' ),
				'icon'   => 'chevron-right',
				'cat'    => 'content',
				'fields' => array(
					kufi_field( 'home', 'toggle', __( 'Start with Home', 'kufi-seo' ), array( 'default' => true ) ),
					kufi_field( 'sep', 'text', __( 'Separator', 'kufi-seo' ), array( 'default' => '›' ) ),
					kufi_field(
						'align',
						'select',
						__( 'Alignment', 'kufi-seo' ),
						array(
							'responsive' => true,
							'options'    => function_exists( 'kufi_align_options' ) ? kufi_align_options() : array(),
						)
					),
				),
				'css'    => function ( array $n, $r ) {
					if ( method_exists( $r, 'responsive' ) ) {
						$r->responsive( $n, 'align', '--kufi-seo-justify', 'kufi_flex_align' );
					}
				},
				'render' => function ( array $n, string $inner, $r ) {
					$args = array(
						'show_home' => (bool) $r->a( $n, 'home' ),
						'sep'       => (string) $r->a( $n, 'sep' ),
					);
					$editing = $r->canvas || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
					$post    = $editing && $r->post_id ? get_post( $r->post_id ) : null;
					if ( $post instanceof WP_Post ) {
						$home          = (string) kufi_seo_get( 'crumbs.home' );
						$args['trail'] = array_merge(
							array(
								array(
									'name' => '' !== $home ? $home : __( 'Home', 'kufi-seo' ),
									'url'  => home_url( '/' ),
								),
							),
							kufi_seo_post_crumbs( $post )
						);
					}
					$html = kufi_seo_breadcrumbs_html( $args );
					if ( '' === $html && $r->canvas ) {
						$html = '<nav class="kufi-seo-crumbs"><ol><li><span>' . esc_html__( 'Home', 'kufi-seo' ) . '</span></li></ol></nav>';
					}
					return $r->open( $n, 'div' ) . $html . '</div>';
				},
				'text'   => fn() => '',
			)
		);
	},
	20
);

/**
 * SEO panel inside the builder. The theme fires kufi_editor_enqueue on the
 * editor screen; older theme versions without it just don't get the panel.
 *
 * @param WP_Post $post Post being edited.
 */
function kufi_seo_builder_enqueue( $post ): void {
	if ( ! $post instanceof WP_Post || ! array_key_exists( $post->post_type, kufi_seo_post_types() ) ) {
		return;
	}
	kufi_seo_enqueue_box();
	wp_enqueue_script( 'kufi-seo-builder', KUFI_SEO_URL . 'assets/builder.js', array( 'kufi-seo-box' ), kufi_seo_asset_ver( 'builder.js' ), true );
	wp_add_inline_script( 'kufi-seo-box', 'window.KUFI_SEO_CONFIG = ' . wp_json_encode( kufi_seo_box_config( $post ) ) . ';', 'before' );
}
add_action( 'kufi_editor_enqueue', 'kufi_seo_builder_enqueue' );
