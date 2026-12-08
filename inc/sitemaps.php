<?php
/**
 * XML sitemaps: /sitemap_index.xml with one sitemap per content type and
 * taxonomy, 1,000 URLs each, with images. Replaces the core wp-sitemap.xml.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

const KUFI_SEO_SITEMAP_LIMIT = 1000;

/** Rewrite rules and query vars for sitemaps, llms.txt and the stylesheet. */
function kufi_seo_add_rewrites(): void {
	add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?kufi_seo_sitemap=index', 'top' );
	add_rewrite_rule( '^sitemap\.xml$', 'index.php?kufi_seo_sitemap=index', 'top' );
	add_rewrite_rule( '^sitemap\.xsl$', 'index.php?kufi_seo_sitemap=xsl', 'top' );
	add_rewrite_rule( '^sitemap-(pt|tax)-([a-z0-9_-]+)-([0-9]+)\.xml$', 'index.php?kufi_seo_sitemap=$matches[1]&kufi_seo_name=$matches[2]&kufi_seo_page=$matches[3]', 'top' );
	add_rewrite_rule( '^sitemap-authors-([0-9]+)\.xml$', 'index.php?kufi_seo_sitemap=authors&kufi_seo_page=$matches[1]', 'top' );
	add_rewrite_rule( '^llms\.txt$', 'index.php?kufi_seo_llms=1', 'top' );
}

add_action(
	'init',
	function () {
		kufi_seo_add_rewrites();
		if ( get_option( 'kufi_seo_flush' ) ) {
			delete_option( 'kufi_seo_flush' );
			flush_rewrite_rules( false );
		}
	},
	20
);

add_filter(
	'query_vars',
	function ( array $vars ): array {
		return array_merge( $vars, array( 'kufi_seo_sitemap', 'kufi_seo_name', 'kufi_seo_page', 'kufi_seo_llms' ) );
	}
);

/** Our sitemaps are on and no other SEO plugin is in charge. */
function kufi_seo_sitemaps_on(): bool {
	return (bool) kufi_seo_get( 'sitemap.enabled' ) && kufi_seo_front_active();
}

add_filter( 'wp_sitemaps_enabled', fn( $on ) => kufi_seo_sitemaps_on() ? false : $on );

add_action(
	'parse_request',
	function ( WP $wp ) {
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		if ( kufi_seo_sitemaps_on() && preg_match( '#(^|/)wp-sitemap(-[a-z0-9-]+)?\.xml$#', $path ) ) {
			wp_safe_redirect( home_url( '/sitemap_index.xml' ), 301, 'Kufi SEO' );
			exit;
		}
		$kind = (string) ( $wp->query_vars['kufi_seo_sitemap'] ?? '' );
		if ( '' === $kind || ! kufi_seo_sitemaps_on() ) {
			return;
		}
		if ( 'xsl' === $kind ) {
			kufi_seo_send_xsl();
		}
		$xml = kufi_seo_sitemap_xml( $kind, sanitize_key( (string) ( $wp->query_vars['kufi_seo_name'] ?? '' ) ), max( 1, (int) ( $wp->query_vars['kufi_seo_page'] ?? 1 ) ) );
		if ( null === $xml ) {
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=UTF-8' );
			echo 'Not found';
			exit;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput -- XML built with esc_xml().
		exit;
	},
	1
);

/**
 * Sitemap XML, cached until content changes.
 *
 * @param string $kind index, pt, tax or authors.
 * @param string $name Post type or taxonomy.
 * @param int    $page Page number.
 */
function kufi_seo_sitemap_xml( string $kind, string $name, int $page ): ?string {
	if ( 'index' === $kind || 'authors' === $kind ) {
		$name = '';
	}
	if ( 'index' === $kind ) {
		$page = 1;
	}
	$key    ='kufi_seo_sm_' . md5( $kind . '|' . $name . '|' . $page . '|' . get_option( 'kufi_seo_cache_ver', '' ) . '|' . home_url() );
	$cached = get_transient( $key );
	if ( is_string( $cached ) && '' !== $cached ) {
		return $cached;
	}
	switch ( $kind ) {
		case 'index':
			$xml = kufi_seo_sitemap_index();
			break;
		case 'pt':
			$xml = kufi_seo_sitemap_posts( $name, $page );
			break;
		case 'tax':
			$xml = kufi_seo_sitemap_terms( $name, $page );
			break;
		case 'authors':
			$xml = kufi_seo_sitemap_authors( $page );
			break;
		default:
			$xml = null;
	}
	if ( null !== $xml ) {
		set_transient( $key, $xml, 12 * HOUR_IN_SECONDS );
	}
	return $xml;
}

/**
 * Post types listed in sitemaps.
 *
 * @return string[]
 */
function kufi_seo_sitemap_types(): array {
	$chosen = (array) kufi_seo_get( 'sitemap.post_types', array() );
	$out    = array();
	foreach ( kufi_seo_post_types() as $name => $obj ) {
		if ( ( $chosen && ! in_array( $name, $chosen, true ) ) || kufi_seo_type( $name )['noindex'] ) {
			continue;
		}
		$out[] = $name;
	}
	return $out;
}

/**
 * Taxonomies listed in sitemaps.
 *
 * @return string[]
 */
function kufi_seo_sitemap_taxes(): array {
	$chosen = (array) kufi_seo_get( 'sitemap.taxonomies', array() );
	$out    = array();
	foreach ( kufi_seo_taxonomies() as $name => $obj ) {
		if ( ( $chosen && ! in_array( $name, $chosen, true ) ) || kufi_seo_tax( $name )['noindex'] ) {
			continue;
		}
		$out[] = $name;
	}
	return $out;
}

/**
 * Query arguments shared by counting and listing posts of a type.
 *
 * @param string $type Post type.
 * @return array<string, mixed>
 */
function kufi_seo_sitemap_query_args( string $type ): array {
	$args = array(
		'post_type'           => $type,
		'post_status'         => 'attachment' === $type ? 'inherit' : 'publish',
		'has_password'        => false,
		'ignore_sticky_posts' => true,
		'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- sitemap pages are cached.
			array(
				'key'     => '_kufi_seo_noindex',
				'compare' => 'NOT EXISTS',
			),
		),
	);
	$exclude = array_filter( array_map( 'absint', explode( ',', (string) kufi_seo_get( 'sitemap.exclude' ) ) ) );
	if ( $exclude ) {
		$args['post__not_in'] = $exclude; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
	}
	if ( 'product' === $type && function_exists( 'wc_get_product_visibility_term_ids' ) ) {
		$hidden = wc_get_product_visibility_term_ids();
		if ( ! empty( $hidden['exclude-from-catalog'] ) && ! empty( $hidden['exclude-from-search'] ) ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => array( $hidden['exclude-from-catalog'] ),
					'operator' => 'NOT IN',
				),
			);
		}
	}
	return $args;
}

/** Sitemap index. */
function kufi_seo_sitemap_index(): string {
	$items = array();
	foreach ( kufi_seo_sitemap_types() as $type ) {
		$q = kufi_seo_query(
			array_merge(
				kufi_seo_sitemap_query_args( $type ),
				array(
					'posts_per_page' => 1,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'fields'         => 'ids',
				)
			)
		);
		$total = (int) $q->found_posts;
		if ( 'page' === $type && 'posts' !== get_option( 'show_on_front' ) ) {
			$total = max( $total, 1 );
		}
		if ( $total < 1 ) {
			continue;
		}
		$last = $q->posts ? get_post_modified_time( 'c', true, (int) $q->posts[0] ) : '';
		for ( $p = 1, $n = (int) ceil( $total / KUFI_SEO_SITEMAP_LIMIT ); $p <= $n; $p++ ) {
			$items[] = array( home_url( '/sitemap-pt-' . $type . '-' . $p . '.xml' ), $last );
		}
	}
	foreach ( kufi_seo_sitemap_taxes() as $tax ) {
		$count = (int) wp_count_terms( kufi_seo_sitemap_term_args( $tax ) );
		for ( $p = 1, $n = (int) ceil( $count / KUFI_SEO_SITEMAP_LIMIT ); $p <= $n; $p++ ) {
			$items[] = array( home_url( '/sitemap-tax-' . $tax . '-' . $p . '.xml' ), '' );
		}
	}
	if ( kufi_seo_sitemap_authors_on() ) {
		$items[] = array( home_url( '/sitemap-authors-1.xml' ), '' );
	}
	$out = kufi_seo_xml_head() . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	foreach ( $items as $it ) {
		$out .= "\t<sitemap><loc>" . esc_xml( $it[0] ) . '</loc>' . ( $it[1] ? '<lastmod>' . esc_xml( $it[1] ) . '</lastmod>' : '' ) . "</sitemap>\n";
	}
	return $out . '</sitemapindex>';
}

/**
 * Sitemap for one post type page.
 *
 * @param string $type Post type.
 * @param int    $page Page number.
 */
function kufi_seo_sitemap_posts( string $type, int $page ): ?string {
	if ( ! in_array( $type, kufi_seo_sitemap_types(), true ) ) {
		return null;
	}
	$q = kufi_seo_query(
		array_merge(
			kufi_seo_sitemap_query_args( $type ),
			array(
				'posts_per_page'         => KUFI_SEO_SITEMAP_LIMIT,
				'paged'                  => $page,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
			)
		)
	);
	if ( ! $q->posts && ! ( 1 === $page && 'page' === $type ) ) {
		return null;
	}
	$images = (bool) kufi_seo_get( 'sitemap.images' );
	$rows   = array();
	$front  = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	if ( 1 === $page && ( ( 'page' === $type && $front ) || ( 'post' === $type && ! $front ) ) ) {
		$rows[] = array(
			'loc'     => home_url( '/' ),
			'lastmod' => $front ? get_post_modified_time( 'c', true, $front ) : gmdate( 'c', (int) strtotime( get_lastpostmodified( 'gmt' ) . ' UTC' ) ),
			'images'  => array(),
		);
	}
	foreach ( $q->posts as $post ) {
		if ( $post->ID === $front ) {
			if ( $rows && $images ) {
				$rows[0]['images'] = kufi_seo_sitemap_post_images( $post );
			}
			continue;
		}
		$canonical = kufi_seo_meta( $post->ID, 'canonical' );
		$url       = (string) get_permalink( $post );
		if ( '' !== $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $url ) ) {
			continue;
		}
		$rows[] = array(
			'loc'     => $url,
			'lastmod' => get_post_modified_time( 'c', true, $post ),
			'images'  => $images ? kufi_seo_sitemap_post_images( $post ) : array(),
		);
	}
	return kufi_seo_urlset( $rows, $images );
}

/**
 * Image URLs for a post: featured image, product gallery, content images on this site.
 *
 * @param WP_Post $post Post.
 * @return string[]
 */
function kufi_seo_sitemap_post_images( WP_Post $post ): array {
	$urls  = array();
	$thumb = (int) get_post_thumbnail_id( $post );
	if ( $thumb ) {
		$urls[] = (string) wp_get_attachment_url( $thumb );
	}
	if ( 'product' === $post->post_type ) {
		foreach ( array_filter( array_map( 'absint', explode( ',', (string) get_post_meta( $post->ID, '_product_image_gallery', true ) ) ) ) as $id ) {
			$urls[] = (string) wp_get_attachment_url( $id );
		}
	}
	if ( ! post_password_required( $post ) && preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\']/i', (string) $post->post_content, $m ) ) {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $m[1] as $src ) {
			$src = html_entity_decode( $src, ENT_QUOTES );
			if ( str_starts_with( $src, '/' ) && ! str_starts_with( $src, '//' ) ) {
				$src = home_url( $src );
			}
			$h = (string) wp_parse_url( $src, PHP_URL_HOST );
			if ( $h === $host && ! str_contains( $src, '/placeholders/' ) ) {
				$urls[] = $src;
			}
		}
	}
	return array_slice( array_values( array_unique( array_filter( $urls ) ) ), 0, 20 );
}

/**
 * get_terms arguments for a taxonomy sitemap.
 *
 * @param string $tax Taxonomy.
 * @return array<string, mixed>
 */
function kufi_seo_sitemap_term_args( string $tax ): array {
	return array(
		'taxonomy'   => $tax,
		'hide_empty' => true,
		'lang'       => '',
		'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- sitemap pages are cached.
			array(
				'key'     => '_kufi_seo_noindex',
				'compare' => 'NOT EXISTS',
			),
		),
	);
}

/**
 * Sitemap for one taxonomy page.
 *
 * @param string $tax  Taxonomy.
 * @param int    $page Page number.
 */
function kufi_seo_sitemap_terms( string $tax, int $page ): ?string {
	if ( ! in_array( $tax, kufi_seo_sitemap_taxes(), true ) ) {
		return null;
	}
	$terms = get_terms(
		array_merge(
			kufi_seo_sitemap_term_args( $tax ),
			array(
				'number'  => KUFI_SEO_SITEMAP_LIMIT,
				'offset'  => ( $page - 1 ) * KUFI_SEO_SITEMAP_LIMIT,
				'orderby' => 'term_id',
			)
		)
	);
	if ( ! is_array( $terms ) || ! $terms ) {
		return null;
	}
	$rows = array();
	foreach ( $terms as $term ) {
		$link = get_term_link( $term );
		if ( ! is_wp_error( $link ) ) {
			$rows[] = array(
				'loc'     => $link,
				'lastmod' => '',
				'images'  => array(),
			);
		}
	}
	return kufi_seo_urlset( $rows, false );
}

/** Author archives belong in the sitemap. */
function kufi_seo_sitemap_authors_on(): bool {
	if ( ! kufi_seo_get( 'sitemap.authors' ) || kufi_seo_get( 'noindex.author' ) ) {
		return false;
	}
	return ! ( function_exists( 'kufi_setting' ) && kufi_setting( 'block_authors' ) );
}

/**
 * Author sitemap.
 *
 * @param int $page Page number.
 */
function kufi_seo_sitemap_authors( int $page ): ?string {
	if ( ! kufi_seo_sitemap_authors_on() || $page > 1 ) {
		return null;
	}
	$users = get_users(
		array(
			'has_published_posts' => array( 'post' ),
			'fields'              => array( 'ID' ),
			'number'              => KUFI_SEO_SITEMAP_LIMIT,
		)
	);
	$rows  = array();
	foreach ( $users as $u ) {
		$rows[] = array(
			'loc'     => get_author_posts_url( (int) $u->ID ),
			'lastmod' => '',
			'images'  => array(),
		);
	}
	return $rows ? kufi_seo_urlset( $rows, false ) : null;
}

/** XML declaration and stylesheet link. */
function kufi_seo_xml_head(): string {
	return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<?xml-stylesheet type="text/xsl" href="' . esc_url( home_url( '/sitemap.xsl' ) ) . '"?>' . "\n";
}

/**
 * A urlset document.
 *
 * @param array<int, array<string, mixed>> $rows   loc, lastmod, images.
 * @param bool                             $images Include the image namespace.
 */
function kufi_seo_urlset( array $rows, bool $images ): string {
	$out = kufi_seo_xml_head() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ( $images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '' ) . ">\n";
	foreach ( $rows as $r ) {
		$out .= "\t<url><loc>" . esc_xml( (string) $r['loc'] ) . '</loc>';
		if ( ! empty( $r['lastmod'] ) ) {
			$out .= '<lastmod>' . esc_xml( (string) $r['lastmod'] ) . '</lastmod>';
		}
		foreach ( (array) $r['images'] as $img ) {
			$out .= '<image:image><image:loc>' . esc_xml( (string) $img ) . '</image:loc></image:image>';
		}
		$out .= "</url>\n";
	}
	return $out . '</urlset>';
}

/** Send the stylesheet that makes sitemaps readable in a browser. */
function kufi_seo_send_xsl(): void {
	status_header( 200 );
	header( 'Content-Type: text/xsl; charset=UTF-8' );
	header( 'X-Robots-Tag: noindex' );
	$title = esc_xml( __( 'XML sitemap', 'kufi-seo' ) );
	$intro = esc_xml( __( 'This is the list of pages search engines are invited to crawl. It is meant for search engines; you don’t need to do anything with it.', 'kufi-seo' ) );
	$urls  = esc_xml( __( 'URL', 'kufi-seo' ) );
	$imgs  = esc_xml( __( 'Images', 'kufi-seo' ) );
	$mod   = esc_xml( __( 'Last change', 'kufi-seo' ) );
	$count = esc_xml( __( 'Entries', 'kufi-seo' ) );
	$xsl   = (string) file_get_contents( KUFI_SEO_DIR . '/assets/sitemap.xsl' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
	echo strtr( // phpcs:ignore WordPress.Security.EscapeOutput -- placeholders replaced with esc_xml() values.
		$xsl,
		array(
			'{{title}}'  => $title,
			'{{intro}}'  => $intro,
			'{{url}}'    => $urls,
			'{{images}}' => $imgs,
			'{{mod}}'    => $mod,
			'{{count}}'  => $count,
			'{{lang}}'   => esc_xml( get_bloginfo( 'language' ) ),
		)
	);
	exit;
}

/** Content changes invalidate cached sitemaps. */
add_action(
	'transition_post_status',
	function ( $new, $old, $post ) {
		if ( ( 'publish' === $new || 'publish' === $old ) && $post instanceof WP_Post && is_post_type_viewable( $post->post_type ) ) {
			kufi_seo_bump_cache();
		}
	},
	10,
	3
);
add_action(
	'save_post',
	function ( $id, $post ) {
		if ( $post instanceof WP_Post && 'publish' === $post->post_status && ! wp_is_post_revision( $id ) ) {
			kufi_seo_bump_cache();
		}
	},
	10,
	2
);
foreach ( array( 'created_term', 'edited_term', 'delete_term', 'deleted_post' ) as $kufi_seo_hook ) {
	add_action( $kufi_seo_hook, 'kufi_seo_bump_cache' );
}
unset( $kufi_seo_hook );
