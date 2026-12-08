<?php
/**
 * Redirects, automatic redirects when a URL changes, and the 404 log.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/** Create or upgrade the plugin tables. */
function kufi_seo_install_tables(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$wpdb->prefix}kufi_seo_redirects (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(255) NOT NULL,
			target text NOT NULL,
			code smallint(3) unsigned NOT NULL DEFAULT 301,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_hit datetime DEFAULT NULL,
			created datetime NOT NULL,
			origin varchar(20) NOT NULL DEFAULT 'manual',
			note varchar(190) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY source (source(191))
		) $charset;"
	);
	dbDelta(
		"CREATE TABLE {$wpdb->prefix}kufi_seo_404 (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url varchar(255) NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			referrer varchar(255) NOT NULL DEFAULT '',
			agent varchar(190) NOT NULL DEFAULT '',
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY url (url(191)),
			KEY last_seen (last_seen)
		) $charset;"
	);
	update_option( 'kufi_seo_db_version', KUFI_SEO_VERSION, true );
	update_option( 'kufi_seo_flush', 1, true );
}

/**
 * Normalize a URL or path into the form redirects are stored and matched in:
 * site-relative, lowercase path, no trailing slash, query kept.
 *
 * @param string $url URL or path.
 */
function kufi_seo_normalize_source( string $url ): string {
	$url   = trim( $url );
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) ) {
		return '';
	}
	$path = rawurldecode( (string) ( $parts['path'] ?? '' ) );
	$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	$path = '/' . ltrim( $path, '/' );
	if ( '' !== $home && ( str_starts_with( $path, '/' . $home . '/' ) || '/' . $home === $path ) ) {
		$path = substr( $path, strlen( $home ) + 1 );
	}
	$path = mb_strtolower( '/' . trim( $path, '/' ) );
	if ( ! empty( $parts['query'] ) ) {
		$path .= '?' . $parts['query'];
	}
	return mb_substr( $path, 0, 255 );
}

/**
 * Turn a stored target into a full URL.
 *
 * @param string $target Path or absolute URL.
 */
function kufi_seo_redirect_target_url( string $target ): string {
	if ( preg_match( '#^https?://#i', $target ) ) {
		return $target;
	}
	return home_url( '/' . ltrim( $target, '/' ) );
}

/**
 * Add a redirect.
 *
 * @param string $source Old URL or path.
 * @param string $target New URL or path (empty for 410).
 * @param int    $code   301, 302, 307, 410 or 451.
 * @param string $origin manual, auto or import.
 * @param string $note   Note.
 * @return int|WP_Error Row ID.
 */
function kufi_seo_redirect_add( string $source, string $target, int $code = 301, string $origin = 'manual', string $note = '' ) {
	global $wpdb;
	$source = kufi_seo_normalize_source( $source );
	if ( '' === $source || '/' === $source ) {
		return new WP_Error( 'kufi_seo_source', __( 'Enter the old address, for example /old-page.', 'kufi-seo' ) );
	}
	if ( ! in_array( $code, array( 301, 302, 307, 410, 451 ), true ) ) {
		$code = 301;
	}
	$target = trim( $target );
	if ( $code < 400 ) {
		if ( '' === $target ) {
			return new WP_Error( 'kufi_seo_target', __( 'Enter where visitors should go.', 'kufi-seo' ) );
		}
		$target = preg_match( '#^https?://#i', $target ) ? esc_url_raw( $target ) : '/' . ltrim( sanitize_text_field( rawurldecode( $target ) ), '/' );
		$home   = untrailingslashit( home_url() );
		if ( str_starts_with( $target, $home ) ) {
			$target = '/' . ltrim( substr( $target, strlen( $home ) ), '/' );
		}
		if ( kufi_seo_normalize_source( $target ) === $source ) {
			return new WP_Error( 'kufi_seo_loop', __( 'The old and new address are the same.', 'kufi-seo' ) );
		}
	} else {
		$target = '';
	}
	$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}kufi_seo_redirects WHERE source = %s LIMIT 1", $source ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row      = array(
		'source' => $source,
		'target' => $target,
		'code'   => $code,
		'origin' => sanitize_key( $origin ),
		'note'   => mb_substr( sanitize_text_field( $note ), 0, 190 ),
	);
	if ( $existing ) {
		$wpdb->update( $wpdb->prefix . 'kufi_seo_redirects', $row, array( 'id' => $existing ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$id = $existing;
	} else {
		$row['created'] = current_time( 'mysql', true );
		$wpdb->insert( $wpdb->prefix . 'kufi_seo_redirects', $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$id = (int) $wpdb->insert_id;
	}
	$wpdb->delete( $wpdb->prefix . 'kufi_seo_404', array( 'url' => $source ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	kufi_seo_redirects_changed();
	return $id;
}

/**
 * Delete redirects.
 *
 * @param int[] $ids Row IDs.
 */
function kufi_seo_redirect_delete( array $ids ): void {
	global $wpdb;
	$ids = array_filter( array_map( 'absint', $ids ) );
	foreach ( $ids as $id ) {
		$wpdb->delete( $wpdb->prefix . 'kufi_seo_redirects', array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	kufi_seo_redirects_changed();
}

/** Rebuild the in-memory lookup map after any change. */
function kufi_seo_redirects_changed(): void {
	global $wpdb;
	$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}kufi_seo_redirects" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	update_option( 'kufi_seo_redirect_count', $count, true );
	if ( $count > 0 && $count <= 3000 ) {
		$rows = $wpdb->get_results( "SELECT id, source, target, code FROM {$wpdb->prefix}kufi_seo_redirects", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$map  = array();
		foreach ( (array) $rows as $r ) {
			$map[ $r['source'] ] = array( (int) $r['id'], (string) $r['target'], (int) $r['code'] );
		}
		update_option( 'kufi_seo_redirect_map', $map, false );
	} else {
		delete_option( 'kufi_seo_redirect_map' );
	}
}

/**
 * Find the redirect for a normalized path.
 *
 * @param string $source Normalized path.
 * @return array{0:int,1:string,2:int}|null
 */
function kufi_seo_redirect_find( string $source ): ?array {
	global $wpdb;
	$count = (int) get_option( 'kufi_seo_redirect_count', 0 );
	if ( $count < 1 ) {
		return null;
	}
	if ( $count <= 3000 ) {
		$map = get_option( 'kufi_seo_redirect_map' );
		if ( ! is_array( $map ) ) {
			kufi_seo_redirects_changed();
			$map = (array) get_option( 'kufi_seo_redirect_map', array() );
		}
		return $map[ $source ] ?? null;
	}
	$r = $wpdb->get_row( $wpdb->prepare( "SELECT id, target, code FROM {$wpdb->prefix}kufi_seo_redirects WHERE source = %s LIMIT 1", $source ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $r ? array( (int) $r['id'], (string) $r['target'], (int) $r['code'] ) : null;
}

/** Path of the current request, normalized. */
function kufi_seo_request_path( bool $with_query = false ): string {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	if ( ! $with_query ) {
		$uri = (string) strtok( $uri, '?' );
	}
	return kufi_seo_normalize_source( $uri );
}

add_action(
	'template_redirect',
	function () {
		// The builder canvas loads the page's own address; following a redirect there would edit another page.
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( isset( $_GET['kufi_canvas'] ) && is_user_logged_in() ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check.
			return;
		}
		$hit = null;
		if ( ! empty( $_SERVER['QUERY_STRING'] ) ) {
			$hit = kufi_seo_redirect_find( kufi_seo_request_path( true ) );
		}
		if ( ! $hit ) {
			$hit = kufi_seo_redirect_find( kufi_seo_request_path() );
		}
		if ( ! $hit ) {
			return;
		}
		global $wpdb, $wp_query;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}kufi_seo_redirects SET hits = hits + 1, last_hit = %s WHERE id = %d", current_time( 'mysql', true ), $hit[0] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $hit[2] >= 400 ) {
			$wp_query->set_404();
			status_header( $hit[2] );
			nocache_headers();
			return;
		}
		$url = kufi_seo_redirect_target_url( $hit[1] );
		header( 'X-Redirect-By: Kufi SEO' );
		wp_redirect( $url, $hit[2], 'Kufi SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- targets are set by an administrator and may point to another site.
		exit;
	},
	1
);

// An automatic redirect must not outlive the page that later takes over its address.
add_action(
	'transition_post_status',
	function ( $new_status, $old_status, $post ) {
		if ( 'publish' === $new_status && 'publish' !== $old_status && is_post_type_viewable( $post->post_type ) ) {
			global $wpdb;
			$wpdb->delete( $wpdb->prefix . 'kufi_seo_redirects', array( 'source' => kufi_seo_normalize_source( (string) get_permalink( $post ) ), 'origin' => 'auto' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	},
	10,
	3
);

/** Old permalinks of posts being saved, keyed by post ID. */
$GLOBALS['kufi_seo_old_links'] = array();

add_action(
	'pre_post_update',
	function ( $post_id ) {
		$post = get_post( $post_id );
		if ( $post instanceof WP_Post && 'publish' === $post->post_status && kufi_seo_get( 'redirect_slugs' ) && is_post_type_viewable( $post->post_type ) ) {
			$GLOBALS['kufi_seo_old_links'][ $post_id ] = (string) get_permalink( $post );
		}
	}
);

add_action(
	'post_updated',
	function ( $post_id, $after ) {
		$old = $GLOBALS['kufi_seo_old_links'][ $post_id ] ?? '';
		unset( $GLOBALS['kufi_seo_old_links'][ $post_id ] );
		if ( '' === $old || ! $after instanceof WP_Post || 'publish' !== $after->post_status ) {
			return;
		}
		kufi_seo_auto_redirect( $old, (string) get_permalink( $after ) );
		if ( is_post_type_hierarchical( $after->post_type ) ) {
			$children = get_pages(
				array(
					'child_of'    => $post_id,
					'post_type'   => $after->post_type,
					'post_status' => 'publish',
				)
			);
			if ( $children && count( $children ) <= 200 && untrailingslashit( $old ) !== untrailingslashit( (string) get_permalink( $after ) ) ) {
				$from = kufi_seo_normalize_source( $old );
				$to   = kufi_seo_normalize_source( (string) get_permalink( $after ) );
				foreach ( $children as $child ) {
					$new_child = (string) get_permalink( $child );
					$old_child = $from . substr( kufi_seo_normalize_source( $new_child ), strlen( $to ) );
					kufi_seo_auto_redirect( $old_child, $new_child );
				}
			}
		}
	},
	10,
	2
);

/** Old term links, captured before a term is edited. */
$GLOBALS['kufi_seo_old_term_links'] = array();

add_action(
	'edit_terms',
	function ( $term_id, $taxonomy ) {
		if ( ! kufi_seo_get( 'redirect_slugs' ) || ! is_taxonomy_viewable( $taxonomy ) ) {
			return;
		}
		$link = get_term_link( (int) $term_id, $taxonomy );
		if ( ! is_wp_error( $link ) ) {
			$GLOBALS['kufi_seo_old_term_links'][ $term_id ] = $link;
		}
	},
	10,
	2
);

add_action(
	'edited_term',
	function ( $term_id, $tt_id, $taxonomy ) {
		$old = $GLOBALS['kufi_seo_old_term_links'][ $term_id ] ?? '';
		unset( $GLOBALS['kufi_seo_old_term_links'][ $term_id ] );
		clean_term_cache( (int) $term_id, $taxonomy );
		$new = get_term_link( (int) $term_id, $taxonomy );
		if ( '' !== $old && ! is_wp_error( $new ) ) {
			kufi_seo_auto_redirect( $old, $new );
		}
	},
	10,
	3
);

/**
 * Add a redirect for a changed URL and keep chains and loops out.
 *
 * @param string $old Old URL.
 * @param string $new New URL.
 */
function kufi_seo_auto_redirect( string $old, string $new ): void {
	global $wpdb;
	$from = kufi_seo_normalize_source( $old );
	$to   = kufi_seo_normalize_source( $new );
	if ( '' === $from || '' === $to || $from === $to || '/' === $from ) {
		return;
	}
	$table  = $wpdb->prefix . 'kufi_seo_redirects';
	$target = kufi_seo_relative_target( $new );
	$gone   = array( 'source' => $to );
	if ( ! current_user_can( 'manage_options' ) ) {
		// An encoded separator decodes into another address; a manual redirect, a live post or an archive keeps its address.
		$kept     = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT origin FROM %i WHERE source = %s LIMIT 1', $table, $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$archives = array_map( 'get_post_type_archive_link', get_post_types( array( 'has_archive' => true ) ) );
		if ( get_option( 'page_for_posts' ) ) {
			$archives[] = get_permalink( (int) get_option( 'page_for_posts' ) );
		}
		if ( preg_match( '#%(2f|5c|3f|23)#i', (string) wp_parse_url( $old, PHP_URL_PATH ) ) || ( '' !== $kept && 'auto' !== $kept ) || url_to_postid( home_url( $from ) ) || in_array( $from, array_map( 'kufi_seo_normalize_source', array_filter( $archives ) ), true ) ) {
			return;
		}
		$gone['origin'] = 'auto';
	}
	$wpdb->delete( $table, $gone ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, target FROM %i WHERE code < 400', $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $rows as $r ) {
		if ( ! preg_match( '#^https?://#i', (string) $r['target'] ) && kufi_seo_normalize_source( (string) $r['target'] ) === $from ) {
			$wpdb->update( $table, array( 'target' => $target ), array( 'id' => (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
	kufi_seo_redirect_add( $from, $target, 301, 'auto' );
}

/**
 * Site-relative path of a URL on this site, keeping its trailing slash.
 *
 * @param string $url URL.
 */
function kufi_seo_relative_target( string $url ): string {
	$home = untrailingslashit( home_url() );
	if ( str_starts_with( $url, $home ) ) {
		$url = substr( $url, strlen( $home ) );
	}
	return '/' . ltrim( $url, '/' );
}

add_action(
	'template_redirect',
	function () {
		if ( ! is_404() || ! kufi_seo_get( 'log_404' ) || is_admin() ) {
			return;
		}
		$url = kufi_seo_request_path( true );
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		if ( '' === $url || kufi_seo_is_probe( $url, $ref ) ) {
			return;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'kufi_seo_404';
		$now   = current_time( 'mysql', true );
		$id    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE url = %s LIMIT 1', $table, $url ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_seen = %s WHERE id = %d', $table, $now, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		// The daily prune keeps 2000 rows; this keeps a flood of unique URLs from growing the table in between.
		$fresh = (int) get_transient( 'kufi_seo_404_new' );
		if ( $fresh >= 500 ) {
			return;
		}
		set_transient( 'kufi_seo_404_new', $fresh + 1, HOUR_IN_SECONDS );
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'url'        => $url,
				'referrer'   => mb_substr( $ref, 0, 255 ),
				'agent'      => mb_substr( $ua, 0, 190 ),
				'first_seen' => $now,
				'last_seen'  => $now,
			)
		);
	},
	99
);

add_action(
	'kufi_seo_daily',
	function () {
		global $wpdb;
		$table = $wpdb->prefix . 'kufi_seo_404';
		$days  = max( 1, (int) kufi_seo_get( 'log_days', 30 ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', $table, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$probes = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, url, referrer FROM %i', $table ) ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( kufi_seo_is_probe( (string) $r->url, (string) $r->referrer ) ) {
				$probes[] = (int) $r->id;
			}
		}
		if ( $probes ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $probes ), '%d' ) ) . ')', $table, ...$probes ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $count > 2000 ) {
			$cut = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT last_seen FROM %i ORDER BY last_seen DESC LIMIT 1 OFFSET %d', $table, 2000 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( '' !== $cut ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen <= %s', $table, $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}
);

/**
 * Whether a missing address is an automated scan for files that don't exist (/.env,
 * /wp-config.bak, plugin readmes, /ads.txt) rather than a link someone followed. A link
 * from another page of this site counts as real; one claiming to come from the missing
 * address itself is a scanner, since no real page can link from there.
 *
 * @param string $url      Path that gave a 404.
 * @param string $referrer Referring URL.
 */
function kufi_seo_is_probe( string $url, string $referrer ): bool {
	if ( '' !== $referrer && kufi_seo_own_link( $referrer ) ) {
		$path = fn( string $u ): string => untrailingslashit( strtolower( rawurldecode( $u ) ) );
		return $path( (string) wp_parse_url( $referrer, PHP_URL_PATH ) ) === $path( (string) strtok( $url, '?' ) );
	}
	return (bool) preg_match( '#/\.|\.(php\d?|phtml|aspx?|jsp|cgi|env|ini|log|sql|bak|old|orig|swp|save|zip|gz|tar|rar|7z|ya?ml|conf|cfg|git|map|ico)$|^/(wp-admin|wp-login|xmlrpc|wp-includes|wp-json|wp-content/(plugins|themes)|cgi-bin|vendor|node_modules|phpmyadmin|pma|administrator|\.well-known)(/|$)|^/(app-)?ads\.txt$|^/(ai|humans|security)\.txt$|^[-/_]+$#i', $url );
}

/**
 * Whether a URL points at this site, with or without www.
 *
 * @param string $url URL.
 */
function kufi_seo_own_link( string $url ): bool {
	$host = fn( string $u ): string => (string) preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
	return $host( $url ) === $host( home_url() ) && wp_parse_url( $url, PHP_URL_PORT ) === wp_parse_url( home_url(), PHP_URL_PORT );
}
