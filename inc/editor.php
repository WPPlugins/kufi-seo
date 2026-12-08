<?php
/**
 * Editor integration: SEO box on edit screens, list column, term fields.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Config passed to the SEO box script for a post.
 *
 * @param WP_Post $post Post.
 * @return array<string, mixed>
 */
function kufi_seo_box_config( WP_Post $post ): array {
	$type     = kufi_seo_type( $post->post_type );
	$front    = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	$is_front = $front && ( $front === $post->ID || in_array( $front, kufi_seo_translations( $post->ID ), true ) );
	$tpl      = '' !== $type['title'] ? $type['title'] : (string) kufi_seo_get( 'titles.single' );
	if ( $is_front ) {
		$tpl = (string) kufi_seo_get( 'titles.home' );
	}
	$vars     = kufi_seo_vars( array( 'post' => $post, 'no_page' => true ) );
	$featured = (int) get_post_thumbnail_id( $post );
	$default  = kufi_seo_image( (int) kufi_seo_get( 'default_image' ) ) ?? kufi_seo_image( kufi_seo_entity_image_id() );
	$obj      = get_post_type_object( $post->post_type );
	$og       = kufi_seo_image( (int) kufi_seo_meta( $post->ID, 'og_image' ), 'medium_large' );
	$langs    = array();
	foreach ( kufi_seo_translations( $post->ID ) as $code => $id ) {
		if ( $id !== $post->ID && current_user_can( 'read_post', $id ) ) {
			$langs[] = array(
				'id'   => $id,
				'name' => kufi_seo_lang_name( $code ),
			);
		}
	}
	return array(
		'post'     => array(
			'id'        => $post->ID,
			'type'      => $post->post_type,
			'typeLabel' => $obj ? $obj->labels->singular_name : '',
			'title'     => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
			'slug'      => $post->post_name,
			'url'       => $front === $post->ID ? home_url( '/' ) : (string) get_permalink( $post ),
			'status'    => $post->post_status,
			'modified'  => get_post_modified_time( 'U', true, $post ),
			'isFront'   => $is_front,
			'isPost'    => in_array( $type['schema'], array( 'Article', 'BlogPosting', 'NewsArticle' ), true ),
		),
		'meta'     => kufi_seo_post_meta( $post->ID ),
		'tpl'      => array(
			'title' => $tpl,
			'desc'  => (string) $type['desc'],
		),
		'vars'     => array(
			'site'     => $vars['site'],
			'tagline'  => $vars['tagline'],
			'sep'      => $vars['sep'],
			'category' => $vars['category'] ?? '',
			'author'   => $vars['author'] ?? '',
			'date'     => $vars['date'] ?? '',
			'year'     => $vars['year'],
			'type'     => $vars['type'] ?? '',
		),
		'site'     => array(
			'name'    => $vars['site'],
			'home'    => home_url( '/' ),
			'host'    => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'favicon' => (string) get_site_icon_url( 32 ),
			'hidden'  => kufi_seo_site_hidden(),
		),
		'schema'   => array(
			'types'   => kufi_seo_schema_types( $post->post_type ),
			'default' => $type['schema'],
		),
		'images'   => array(
			'og'       => $og ? $og['url'] : '',
			'featured' => $featured ? (string) wp_get_attachment_image_url( $featured, 'medium_large' ) : '',
			'default'  => $default ? $default['url'] : '',
		),
		'typeHidden' => (bool) $type['noindex'],
		'translate'  => apply_filters(
			'kufi_seo_translate',
			array(
				'from'    => $langs,
				'pricing' => 'https://saadcorp.com/kufi/pricing/#seo',
			),
			$post
		),
		'conflict' => kufi_seo_conflict(),
		'rest'     => esc_url_raw( rest_url( 'kufi-seo/v1/' ) ),
		'nonce'    => wp_create_nonce( 'wp_rest' ),
		'settings' => admin_url( 'admin.php?page=kufi-seo-settings&tab=appearance' ),
		'lang'     => get_bloginfo( 'language' ),
		'i18n'     => kufi_seo_box_strings(),
	);
}

/**
 * Strings for the SEO box.
 *
 * @return array<string, string>
 */
function kufi_seo_box_strings(): array {
	return array(
		'seo'            => __( 'SEO', 'kufi-seo' ),
		'panelText'      => __( 'Search title, description, focus keywords, social cards and live checks for this page.', 'kufi-seo' ),
		'panelOpen'      => __( 'Open SEO settings', 'kufi-seo' ),
		'search'         => __( 'Search', 'kufi-seo' ),
		'social'         => __( 'Social', 'kufi-seo' ),
		'advanced'       => __( 'Advanced', 'kufi-seo' ),
		'simple'         => __( 'Simple', 'kufi-seo' ),
		'all'            => __( 'All options', 'kufi-seo' ),
		'score'          => __( 'SEO score', 'kufi-seo' ),
		'keywords'       => __( 'Focus keywords', 'kufi-seo' ),
		'kwHelp'         => __( 'The phrase people would search to find this page. Press Enter to add. The first one is the main keyword; up to five.', 'kufi-seo' ),
		'kwPlaceholder'  => __( 'e.g. wedding photographer berlin', 'kufi-seo' ),
		'remove'         => __( 'Remove', 'kufi-seo' ),
		'preview'        => __( 'Google preview', 'kufi-seo' ),
		'desktop'        => __( 'Desktop', 'kufi-seo' ),
		'mobile'         => __( 'Mobile', 'kufi-seo' ),
		'title'          => __( 'SEO title', 'kufi-seo' ),
		'titleHelp'      => __( 'Leave empty to use the default from settings. Insert:', 'kufi-seo' ),
		'desc'           => __( 'Meta description', 'kufi-seo' ),
		'descHelp'       => __( 'One or two sentences that make people want to click. Leave empty to use the excerpt.', 'kufi-seo' ),
		'descEmpty'      => __( 'No description yet: Google will pick text from the page.', 'kufi-seo' ),
		'tooLong'        => __( 'Too long: it will be cut off', 'kufi-seo' ),
		'tooShort'       => __( 'A bit short', 'kufi-seo' ),
		'good'           => __( 'Good length', 'kufi-seo' ),
		'checks'         => __( 'Checks', 'kufi-seo' ),
		'topFixes'       => __( 'Top fixes', 'kufi-seo' ),
		'showAll'        => __( 'Show all checks', 'kufi-seo' ),
		'allGood'        => __( 'Nothing urgent. Nice work.', 'kufi-seo' ),
		'grpSeo'         => __( 'Search', 'kufi-seo' ),
		'grpRead'        => __( 'Readability', 'kufi-seo' ),
		'grpAi'          => __( 'AI answers', 'kufi-seo' ),
		'ogTitle'        => __( 'Social title', 'kufi-seo' ),
		'ogDesc'         => __( 'Social description', 'kufi-seo' ),
		'ogImage'        => __( 'Social image', 'kufi-seo' ),
		'ogImageHelp'    => __( '1200 × 630 px works everywhere. Without one, the featured image or the default image is used.', 'kufi-seo' ),
		'chooseImage'    => __( 'Choose image', 'kufi-seo' ),
		'useImage'       => __( 'Use this image', 'kufi-seo' ),
		'sameAsSearch'   => __( 'Same as the search title and description unless you fill these in.', 'kufi-seo' ),
		'noindex'        => __( 'Hide from search engines', 'kufi-seo' ),
		'noindexHelp'    => __( 'Adds noindex and leaves the page out of the sitemap. Use for thank-you pages, private landing pages and duplicates.', 'kufi-seo' ),
		'isHidden'       => __( 'This page is hidden from search engines (noindex).', 'kufi-seo' ),
		'nofollow'       => __( 'Don’t follow links on this page', 'kufi-seo' ),
		'canonical'      => __( 'Canonical URL', 'kufi-seo' ),
		'canonicalHelp'  => __( 'Only if this page is a copy of another one. Leave empty otherwise.', 'kufi-seo' ),
		'schemaType'     => __( 'Content type for Google', 'kufi-seo' ),
		'schemaDefault'  => __( 'Default', 'kufi-seo' ),
		'crumb'          => __( 'Breadcrumb title', 'kufi-seo' ),
		'crumbHelp'      => __( 'Shorter name used in breadcrumbs.', 'kufi-seo' ),
		'typeHidden'     => __( 'This content type is hidden from search engines in the settings.', 'kufi-seo' ),
		'siteHidden'     => __( 'The whole site is hidden from search engines (Settings → Reading).', 'kufi-seo' ),
		/* translators: %s: value. */
		'conflict'       => __( '%s is also active and is in charge of SEO output. Import its data under SEO → Tools, then deactivate it.', 'kufi-seo' ),
		'saved'          => __( 'SEO saved', 'kufi-seo' ),
		'saving'         => __( 'Saving…', 'kufi-seo' ),
		'refresh'        => __( 'Re-check', 'kufi-seo' ),
		'trUpsell'       => __( 'Translate SEO between languages automatically with SEO Pro', 'kufi-seo' ),
		/* translators: %s: value. */
		'usedOn'         => __( 'You already target this keyword on: %s. Pick a different main keyword so the pages don’t compete.', 'kufi-seo' ),
		'notUsed'        => __( 'You haven’t used this main keyword before.', 'kufi-seo' ),
		/* translators: %d: number. */
		'chars'          => __( '%d characters', 'kufi-seo' ),
		'c_kw_none'      => __( 'Add a focus keyword to get keyword tips.', 'kufi-seo' ),
		'c_kw_title_ok'  => __( 'The main keyword is in the SEO title.', 'kufi-seo' ),
		'c_kw_title_front' => __( 'The SEO title starts with the main keyword.', 'kufi-seo' ),
		'c_kw_title_bad' => __( 'Put the main keyword in the SEO title, ideally near the start.', 'kufi-seo' ),
		'c_kw_desc_ok'   => __( 'The main keyword is in the meta description.', 'kufi-seo' ),
		'c_kw_desc_bad'  => __( 'Use the main keyword in the meta description.', 'kufi-seo' ),
		'c_kw_slug_ok'   => __( 'The main keyword is in the URL.', 'kufi-seo' ),
		'c_kw_slug_bad'  => __( 'Use the main keyword in the URL slug.', 'kufi-seo' ),
		'c_kw_intro_ok'  => __( 'The main keyword appears in the opening paragraph.', 'kufi-seo' ),
		'c_kw_intro_bad' => __( 'Mention the main keyword in the first paragraph.', 'kufi-seo' ),
		'c_kw_head_ok'   => __( 'A subheading uses the main keyword.', 'kufi-seo' ),
		'c_kw_head_bad'  => __( 'Use the main keyword in at least one subheading (H2 or H3).', 'kufi-seo' ),
		/* translators: %s: value. */
		'c_kw_dens_ok'   => __( 'Keyword density is %s%%: natural.', 'kufi-seo' ),
		/* translators: %d: number. */
		'c_kw_dens_low'  => __( 'The main keyword appears %d time(s). Use it a few more times in natural sentences.', 'kufi-seo' ),
		/* translators: %s: value. */
		'c_kw_dens_high' => __( 'Keyword density is %s%%: that reads as stuffing. Use synonyms instead.', 'kufi-seo' ),
		'c_kw_alt_ok'    => __( 'An image alt text includes the main keyword.', 'kufi-seo' ),
		'c_kw_alt_bad'   => __( 'Describe one image with the main keyword in its alt text.', 'kufi-seo' ),
		'c_kw_more_ok'   => __( 'All other keywords appear in the text.', 'kufi-seo' ),
		/* translators: %s: value. */
		'c_kw_more_bad'  => __( 'Not used in the text yet: %s.', 'kufi-seo' ),
		'c_title_long'   => __( 'The SEO title is too long and will be cut off in results.', 'kufi-seo' ),
		'c_title_short'  => __( 'The SEO title is short. There is room for a few more words.', 'kufi-seo' ),
		'c_title_ok'     => __( 'The SEO title has a good length.', 'kufi-seo' ),
		'c_desc_none'    => __( 'Write a meta description: it is your ad text in search results.', 'kufi-seo' ),
		'c_desc_long'    => __( 'The meta description is too long and will be cut off.', 'kufi-seo' ),
		'c_desc_short'   => __( 'The meta description is short. Aim for 120–155 characters.', 'kufi-seo' ),
		'c_desc_ok'      => __( 'The meta description has a good length.', 'kufi-seo' ),
		/* translators: %d: number. */
		'c_len_ok'       => __( '%d words: enough to cover the topic.', 'kufi-seo' ),
		/* translators: %d: number. */
		'c_len_low'      => __( '%d words. Pages that rank usually go deeper; add detail, examples or answers to common questions.', 'kufi-seo' ),
		/* translators: %d: number. */
		'c_len_bad'      => __( 'Only %d word(s). Search engines see little to rank here.', 'kufi-seo' ),
		'c_int_ok'       => __( 'Links to other pages on your site.', 'kufi-seo' ),
		'c_int_bad'      => __( 'Add a link to a related page on your site.', 'kufi-seo' ),
		'c_ext_ok'       => __( 'Links to an outside source.', 'kufi-seo' ),
		'c_ext_bad'      => __( 'Consider linking to a trusted outside source.', 'kufi-seo' ),
		'c_img_none'     => __( 'Add at least one image.', 'kufi-seo' ),
		/* translators: %d: number. */
		'c_img_alt'      => __( '%d image(s) have no alt text. Describe them for search and screen readers.', 'kufi-seo' ),
		'c_img_ok'       => __( 'Images have alt text.', 'kufi-seo' ),
		/* translators: %d: number. */
		'c_h1_many'      => __( 'There are %d H1 headings. Keep one H1 for the main title.', 'kufi-seo' ),
		'c_h1_none'      => __( 'Add one H1 heading for the main title.', 'kufi-seo' ),
		'c_h1_ok'        => __( 'One main H1 heading.', 'kufi-seo' ),
		'c_sent_ok'      => __( 'Sentences are easy to follow.', 'kufi-seo' ),
		/* translators: %d: number. */
		'c_sent_bad'     => __( '%d%% of sentences are over 20 words. Split some up.', 'kufi-seo' ),
		'c_para_ok'      => __( 'Paragraphs are a comfortable length.', 'kufi-seo' ),
		/* translators: %d: number. */
		'c_para_bad'     => __( '%d paragraph(s) are over 150 words. Break them up.', 'kufi-seo' ),
		'c_sub_ok'       => __( 'Text is broken up with subheadings.', 'kufi-seo' ),
		'c_sub_bad'      => __( 'Long stretches of text without a subheading. Add H2 or H3 headings.', 'kufi-seo' ),
		'c_ans_ok'       => __( 'Opens with a short, direct answer that AI tools can quote.', 'kufi-seo' ),
		'c_ans_bad'      => __( 'Start with a one- or two-sentence summary that answers the main question directly.', 'kufi-seo' ),
		'c_q_ok'         => __( 'Has headings phrased as questions people ask.', 'kufi-seo' ),
		'c_q_bad'        => __( 'Phrase a heading or two as the questions people ask (or add an FAQ accordion).', 'kufi-seo' ),
		'c_list_ok'      => __( 'Uses lists or tables: easy to scan and extract.', 'kufi-seo' ),
		'c_list_bad'     => __( 'Add a list or table for steps, features or comparisons.', 'kufi-seo' ),
		'c_fresh_ok'     => __( 'Updated within the last year.', 'kufi-seo' ),
		'c_fresh_bad'    => __( 'Not updated for over a year. Refresh facts and dates.', 'kufi-seo' ),
	);
}

add_action(
	'add_meta_boxes',
	function ( $post_type ) {
		if ( ! array_key_exists( $post_type, kufi_seo_post_types() ) || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		add_meta_box( 'kufi-seo-box', __( 'SEO', 'kufi-seo' ), 'kufi_seo_render_box', $post_type, 'normal', 'high', array( '__back_compat_meta_box' => true ) );
	}
);

/**
 * Meta box markup. The script fills it in.
 *
 * @param WP_Post $post Post.
 */
function kufi_seo_render_box( WP_Post $post ): void {
	wp_nonce_field( 'kufi_seo_box', 'kufi_seo_box_nonce' );
	echo '<div class="kufi-seo-app" id="kufi-seo-app" data-mode="wp"><p class="kufi-seo-loading">' . esc_html__( 'Loading…', 'kufi-seo' ) . '</p></div><div id="kufi-seo-fields"></div>';
}

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$post = get_post();
		if ( ! $post instanceof WP_Post || ! array_key_exists( $post->post_type, kufi_seo_post_types() ) ) {
			return;
		}
		wp_enqueue_media( array( 'post' => $post->ID ) );
		kufi_seo_enqueue_box();
		$screen = get_current_screen();
		$deps   = array( 'kufi-seo-box' );
		if ( $screen && $screen->is_block_editor() ) {
			$deps = array_merge( $deps, array( 'wp-plugins', 'wp-element', 'wp-data', 'wp-edit-post', 'wp-editor' ) );
		}
		wp_enqueue_script( 'kufi-seo-wp', KUFI_SEO_URL . 'assets/wp-editor.js', $deps, kufi_seo_asset_ver( 'wp-editor.js' ), true );
		wp_add_inline_script( 'kufi-seo-box', 'window.KUFI_SEO_CONFIG = ' . wp_json_encode( kufi_seo_box_config( $post ) ) . ';', 'before' );
	}
);

/** Register and enqueue the shared box assets. */
function kufi_seo_enqueue_box(): void {
	wp_enqueue_style( 'kufi-seo-box', KUFI_SEO_URL . 'assets/box.css', array(), kufi_seo_asset_ver( 'box.css' ) );
	wp_enqueue_script( 'kufi-seo-analysis', KUFI_SEO_URL . 'assets/analysis.js', array(), kufi_seo_asset_ver( 'analysis.js' ), true );
	wp_enqueue_script( 'kufi-seo-box', KUFI_SEO_URL . 'assets/box.js', array( 'kufi-seo-analysis' ), kufi_seo_asset_ver( 'box.js' ), true );
}

/**
 * Cache-busting version for a plugin asset.
 *
 * @param string $file File in assets/.
 */
function kufi_seo_asset_ver( string $file ): string {
	$path = KUFI_SEO_DIR . '/assets/' . $file;
	return KUFI_SEO_VERSION . '.' . ( is_readable( $path ) ? (string) filemtime( $path ) : '0' );
}

add_action(
	'save_post',
	function ( $post_id ) {
		if ( ! isset( $_POST['kufi_seo_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kufi_seo_box_nonce'] ) ), 'kufi_seo_box' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$data = isset( $_POST['kufi-seo'] ) && is_array( $_POST['kufi-seo'] ) ? wp_unslash( $_POST['kufi-seo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field goes through kufi_seo_sanitize_field().
		if ( $data ) {
			kufi_seo_save_post_meta( (int) $post_id, array_map( fn( $v ) => is_scalar( $v ) ? (string) $v : '', $data ) );
		}
	}
);

add_action(
	'admin_init',
	function () {
		foreach ( array_keys( kufi_seo_post_types() ) as $type ) {
			add_filter( "manage_{$type}_posts_columns", 'kufi_seo_add_column' );
			add_action( "manage_{$type}_posts_custom_column", 'kufi_seo_render_column', 10, 2 );
		}
		foreach ( array_keys( kufi_seo_taxonomies() ) as $tax ) {
			add_action( "{$tax}_edit_form_fields", 'kufi_seo_term_fields_html', 20 );
			add_action( "edited_{$tax}", 'kufi_seo_save_term_fields' );
		}
	}
);

/**
 * Add the SEO column.
 *
 * @param array<string, string> $cols Columns.
 * @return array<string, string>
 */
function kufi_seo_add_column( array $cols ): array {
	$out = array();
	foreach ( $cols as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'title' === $k ) {
			$out['kufi-seo'] = __( 'SEO', 'kufi-seo' );
		}
	}
	if ( ! isset( $out['kufi-seo'] ) ) {
		$out['kufi-seo'] = __( 'SEO', 'kufi-seo' );
	}
	return $out;
}

/**
 * Render the SEO column.
 *
 * @param string $col     Column.
 * @param int    $post_id Post ID.
 */
function kufi_seo_render_column( string $col, int $post_id ): void {
	if ( 'kufi-seo' !== $col ) {
		return;
	}
	$post  = get_post( $post_id );
	$meta  = kufi_seo_post_meta( $post_id );
	$score = (int) $meta['score'];
	if ( $post && kufi_seo_post_noindex( $post ) ) {
		echo '<span class="kufi-seo-pill kufi-seo-pill--muted">' . esc_html__( 'Hidden', 'kufi-seo' ) . '</span>';
		return;
	}
	if ( $score > 0 ) {
		$cls = $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'bad' );
		echo '<span class="kufi-seo-pill kufi-seo-pill--' . esc_attr( $cls ) . '" title="' . esc_attr__( 'SEO score', 'kufi-seo' ) . '">' . esc_html( (string) $score ) . '</span>';
	} else {
		echo '<span class="kufi-seo-pill kufi-seo-pill--muted" data-kufi-seo-score="' . esc_attr( (string) $post_id ) . '">–</span>';
	}
	if ( '' !== $meta['keywords'] ) {
		echo ' <span class="kufi-seo-kw">' . esc_html( explode( ',', (string) $meta['keywords'] )[0] ) . '</span>';
	}
	if ( '' === $meta['desc'] ) {
		echo '<br><span class="kufi-seo-kw kufi-seo-kw--warn">' . esc_html__( 'No description', 'kufi-seo' ) . '</span>';
	}
}

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		$screen = get_current_screen();
		if ( 'edit.php' !== $hook || ! $screen || ! array_key_exists( $screen->post_type, kufi_seo_post_types() ) ) {
			return;
		}
		kufi_seo_enqueue_box();
		wp_enqueue_style( 'kufi-seo-list', KUFI_SEO_URL . 'assets/list.css', array(), kufi_seo_asset_ver( 'list.css' ) );
		wp_enqueue_script( 'kufi-seo-list', KUFI_SEO_URL . 'assets/list.js', array( 'kufi-seo-box' ), kufi_seo_asset_ver( 'list.js' ), true );
		wp_add_inline_script( 'kufi-seo-list', 'window.KUFI_SEO_LIST = ' . wp_json_encode( array( 'rest' => esc_url_raw( rest_url( 'kufi-seo/v1/' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ) ) ) . ';', 'before' );
	}
);

/**
 * Term edit screen fields.
 *
 * @param WP_Term $term Term.
 */
function kufi_seo_term_fields_html( WP_Term $term ): void {
	$m = kufi_seo_term_meta( $term->term_id );
	wp_nonce_field( 'kufi_seo_term', 'kufi_seo_term_nonce' );
	wp_enqueue_media();
	?>
	<tr class="form-field"><th colspan="2"><h2 style="margin:16px 0 0"><?php esc_html_e( 'SEO', 'kufi-seo' ); ?></h2></th></tr>
	<tr class="form-field">
		<th scope="row"><label for="kufi-seo-term-title"><?php esc_html_e( 'SEO title', 'kufi-seo' ); ?></label></th>
		<td><input id="kufi-seo-term-title" name="kufi_seo_term[title]" type="text" value="<?php echo esc_attr( (string) $m['title'] ); ?>" placeholder="<?php echo esc_attr( kufi_seo_fill( '' !== kufi_seo_tax( $term->taxonomy )['title'] ? kufi_seo_tax( $term->taxonomy )['title'] : (string) kufi_seo_get( 'titles.term' ), kufi_seo_vars( array( 'term' => $term, 'no_page' => true ) ) ) ); ?>"></td>
	</tr>
	<tr class="form-field">
		<th scope="row"><label for="kufi-seo-term-desc"><?php esc_html_e( 'Meta description', 'kufi-seo' ); ?></label></th>
		<td><textarea id="kufi-seo-term-desc" name="kufi_seo_term[desc]" rows="3"><?php echo esc_textarea( (string) $m['desc'] ); ?></textarea><p class="description"><?php esc_html_e( 'Leave empty to use the description above.', 'kufi-seo' ); ?></p></td>
	</tr>
	<tr class="form-field">
		<th scope="row"><?php esc_html_e( 'Search engines', 'kufi-seo' ); ?></th>
		<td><label><input name="kufi_seo_term[noindex]" type="checkbox" value="1" <?php checked( '1', (string) $m['noindex'] ); ?>> <?php esc_html_e( 'Hide this archive from search engines', 'kufi-seo' ); ?></label></td>
	</tr>
	<tr class="form-field">
		<th scope="row"><?php esc_html_e( 'Social image', 'kufi-seo' ); ?></th>
		<td><?php kufi_seo_media_field( 'kufi_seo_term[og_image]', (int) $m['og_image'] ); ?></td>
	</tr>
	<?php
}

/**
 * Save term fields.
 *
 * @param int $term_id Term ID.
 */
function kufi_seo_save_term_fields( int $term_id ): void {
	if ( ! isset( $_POST['kufi_seo_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kufi_seo_term_nonce'] ) ), 'kufi_seo_term' ) || ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}
	$data = isset( $_POST['kufi_seo_term'] ) && is_array( $_POST['kufi_seo_term'] ) ? wp_unslash( $_POST['kufi_seo_term'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field.
	$data = array_map( fn( $v ) => is_scalar( $v ) ? (string) $v : '', $data );
	$data += array( 'noindex' => '' );
	kufi_seo_save_term_meta( $term_id, $data );
}

/**
 * Image picker field (hidden ID input, preview and buttons).
 *
 * @param string $name  Input name.
 * @param int    $value Attachment ID.
 */
function kufi_seo_media_field( string $name, int $value ): void {
	$url = $value ? (string) wp_get_attachment_image_url( $value, 'medium' ) : '';
	?>
	<div class="kufi-seo-media" data-kufi-seo-media>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ? (string) $value : '' ); ?>">
		<img src="<?php echo esc_url( $url ); ?>" alt="" style="max-width:240px;height:auto;border-radius:6px;display:<?php echo $url ? 'block' : 'none'; ?>;margin-bottom:8px">
		<button type="button" class="button" data-kufi-seo-pick><?php esc_html_e( 'Choose image', 'kufi-seo' ); ?></button>
		<button type="button" class="button-link" data-kufi-seo-clear style="margin-left:8px;display:<?php echo $value ? 'inline' : 'none'; ?>"><?php esc_html_e( 'Remove', 'kufi-seo' ); ?></button>
	</div>
	<?php
	kufi_seo_media_script();
}

/** Small script for image picker fields, printed once. */
function kufi_seo_media_script(): void {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	wp_enqueue_script( 'kufi-seo-media', KUFI_SEO_URL . 'assets/media.js', array( 'jquery' ), kufi_seo_asset_ver( 'media.js' ), true );
	wp_localize_script(
		'kufi-seo-media',
		'KUFI_SEO_MEDIA',
		array(
			'title'  => __( 'Choose image', 'kufi-seo' ),
			'button' => __( 'Use this image', 'kufi-seo' ),
		)
	);
}
