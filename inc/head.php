<?php
/**
 * Front-end head: title, description, robots, canonical, social cards,
 * verification tags.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everything the head needs for the current request, worked out once.
 *
 * @return array<string, mixed>
 */
function kufi_seo_context(): array {
	static $ctx = null;
	if ( null !== $ctx ) {
		return $ctx;
	}
	$ctx = array(
		'kind'      => 'other',
		'post'      => null,
		'term'      => null,
		'title'     => '',
		'desc'      => '',
		'canonical' => '',
		'noindex'   => false,
		'nofollow'  => false,
		'og_type'   => 'website',
		'og_title'  => '',
		'og_desc'   => '',
		'image'     => null,
	);
	$t     = (array) kufi_seo_get( 'titles', array() );
	$paged = max( (int) get_query_var( 'paged' ), 1 );

	if ( is_front_page() && is_home() ) {
		$ctx['kind']      = 'home';
		$vars             = kufi_seo_vars();
		$ctx['title']     = kufi_seo_fill( (string) $t['home'], $vars );
		$ctx['desc']      = '' !== (string) $t['home_desc'] ? kufi_seo_fill( (string) $t['home_desc'], $vars ) : $vars['tagline'];
		$ctx['canonical'] = $paged > 1 ? get_pagenum_link( $paged ) : home_url( '/' );
		$ctx['noindex']   = $paged > 1 && kufi_seo_get( 'noindex.paged' );
	} elseif ( is_singular() || ( is_home() && get_option( 'page_for_posts' ) ) || kufi_seo_is_shop() ) {
		$post = kufi_seo_is_shop() ? get_post( (int) wc_get_page_id( 'shop' ) ) : ( is_home() ? get_post( (int) get_option( 'page_for_posts' ) ) : get_queried_object() );
		if ( $post instanceof WP_Post ) {
			$ctx         = array_merge( $ctx, kufi_seo_post_head( $post, ! is_singular() ) );
			$ctx['kind'] = is_singular() ? 'single' : 'posts';
			if ( is_front_page() ) {
				$ctx['kind'] = 'front';
				$own         = kufi_seo_meta( $post->ID, 'title' );
				if ( '' === $own ) {
					$ctx['title'] = kufi_seo_fill( (string) $t['home'], kufi_seo_vars() );
				}
				if ( '' === kufi_seo_meta( $post->ID, 'desc' ) && '' !== (string) $t['home_desc'] ) {
					$ctx['desc'] = kufi_seo_fill( (string) $t['home_desc'], kufi_seo_vars() );
				}
			}
			if ( ! is_singular() && $paged > 1 ) {
				$ctx['canonical'] = get_pagenum_link( $paged );
				$ctx['noindex']   = $ctx['noindex'] || kufi_seo_get( 'noindex.paged' );
			}
		}
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$ctx['kind']      = 'term';
			$ctx['term']      = $term;
			$meta             = kufi_seo_term_meta( $term->term_id );
			$tax              = kufi_seo_tax( $term->taxonomy );
			$vars             = kufi_seo_vars( array( 'term' => $term ) );
			$tpl              = '' !== (string) $meta['title'] ? (string) $meta['title'] : ( '' !== $tax['title'] ? $tax['title'] : (string) $t['term'] );
			$ctx['title']     = kufi_seo_fill( $tpl, $vars );
			$ctx['desc']      = kufi_seo_fill( '' !== (string) $meta['desc'] ? (string) $meta['desc'] : (string) $tax['desc'], $vars );
			$link             = get_term_link( $term );
			$ctx['canonical'] = is_wp_error( $link ) ? '' : ( $paged > 1 ? get_pagenum_link( $paged ) : $link );
			$ctx['noindex']   = kufi_seo_term_noindex( $term ) || ( $paged > 1 && kufi_seo_get( 'noindex.paged' ) );
			$ctx['image']     = kufi_seo_image( (int) $meta['og_image'] );
		}
	} elseif ( is_author() ) {
		$user             = get_queried_object();
		$ctx['kind']      = 'author';
		$vars             = kufi_seo_vars();
		$vars['author']   = $user instanceof WP_User ? $user->display_name : '';
		$ctx['title']     = kufi_seo_fill( (string) $t['author'], $vars );
		$ctx['desc']      = $user instanceof WP_User ? kufi_seo_trim( (string) get_the_author_meta( 'description', $user->ID ) ) : '';
		$ctx['canonical'] = $user instanceof WP_User ? ( $paged > 1 ? get_pagenum_link( $paged ) : get_author_posts_url( $user->ID ) ) : '';
		$ctx['noindex']   = (bool) kufi_seo_get( 'noindex.author' );
		$ctx['og_type']   = 'profile';
	} elseif ( is_date() ) {
		$ctx['kind']     = 'date';
		$vars            = kufi_seo_vars();
		$vars['date']    = wp_specialchars_decode( wp_strip_all_tags( get_the_archive_title() ), ENT_QUOTES );
		$ctx['title']    = kufi_seo_fill( (string) $t['date'], $vars );
		$ctx['noindex']  = (bool) kufi_seo_get( 'noindex.date' );
		$ctx['canonical'] = get_pagenum_link( $paged );
	} elseif ( is_post_type_archive() ) {
		$type            = get_queried_object();
		$ctx['kind']     = 'archive';
		$vars            = kufi_seo_vars();
		$vars['type']    = $type instanceof WP_Post_Type ? $type->labels->name : '';
		$ctx['title']    = kufi_seo_fill( (string) $t['archive'], $vars );
		$ctx['desc']     = $type instanceof WP_Post_Type ? kufi_seo_trim( (string) $type->description ) : '';
		$ctx['canonical'] = $type instanceof WP_Post_Type ? ( $paged > 1 ? get_pagenum_link( $paged ) : (string) get_post_type_archive_link( $type->name ) ) : '';
		$ctx['noindex']  = $type instanceof WP_Post_Type && kufi_seo_type( $type->name )['noindex'];
	} elseif ( is_search() ) {
		$ctx['kind']    = 'search';
		$tpl            = '' !== (string) $t['search'] ? (string) $t['search'] : __( 'Search results for “{search}” {page} {sep} {site}', 'kufi-seo' );
		$ctx['title']   = kufi_seo_fill( $tpl, kufi_seo_vars() );
		$ctx['noindex'] = true;
	} elseif ( is_404() ) {
		$ctx['kind']    = '404';
		$tpl            = '' !== (string) $t['not_found'] ? (string) $t['not_found'] : __( 'Page not found {sep} {site}', 'kufi-seo' );
		$ctx['title']   = kufi_seo_fill( $tpl, kufi_seo_vars() );
		$ctx['noindex'] = true;
	}

	if ( null === $ctx['image'] ) {
		$ctx['image'] = kufi_seo_image( (int) kufi_seo_get( 'default_image' ) ) ?? kufi_seo_image( kufi_seo_entity_image_id() );
	}
	if ( '' === $ctx['og_title'] ) {
		$ctx['og_title'] = $ctx['title'];
	}
	if ( '' === $ctx['og_desc'] ) {
		$ctx['og_desc'] = $ctx['desc'];
	}
	$ctx = (array) apply_filters( 'kufi_seo_context', $ctx );
	return $ctx;
}

/**
 * Head values for one post.
 *
 * @param WP_Post $post    Post.
 * @param bool    $listing The post is the page for posts / shop page.
 * @return array<string, mixed>
 */
function kufi_seo_post_head( WP_Post $post, bool $listing = false ): array {
	$meta = kufi_seo_post_meta( $post->ID );
	$type = kufi_seo_type( $post->post_type );
	$vars = kufi_seo_vars( array( 'post' => $post ) );
	$tpl  = '' !== $meta['title'] ? (string) $meta['title'] : ( '' !== $type['title'] ? $type['title'] : (string) kufi_seo_get( 'titles.single' ) );
	$desc = '' !== $meta['desc'] ? (string) $meta['desc'] : (string) $type['desc'];
	$out  = array(
		'post'      => $post,
		'title'     => kufi_seo_fill( $tpl, $vars ),
		'desc'      => '' !== $desc ? kufi_seo_fill( $desc, $vars ) : $vars['excerpt'],
		'canonical' => '' !== $meta['canonical'] ? (string) $meta['canonical'] : ( $listing ? (string) get_permalink( $post ) : (string) wp_get_canonical_url( $post ) ),
		'noindex'   => kufi_seo_post_noindex( $post ),
		'nofollow'  => '1' === $meta['nofollow'],
		'og_type'   => in_array( $type['schema'], array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) && ! $listing ? 'article' : ( 'product' === $post->post_type ? 'product' : 'website' ),
		'og_title'  => '' !== $meta['og_title'] ? kufi_seo_fill( (string) $meta['og_title'], $vars ) : '',
		'og_desc'   => '' !== $meta['og_desc'] ? kufi_seo_fill( (string) $meta['og_desc'], $vars ) : '',
		'image'     => null,
	);
	if ( '' === $out['canonical'] ) {
		$out['canonical'] = (string) get_permalink( $post );
	}
	$image = kufi_seo_image( (int) $meta['og_image'] ) ?? kufi_seo_image( (int) get_post_thumbnail_id( $post ) );
	if ( ! $image && ! post_password_required( $post ) ) {
		$url = kufi_seo_first_image_url( (string) $post->post_content );
		if ( '' !== $url ) {
			$id    = attachment_url_to_postid( $url );
			$image = $id ? kufi_seo_image( $id ) : array(
				'url'    => $url,
				'width'  => 0,
				'height' => 0,
				'alt'    => '',
				'type'   => '',
			);
		}
	}
	$out['image'] = $image;
	if ( post_password_required( $post ) ) {
		$out['desc'] = '';
	}
	return $out;
}

/** WooCommerce shop page request. */
function kufi_seo_is_shop(): bool {
	return function_exists( 'is_shop' ) && function_exists( 'wc_get_page_id' ) && is_shop() && wc_get_page_id( 'shop' ) > 0;
}

add_action(
	'wp',
	function () {
		if ( is_admin() || ! kufi_seo_front_active() || is_feed() || is_robots() ) {
			return;
		}
		remove_action( 'wp_head', 'rel_canonical' );
		remove_action( 'wp_head', 'noindex', 1 );
		add_filter( 'pre_get_document_title', 'kufi_seo_document_title', 15 );
		add_filter( 'wp_robots', 'kufi_seo_robots', 20 );
		add_action( 'wp_head', 'kufi_seo_head', 1 );
	}
);

/**
 * Title tag text.
 *
 * @param string $title Title from WordPress.
 */
function kufi_seo_document_title( string $title ): string {
	$ctx = kufi_seo_context();
	return '' !== $ctx['title'] ? esc_html( $ctx['title'] ) : $title;
}

/**
 * Robots meta directives (through wp_robots so WordPress prints one tag).
 *
 * @param array<string, bool|string> $robots Directives.
 * @return array<string, bool|string>
 */
function kufi_seo_robots( array $robots ): array {
	$ctx = kufi_seo_context();
	if ( $ctx['noindex'] ) {
		$robots['noindex'] = true;
		$robots['follow']  = ! $ctx['nofollow'];
		unset( $robots['max-image-preview'], $robots['max-snippet'], $robots['max-video-preview'] );
	} elseif ( empty( $robots['noindex'] ) ) {
		$robots['index']             = true;
		$robots['follow']            = ! $ctx['nofollow'];
		$robots['max-snippet']       = '-1';
		$robots['max-image-preview'] = 'large';
		$robots['max-video-preview'] = '-1';
	}
	if ( $ctx['nofollow'] ) {
		$robots['nofollow'] = true;
		unset( $robots['follow'] );
	}
	foreach ( array( 'index', 'follow' ) as $k ) {
		if ( isset( $robots[ $k ] ) && ! $robots[ $k ] ) {
			unset( $robots[ $k ] );
		}
	}
	$first = array_intersect_key( $robots, array_flip( array( 'noindex', 'index', 'nofollow', 'follow' ) ) );
	return array_merge( $first, array_diff_key( $robots, $first ) );
}

/** Print description, canonical, social and verification tags. */
function kufi_seo_head(): void {
	$ctx   = kufi_seo_context();
	$lines = array();
	if ( '' !== $ctx['desc'] ) {
		$lines[] = kufi_seo_tag( 'meta', array( 'name' => 'description', 'content' => $ctx['desc'] ) );
	}
	if ( '' !== $ctx['canonical'] && ! $ctx['noindex'] ) {
		$lines[] = kufi_seo_tag( 'link', array( 'rel' => 'canonical', 'href' => $ctx['canonical'] ) );
	}
	if ( is_front_page() || ( is_home() && ! get_option( 'page_for_posts' ) ) ) {
		foreach ( (array) kufi_seo_get( 'verify', array() ) as $engine => $code ) {
			$names = array(
				'google'    => 'google-site-verification',
				'bing'      => 'msvalidate.01',
				'yandex'    => 'yandex-verification',
				'baidu'     => 'baidu-site-verification',
				'pinterest' => 'p:domain_verify',
			);
			if ( '' !== (string) $code && isset( $names[ $engine ] ) ) {
				$lines[] = kufi_seo_tag( 'meta', array( 'name' => $names[ $engine ], 'content' => (string) $code ) );
			}
		}
	}
	if ( '404' !== $ctx['kind'] && 'search' !== $ctx['kind'] ) {
		$lines = array_merge( $lines, kufi_seo_social_tags( $ctx ) );
	}
	$lines = (array) apply_filters( 'kufi_seo_head_lines', $lines, $ctx );
	echo "\n" . implode( "\n", $lines ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- every line is built by kufi_seo_tag(), which escapes.
}

/**
 * Open Graph and X card tags.
 *
 * @param array<string, mixed> $ctx Context.
 * @return string[]
 */
function kufi_seo_social_tags( array $ctx ): array {
	$p     = fn( $prop, $val ) => kufi_seo_tag( 'meta', array( 'property' => $prop, 'content' => (string) $val ) );
	$n     = fn( $name, $val ) => kufi_seo_tag( 'meta', array( 'name' => $name, 'content' => (string) $val ) );
	$url   = '' !== $ctx['canonical'] ? $ctx['canonical'] : home_url( add_query_arg( array() ) );
	$lines = array(
		$p( 'og:locale', str_replace( '-', '_', (string) get_locale() ) ),
		$p( 'og:type', $ctx['og_type'] ),
		$p( 'og:title', $ctx['og_title'] ),
	);
	if ( '' !== $ctx['og_desc'] ) {
		$lines[] = $p( 'og:description', $ctx['og_desc'] );
	}
	$lines[] = $p( 'og:url', $url );
	$lines[] = $p( 'og:site_name', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	$post    = $ctx['post'];
	if ( 'article' === $ctx['og_type'] && $post instanceof WP_Post ) {
		$lines[] = $p( 'article:published_time', get_post_time( 'c', true, $post ) );
		$lines[] = $p( 'article:modified_time', get_post_modified_time( 'c', true, $post ) );
		$cat     = kufi_seo_primary_term( $post );
		if ( $cat ) {
			$lines[] = $p( 'article:section', wp_specialchars_decode( $cat->name, ENT_QUOTES ) );
		}
		$fb = (string) kufi_seo_get( 'social.facebook' );
		if ( '' !== $fb ) {
			$lines[] = $p( 'article:publisher', $fb );
		}
	}
	$img = $ctx['image'];
	if ( is_array( $img ) && '' !== $img['url'] ) {
		$lines[] = $p( 'og:image', $img['url'] );
		if ( ! empty( $img['width'] ) ) {
			$lines[] = $p( 'og:image:width', $img['width'] );
			$lines[] = $p( 'og:image:height', $img['height'] );
		}
		if ( '' !== $img['alt'] ) {
			$lines[] = $p( 'og:image:alt', $img['alt'] );
		}
		if ( '' !== $img['type'] ) {
			$lines[] = $p( 'og:image:type', $img['type'] );
		}
	}
	$lines[] = $n( 'twitter:card', is_array( $img ) ? 'summary_large_image' : 'summary' );
	$x       = (string) kufi_seo_get( 'social.x' );
	if ( '' !== $x ) {
		$lines[] = $n( 'twitter:site', '@' . $x );
	}
	if ( $post instanceof WP_Post && 'article' === $ctx['og_type'] ) {
		$lines[] = $n( 'twitter:label1', __( 'Written by', 'kufi-seo' ) );
		$lines[] = $n( 'twitter:data1', (string) get_the_author_meta( 'display_name', (int) $post->post_author ) );
		$words   = kufi_seo_word_count( (string) $post->post_content );
		if ( $words > 0 ) {
			$lines[] = $n( 'twitter:label2', __( 'Time to read', 'kufi-seo' ) );
			/* translators: %d: minutes. */
			$lines[] = $n( 'twitter:data2', sprintf( _n( '%d minute', '%d minutes', max( 1, (int) round( $words / 230 ) ), 'kufi-seo' ), max( 1, (int) round( $words / 230 ) ) ) );
		}
	}
	return $lines;
}

/**
 * Word count of HTML content.
 *
 * @param string $html Content.
 */
function kufi_seo_word_count( string $html ): int {
	$text = kufi_seo_plain( $html );
	if ( '' === $text ) {
		return 0;
	}
	return count( preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) );
}

/**
 * One escaped head tag.
 *
 * @param string                $tag   meta or link.
 * @param array<string, string> $attrs Attributes.
 */
function kufi_seo_tag( string $tag, array $attrs ): string {
	$out = '<' . $tag;
	foreach ( $attrs as $k => $v ) {
		$v    = 'href' === $k ? esc_url( (string) $v ) : esc_attr( wp_strip_all_tags( (string) $v ) );
		$out .= ' ' . $k . '="' . $v . '"';
	}
	return $out . '>';
}

/** Attachment pages: send visitors to the file itself. */
add_action(
	'template_redirect',
	function () {
		if ( ! is_attachment() || ! kufi_seo_get( 'attachment_page' ) || ! kufi_seo_front_active() ) {
			return;
		}
		$post   = get_queried_object();
		$parent = $post instanceof WP_Post && $post->post_parent ? get_permalink( $post->post_parent ) : '';
		$url    = $post instanceof WP_Post ? wp_get_attachment_url( $post->ID ) : '';
		$target = $url ? $url : $parent;
		if ( $target ) {
			wp_redirect( esc_url_raw( $target ), 301, 'Kufi SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the file URL comes from WordPress and may sit on a media CDN host.
			exit;
		}
	},
	1
);
