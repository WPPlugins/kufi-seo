<?php
/**
 * Shared helpers: title templates, plain text, images, conflicts.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Another SEO plugin that also prints head tags, or ''.
 */
function kufi_seo_conflict(): string {
	static $found = null;
	if ( null !== $found ) {
		return $found;
	}
	$checks = array(
		'Yoast SEO'          => defined( 'WPSEO_VERSION' ),
		'Rank Math'          => defined( 'RANK_MATH_VERSION' ),
		'All in One SEO'     => defined( 'AIOSEO_VERSION' ),
		'SEOPress'           => defined( 'SEOPRESS_VERSION' ),
		'The SEO Framework'  => defined( 'THE_SEO_FRAMEWORK_VERSION' ),
		'Squirrly SEO'       => defined( 'SQ_VERSION' ),
		'Slim SEO'           => defined( 'SLIM_SEO_VER' ),
	);
	$found = '';
	foreach ( $checks as $name => $active ) {
		if ( $active ) {
			$found = $name;
			break;
		}
	}
	$found = (string) apply_filters( 'kufi_seo_conflict', $found );
	return $found;
}

/** Front-end output runs (no other SEO plugin, not an admin or feed request). */
function kufi_seo_front_active(): bool {
	return '' === kufi_seo_conflict();
}

/**
 * Plain text from post content: shortcodes, scripts and tags removed.
 *
 * @param string $html Content.
 */
function kufi_seo_plain( string $html ): string {
	$html = strip_shortcodes( $html );
	$html = preg_replace( '#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', ' ', $html ) ?? $html;
	$html = preg_replace( '#<!--.*?-->#s', ' ', $html ) ?? $html;
	$html = preg_replace( '#</(p|div|h[1-6]|li|tr|section|blockquote)>#i', "$0\n", $html ) ?? $html;
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	return trim( (string) preg_replace( '/[ \t\x{00A0}]+/u', ' ', (string) preg_replace( '/\s*\R\s*/u', "\n", $text ) ) );
}

/**
 * Trim text to a length on a word boundary.
 *
 * @param string $text  Text.
 * @param int    $limit Max characters.
 */
function kufi_seo_trim( string $text, int $limit = 156 ): string {
	$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	if ( mb_strlen( $text ) <= $limit ) {
		return $text;
	}
	$cut   = mb_substr( $text, 0, $limit );
	$space = mb_strrpos( $cut, ' ' );
	if ( false !== $space && $space > $limit * 0.6 ) {
		$cut = mb_substr( $cut, 0, $space );
	}
	return rtrim( $cut, " ,.;:–-" ) . '…';
}

/**
 * Description from a post's excerpt or opening text.
 *
 * @param WP_Post $post Post.
 */
function kufi_seo_auto_description( WP_Post $post ): string {
	if ( '' !== trim( $post->post_excerpt ) ) {
		return kufi_seo_trim( kufi_seo_plain( $post->post_excerpt ) );
	}
	if ( post_password_required( $post ) ) {
		return '';
	}
	$html  = (string) $post->post_content;
	$paras = array();
	if ( preg_match_all( '#<p\b[^>]*>(.*?)</p>#is', $html, $m ) ) {
		foreach ( $m[1] as $p ) {
			$t = kufi_seo_plain( $p );
			if ( count( preg_split( '/\s+/u', $t, -1, PREG_SPLIT_NO_EMPTY ) ) >= 4 ) {
				$paras[] = $t;
			}
			if ( mb_strlen( implode( ' ', $paras ) ) > 200 ) {
				break;
			}
		}
	}
	$text = $paras ? implode( ' ', $paras ) : kufi_seo_plain( $html );
	return '' === $text ? '' : kufi_seo_trim( $text );
}

/**
 * Values for template variables in the current request (or for a given post/term).
 *
 * @param array<string, mixed> $ctx Optional: post (WP_Post), term (WP_Term).
 * @return array<string, string>
 */
function kufi_seo_vars( array $ctx = array() ): array {
	$post  = $ctx['post'] ?? null;
	$term  = $ctx['term'] ?? null;
	$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ), 1 );
	$sep   = (string) kufi_seo_get( 'sep', '–' );
	$vars  = array(
		'site'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'tagline' => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
		'sep'     => $sep,
		/* translators: %d: page number. */
		'page'    => $paged > 1 && empty( $ctx['no_page'] ) ? $sep . ' ' . sprintf( __( 'Page %d', 'kufi-seo' ), $paged ) : '',
		'year'    => wp_date( 'Y' ),
		'search'  => (string) get_search_query( false ),
	);
	if ( $post instanceof WP_Post ) {
		$vars['title']    = wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES );
		$vars['excerpt']  = kufi_seo_auto_description( $post );
		$vars['date']     = get_the_date( '', $post );
		$vars['modified'] = get_the_modified_date( '', $post );
		$vars['author']   = (string) get_the_author_meta( 'display_name', (int) $post->post_author );
		$cat              = kufi_seo_primary_term( $post );
		$vars['category'] = $cat ? wp_specialchars_decode( $cat->name, ENT_QUOTES ) : '';
		$type             = get_post_type_object( $post->post_type );
		$vars['type']     = $type ? $type->labels->singular_name : '';
	}
	if ( $term instanceof WP_Term ) {
		$vars['term']      = wp_specialchars_decode( $term->name, ENT_QUOTES );
		$vars['term_desc'] = kufi_seo_trim( kufi_seo_plain( (string) $term->description ) );
	}
	return $vars;
}

/**
 * Fill a title/description template.
 *
 * @param string                $tpl  Template with {var} tokens.
 * @param array<string, string> $vars Values.
 */
function kufi_seo_fill( string $tpl, array $vars ): string {
	$out = preg_replace_callback(
		'/\{([a-z_]+)\}/',
		fn( $m ) => $vars[ $m[1] ] ?? '',
		$tpl
	) ?? '';
	$sep = preg_quote( (string) ( $vars['sep'] ?? '–' ), '/' );
	$out = (string) preg_replace( '/\s+/u', ' ', $out );
	if ( '' !== $sep ) {
		$out = (string) preg_replace( '/(' . $sep . '\s*){2,}/u', $vars['sep'] . ' ', $out );
		$out = (string) preg_replace( '/^\s*' . $sep . '\s*|\s*' . $sep . '\s*$/u', '', $out );
	}
	return trim( $out );
}

/**
 * Template variables offered in the settings UI.
 *
 * @return array<string, string>
 */
function kufi_seo_var_help(): array {
	return array(
		'{title}'     => __( 'Title of the post or page', 'kufi-seo' ),
		'{site}'      => __( 'Site title', 'kufi-seo' ),
		'{tagline}'   => __( 'Site tagline', 'kufi-seo' ),
		'{sep}'       => __( 'Separator', 'kufi-seo' ),
		'{page}'      => __( '“Page 2” on later pages, otherwise empty', 'kufi-seo' ),
		'{excerpt}'   => __( 'Excerpt, or the opening text', 'kufi-seo' ),
		'{category}'  => __( 'Main category', 'kufi-seo' ),
		'{term}'      => __( 'Category or tag name (archives)', 'kufi-seo' ),
		'{term_desc}' => __( 'Category or tag description', 'kufi-seo' ),
		'{author}'    => __( 'Author name', 'kufi-seo' ),
		'{date}'      => __( 'Publish date', 'kufi-seo' ),
		'{year}'      => __( 'Current year', 'kufi-seo' ),
		'{type}'      => __( 'Content type name', 'kufi-seo' ),
		'{search}'    => __( 'Search phrase', 'kufi-seo' ),
	);
}

/**
 * Main term of a post: the deepest of its first hierarchical taxonomy's terms.
 *
 * @param WP_Post $post Post.
 */
function kufi_seo_primary_term( WP_Post $post ): ?WP_Term {
	$tax = 'product' === $post->post_type ? 'product_cat' : 'category';
	if ( ! is_object_in_taxonomy( $post->post_type, $tax ) ) {
		$tax = '';
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $t ) {
			if ( $t->hierarchical && $t->public ) {
				$tax = $t->name;
				break;
			}
		}
	}
	if ( '' === $tax ) {
		return null;
	}
	$terms = get_the_terms( $post, $tax );
	if ( ! is_array( $terms ) || ! $terms ) {
		return null;
	}
	$best = null;
	$deep = -1;
	foreach ( $terms as $t ) {
		$depth = count( get_ancestors( $t->term_id, $tax, 'taxonomy' ) );
		if ( $depth > $deep && 'uncategorized' !== $t->slug ) {
			$best = $t;
			$deep = $depth;
		}
	}
	return $best ?? $terms[0];
}

/**
 * Image data for an attachment ID: url, width, height, alt.
 *
 * @param int    $id   Attachment ID.
 * @param string $size Image size.
 * @return array<string, mixed>|null
 */
function kufi_seo_image( int $id, string $size = 'full' ): ?array {
	if ( $id <= 0 ) {
		return null;
	}
	$src = wp_get_attachment_image_src( $id, $size );
	if ( ! $src ) {
		return null;
	}
	return array(
		'id'     => $id,
		'url'    => (string) $src[0],
		'width'  => (int) $src[1],
		'height' => (int) $src[2],
		'alt'    => trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
		'type'   => (string) get_post_mime_type( $id ),
	);
}

/**
 * First image found in HTML, as a URL.
 *
 * @param string $html Content.
 */
function kufi_seo_first_image_url( string $html ): string {
	if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $m ) && ! str_starts_with( $m[1], 'data:' ) ) {
		return esc_url_raw( $m[1] );
	}
	return '';
}

/** Logo for the site entity (organization logo or person image, then the theme logo, then the site icon). */
function kufi_seo_entity_image_id(): int {
	$id = 'person' === kufi_seo_get( 'entity' ) ? (int) kufi_seo_get( 'person_image' ) : (int) kufi_seo_get( 'org_logo' );
	if ( ! $id ) {
		$id = (int) get_theme_mod( 'custom_logo' );
	}
	if ( ! $id ) {
		$id = (int) get_option( 'site_icon' );
	}
	return $id;
}

/** Name of the site entity. */
function kufi_seo_entity_name(): string {
	$name = 'person' === kufi_seo_get( 'entity' ) ? (string) kufi_seo_get( 'person_name' ) : (string) kufi_seo_get( 'org_name' );
	return '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}

/**
 * Social profile URLs for sameAs.
 *
 * @return string[]
 */
function kufi_seo_same_as(): array {
	$s    = (array) kufi_seo_get( 'social', array() );
	$urls = array();
	foreach ( array( 'facebook', 'instagram', 'linkedin', 'youtube', 'tiktok' ) as $k ) {
		if ( ! empty( $s[ $k ] ) ) {
			$urls[] = (string) $s[ $k ];
		}
	}
	if ( ! empty( $s['x'] ) ) {
		$urls[] = 'https://x.com/' . rawurlencode( (string) $s['x'] );
	}
	foreach ( (array) preg_split( '/\R/u', (string) ( $s['other'] ?? '' ) ) as $u ) {
		if ( '' !== trim( $u ) ) {
			$urls[] = trim( $u );
		}
	}
	return array_values( array_unique( $urls ) );
}

/**
 * Public post types the plugin manages.
 *
 * @return array<string, WP_Post_Type>
 */
function kufi_seo_post_types(): array {
	$types = get_post_types( array( 'public' => true ), 'objects' );
	unset( $types['attachment'], $types['kufi_block'], $types['kufi_popup'], $types['kufi_template'], $types['kufi_message'], $types['elementor_library'] );
	return (array) apply_filters( 'kufi_seo_post_types', $types );
}

/**
 * Public taxonomies the plugin manages.
 *
 * @return array<string, WP_Taxonomy>
 */
function kufi_seo_taxonomies(): array {
	$taxes = get_taxonomies( array( 'public' => true ), 'objects' );
	unset( $taxes['post_format'] );
	return (array) apply_filters( 'kufi_seo_taxonomies', $taxes );
}

/** True when the site asks search engines not to index it (Settings > Reading). */
function kufi_seo_site_hidden(): bool {
	return '0' === (string) get_option( 'blog_public' );
}

/**
 * Remove any lines that could break robots.txt and keep it to known directives.
 *
 * @param string $rules Raw rules.
 */
function kufi_seo_clean_robots_rules( string $rules ): string {
	$out = array();
	foreach ( (array) preg_split( '/\R/u', $rules ) as $line ) {
		$line = trim( wp_strip_all_tags( $line ) );
		if ( '' === $line || str_starts_with( $line, '#' ) || preg_match( '/^(user-agent|disallow|allow|crawl-delay|sitemap|host|clean-param)\s*:/i', $line ) ) {
			$out[] = mb_substr( $line, 0, 500 );
		}
	}
	return trim( implode( "\n", $out ) );
}

/** New random IndexNow key. */
function kufi_seo_new_indexnow_key(): string {
	return bin2hex( random_bytes( 16 ) );
}

/**
 * Language versions of a post in Polylang or WPML, the post itself included.
 *
 * @param int $id Post ID.
 * @return array<string, int> Language code => post ID.
 */
function kufi_seo_translations( int $id ): array {
	if ( function_exists( 'pll_get_post_translations' ) ) {
		return array_map( 'intval', (array) pll_get_post_translations( $id ) );
	}
	$type = 'post_' . get_post_type( $id );
	$out  = array();
	foreach ( (array) apply_filters( 'wpml_get_element_translations', array(), apply_filters( 'wpml_element_trid', null, $id, $type ), $type ) as $code => $t ) {
		$out[ (string) $code ] = (int) $t->element_id;
	}
	return $out;
}

/**
 * WP_Query across every language: Polylang through the empty lang argument, WPML by
 * switching to all languages for the query.
 *
 * @param array<string, mixed> $args Query arguments.
 */
function kufi_seo_query( array $args ): WP_Query {
	$lang = apply_filters( 'wpml_current_language', null );
	if ( $lang ) {
		do_action( 'wpml_switch_language', 'all' );
	}
	$q = new WP_Query( $args + array( 'lang' => '' ) );
	if ( $lang ) {
		do_action( 'wpml_switch_language', $lang );
	}
	return $q;
}

/**
 * Name of a site language.
 *
 * @param string $code Language code.
 */
function kufi_seo_lang_name( string $code ): string {
	if ( function_exists( 'pll_languages_list' ) ) {
		$names = array_combine( (array) pll_languages_list(), (array) pll_languages_list( array( 'fields' => 'name' ) ) );
	} else {
		$names = array_map( fn( $l ) => (string) ( $l['translated_name'] ?? '' ), (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) );
	}
	return (string) ( $names[ $code ] ?? '' ) ?: $code;
}
