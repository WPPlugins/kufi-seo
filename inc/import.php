<?php
/**
 * Import from Yoast SEO, Rank Math, All in One SEO and SEOPress.
 * Reads their stored data directly, so the other plugin doesn't need to be active.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post meta keys that mark a post as having data from each source.
 *
 * @return array<string, string[]>
 */
function kufi_seo_import_keys(): array {
	return array(
		'yoast'    => array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', '_yoast_wpseo_canonical', '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_opengraph-title' ),
		'rankmath' => array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_canonical_url', 'rank_math_robots', 'rank_math_facebook_title' ),
		'seopress' => array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw', '_seopress_robots_canonical', '_seopress_robots_index', '_seopress_social_fb_title', '_seopress_redirections_value' ),
	);
}

/**
 * Detected sources with counts.
 *
 * @return array<string, array<string, mixed>>
 */
function kufi_seo_import_sources(): array {
	global $wpdb;
	$labels = array(
		'yoast'    => 'Yoast SEO',
		'rankmath' => 'Rank Math',
		'aioseo'   => 'All in One SEO',
		'seopress' => 'SEOPress',
	);
	$out    = array();
	foreach ( $labels as $key => $label ) {
		$posts = 0;
		if ( 'aioseo' === $key ) {
			$posts = kufi_seo_table_exists( $wpdb->prefix . 'aioseo_posts' ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aioseo_posts WHERE (title IS NOT NULL AND title <> '') OR (description IS NOT NULL AND description <> '') OR robots_noindex = 1 OR (canonical_url IS NOT NULL AND canonical_url <> '')" ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$keys  = kufi_seo_import_keys()[ $key ];
			$in    = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
			$posts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> ''", $keys ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		}
		$redirects   = count( kufi_seo_import_redirect_rows( $key ) );
		$settings    = kufi_seo_import_has_settings( $key );
		$out[ $key ] = array(
			'label'     => $label,
			'posts'     => $posts,
			'redirects' => $redirects,
			'found'     => $posts > 0 || $redirects > 0 || $settings,
		);
	}
	return $out;
}

/**
 * Whether a table exists.
 *
 * @param string $table Table name.
 */
function kufi_seo_table_exists( string $table ): bool {
	global $wpdb;
	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * The source stored its settings.
 *
 * @param string $src Source.
 */
function kufi_seo_import_has_settings( string $src ): bool {
	$opt = array(
		'yoast'    => 'wpseo_titles',
		'rankmath' => 'rank-math-options-titles',
		'aioseo'   => 'aioseo_options',
		'seopress' => 'seopress_titles_option_name',
	);
	return isset( $opt[ $src ] ) && false !== get_option( $opt[ $src ], false );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'kufi-seo/v1',
			'/import',
			array(
				'methods'             => 'POST',
				'callback'            => 'kufi_seo_rest_import',
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
				'args'                => array(
					'source'    => array(
						'type'     => 'string',
						'enum'     => array( 'yoast', 'rankmath', 'aioseo', 'seopress' ),
						'required' => true,
					),
					'offset'    => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'overwrite' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}
);

/**
 * One import batch. The first call also brings over settings, terms and redirects.
 *
 * @param WP_REST_Request $r Request.
 */
function kufi_seo_rest_import( WP_REST_Request $r ): WP_REST_Response {
	$src       = (string) $r->get_param( 'source' );
	$offset    = (int) $r->get_param( 'offset' );
	$overwrite = (bool) $r->get_param( 'overwrite' );
	$count     = 0;
	if ( 0 === $offset ) {
		kufi_seo_import_settings( $src, $overwrite );
		$count += kufi_seo_import_terms( $src, $overwrite );
		$count += kufi_seo_import_redirects( $src );
	}
	$ids = kufi_seo_import_post_ids( $src, $offset, 100 );
	foreach ( $ids as $id ) {
		if ( kufi_seo_import_post( $src, $id, $overwrite ) ) {
			++$count;
		}
	}
	$done = count( $ids ) < 100;
	if ( $done ) {
		kufi_seo_bump_cache();
		update_option( 'kufi_seo_imported_' . $src, time(), false );
	}
	return new WP_REST_Response(
		array(
			'imported' => $count,
			'next'     => $offset + count( $ids ),
			'done'     => $done,
		),
		200
	);
}

/**
 * Post IDs with data from a source.
 *
 * @param string $src    Source.
 * @param int    $offset Offset.
 * @param int    $limit  Limit.
 * @return int[]
 */
function kufi_seo_import_post_ids( string $src, int $offset, int $limit ): array {
	global $wpdb;
	if ( 'aioseo' === $src ) {
		if ( ! kufi_seo_table_exists( $wpdb->prefix . 'aioseo_posts' ) ) {
			return array();
		}
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->prefix}aioseo_posts ORDER BY post_id LIMIT %d OFFSET %d", $limit, $offset ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	$keys = kufi_seo_import_keys()[ $src ] ?? array();
	if ( ! $keys ) {
		return array();
	}
	$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
	$args = array_merge( $keys, array( $limit, $offset ) );
	return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> '' ORDER BY post_id LIMIT %d OFFSET %d", $args ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
}

/**
 * Convert another plugin's title/description variables to ours.
 *
 * @param string $src  Source.
 * @param string $text Template.
 */
function kufi_seo_import_vars( string $src, string $text ): string {
	$text = trim( $text );
	if ( '' === $text ) {
		return '';
	}
	$common = array(
		'title'             => '{title}',
		'post_title'        => '{title}',
		'sitename'          => '{site}',
		'sitetitle'         => '{site}',
		'site_title'        => '{site}',
		'sep'               => '{sep}',
		'separator_sa'      => '{sep}',
		'sitedesc'          => '{tagline}',
		'tagline'           => '{tagline}',
		'excerpt'           => '{excerpt}',
		'excerpt_only'      => '{excerpt}',
		'post_excerpt'      => '{excerpt}',
		'post_excerpt_only' => '{excerpt}',
		'category'          => '{category}',
		'primary_category'  => '{category}',
		'post_category'     => '{category}',
		'categories'        => '{category}',
		'term_title'        => '{term}',
		'term'              => '{term}',
		'taxonomy_title'    => '{term}',
		'term_description'  => '{term_desc}',
		'category_description' => '{term_desc}',
		'tag_description'   => '{term_desc}',
		'taxonomy_description' => '{term_desc}',
		'name'              => '{author}',
		'author'            => '{author}',
		'author_name'       => '{author}',
		'post_author'       => '{author}',
		'date'              => '{date}',
		'post_date'         => '{date}',
		'currentyear'       => '{year}',
		'current_year'      => '{year}',
		'page'              => '{page}',
		'pagenumber'        => '{page}',
		'page_number'       => '{page}',
		'current_pagination' => '{page}',
		'searchphrase'      => '{search}',
		'search_query'      => '{search}',
		'search_keywords'   => '{search}',
		'search_term'       => '{search}',
		'pt_single'         => '{type}',
		'pt_plural'         => '{type}',
		'cpt_plural'        => '{type}',
	);
	$map = fn( $m ) => $common[ strtolower( $m[1] ) ] ?? '';
	if ( 'yoast' === $src || 'seopress' === $src ) {
		$text = (string) preg_replace_callback( '/%%([a-z0-9_]+)%%/i', $map, $text );
	} elseif ( 'rankmath' === $src ) {
		$text = (string) preg_replace_callback( '/%([a-z_]+)%/i', $map, $text );
	} elseif ( 'aioseo' === $src ) {
		$text = (string) preg_replace_callback( '/#([a-z_]+)/i', fn( $m ) => $common[ strtolower( $m[1] ) ] ?? $m[0], $text );
	}
	return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Read the fields one post has in a source, in our shape.
 *
 * @param string $src Source.
 * @param int    $id  Post ID.
 * @return array<string, string|int>
 */
function kufi_seo_import_read_post( string $src, int $id ): array {
	global $wpdb;
	$m   = fn( $k ) => (string) get_post_meta( $id, $k, true );
	$out = array();
	if ( 'yoast' === $src ) {
		$kws = array( $m( '_yoast_wpseo_focuskw' ) );
		$more = json_decode( $m( '_yoast_wpseo_focuskeywords' ), true );
		foreach ( is_array( $more ) ? $more : array() as $k ) {
			$kws[] = is_array( $k ) ? (string) ( $k['keyword'] ?? '' ) : '';
		}
		$out = array(
			'title'     => kufi_seo_import_vars( $src, $m( '_yoast_wpseo_title' ) ),
			'desc'      => kufi_seo_import_vars( $src, $m( '_yoast_wpseo_metadesc' ) ),
			'keywords'  => implode( ', ', array_filter( $kws ) ),
			'canonical' => $m( '_yoast_wpseo_canonical' ),
			'noindex'   => '1' === $m( '_yoast_wpseo_meta-robots-noindex' ) ? '1' : '',
			'nofollow'  => '1' === $m( '_yoast_wpseo_meta-robots-nofollow' ) ? '1' : '',
			'og_title'  => kufi_seo_import_vars( $src, $m( '_yoast_wpseo_opengraph-title' ) ),
			'og_desc'   => kufi_seo_import_vars( $src, $m( '_yoast_wpseo_opengraph-description' ) ),
			'og_image'  => (int) $m( '_yoast_wpseo_opengraph-image-id' ),
			'crumb'     => $m( '_yoast_wpseo_bctitle' ),
		);
	} elseif ( 'rankmath' === $src ) {
		$robots = get_post_meta( $id, 'rank_math_robots', true );
		$robots = is_array( $robots ) ? $robots : array();
		$out    = array(
			'title'     => kufi_seo_import_vars( $src, $m( 'rank_math_title' ) ),
			'desc'      => kufi_seo_import_vars( $src, $m( 'rank_math_description' ) ),
			'keywords'  => $m( 'rank_math_focus_keyword' ),
			'canonical' => $m( 'rank_math_canonical_url' ),
			'noindex'   => in_array( 'noindex', $robots, true ) ? '1' : '',
			'nofollow'  => in_array( 'nofollow', $robots, true ) ? '1' : '',
			'og_title'  => kufi_seo_import_vars( $src, $m( 'rank_math_facebook_title' ) ),
			'og_desc'   => kufi_seo_import_vars( $src, $m( 'rank_math_facebook_description' ) ),
			'og_image'  => (int) $m( 'rank_math_facebook_image_id' ),
			'crumb'     => $m( 'rank_math_breadcrumb_title' ),
		);
	} elseif ( 'seopress' === $src ) {
		$img = $m( '_seopress_social_fb_img' );
		$out = array(
			'title'     => kufi_seo_import_vars( $src, $m( '_seopress_titles_title' ) ),
			'desc'      => kufi_seo_import_vars( $src, $m( '_seopress_titles_desc' ) ),
			'keywords'  => $m( '_seopress_analysis_target_kw' ),
			'canonical' => $m( '_seopress_robots_canonical' ),
			'noindex'   => 'yes' === $m( '_seopress_robots_index' ) ? '1' : '',
			'nofollow'  => 'yes' === $m( '_seopress_robots_follow' ) ? '1' : '',
			'og_title'  => kufi_seo_import_vars( $src, $m( '_seopress_social_fb_title' ) ),
			'og_desc'   => kufi_seo_import_vars( $src, $m( '_seopress_social_fb_desc' ) ),
			'og_image'  => '' !== $img ? attachment_url_to_postid( $img ) : 0,
			'crumb'     => $m( '_seopress_robots_breadcrumbs' ),
		);
	} elseif ( 'aioseo' === $src ) {
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $row ) {
			return array();
		}
		$kp  = json_decode( (string) ( $row['keyphrases'] ?? '' ), true );
		$kws = array( (string) ( $kp['focus']['keyphrase'] ?? '' ) );
		foreach ( (array) ( $kp['additional'] ?? array() ) as $k ) {
			$kws[] = is_array( $k ) ? (string) ( $k['keyphrase'] ?? '' ) : '';
		}
		$img = (string) ( $row['og_image_custom_url'] ?? '' );
		$out = array(
			'title'     => kufi_seo_import_vars( $src, (string) ( $row['title'] ?? '' ) ),
			'desc'      => kufi_seo_import_vars( $src, (string) ( $row['description'] ?? '' ) ),
			'keywords'  => implode( ', ', array_filter( $kws ) ),
			'canonical' => (string) ( $row['canonical_url'] ?? '' ),
			'noindex'   => ! empty( $row['robots_noindex'] ) && empty( $row['robots_default'] ) ? '1' : '',
			'nofollow'  => ! empty( $row['robots_nofollow'] ) && empty( $row['robots_default'] ) ? '1' : '',
			'og_title'  => kufi_seo_import_vars( $src, (string) ( $row['og_title'] ?? '' ) ),
			'og_desc'   => kufi_seo_import_vars( $src, (string) ( $row['og_description'] ?? '' ) ),
			'og_image'  => '' !== $img ? attachment_url_to_postid( $img ) : 0,
		);
	}
	$post = get_post( $id );
	if ( $post && '' !== (string) ( $out['title'] ?? '' ) ) {
		$type    = kufi_seo_type( $post->post_type );
		$default = '' !== $type['title'] ? $type['title'] : (string) kufi_seo_get( 'titles.single' );
		$plain   = trim( str_replace( '{page}', '', (string) $out['title'] ) );
		if ( (string) preg_replace( '/\s+/', ' ', $plain ) === (string) preg_replace( '/\s+/', ' ', trim( str_replace( '{page}', '', $default ) ) ) ) {
			$out['title'] = '';
		}
	}
	return $out;
}

/**
 * Import one post.
 *
 * @param string $src       Source.
 * @param int    $id        Post ID.
 * @param bool   $overwrite Replace values already set.
 */
function kufi_seo_import_post( string $src, int $id, bool $overwrite ): bool {
	if ( ! get_post( $id ) ) {
		return false;
	}
	$data    = kufi_seo_import_read_post( $src, $id );
	$current = kufi_seo_post_meta( $id );
	$write   = array();
	foreach ( $data as $k => $v ) {
		if ( '' === $v || 0 === $v ) {
			continue;
		}
		if ( $overwrite || '' === (string) $current[ $k ] || '0' === (string) $current[ $k ] ) {
			$write[ $k ] = $v;
		}
	}
	if ( 'seopress' === $src && 'yes' === get_post_meta( $id, '_seopress_redirections_enabled', true ) ) {
		$target = (string) get_post_meta( $id, '_seopress_redirections_value', true );
		$post   = get_post( $id );
		$from   = 'seopress_404' === $post->post_type ? $post->post_title : (string) get_permalink( $id );
		if ( '' !== $target && '' !== $from ) {
			kufi_seo_redirect_add( $from, $target, (int) get_post_meta( $id, '_seopress_redirections_type', true ) ? (int) get_post_meta( $id, '_seopress_redirections_type', true ) : 301, 'import' );
		}
	}
	if ( ! $write ) {
		return false;
	}
	kufi_seo_save_post_meta( $id, $write );
	return true;
}

/**
 * Import term fields.
 *
 * @param string $src       Source.
 * @param bool   $overwrite Replace values already set.
 */
function kufi_seo_import_terms( string $src, bool $overwrite ): int {
	global $wpdb;
	$rows = array();
	if ( 'yoast' === $src ) {
		foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) {
			foreach ( (array) $terms as $term_id => $v ) {
				if ( ! is_array( $v ) ) {
					continue;
				}
				$rows[ (int) $term_id ] = array(
					'title'    => kufi_seo_import_vars( $src, (string) ( $v['wpseo_title'] ?? '' ) ),
					'desc'     => kufi_seo_import_vars( $src, (string) ( $v['wpseo_desc'] ?? '' ) ),
					'noindex'  => 'noindex' === ( $v['wpseo_noindex'] ?? '' ) ? '1' : '',
					'og_image' => (int) ( $v['wpseo_opengraph-image-id'] ?? 0 ),
				);
			}
		}
	} elseif ( 'rankmath' === $src || 'seopress' === $src ) {
		$keys = 'rankmath' === $src ? array( 'rank_math_title', 'rank_math_description', 'rank_math_robots' ) : array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_robots_index' );
		$in   = implode( ',', array_fill( 0, 3, '%s' ) );
		$ids  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN ($in) AND meta_value <> '' LIMIT 5000", $keys ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		foreach ( $ids as $tid ) {
			$tid = (int) $tid;
			$g   = fn( $k ) => (string) get_term_meta( $tid, $k, true );
			if ( 'rankmath' === $src ) {
				$robots       = get_term_meta( $tid, 'rank_math_robots', true );
				$rows[ $tid ] = array(
					'title'    => kufi_seo_import_vars( $src, $g( 'rank_math_title' ) ),
					'desc'     => kufi_seo_import_vars( $src, $g( 'rank_math_description' ) ),
					'noindex'  => is_array( $robots ) && in_array( 'noindex', $robots, true ) ? '1' : '',
					'og_image' => (int) $g( 'rank_math_facebook_image_id' ),
				);
			} else {
				$rows[ $tid ] = array(
					'title'   => kufi_seo_import_vars( $src, $g( '_seopress_titles_title' ) ),
					'desc'    => kufi_seo_import_vars( $src, $g( '_seopress_titles_desc' ) ),
					'noindex' => 'yes' === $g( '_seopress_robots_index' ) ? '1' : '',
				);
			}
		}
	}
	$n = 0;
	foreach ( $rows as $tid => $data ) {
		if ( ! get_term( $tid ) ) {
			continue;
		}
		$current = kufi_seo_term_meta( $tid );
		$write   = array();
		foreach ( $data as $k => $v ) {
			if ( '' !== $v && 0 !== $v && ( $overwrite || '' === (string) $current[ $k ] || '0' === (string) $current[ $k ] ) ) {
				$write[ $k ] = $v;
			}
		}
		if ( $write ) {
			kufi_seo_save_term_meta( $tid, $write );
			++$n;
		}
	}
	return $n;
}

/**
 * Plain redirects stored by a source: list of [source, target, code].
 *
 * @param string $src Source.
 * @return array<int, array{0: string, 1: string, 2: int}>
 */
function kufi_seo_import_redirect_rows( string $src ): array {
	global $wpdb;
	$out = array();
	if ( 'yoast' === $src ) {
		foreach ( (array) get_option( 'wpseo-premium-redirects-base', array() ) as $r ) {
			if ( is_array( $r ) && 'regex' !== ( $r['format'] ?? 'plain' ) && ! empty( $r['origin'] ) ) {
				$out[] = array( (string) $r['origin'], (string) ( $r['url'] ?? '' ), (int) ( $r['type'] ?? 301 ) );
			}
		}
	} elseif ( 'rankmath' === $src && kufi_seo_table_exists( $wpdb->prefix . 'rank_math_redirections' ) ) {
		$rows = (array) $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$wpdb->prefix}rank_math_redirections WHERE status = 'active' LIMIT 5000", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $r ) {
			foreach ( (array) ( is_serialized( $r['sources'] ) ? unserialize( $r['sources'], array( 'allowed_classes' => false ) ) : array() ) as $s ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Rank Math stores sources serialized; objects are refused.
				if ( is_array( $s ) && 'exact' === ( $s['comparison'] ?? '' ) && ! empty( $s['pattern'] ) ) {
					$out[] = array( (string) $s['pattern'], (string) $r['url_to'], (int) $r['header_code'] );
				}
			}
		}
	} elseif ( 'aioseo' === $src && kufi_seo_table_exists( $wpdb->prefix . 'aioseo_redirects' ) ) {
		$rows = (array) $wpdb->get_results( "SELECT source_url, target_url, type FROM {$wpdb->prefix}aioseo_redirects WHERE enabled = 1 AND (regex = 0 OR regex IS NULL) LIMIT 5000", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $r ) {
			$out[] = array( (string) $r['source_url'], (string) $r['target_url'], (int) $r['type'] );
		}
	} elseif ( 'seopress' === $src ) {
		$ids = get_posts(
			array(
				'post_type'      => 'seopress_404',
				'post_status'    => 'any',
				'posts_per_page' => 5000,
				'fields'         => 'ids',
				'meta_key'       => '_seopress_redirections_enabled', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		foreach ( $ids as $id ) {
			$out[] = array( (string) get_the_title( $id ), (string) get_post_meta( $id, '_seopress_redirections_value', true ), (int) get_post_meta( $id, '_seopress_redirections_type', true ) );
		}
	}
	return $out;
}

/**
 * Import redirects.
 *
 * @param string $src Source.
 */
function kufi_seo_import_redirects( string $src ): int {
	$n = 0;
	foreach ( kufi_seo_import_redirect_rows( $src ) as $r ) {
		$code = in_array( $r[2], array( 301, 302, 307, 410, 451 ), true ) ? $r[2] : 301;
		if ( ! is_wp_error( kufi_seo_redirect_add( $r[0], $r[1], $code, 'import' ) ) ) {
			++$n;
		}
	}
	return $n;
}

/**
 * Import main settings: separator, site entity, social profiles, verification.
 * Only fills settings that are still empty unless overwriting.
 *
 * @param string $src       Source.
 * @param bool   $overwrite Replace values already set.
 */
function kufi_seo_import_settings( string $src, bool $overwrite ): void {
	$seps = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-colon'  => ':',
		'sc-star'   => '*',
	);
	$in   = array();
	if ( 'yoast' === $src ) {
		$t      = (array) get_option( 'wpseo_titles', array() );
		$s      = (array) get_option( 'wpseo_social', array() );
		$w      = (array) get_option( 'wpseo', array() );
		$in     = array(
			'sep'          => $seps[ $t['separator'] ?? '' ] ?? '',
			'entity'       => 'person' === ( $t['company_or_person'] ?? '' ) ? 'person' : 'organization',
			'org_name'     => (string) ( $t['company_name'] ?? '' ),
			'org_logo'     => (int) ( $t['company_logo_id'] ?? 0 ),
			'default_image' => (int) ( $s['og_default_image_id'] ?? 0 ),
			'social'       => array(
				'facebook' => (string) ( $s['facebook_site'] ?? '' ),
				'x'        => (string) ( $s['twitter_site'] ?? '' ),
				'other'    => implode( "\n", array_map( 'strval', (array) ( $s['other_social_urls'] ?? array() ) ) ),
			),
			'verify'       => array(
				'google' => (string) ( $w['googleverify'] ?? '' ),
				'bing'   => (string) ( $w['msverify'] ?? '' ),
				'yandex' => (string) ( $w['yandexverify'] ?? '' ),
				'baidu'  => (string) ( $w['baiduverify'] ?? '' ),
			),
		);
	} elseif ( 'rankmath' === $src ) {
		$t  = (array) get_option( 'rank-math-options-titles', array() );
		$g  = (array) get_option( 'rank-math-options-general', array() );
		$in = array(
			'sep'           => (string) ( $t['title_separator'] ?? '' ),
			'entity'        => 'person' === ( $t['knowledgegraph_type'] ?? '' ) ? 'person' : 'organization',
			'org_name'      => (string) ( $t['knowledgegraph_name'] ?? '' ),
			'org_logo'      => (int) ( $t['knowledgegraph_logo_id'] ?? 0 ),
			'default_image' => (int) ( $t['open_graph_image_id'] ?? 0 ),
			'social'        => array(
				'facebook' => (string) ( $t['social_url_facebook'] ?? '' ),
				'x'        => (string) ( $t['twitter_author_names'] ?? '' ),
			),
			'verify'        => array(
				'google'    => (string) ( $g['google_verify'] ?? '' ),
				'bing'      => (string) ( $g['bing_verify'] ?? '' ),
				'yandex'    => (string) ( $g['yandex_verify'] ?? '' ),
				'baidu'     => (string) ( $g['baidu_verify'] ?? '' ),
				'pinterest' => (string) ( $g['pinterest_verify'] ?? '' ),
			),
		);
	} elseif ( 'seopress' === $src ) {
		$t  = (array) get_option( 'seopress_titles_option_name', array() );
		$s  = (array) get_option( 'seopress_social_option_name', array() );
		$a  = (array) get_option( 'seopress_advanced_option_name', array() );
		$in = array(
			'sep'      => (string) ( $t['seopress_titles_sep'] ?? '' ),
			'entity'   => 'Person' === ( $s['seopress_social_knowledge_type'] ?? '' ) ? 'person' : 'organization',
			'org_name' => (string) ( $s['seopress_social_knowledge_name'] ?? '' ),
			'org_logo' => ! empty( $s['seopress_social_knowledge_img'] ) ? attachment_url_to_postid( (string) $s['seopress_social_knowledge_img'] ) : 0,
			'social'   => array(
				'facebook'  => (string) ( $s['seopress_social_accounts_facebook'] ?? '' ),
				'x'         => (string) ( $s['seopress_social_accounts_twitter'] ?? '' ),
				'instagram' => (string) ( $s['seopress_social_accounts_instagram'] ?? '' ),
				'youtube'   => (string) ( $s['seopress_social_accounts_youtube'] ?? '' ),
				'linkedin'  => (string) ( $s['seopress_social_accounts_linkedin'] ?? '' ),
			),
			'verify'   => array(
				'google'    => (string) ( $a['seopress_advanced_advanced_google'] ?? '' ),
				'bing'      => (string) ( $a['seopress_advanced_advanced_bing'] ?? '' ),
				'yandex'    => (string) ( $a['seopress_advanced_advanced_yandex'] ?? '' ),
				'baidu'     => (string) ( $a['seopress_advanced_advanced_baidu'] ?? '' ),
				'pinterest' => (string) ( $a['seopress_advanced_advanced_pinterest'] ?? '' ),
			),
		);
	} elseif ( 'aioseo' === $src ) {
		$o  = json_decode( (string) get_option( 'aioseo_options', '' ), true );
		$o  = is_array( $o ) ? $o : array();
		$ga = (array) ( $o['searchAppearance']['global'] ?? array() );
		$sc = (array) ( $ga['schema'] ?? array() );
		$wm = (array) ( $o['webmasterTools'] ?? array() );
		$pr = (array) ( $o['social']['profiles']['urls'] ?? array() );
		$in = array(
			'sep'      => html_entity_decode( (string) ( $ga['separator'] ?? '' ), ENT_QUOTES ),
			'entity'   => 'person' === ( $sc['siteRepresents'] ?? '' ) ? 'person' : 'organization',
			'org_name' => (string) ( $sc['organizationName'] ?? '' ),
			'org_logo' => ! empty( $sc['organizationLogo'] ) ? attachment_url_to_postid( (string) $sc['organizationLogo'] ) : 0,
			'social'   => array(
				'facebook'  => (string) ( $pr['facebookPageUrl'] ?? '' ),
				'instagram' => (string) ( $pr['instagramUrl'] ?? '' ),
				'linkedin'  => (string) ( $pr['linkedinUrl'] ?? '' ),
				'youtube'   => (string) ( $pr['youtubeUrl'] ?? '' ),
			),
			'verify'   => array(
				'google'    => (string) ( $wm['google'] ?? '' ),
				'bing'      => (string) ( $wm['bing'] ?? '' ),
				'yandex'    => (string) ( $wm['yandex'] ?? '' ),
				'baidu'     => (string) ( $wm['baidu'] ?? '' ),
				'pinterest' => (string) ( $wm['pinterest'] ?? '' ),
			),
		);
	}
	if ( ! $in ) {
		return;
	}
	if ( isset( $in['social']['x'] ) && preg_match( '#(?:twitter|x)\.com/([A-Za-z0-9_]+)#', $in['social']['x'], $m ) ) {
		$in['social']['x'] = $m[1];
	}
	$clean   = kufi_seo_sanitize( $in );
	$current = kufi_seo_settings();
	$write   = array();
	foreach ( $clean as $k => $v ) {
		if ( is_array( $v ) ) {
			foreach ( $v as $sk => $sv ) {
				if ( '' !== $sv && 0 !== $sv && ( $overwrite || empty( $current[ $k ][ $sk ] ) ) ) {
					$write[ $k ][ $sk ] = $sv;
				}
			}
		} elseif ( '' !== $v && 0 !== $v && ( $overwrite || empty( $current[ $k ] ) || 'sep' === $k && '–' === $current[ $k ] || 'entity' === $k ) ) {
			$write[ $k ] = $v;
		}
	}
	if ( $write ) {
		kufi_seo_update( $write );
	}
}
