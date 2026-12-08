<?php
/**
 * Breadcrumb trail, markup, shortcode and template tag.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Trail for the current request: list of [name, url].
 *
 * @return array<int, array{name: string, url: string}>
 */
function kufi_seo_breadcrumb_trail(): array {
	static $trail = null;
	if ( null !== $trail ) {
		return $trail;
	}
	$home  = (string) kufi_seo_get( 'crumbs.home' );
	$trail = array(
		array(
			'name' => '' !== $home ? $home : __( 'Home', 'kufi-seo' ),
			'url'  => home_url( '/' ),
		),
	);
	$add   = function ( string $name, string $url = '' ) use ( &$trail ) {
		$trail[] = array(
			'name' => wp_specialchars_decode( $name, ENT_QUOTES ),
			'url'  => $url,
		);
	};
	$terms = function ( WP_Term $term ) use ( $add ) {
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $id ) {
			$t = get_term( $id, $term->taxonomy );
			if ( $t instanceof WP_Term ) {
				$link = get_term_link( $t );
				$add( $t->name, is_wp_error( $link ) ? '' : $link );
			}
		}
	};

	if ( is_front_page() ) {
		return $trail;
	}
	if ( is_home() ) {
		$page = (int) get_option( 'page_for_posts' );
		$add( $page ? get_the_title( $page ) : __( 'Blog', 'kufi-seo' ) );
	} elseif ( kufi_seo_is_shop() ) {
		$add( get_the_title( (int) wc_get_page_id( 'shop' ) ) );
	} elseif ( is_singular() ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$trail = array_merge( $trail, kufi_seo_post_crumbs( $post ) );
		}
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			if ( in_array( $term->taxonomy, array( 'product_cat', 'product_tag', 'product_brand' ), true ) && function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) > 0 ) {
				$shop = (int) wc_get_page_id( 'shop' );
				$add( get_the_title( $shop ), (string) get_permalink( $shop ) );
			}
			$terms( $term );
			$add( $term->name );
		}
	} elseif ( is_post_type_archive() ) {
		$type = get_queried_object();
		if ( $type instanceof WP_Post_Type ) {
			$add( $type->labels->name );
		}
	} elseif ( is_author() ) {
		$user = get_queried_object();
		if ( $user instanceof WP_User ) {
			$add( $user->display_name );
		}
	} elseif ( is_date() ) {
		$add( wp_strip_all_tags( get_the_archive_title() ) );
	} elseif ( is_search() ) {
		/* translators: %s: search phrase. */
		$add( sprintf( __( 'Search: %s', 'kufi-seo' ), get_search_query( false ) ) );
	} elseif ( is_404() ) {
		$add( __( 'Page not found', 'kufi-seo' ) );
	}
	$paged = (int) get_query_var( 'paged' );
	if ( $paged > 1 && count( $trail ) > 1 ) {
		$last              = count( $trail ) - 1;
		$trail[ $last ]['url'] = (string) get_pagenum_link( 1 );
		/* translators: %d: page number. */
		$add( sprintf( __( 'Page %d', 'kufi-seo' ), $paged ) );
	}
	$trail = (array) apply_filters( 'kufi_seo_breadcrumbs', $trail );
	return $trail;
}

/**
 * Crumbs after Home for one post (parents, archive or category, then the post).
 *
 * @param WP_Post $post Post.
 * @return array<int, array{name: string, url: string}>
 */
function kufi_seo_post_crumbs( WP_Post $post ): array {
	$out  = array();
	$add  = function ( string $name, string $url = '' ) use ( &$out ) {
		$out[] = array(
			'name' => wp_specialchars_decode( $name, ENT_QUOTES ),
			'url'  => $url,
		);
	};
	$name = fn( WP_Post $p ) => '' !== kufi_seo_meta( $p->ID, 'crumb' ) ? kufi_seo_meta( $p->ID, 'crumb' ) : get_the_title( $p );
	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	if ( $post->ID === $front ) {
		return array();
	}
	if ( 'post' === $post->post_type && (int) get_option( 'page_for_posts' ) && $front ) {
		$blog = (int) get_option( 'page_for_posts' );
		$add( get_the_title( $blog ), (string) get_permalink( $blog ) );
	} elseif ( 'product' === $post->post_type && function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) > 0 ) {
		$shop = (int) wc_get_page_id( 'shop' );
		$add( get_the_title( $shop ), (string) get_permalink( $shop ) );
	} elseif ( ! in_array( $post->post_type, array( 'post', 'page', 'attachment' ), true ) ) {
		$type = get_post_type_object( $post->post_type );
		$link = get_post_type_archive_link( $post->post_type );
		if ( $type && $link ) {
			$add( $type->labels->name, $link );
		}
	}
	if ( is_post_type_hierarchical( $post->post_type ) ) {
		foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
			$parent = get_post( $id );
			if ( $parent instanceof WP_Post && $parent->ID !== $front && 'publish' === $parent->post_status ) {
				$add( $name( $parent ), (string) get_permalink( $parent ) );
			}
		}
	} else {
		$cat = kufi_seo_primary_term( $post );
		if ( $cat ) {
			foreach ( array_reverse( get_ancestors( $cat->term_id, $cat->taxonomy, 'taxonomy' ) ) as $tid ) {
				$t = get_term( $tid, $cat->taxonomy );
				if ( $t instanceof WP_Term ) {
					$link = get_term_link( $t );
					$add( $t->name, is_wp_error( $link ) ? '' : $link );
				}
			}
			$link = get_term_link( $cat );
			$add( $cat->name, is_wp_error( $link ) ? '' : $link );
		}
	}
	$add( $name( $post ) );
	return $out;
}

/**
 * Breadcrumb markup.
 *
 * @param array<string, mixed> $args show_home (bool), sep (string), class (string), trail (array, optional).
 */
function kufi_seo_breadcrumbs_html( array $args = array() ): string {
	$trail = isset( $args['trail'] ) && is_array( $args['trail'] ) ? $args['trail'] : kufi_seo_breadcrumb_trail();
	if ( count( $trail ) < 2 ) {
		return '';
	}
	if ( isset( $args['show_home'] ) && ! $args['show_home'] ) {
		array_shift( $trail );
	}
	kufi_seo_crumbs_style();
	$sep   = isset( $args['sep'] ) && '' !== (string) $args['sep'] ? (string) $args['sep'] : (string) kufi_seo_get( 'crumbs.sep', '›' );
	$class = trim( 'kufi-seo-crumbs ' . sanitize_html_class( (string) ( $args['class'] ?? '' ) ) );
	$last  = count( $trail ) - 1;
	$items = array();
	foreach ( $trail as $i => $c ) {
		$label = esc_html( $c['name'] );
		if ( $i < $last && '' !== $c['url'] ) {
			$items[] = '<li><a href="' . esc_url( $c['url'] ) . '">' . $label . '</a></li>';
		} else {
			$items[] = '<li' . ( $i === $last ? ' aria-current="page"' : '' ) . '><span>' . $label . '</span></li>';
		}
	}
	$sep_html = '<li class="kufi-seo-crumbs__sep" aria-hidden="true">' . esc_html( $sep ) . '</li>';
	return '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr__( 'Breadcrumb', 'kufi-seo' ) . '"><ol>' . implode( $sep_html, $items ) . '</ol></nav>';
}

/**
 * Template tag for themes.
 *
 * @param array<string, mixed> $args See kufi_seo_breadcrumbs_html().
 */
function kufi_seo_breadcrumbs( array $args = array() ): void {
	echo kufi_seo_breadcrumbs_html( $args ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in kufi_seo_breadcrumbs_html().
}

add_shortcode(
	'kufi_breadcrumbs',
	function ( $atts ) {
		$atts = shortcode_atts(
			array(
				'home' => 'yes',
				'sep'  => '',
			),
			(array) $atts,
			'kufi_breadcrumbs'
		);
		return kufi_seo_breadcrumbs_html(
			array(
				'show_home' => 'no' !== $atts['home'],
				'sep'       => sanitize_text_field( (string) $atts['sep'] ),
			)
		);
	}
);

add_action(
	'init',
	function () {
		wp_register_style( 'kufi-seo-crumbs', false, array(), KUFI_SEO_VERSION );
		wp_add_inline_style( 'kufi-seo-crumbs', '.kufi-seo-crumbs ol{display:flex;flex-wrap:wrap;justify-content:var(--kufi-seo-justify,flex-start);gap:.4em;list-style:none;margin:0;padding:0;font-size:.875em}.kufi-seo-crumbs a{color:inherit;opacity:.75;text-decoration:none}.kufi-seo-crumbs a:hover{opacity:1;text-decoration:underline}.kufi-seo-crumbs__sep{opacity:.5}' );
	}
);

/** Load the small breadcrumb stylesheet only on pages that print breadcrumbs. */
function kufi_seo_crumbs_style(): void {
	if ( wp_style_is( 'kufi-seo-crumbs', 'registered' ) && ! wp_style_is( 'kufi-seo-crumbs', 'enqueued' ) ) {
		wp_enqueue_style( 'kufi-seo-crumbs' );
	}
}
