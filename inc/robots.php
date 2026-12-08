<?php
/**
 * robots.txt rules, AI crawler controls and llms.txt.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Known AI crawlers. group: search (fetches pages to answer and cite) or training.
 *
 * @return array<string, array{owner: string, group: string, what: string}>
 */
function kufi_seo_ai_bots(): array {
	return array(
		'OAI-SearchBot'      => array(
			'owner' => 'OpenAI',
			'group' => 'search',
			'what'  => __( 'ChatGPT search results', 'kufi-seo' ),
		),
		'ChatGPT-User'       => array(
			'owner' => 'OpenAI',
			'group' => 'search',
			'what'  => __( 'Pages ChatGPT opens for a user', 'kufi-seo' ),
		),
		'Claude-SearchBot'   => array(
			'owner' => 'Anthropic',
			'group' => 'search',
			'what'  => __( 'Claude search results', 'kufi-seo' ),
		),
		'Claude-User'        => array(
			'owner' => 'Anthropic',
			'group' => 'search',
			'what'  => __( 'Pages Claude opens for a user', 'kufi-seo' ),
		),
		'PerplexityBot'      => array(
			'owner' => 'Perplexity',
			'group' => 'search',
			'what'  => __( 'Perplexity answers', 'kufi-seo' ),
		),
		'Perplexity-User'    => array(
			'owner' => 'Perplexity',
			'group' => 'search',
			'what'  => __( 'Pages Perplexity opens for a user', 'kufi-seo' ),
		),
		'GPTBot'             => array(
			'owner' => 'OpenAI',
			'group' => 'training',
			'what'  => __( 'Training OpenAI models', 'kufi-seo' ),
		),
		'ClaudeBot'          => array(
			'owner' => 'Anthropic',
			'group' => 'training',
			'what'  => __( 'Training Claude models', 'kufi-seo' ),
		),
		'Google-Extended'    => array(
			'owner' => 'Google',
			'group' => 'training',
			'what'  => __( 'Gemini training and grounding (not Google Search)', 'kufi-seo' ),
		),
		'Applebot-Extended'  => array(
			'owner' => 'Apple',
			'group' => 'training',
			'what'  => __( 'Apple Intelligence training (not Siri or Spotlight search)', 'kufi-seo' ),
		),
		'meta-externalagent' => array(
			'owner' => 'Meta',
			'group' => 'training',
			'what'  => __( 'Training Meta AI models', 'kufi-seo' ),
		),
		'Amazonbot'          => array(
			'owner' => 'Amazon',
			'group' => 'training',
			'what'  => __( 'Amazon AI and Alexa answers', 'kufi-seo' ),
		),
		'CCBot'              => array(
			'owner' => 'Common Crawl',
			'group' => 'training',
			'what'  => __( 'Open web archive many AI models train on', 'kufi-seo' ),
		),
		'Bytespider'         => array(
			'owner' => 'ByteDance',
			'group' => 'training',
			'what'  => __( 'Training ByteDance models', 'kufi-seo' ),
		),
	);
}

/**
 * Bots blocked under the current settings.
 *
 * @return string[]
 */
function kufi_seo_blocked_bots(): array {
	$over    = (array) kufi_seo_get( 'ai_bots', array() );
	$blocked = array();
	foreach ( kufi_seo_ai_bots() as $bot => $info ) {
		$choice = (string) ( $over[ $bot ] ?? 'default' );
		$allow  = 'search' === $info['group'] ? (bool) kufi_seo_get( 'ai_search' ) : (bool) kufi_seo_get( 'ai_training' );
		if ( 'block' === $choice || ( 'default' === $choice && ! $allow ) ) {
			$blocked[] = $bot;
		}
	}
	return $blocked;
}

add_filter(
	'robots_txt',
	function ( $output, $public ) {
		if ( ! kufi_seo_front_active() ) {
			return $output;
		}
		$output = rtrim( (string) $output );
		$extra  = trim( (string) kufi_seo_get( 'robots_extra' ) );
		if ( '' !== $extra ) {
			$output .= "\n\n" . $extra;
		}
		if ( $public ) {
			$blocked = kufi_seo_blocked_bots();
			if ( $blocked ) {
				$output .= "\n\n# AI crawlers\nUser-agent: " . implode( "\nUser-agent: ", $blocked ) . "\nDisallow: /";
			}
			if ( kufi_seo_sitemaps_on() ) {
				$output .= "\n\nSitemap: " . home_url( '/sitemap_index.xml' );
			}
		}
		return $output . "\n";
	},
	20,
	2
);

add_action(
	'parse_request',
	function ( WP $wp ) {
		if ( empty( $wp->query_vars['kufi_seo_llms'] ) ) {
			return;
		}
		if ( ! kufi_seo_get( 'llms.enabled' ) || ! kufi_seo_front_active() || kufi_seo_site_hidden() ) {
			status_header( 404 );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			echo 'Not found';
			exit;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );
		echo kufi_seo_llms_txt(); // phpcs:ignore WordPress.Security.EscapeOutput -- plain text document, served as text/plain.
		exit;
	},
	1
);

/** The llms.txt document (Markdown), cached until content changes. */
function kufi_seo_llms_txt(): string {
	$key    = 'kufi_seo_llms_' . md5( (string) get_option( 'kufi_seo_cache_ver', '' ) . home_url() );
	$cached = get_transient( $key );
	if ( is_string( $cached ) && '' !== $cached ) {
		return $cached;
	}
	$clean = fn( $s ) => trim( (string) preg_replace( '/\s+/u', ' ', str_replace( array( '[', ']', '(', ')' ), array( '', '', '', '' ), wp_strip_all_tags( (string) $s ) ) ) );
	$name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$out   = '# ' . $name . "\n\n";
	$tag   = wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
	if ( '' !== $tag ) {
		$out .= '> ' . $clean( $tag ) . "\n\n";
	}
	$intro = trim( (string) kufi_seo_get( 'llms.intro' ) );
	if ( '' !== $intro ) {
		$out .= $intro . "\n\n";
	}
	$limit = (int) kufi_seo_get( 'llms.limit', 50 );
	foreach ( (array) kufi_seo_get( 'llms.post_types', array() ) as $type ) {
		if ( ! in_array( $type, kufi_seo_sitemap_types(), true ) ) {
			continue;
		}
		$obj   = get_post_type_object( $type );
		$args  = array_merge(
			kufi_seo_sitemap_query_args( $type ),
			array(
				'posts_per_page' => $limit,
				'no_found_rows'  => true,
				'orderby'        => 'page' === $type ? array( 'menu_order' => 'ASC', 'title' => 'ASC' ) : array( 'date' => 'DESC' ),
			)
		);
		$posts = kufi_seo_query( $args )->posts;
		$front = 'page' === $type && 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $front ) {
			usort( $posts, fn( $a, $b ) => ( $b->ID === $front ) <=> ( $a->ID === $front ) );
		}
		if ( ! $posts || ! $obj ) {
			continue;
		}
		$out .= '## ' . $obj->labels->name . "\n\n";
		foreach ( $posts as $post ) {
			$ctx   = kufi_seo_post_head( $post );
			$title = $clean( get_the_title( $post ) );
			$line  = '- [' . ( '' !== $title ? $title : $post->ID ) . '](' . (string) get_permalink( $post ) . ')';
			if ( '' !== $ctx['desc'] ) {
				$line .= ': ' . $clean( $ctx['desc'] );
			}
			$out .= $line . "\n";
		}
		$out .= "\n";
	}
	if ( kufi_seo_sitemaps_on() ) {
		$out .= "## Optional\n\n- [" . __( 'XML sitemap', 'kufi-seo' ) . '](' . home_url( '/sitemap_index.xml' ) . ")\n";
	}
	$out = rtrim( $out ) . "\n";
	set_transient( $key, $out, 12 * HOUR_IN_SECONDS );
	return $out;
}
