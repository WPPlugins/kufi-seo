<?php
/**
 * Settings, defaults and site-type presets.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default settings.
 *
 * @return array<string, mixed>
 */
function kufi_seo_defaults(): array {
	return array(
		'preset'          => '',
		'sep'             => '–',
		'entity'          => 'organization',
		'org_name'        => '',
		'org_logo'        => 0,
		'person_name'     => '',
		'person_image'    => 0,
		'default_image'   => 0,
		'social'          => array(
			'facebook'  => '',
			'x'         => '',
			'instagram' => '',
			'linkedin'  => '',
			'youtube'   => '',
			'tiktok'    => '',
			'other'     => '',
		),
		'local'           => array(
			'enabled'     => 0,
			'type'        => 'LocalBusiness',
			'street'      => '',
			'city'        => '',
			'region'      => '',
			'postal'      => '',
			'country'     => '',
			'phone'       => '',
			'email'       => '',
			'price_range' => '',
			'hours'       => '',
			'lat'         => '',
			'lng'         => '',
		),
		'titles'          => array(
			'home'        => '{site} {page} {sep} {tagline}',
			'home_desc'   => '',
			'single'      => '{title} {page} {sep} {site}',
			'term'        => '{term} {page} {sep} {site}',
			'author'      => '{author} {page} {sep} {site}',
			'date'        => '{date} {page} {sep} {site}',
			'archive'     => '{type} {page} {sep} {site}',
			'search'      => '',
			'not_found'   => '',
		),
		'types'           => array(),
		'taxonomies'      => array(),
		'noindex'         => array(
			'author'     => 0,
			'date'       => 1,
			'attachment' => 1,
			'paged'      => 0,
		),
		'sitemap'         => array(
			'enabled'    => 1,
			'images'     => 1,
			'authors'    => 0,
			'exclude'    => '',
			'post_types' => array(),
			'taxonomies' => array(),
		),
		'robots_extra'    => '',
		'ai_search'       => 1,
		'ai_training'     => 1,
		'ai_bots'         => array(),
		'llms'            => array(
			'enabled'    => 1,
			'intro'      => '',
			'post_types' => array( 'page', 'post', 'product' ),
			'limit'      => 50,
		),
		'indexnow'        => 0,
		'indexnow_key'    => '',
		'verify'          => array(
			'google'    => '',
			'bing'      => '',
			'yandex'    => '',
			'baidu'     => '',
			'pinterest' => '',
			'dns'       => '',
		),
		'redirect_slugs'  => 1,
		'log_404'         => 1,
		'log_days'        => 30,
		'attachment_page' => 1,
		'crumbs'          => array(
			'home' => '',
			'sep'  => '›',
		),
		'uninstall_purge' => 0,
	);
}

/**
 * Per post type defaults.
 *
 * @param string $type Post type.
 * @return array<string, mixed>
 */
function kufi_seo_type_defaults( string $type ): array {
	$schema = 'post' === $type ? 'BlogPosting' : ( 'product' === $type ? 'Product' : 'WebPage' );
	return array(
		'title'   => '',
		'desc'    => '',
		'noindex' => 0,
		'schema'  => $schema,
	);
}

/**
 * Per taxonomy defaults.
 *
 * @param string $tax Taxonomy.
 * @return array<string, mixed>
 */
function kufi_seo_tax_defaults( string $tax ): array {
	return array(
		'title'   => '',
		'desc'    => '{term_desc}',
		'noindex' => in_array( $tax, array( 'post_tag', 'product_tag', 'post_format' ), true ) ? 1 : 0,
	);
}

/**
 * All settings merged over defaults.
 *
 * @param bool $reset Drop the cached copy (after a save).
 * @return array<string, mixed>
 */
function kufi_seo_settings( bool $reset = false ): array {
	static $cache = null;
	if ( null !== $cache && ! $reset ) {
		return $cache;
	}
	$saved = get_option( 'kufi_seo_settings', array() );
	$cache = kufi_seo_merge( kufi_seo_defaults(), is_array( $saved ) ? $saved : array() );
	return $cache;
}

/**
 * One setting, with dot paths for nested values ("local.city").
 *
 * @param string $path    Key or dot path.
 * @param mixed  $default Fallback.
 * @return mixed
 */
function kufi_seo_get( string $path, $default = null ) {
	$value = kufi_seo_settings();
	foreach ( explode( '.', $path ) as $key ) {
		if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
			return $default;
		}
		$value = $value[ $key ];
	}
	return $value;
}

/**
 * Settings for one post type.
 *
 * @param string $type Post type.
 * @return array<string, mixed>
 */
function kufi_seo_type( string $type ): array {
	$saved = kufi_seo_get( 'types.' . $type, array() );
	return array_merge( kufi_seo_type_defaults( $type ), is_array( $saved ) ? $saved : array() );
}

/**
 * Settings for one taxonomy.
 *
 * @param string $tax Taxonomy.
 * @return array<string, mixed>
 */
function kufi_seo_tax( string $tax ): array {
	$saved = kufi_seo_get( 'taxonomies.' . $tax, array() );
	return array_merge( kufi_seo_tax_defaults( $tax ), is_array( $saved ) ? $saved : array() );
}

/**
 * Recursive merge where saved scalars replace defaults and lists replace lists.
 *
 * @param array<string, mixed> $base  Defaults.
 * @param array<string, mixed> $saved Saved values.
 * @return array<string, mixed>
 */
function kufi_seo_merge( array $base, array $saved ): array {
	foreach ( $saved as $k => $v ) {
		if ( is_array( $v ) && ! array_is_list( $v ) && isset( $base[ $k ] ) && is_array( $base[ $k ] ) ) {
			$base[ $k ] = kufi_seo_merge( $base[ $k ], $v );
		} else {
			$base[ $k ] = $v;
		}
	}
	return $base;
}

/**
 * Save a partial settings array (merged into what's stored).
 *
 * @param array<string, mixed> $changes Values to store.
 */
function kufi_seo_update( array $changes ): void {
	$saved = get_option( 'kufi_seo_settings', array() );
	$saved = kufi_seo_merge( is_array( $saved ) ? $saved : array(), $changes );
	update_option( 'kufi_seo_settings', $saved );
	kufi_seo_settings( true );
	kufi_seo_bump_cache();
	do_action( 'kufi_seo_settings_changed' );
}

/** Invalidate cached sitemaps and redirect maps. */
function kufi_seo_bump_cache(): void {
	update_option( 'kufi_seo_cache_ver', (string) time() . wp_rand( 100, 999 ), false );
}

/**
 * Site-type presets shown in the setup.
 *
 * @return array<string, array<string, string>>
 */
function kufi_seo_presets(): array {
	return array(
		'blog'      => array(
			'label' => __( 'Blog or magazine', 'kufi-seo' ),
			'desc'  => __( 'Articles first. Categories indexed, tags and dates kept out of search.', 'kufi-seo' ),
			'icon'  => 'M4 5h16M4 10h16M4 15h10M4 20h7',
		),
		'business'  => array(
			'label' => __( 'Local business', 'kufi-seo' ),
			'desc'  => __( 'Address, opening hours and map pin for Google, plus a clean services site.', 'kufi-seo' ),
			'icon'  => 'M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
		),
		'shop'      => array(
			'label' => __( 'Online shop', 'kufi-seo' ),
			'desc'  => __( 'Product rich results with price and stock, categories indexed, filters kept out.', 'kufi-seo' ),
			'icon'  => 'M5 7h14l-1.5 11h-11zM9 7a3 3 0 0 1 6 0',
		),
		'agency'    => array(
			'label' => __( 'Agency or portfolio', 'kufi-seo' ),
			'desc'  => __( 'Company profile, services and work. Author and date archives stay out of search.', 'kufi-seo' ),
			'icon'  => 'M4 8h16v11H4zM9 8V5h6v3',
		),
		'saas'      => array(
			'label' => __( 'Product or SaaS', 'kufi-seo' ),
			'desc'  => __( 'Landing pages, docs and a blog under one organization profile.', 'kufi-seo' ),
			'icon'  => 'M4 5h16v11H4zM8 20h8M12 16v4',
		),
		'personal'  => array(
			'label' => __( 'Personal site', 'kufi-seo' ),
			'desc'  => __( 'Your name as the site owner, with your profiles linked for Google.', 'kufi-seo' ),
			'icon'  => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
		),
	);
}

/**
 * Apply a site-type preset. Only touches the settings the preset is about, so
 * values typed in by hand (names, logos, profiles) stay.
 *
 * @param string $preset Preset key.
 */
function kufi_seo_apply_preset( string $preset ): bool {
	if ( ! isset( kufi_seo_presets()[ $preset ] ) ) {
		return false;
	}
	$name = get_bloginfo( 'name' );
	$c    = array(
		'preset'     => $preset,
		'noindex'    => array(
			'date'       => 1,
			'attachment' => 1,
			'author'     => in_array( $preset, array( 'blog', 'personal' ), true ) ? 0 : 1,
		),
		'local'      => array( 'enabled' => 'business' === $preset ? 1 : 0 ),
		'entity'     => 'personal' === $preset ? 'person' : 'organization',
		'taxonomies' => array(
			'post_tag'    => array( 'noindex' => 1 ),
			'category'    => array( 'noindex' => 0 ),
			'product_tag' => array( 'noindex' => 1 ),
			'product_cat' => array( 'noindex' => 0 ),
		),
		'types'      => array(
			'post' => array( 'schema' => 'blog' === $preset ? 'BlogPosting' : 'Article' ),
		),
		'sitemap'    => array( 'authors' => 'blog' === $preset ? 1 : 0 ),
	);
	if ( 'personal' === $preset && '' === (string) kufi_seo_get( 'person_name' ) ) {
		$user                = wp_get_current_user();
		$c['person_name']    = $user->exists() ? $user->display_name : $name;
	} elseif ( '' === (string) kufi_seo_get( 'org_name' ) ) {
		$c['org_name'] = $name;
	}
	if ( ! kufi_seo_get( 'org_logo' ) && get_theme_mod( 'custom_logo' ) ) {
		$c['org_logo'] = (int) get_theme_mod( 'custom_logo' );
	}
	kufi_seo_update( $c );
	return true;
}

/**
 * Sanitize a full settings form submission against the defaults' shape.
 *
 * @param array<string, mixed> $in Raw input (unslashed).
 * @return array<string, mixed>
 */
function kufi_seo_sanitize( array $in ): array {
	$out  = array();
	$text = array( 'sep', 'org_name', 'person_name', 'preset' );
	foreach ( $text as $k ) {
		if ( isset( $in[ $k ] ) ) {
			$out[ $k ] = sanitize_text_field( (string) $in[ $k ] );
		}
	}
	foreach ( array( 'org_logo', 'person_image', 'default_image', 'log_days' ) as $k ) {
		if ( isset( $in[ $k ] ) ) {
			$out[ $k ] = absint( $in[ $k ] );
		}
	}
	if ( isset( $out['log_days'] ) ) {
		$out['log_days'] = max( 1, min( 365, $out['log_days'] ) );
	}
	foreach ( array( 'ai_search', 'ai_training', 'indexnow', 'redirect_slugs', 'log_404', 'attachment_page', 'uninstall_purge' ) as $k ) {
		if ( array_key_exists( $k, $in ) ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
	}
	if ( isset( $in['entity'] ) ) {
		$out['entity'] = 'person' === $in['entity'] ? 'person' : 'organization';
	}
	if ( isset( $in['robots_extra'] ) ) {
		$out['robots_extra'] = kufi_seo_clean_robots_rules( (string) $in['robots_extra'] );
	}
	if ( isset( $in['social'] ) && is_array( $in['social'] ) ) {
		foreach ( array( 'facebook', 'instagram', 'linkedin', 'youtube', 'tiktok' ) as $k ) {
			$out['social'][ $k ] = esc_url_raw( trim( (string) ( $in['social'][ $k ] ?? '' ) ) );
		}
		$out['social']['x']     = ltrim( sanitize_text_field( (string) ( $in['social']['x'] ?? '' ) ), '@' );
		$other                  = (array) preg_split( '/\R/u', (string) ( $in['social']['other'] ?? '' ) );
		$out['social']['other'] = implode( "\n", array_filter( array_map( fn( $u ) => esc_url_raw( trim( $u ) ), (array) $other ) ) );
	}
	if ( isset( $in['local'] ) && is_array( $in['local'] ) ) {
		$l            = $in['local'];
		$out['local'] = array(
			'enabled'     => empty( $l['enabled'] ) ? 0 : 1,
			'type'        => array_key_exists( (string) ( $l['type'] ?? '' ), kufi_seo_local_types() ) ? (string) $l['type'] : 'LocalBusiness',
			'email'       => sanitize_email( (string) ( $l['email'] ?? '' ) ),
			'hours'       => sanitize_textarea_field( (string) ( $l['hours'] ?? '' ) ),
			'lat'         => is_numeric( $l['lat'] ?? '' ) ? (string) (float) $l['lat'] : '',
			'lng'         => is_numeric( $l['lng'] ?? '' ) ? (string) (float) $l['lng'] : '',
		);
		foreach ( array( 'street', 'city', 'region', 'postal', 'country', 'phone', 'price_range' ) as $k ) {
			$out['local'][ $k ] = sanitize_text_field( (string) ( $l[ $k ] ?? '' ) );
		}
	}
	if ( isset( $in['titles'] ) && is_array( $in['titles'] ) ) {
		foreach ( array_keys( kufi_seo_defaults()['titles'] ) as $k ) {
			if ( isset( $in['titles'][ $k ] ) ) {
				$out['titles'][ $k ] = sanitize_text_field( (string) $in['titles'][ $k ] );
			}
		}
	}
	if ( isset( $in['types'] ) && is_array( $in['types'] ) ) {
		foreach ( $in['types'] as $type => $v ) {
			if ( ! post_type_exists( (string) $type ) || ! is_array( $v ) ) {
				continue;
			}
			$out['types'][ $type ] = array(
				'title'   => sanitize_text_field( (string) ( $v['title'] ?? '' ) ),
				'desc'    => sanitize_text_field( (string) ( $v['desc'] ?? '' ) ),
				'noindex' => empty( $v['noindex'] ) ? 0 : 1,
				'schema'  => array_key_exists( (string) ( $v['schema'] ?? '' ), kufi_seo_schema_types( (string) $type ) ) ? (string) $v['schema'] : kufi_seo_type_defaults( (string) $type )['schema'],
			);
		}
	}
	if ( isset( $in['taxonomies'] ) && is_array( $in['taxonomies'] ) ) {
		foreach ( $in['taxonomies'] as $tax => $v ) {
			if ( ! taxonomy_exists( (string) $tax ) || ! is_array( $v ) ) {
				continue;
			}
			$out['taxonomies'][ $tax ] = array(
				'title'   => sanitize_text_field( (string) ( $v['title'] ?? '' ) ),
				'desc'    => sanitize_text_field( (string) ( $v['desc'] ?? '' ) ),
				'noindex' => empty( $v['noindex'] ) ? 0 : 1,
			);
		}
	}
	if ( isset( $in['noindex'] ) && is_array( $in['noindex'] ) ) {
		foreach ( array_keys( kufi_seo_defaults()['noindex'] ) as $k ) {
			$out['noindex'][ $k ] = empty( $in['noindex'][ $k ] ) ? 0 : 1;
		}
	}
	if ( isset( $in['sitemap'] ) && is_array( $in['sitemap'] ) ) {
		$sm             = $in['sitemap'];
		$out['sitemap'] = array(
			'enabled'    => empty( $sm['enabled'] ) ? 0 : 1,
			'images'     => empty( $sm['images'] ) ? 0 : 1,
			'authors'    => empty( $sm['authors'] ) ? 0 : 1,
			'exclude'    => implode( ',', array_filter( array_map( 'absint', explode( ',', (string) ( $sm['exclude'] ?? '' ) ) ) ) ),
			'post_types' => array_values( array_filter( array_map( 'sanitize_key', (array) ( $sm['post_types'] ?? array() ) ), 'post_type_exists' ) ),
			'taxonomies' => array_values( array_filter( array_map( 'sanitize_key', (array) ( $sm['taxonomies'] ?? array() ) ), 'taxonomy_exists' ) ),
		);
	}
	if ( isset( $in['ai_bots'] ) && is_array( $in['ai_bots'] ) ) {
		$out['ai_bots'] = array();
		foreach ( kufi_seo_ai_bots() as $bot => $info ) {
			$v                      = (string) ( $in['ai_bots'][ $bot ] ?? '' );
			$out['ai_bots'][ $bot ] = in_array( $v, array( 'allow', 'block' ), true ) ? $v : 'default';
		}
	}
	if ( isset( $in['llms'] ) && is_array( $in['llms'] ) ) {
		$out['llms'] = array(
			'enabled'    => empty( $in['llms']['enabled'] ) ? 0 : 1,
			'intro'      => sanitize_textarea_field( (string) ( $in['llms']['intro'] ?? '' ) ),
			'post_types' => array_values( array_filter( array_map( 'sanitize_key', (array) ( $in['llms']['post_types'] ?? array() ) ), 'post_type_exists' ) ),
			'limit'      => max( 5, min( 500, absint( $in['llms']['limit'] ?? 50 ) ) ),
		);
	}
	if ( isset( $in['verify'] ) && is_array( $in['verify'] ) ) {
		foreach ( array_keys( kufi_seo_defaults()['verify'] ) as $k ) {
			$out['verify'][ $k ] = kufi_seo_clean_verify( (string) ( $in['verify'][ $k ] ?? '' ) );
		}
	}
	if ( isset( $in['crumbs'] ) && is_array( $in['crumbs'] ) ) {
		$out['crumbs'] = array(
			'home' => sanitize_text_field( (string) ( $in['crumbs']['home'] ?? '' ) ),
			'sep'  => mb_substr( sanitize_text_field( (string) ( $in['crumbs']['sep'] ?? '›' ) ), 0, 3 ),
		);
	}
	return $out;
}

/**
 * Accept a verification code or the whole meta tag someone pasted.
 *
 * @param string $value Input.
 */
function kufi_seo_clean_verify( string $value ): string {
	$value = trim( $value );
	if ( preg_match( '/content=["\']([^"\']+)["\']/i', $value, $m ) ) {
		$value = $m[1];
	}
	return preg_replace( '/[^A-Za-z0-9_\-=.:]/', '', $value ) ?? '';
}

/**
 * Local business subtypes offered in settings.
 *
 * @return array<string, string>
 */
function kufi_seo_local_types(): array {
	return array(
		'LocalBusiness'           => __( 'Local business (general)', 'kufi-seo' ),
		'ProfessionalService'     => __( 'Professional service', 'kufi-seo' ),
		'Restaurant'              => __( 'Restaurant', 'kufi-seo' ),
		'CafeOrCoffeeShop'        => __( 'Café', 'kufi-seo' ),
		'Store'                   => __( 'Store', 'kufi-seo' ),
		'MedicalClinic'           => __( 'Medical clinic', 'kufi-seo' ),
		'Dentist'                 => __( 'Dentist', 'kufi-seo' ),
		'LegalService'            => __( 'Legal service', 'kufi-seo' ),
		'AccountingService'       => __( 'Accounting service', 'kufi-seo' ),
		'RealEstateAgent'         => __( 'Real estate agent', 'kufi-seo' ),
		'HomeAndConstructionBusiness' => __( 'Home and construction', 'kufi-seo' ),
		'AutomotiveBusiness'      => __( 'Automotive', 'kufi-seo' ),
		'BeautySalon'             => __( 'Beauty salon', 'kufi-seo' ),
		'HealthAndBeautyBusiness' => __( 'Health and beauty', 'kufi-seo' ),
		'SportsActivityLocation'  => __( 'Gym or sports', 'kufi-seo' ),
		'LodgingBusiness'         => __( 'Hotel or lodging', 'kufi-seo' ),
		'EducationalOrganization' => __( 'School or training', 'kufi-seo' ),
	);
}

/**
 * Schema types offered per post type.
 *
 * @param string $type Post type.
 * @return array<string, string>
 */
function kufi_seo_schema_types( string $type = '' ): array {
	$list = array(
		'WebPage'     => __( 'Web page', 'kufi-seo' ),
		'Article'     => __( 'Article', 'kufi-seo' ),
		'BlogPosting' => __( 'Blog post', 'kufi-seo' ),
		'NewsArticle' => __( 'News article', 'kufi-seo' ),
		'AboutPage'   => __( 'About page', 'kufi-seo' ),
		'ContactPage' => __( 'Contact page', 'kufi-seo' ),
		'none'        => __( 'None', 'kufi-seo' ),
	);
	if ( 'product' === $type ) {
		$list = array( 'Product' => __( 'Product', 'kufi-seo' ) ) + $list;
	}
	return $list;
}
