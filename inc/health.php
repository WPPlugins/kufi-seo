<?php
/**
 * Site health checks shown on the SEO dashboard, with one-click fixes.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Run all checks.
 *
 * @return array<int, array<string, mixed>>
 */
function kufi_seo_health_checks(): array {
	$c        = array();
	$settings = admin_url( 'admin.php?page=kufi-seo-settings' );
	$push     = function ( string $id, string $status, string $title, string $desc = '', array $action = array() ) use ( &$c ) {
		$c[] = array(
			'id'     => $id,
			'status' => $status,
			'title'  => $title,
			'desc'   => $desc,
			'action' => $action,
		);
	};

	if ( kufi_seo_conflict() ) {
		/* translators: %s: plugin name. */
		$push( 'conflict', 'bad', sprintf( __( '%s is active', 'kufi-seo' ), kufi_seo_conflict() ), __( 'Two SEO plugins print duplicate tags. Kufi SEO stays quiet on the front end until the other one is deactivated. Import its data first.', 'kufi-seo' ), array( 'link' => admin_url( 'admin.php?page=kufi-seo-tools' ), 'label' => __( 'Import data', 'kufi-seo' ) ) );
	}
	if ( kufi_seo_site_hidden() ) {
		$push( 'public', 'bad', __( 'Search engines are asked not to index this site', 'kufi-seo' ), __( 'Settings → Reading has “Discourage search engines” switched on. Fine on a staging copy; switch it off before launch.', 'kufi-seo' ), array( 'fix' => 'public', 'label' => __( 'Make the site visible', 'kufi-seo' ) ) );
	}
	if ( '' === (string) get_option( 'permalink_structure' ) ) {
		$push( 'permalinks', 'bad', __( 'Page addresses use ?p=123', 'kufi-seo' ), __( 'Readable addresses like /about/ help people and search engines.', 'kufi-seo' ), array( 'fix' => 'permalinks', 'label' => __( 'Use /page-name/ addresses', 'kufi-seo' ) ) );
	}
	if ( ! str_starts_with( home_url(), 'https://' ) ) {
		$push( 'https', 'ok', __( 'The site address doesn’t use HTTPS', 'kufi-seo' ), __( 'Browsers mark plain HTTP as not secure and Google prefers HTTPS. Ask your host for a free certificate, then update the addresses in Settings → General.', 'kufi-seo' ), array( 'link' => admin_url( 'options-general.php' ), 'label' => __( 'General settings', 'kufi-seo' ) ) );
	}
	if ( '' === trim( (string) get_option( 'blogname' ) ) ) {
		$push( 'name', 'bad', __( 'The site has no title', 'kufi-seo' ), __( 'The site title appears in search results next to every page.', 'kufi-seo' ), array( 'link' => admin_url( 'options-general.php' ), 'label' => __( 'Add a title', 'kufi-seo' ) ) );
	}
	if ( ! kufi_seo_image( kufi_seo_entity_image_id() ) ) {
		$push( 'logo', 'ok', __( 'No logo for Google', 'kufi-seo' ), __( 'A square logo helps Google show your brand in results and knowledge panels.', 'kufi-seo' ), array( 'link' => $settings . '&tab=general', 'label' => __( 'Add a logo', 'kufi-seo' ) ) );
	}
	if ( ! kufi_seo_image( (int) kufi_seo_get( 'default_image' ) ) ) {
		$push( 'share', 'ok', __( 'No default share image', 'kufi-seo' ), __( 'Pages without their own image show this one when shared on social media and in chat apps.', 'kufi-seo' ), array( 'link' => $settings . '&tab=general', 'label' => __( 'Choose an image', 'kufi-seo' ) ) );
	}
	if ( ! get_option( 'site_icon' ) ) {
		$push( 'icon', 'ok', __( 'No site icon', 'kufi-seo' ), __( 'Google shows the site icon next to your results, especially on phones.', 'kufi-seo' ), array( 'link' => admin_url( 'customize.php?autofocus[section]=title_tagline' ), 'label' => __( 'Add an icon', 'kufi-seo' ) ) );
	}
	if ( file_exists( ABSPATH . 'robots.txt' ) ) {
		$push( 'robots', 'ok', __( 'A robots.txt file on the server overrides these settings', 'kufi-seo' ), __( 'Delete or rename the robots.txt file in the site folder so the rules and AI crawler choices here take effect.', 'kufi-seo' ) );
	}
	$missing = kufi_seo_count_missing_descriptions();
	if ( $missing['count'] > 0 ) {
		/* translators: %d: number of pages. */
		$push( 'descriptions', 'ok', sprintf( _n( '%d page has no meta description', '%d pages have no meta description', $missing['count'], 'kufi-seo' ), $missing['count'] ), __( 'Without one, Google picks a snippet from the page. Write your own to control what people read before they click.', 'kufi-seo' ), array( 'link' => admin_url( 'edit.php?post_type=' . $missing['type'] ), 'label' => __( 'Review pages', 'kufi-seo' ) ) );
	}
	$recent = kufi_seo_recent_404s();
	$log    = array(
		'link'  => admin_url( 'admin.php?page=kufi-seo-redirects&tab=404' ),
		'label' => __( 'See the log', 'kufi-seo' ),
	);
	if ( $recent['own'] > 0 ) {
		/* translators: %d: number of links. */
		$push( '404own', 'bad', sprintf( _n( '%d link on your own pages leads to a missing page', '%d links on your own pages lead to missing pages', $recent['own'], 'kufi-seo' ), $recent['own'] ), __( 'Visitors clicked them this week. The log shows the page each link is on: fix the link there, or redirect the missing address.', 'kufi-seo' ), $log );
	}
	if ( $recent['other'] > 0 ) {
		/* translators: %d: number of addresses. */
		$push( '404', 'ok', sprintf( _n( '%d missing address was visited this week', '%d missing addresses were visited this week', $recent['other'], 'kufi-seo' ), $recent['other'] ), __( 'Search engines, other sites or old bookmarks asked for these. Redirect the ones that used to be real pages. Automated scans for files that don’t exist, such as /.env or /wp-config.bak, are left out: every public site gets them and they need nothing from you.', 'kufi-seo' ), $log );
	}
	if ( ! kufi_seo_get( 'ai_search' ) ) {
		$push( 'ai', 'ok', __( 'AI search engines can’t read the site', 'kufi-seo' ), __( 'ChatGPT, Claude and Perplexity search are blocked, so they can’t cite or link to you in answers.', 'kufi-seo' ), array( 'link' => $settings . '&tab=ai', 'label' => __( 'AI settings', 'kufi-seo' ) ) );
	}
	if ( '' !== (string) kufi_seo_get( 'verify.google', '' ) || kufi_seo_get( 'verify.dns' ) || kufi_seo_dns_verified() ) {
		$push( 'verify', 'good', __( 'Google Search Console is connected', 'kufi-seo' ), __( 'Check its Pages and Sitemaps reports from time to time for indexing problems.', 'kufi-seo' ), array( 'link' => 'https://search.google.com/search-console', 'label' => __( 'Open Search Console', 'kufi-seo' ), 'external' => true ) );
	} else {
		$push( 'verify', 'none', __( 'Connect Google Search Console', 'kufi-seo' ), __( 'Free reports on clicks, rankings and indexing problems. Verify through your domain’s DNS, or paste an HTML tag code under Settings → Advanced. A DNS TXT record is found by itself; a CNAME record can’t be seen from here, so tell us once you have verified with one.', 'kufi-seo' ), array( 'fix' => 'verified', 'label' => __( 'I verified it in DNS', 'kufi-seo' ) ) );
	}
	if ( kufi_seo_sitemaps_on() ) {
		$push( 'sitemap', 'good', __( 'XML sitemap is live', 'kufi-seo' ), __( 'Submit it once in Google Search Console and Bing Webmaster Tools.', 'kufi-seo' ), array( 'link' => home_url( '/sitemap_index.xml' ), 'label' => __( 'Open sitemap', 'kufi-seo' ), 'external' => true ) );
	}
	usort(
		$c,
		function ( $a, $b ) {
			$o = array(
				'bad'  => 0,
				'ok'   => 1,
				'none' => 2,
				'good' => 3,
			);
			return $o[ $a['status'] ] <=> $o[ $b['status'] ];
		}
	);
	return $c;
}

/**
 * Published, indexable posts without a meta description, and the type with most of them.
 *
 * @return array{count: int, type: string}
 */
function kufi_seo_count_missing_descriptions(): array {
	$total = 0;
	$top   = array( 'page', 0 );
	foreach ( kufi_seo_sitemap_types() as $type ) {
		$q = kufi_seo_query(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'     => '_kufi_seo_desc',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_kufi_seo_noindex',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		$n      = (int) $q->found_posts;
		$total += $n;
		if ( $n > $top[1] ) {
			$top = array( $type, $n );
		}
	}
	return array(
		'count' => $total,
		'type'  => $top[0],
	);
}

/**
 * Distinct 404 addresses seen in the last 7 days, split into links from this site's own
 * pages and everything else; automated scans are left out.
 *
 * @return array{own: int, other: int}
 */
function kufi_seo_recent_404s(): array {
	global $wpdb;
	kufi_seo_resolve_404s();
	$out  = array(
		'own'   => 0,
		'other' => 0,
	);
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT url, referrer FROM {$wpdb->prefix}kufi_seo_404 WHERE last_seen >= %s", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $rows as $r ) {
		if ( ! kufi_seo_is_probe( (string) $r->url, (string) $r->referrer ) ) {
			++$out[ '' !== (string) $r->referrer && kufi_seo_own_link( (string) $r->referrer ) ? 'own' : 'other' ];
		}
	}
	return $out;
}

/**
 * Drop logged 404s that are fixed: the address leads to a page now, or the page of this
 * site that linked to it no longer does. Runs whenever the site check is shown.
 */
function kufi_seo_resolve_404s(): void {
	global $wpdb;
	$table = $wpdb->prefix . 'kufi_seo_404';
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, url, referrer FROM %i WHERE last_seen >= %s ORDER BY hits DESC LIMIT 100', $table, gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$pages = array();
	$fixed = array();
	foreach ( $rows as $r ) {
		$path = (string) strtok( (string) $r->url, '?' );
		if ( url_to_postid( home_url( $path ) ) ) {
			$fixed[] = (int) $r->id;
			continue;
		}
		$ref = (string) $r->referrer;
		if ( '' === $ref || ! kufi_seo_own_link( $ref ) || ( ! isset( $pages[ $ref ] ) && count( $pages ) >= 20 ) ) {
			continue;
		}
		if ( ! isset( $pages[ $ref ] ) ) {
			$res           = wp_safe_remote_get( $ref, array( 'timeout' => 5 ) );
			$pages[ $ref ] = 200 === wp_remote_retrieve_response_code( $res ) ? wp_remote_retrieve_body( $res ) : '';
		}
		$link = '#href=["\'](' . preg_quote( untrailingslashit( home_url() ), '#' ) . ')?' . preg_quote( untrailingslashit( $path ), '#' ) . '/?(["\'?\#])#i';
		if ( '' !== $pages[ $ref ] && ! preg_match( $link, $pages[ $ref ] ) ) {
			$fixed[] = (int) $r->id;
		}
	}
	if ( $fixed ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $fixed ), '%d' ) ) . ')', $table, ...$fixed ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
	}
}

/** Whether the domain, or a parent domain, has a Google verification TXT record. A found record is remembered for a day. */
function kufi_seo_dns_verified(): bool {
	if ( get_transient( 'kufi_seo_dns_verified' ) ) {
		return true;
	}
	$parts = explode( '.', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	while ( count( $parts ) >= 2 && function_exists( 'dns_get_record' ) ) {
		foreach ( (array) @dns_get_record( implode( '.', $parts ), DNS_TXT ) as $r ) { // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- a failed lookup only means "not found".
			if ( str_starts_with( (string) ( $r['txt'] ?? '' ), 'google-site-verification=' ) ) {
				set_transient( 'kufi_seo_dns_verified', 1, DAY_IN_SECONDS );
				return true;
			}
		}
		array_shift( $parts );
	}
	return false;
}

add_action(
	'admin_post_kufi_seo_fix',
	function () {
		check_admin_referer( 'kufi_seo_fix' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t change these settings.', 'kufi-seo' ), 403 );
		}
		$fix = isset( $_POST['fix'] ) ? sanitize_key( wp_unslash( $_POST['fix'] ) ) : '';
		if ( 'public' === $fix ) {
			update_option( 'blog_public', '1' );
		} elseif ( 'permalinks' === $fix ) {
			update_option( 'permalink_structure', '/%postname%/' );
			flush_rewrite_rules( false );
		} elseif ( 'verified' === $fix ) {
			kufi_seo_update( array( 'verify' => array( 'dns' => '1' ) ) );
		}
		wp_safe_redirect( add_query_arg( 'kufi_seo_msg', 'fixed', admin_url( 'admin.php?page=kufi-seo' ) ) );
		exit;
	}
);
