<?php
/**
 * Admin screens: dashboard, settings, redirects, tools.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

// Every Kufi product shares one top-level menu; the first to load registers it.
add_action(
	'admin_menu',
	function () {
		if ( empty( $GLOBALS['admin_page_hooks']['kufi'] ) ) {
			add_menu_page( 'Kufi', 'Kufi', 'manage_options', 'kufi', '', 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M2 2h16v16H2zm3 3v10h3v-3h1v3h3v-3h-1v-1h-1v-1h1V9h1V8h1V5H9v3H8V5z"/></svg>' ), 58 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon data URI.
		}
	},
	9
);

// One "SEO" entry under Kufi; the other screens are reached from the SEO navigation.
add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'kufi', __( 'Kufi SEO', 'kufi-seo' ), __( 'SEO', 'kufi-seo' ), 'manage_options', 'kufi-seo', 'kufi_seo_page_dashboard' );
		foreach ( kufi_seo_admin_pages() as $slug => $page ) {
			if ( 'kufi-seo' !== $slug ) {
				add_submenu_page( 'kufi', $page[2], '', 'manage_options', $slug, $page[1] );
			}
		}
		if ( ! has_action( 'toplevel_page_kufi' ) ) {
			remove_submenu_page( 'kufi', 'kufi' );
		}
	},
	20
);

/**
 * SEO screens: slug => label, callback and page title.
 *
 * @return array<string, array{0:string,1:string,2:string}>
 */
function kufi_seo_admin_pages(): array {
	return array(
		'kufi-seo'           => array( __( 'Dashboard', 'kufi-seo' ), 'kufi_seo_page_dashboard', __( 'Kufi SEO', 'kufi-seo' ) ),
		'kufi-seo-settings'  => array( __( 'Settings', 'kufi-seo' ), 'kufi_seo_page_settings', __( 'SEO settings', 'kufi-seo' ) ),
		'kufi-seo-redirects' => array( __( 'Redirects', 'kufi-seo' ), 'kufi_seo_page_redirects', __( 'Redirects', 'kufi-seo' ) ),
		'kufi-seo-tools'     => array( __( 'Tools', 'kufi-seo' ), 'kufi_seo_page_tools', __( 'SEO tools', 'kufi-seo' ) ),
	);
}

/** Slug of the SEO screen being viewed, or ''. */
function kufi_seo_admin_page(): string {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
	return isset( kufi_seo_admin_pages()[ $page ] ) ? $page : '';
}

// Hidden screens stay registered under Kufi so WordPress finds their titles, and leave the menu before it renders.
add_action(
	'admin_head',
	function () {
		foreach ( array_keys( kufi_seo_admin_pages() ) as $slug ) {
			if ( 'kufi-seo' !== $slug ) {
				remove_submenu_page( 'kufi', $slug );
			}
		}
	}
);
add_filter( 'submenu_file', fn( $file ) => '' !== kufi_seo_admin_page() ? 'kufi-seo' : $file );

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( ! str_contains( (string) $hook, 'kufi-seo' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'kufi-seo-admin', KUFI_SEO_URL . 'assets/admin.css', array(), kufi_seo_asset_ver( 'admin.css' ) );
		wp_enqueue_script( 'kufi-seo-admin', KUFI_SEO_URL . 'assets/admin.js', array(), kufi_seo_asset_ver( 'admin.js' ), true );
		wp_localize_script(
			'kufi-seo-admin',
			'KUFI_SEO_ADMIN',
			array(
				'rest'    => esc_url_raw( rest_url( 'kufi-seo/v1/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'confirm' => __( 'Delete this? It can’t be undone.', 'kufi-seo' ),
				'running' => __( 'Importing… keep this tab open.', 'kufi-seo' ),
				/* translators: %d: number. */
				'done'    => __( 'Done: %d items imported.', 'kufi-seo' ),
				/* translators: %s: value. */
				'failed'  => __( 'The import stopped: %s', 'kufi-seo' ),
			)
		);
		kufi_seo_media_script();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( KUFI_SEO_FILE ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=kufi-seo' ) ) . '">' . esc_html__( 'Dashboard', 'kufi-seo' ) . '</a>' );
		return $links;
	}
);

add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		$ours   = $screen && str_contains( (string) $screen->id, 'kufi-seo' );
		if ( kufi_seo_conflict() && ( $ours || ( $screen && in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) ) ) {
			echo '<div class="notice notice-warning"><p>' . wp_kses_post(
				sprintf(
					/* translators: 1: plugin name, 2: link. */
					__( '<strong>Kufi SEO is paused:</strong> %1$s is also active. <a href="%2$s">Import its data</a>, then deactivate it.', 'kufi-seo' ),
					esc_html( kufi_seo_conflict() ),
					esc_url( admin_url( 'admin.php?page=kufi-seo-tools' ) )
				)
			) . '</p></div>';
		}
		if ( ! $ours && '' === (string) kufi_seo_get( 'preset' ) && $screen && in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) && ! get_user_meta( get_current_user_id(), 'kufi_seo_setup_dismissed', true ) ) {
			echo '<div class="notice notice-info"><p>' . wp_kses_post(
				sprintf(
					/* translators: %s: link. */
					__( '<strong>Kufi SEO is on.</strong> Pick your site type to tune it in one click. <a href="%s">Quick setup</a>', 'kufi-seo' ),
					esc_url( admin_url( 'admin.php?page=kufi-seo' ) )
				)
			) . '</p></div>';
		}
		if ( $ours && isset( $_GET['kufi_seo_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$msgs = array(
				'saved'    => __( 'Settings saved.', 'kufi-seo' ),
				'preset'   => __( 'Done. Your site type settings are in place; fine-tune anything below.', 'kufi-seo' ),
				'fixed'    => __( 'Fixed.', 'kufi-seo' ),
				'added'    => __( 'Redirect saved.', 'kufi-seo' ),
				'deleted'  => __( 'Deleted.', 'kufi-seo' ),
				'cleared'  => __( 'Log cleared.', 'kufi-seo' ),
				'imported' => __( 'Settings imported.', 'kufi-seo' ),
				'error'    => (string) get_transient( 'kufi_seo_err_' . get_current_user_id() ) ?: __( 'Something went wrong.', 'kufi-seo' ),
			);
			$key  = sanitize_key( wp_unslash( $_GET['kufi_seo_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $msgs[ $key ] ) ) {
				delete_transient( 'kufi_seo_err_' . get_current_user_id() );
				echo '<div class="notice notice-' . ( 'error' === $key ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $msgs[ $key ] ) . '</p></div>';
			}
		}
	}
);

/**
 * Page header with tabs.
 *
 * @param string                $title   Title.
 * @param string                $page    Page slug.
 * @param array<string, string> $tabs    tab => label.
 * @param string                $current Current tab.
 */
function kufi_seo_admin_header( string $title, string $page, array $tabs = array(), string $current = '' ): void {
	echo '<div class="wrap kufi-seo-admin"><div class="kufi-seo-admin__head"><h1>' . esc_html( $title ) . '</h1>';
	echo '<span class="kufi-seo-admin__ver">Kufi SEO ' . esc_html( KUFI_SEO_VERSION ) . '</span></div>';
	echo '<nav class="kufi-seo-admin__pages" aria-label="' . esc_attr__( 'SEO', 'kufi-seo' ) . '">';
	foreach ( kufi_seo_admin_pages() as $slug => $item ) {
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '"' . ( $slug === $page ? ' aria-current="page"' : '' ) . '>' . esc_html( $item[0] ) . '</a>';
	}
	echo '</nav>';
	if ( $tabs ) {
		echo '<nav class="kufi-seo-admin__tabs">';
		foreach ( $tabs as $k => $label ) {
			echo '<a class="' . ( $k === $current ? 'is-on' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $page . '&tab=' . $k ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}
	echo '<hr class="wp-header-end">';
}

/**
 * Current tab from the query string.
 *
 * @param array<string, string> $tabs Allowed tabs.
 */
function kufi_seo_current_tab( array $tabs ): string {
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
	return isset( $tabs[ $tab ] ) ? $tab : (string) array_key_first( $tabs );
}

/**
 * Field name for a settings path ("local.city" to kufi-seo[local][city]).
 *
 * @param string $path Dot path.
 */
function kufi_seo_name( string $path ): string {
	$parts = explode( '.', $path );
	return 'kufi-seo[' . implode( '][', $parts ) . ']';
}

/**
 * Text input bound to a setting.
 *
 * @param string               $path  Dot path.
 * @param array<string, mixed> $attrs Extra attributes.
 */
function kufi_seo_input( string $path, array $attrs = array() ): void {
	$attrs = array_merge(
		array(
			'type'  => 'text',
			'class' => 'regular-text',
			'name'  => kufi_seo_name( $path ),
			'value' => (string) kufi_seo_get( $path, '' ),
			'id'    => 'kufi-seo-' . str_replace( '.', '-', $path ),
		),
		$attrs
	);
	echo '<input';
	foreach ( $attrs as $k => $v ) {
		echo ' ' . esc_attr( $k ) . '="' . esc_attr( (string) $v ) . '"';
	}
	echo '>';
}

/**
 * Switch bound to a setting (hidden 0 so unchecking saves).
 *
 * @param string $path  Dot path.
 * @param string $label Label.
 * @param string $help  Help text.
 * @param bool   $invert Show checked when the setting is 0 (e.g. "Show in search" for noindex).
 */
function kufi_seo_switch( string $path, string $label, string $help = '', bool $invert = false ): void {
	$on   = (bool) kufi_seo_get( $path );
	$on   = $invert ? ! $on : $on;
	$name = kufi_seo_name( $path );
	echo '<div class="kufi-seo-row-switch"><label class="kufi-seo-sw">';
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . ( $invert ? '1' : '0' ) . '">';
	echo '<input type="checkbox" name="' . esc_attr( $name ) . '" value="' . ( $invert ? '0' : '1' ) . '"' . checked( $on, true, false ) . '>';
	echo '<span class="kufi-seo-sw__ui"></span><span class="kufi-seo-sw__label">' . esc_html( $label ) . '</span></label>';
	if ( '' !== $help ) {
		echo '<p class="description">' . esc_html( $help ) . '</p>';
	}
	echo '</div>';
}

/**
 * Select bound to a setting.
 *
 * @param string                $path    Dot path.
 * @param array<string, string> $options value => label.
 */
function kufi_seo_select( string $path, array $options ): void {
	$value = (string) kufi_seo_get( $path, '' );
	echo '<select name="' . esc_attr( kufi_seo_name( $path ) ) . '" id="' . esc_attr( 'kufi-seo-' . str_replace( '.', '-', $path ) ) . '">';
	foreach ( $options as $k => $label ) {
		echo '<option value="' . esc_attr( (string) $k ) . '"' . selected( $value, (string) $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
}

/**
 * Open a settings form.
 *
 * @param string $section Section key (for the redirect back).
 */
function kufi_seo_form_open( string $section ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="kufi-seo-form">';
	echo '<input type="hidden" name="action" value="kufi_seo_save"><input type="hidden" name="section" value="' . esc_attr( $section ) . '">';
	wp_nonce_field( 'kufi_seo_save' );
}

/** Close a settings form with the save button. */
function kufi_seo_form_close(): void {
	echo '<div class="kufi-seo-savebar"><button type="submit" class="button button-primary button-hero">' . esc_html__( 'Save changes', 'kufi-seo' ) . '</button></div></form>';
}

/** Dashboard: quick setup, health and links. */
function kufi_seo_page_dashboard(): void {
	kufi_seo_admin_header( __( 'Kufi SEO', 'kufi-seo' ), 'kufi-seo' );
	$preset  = (string) kufi_seo_get( 'preset' );
	$presets = kufi_seo_presets();
	?>
	<div class="kufi-seo-card kufi-seo-setup<?php echo '' === $preset ? ' is-first' : ''; ?>">
		<div class="kufi-seo-card__head">
			<div>
				<h2><?php echo '' === $preset ? esc_html__( 'Quick setup: what kind of site is this?', 'kufi-seo' ) : esc_html__( 'Site type', 'kufi-seo' ); ?></h2>
				<p><?php esc_html_e( 'One click sets sensible titles, schema, sitemap and indexing rules for your kind of site. You can fine-tune everything afterwards.', 'kufi-seo' ); ?></p>
			</div>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kufi-seo-presets">
			<input type="hidden" name="action" value="kufi_seo_preset">
			<?php wp_nonce_field( 'kufi_seo_preset' ); ?>
			<?php foreach ( $presets as $key => $p ) : ?>
				<button type="submit" name="preset" value="<?php echo esc_attr( $key ); ?>" class="kufi-seo-preset<?php echo $preset === $key ? ' is-on' : ''; ?>">
					<span class="kufi-seo-preset__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?php echo esc_attr( $p['icon'] ); ?>"/></svg></span>
					<strong><?php echo esc_html( $p['label'] ); ?></strong>
					<span><?php echo esc_html( $p['desc'] ); ?></span>
					<?php if ( $preset === $key ) : ?>
						<em><?php esc_html_e( 'Current', 'kufi-seo' ); ?></em>
					<?php endif; ?>
				</button>
			<?php endforeach; ?>
		</form>
	</div>

	<div class="kufi-seo-grid">
		<div class="kufi-seo-card kufi-seo-health">
			<h2><?php esc_html_e( 'Site check', 'kufi-seo' ); ?></h2>
			<ul>
				<?php foreach ( kufi_seo_health_checks() as $c ) : ?>
					<li class="kufi-seo-health__item is-<?php echo esc_attr( $c['status'] ); ?>">
						<span class="kufi-seo-dot"></span>
						<div class="kufi-seo-health__text">
							<strong><?php echo esc_html( $c['title'] ); ?></strong>
							<?php if ( '' !== $c['desc'] ) : ?>
								<span><?php echo esc_html( $c['desc'] ); ?></span>
							<?php endif; ?>
						</div>
						<?php if ( ! empty( $c['action']['fix'] ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="kufi_seo_fix">
								<input type="hidden" name="fix" value="<?php echo esc_attr( $c['action']['fix'] ); ?>">
								<?php wp_nonce_field( 'kufi_seo_fix' ); ?>
								<button class="button button-primary"><?php echo esc_html( $c['action']['label'] ); ?></button>
							</form>
						<?php elseif ( ! empty( $c['action']['link'] ) ) : ?>
							<a class="button" href="<?php echo esc_url( $c['action']['link'] ); ?>"<?php echo empty( $c['action']['external'] ) ? '' : ' target="_blank" rel="noopener"'; ?>><?php echo esc_html( $c['action']['label'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<div class="kufi-seo-side">
			<div class="kufi-seo-card">
				<h2><?php esc_html_e( 'Your public files', 'kufi-seo' ); ?></h2>
				<ul class="kufi-seo-links">
					<li><a href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>" target="_blank" rel="noopener">sitemap_index.xml</a><span><?php esc_html_e( 'Pages for search engines', 'kufi-seo' ); ?></span></li>
					<li><a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank" rel="noopener">robots.txt</a><span><?php esc_html_e( 'Crawler rules', 'kufi-seo' ); ?></span></li>
					<?php if ( kufi_seo_get( 'llms.enabled' ) ) : ?>
						<li><a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener">llms.txt</a><span><?php esc_html_e( 'Site guide for AI tools', 'kufi-seo' ); ?></span></li>
					<?php endif; ?>
				</ul>
			</div>
			<div class="kufi-seo-card">
				<h2><?php esc_html_e( 'Shortcuts', 'kufi-seo' ); ?></h2>
				<ul class="kufi-seo-links">
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=kufi-seo-settings&tab=general' ) ); ?>"><?php esc_html_e( 'Business details and logo', 'kufi-seo' ); ?></a></li>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=kufi-seo-settings&tab=appearance' ) ); ?>"><?php esc_html_e( 'Titles and what shows in search', 'kufi-seo' ); ?></a></li>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=kufi-seo-settings&tab=ai' ) ); ?>"><?php esc_html_e( 'AI crawlers and llms.txt', 'kufi-seo' ); ?></a></li>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=kufi-seo-redirects' ) ); ?>"><?php esc_html_e( 'Redirects', 'kufi-seo' ); ?></a></li>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=kufi-seo-tools' ) ); ?>"><?php esc_html_e( 'Import from another SEO plugin', 'kufi-seo' ); ?></a></li>
				</ul>
			</div>
		</div>
	</div>
	</div>
	<?php
}

/** Settings page with tabs. */
function kufi_seo_page_settings(): void {
	$tabs = array(
		'general'    => __( 'Site and business', 'kufi-seo' ),
		'appearance' => __( 'Search appearance', 'kufi-seo' ),
		'sitemaps'   => __( 'Sitemaps', 'kufi-seo' ),
		'ai'         => __( 'AI and crawlers', 'kufi-seo' ),
		'advanced'   => __( 'Advanced', 'kufi-seo' ),
	);
	$tab  = kufi_seo_current_tab( $tabs );
	kufi_seo_admin_header( __( 'SEO settings', 'kufi-seo' ), 'kufi-seo-settings', $tabs, $tab );
	kufi_seo_form_open( $tab );
	call_user_func( 'kufi_seo_settings_' . $tab );
	kufi_seo_form_close();
	echo '</div>';
}

/** Site identity, local business, social. */
function kufi_seo_settings_general(): void {
	$entity = (string) kufi_seo_get( 'entity' );
	?>
	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Who is behind the site?', 'kufi-seo' ); ?></h2>
		<p class="kufi-seo-lead"><?php esc_html_e( 'Google uses this for the knowledge panel and to connect your pages and profiles.', 'kufi-seo' ); ?></p>
		<div class="kufi-seo-radios" data-kufi-seo-toggle="entity">
			<label><input type="radio" name="kufi-seo[entity]" value="organization" <?php checked( 'organization', $entity ); ?>> <?php esc_html_e( 'A company or organization', 'kufi-seo' ); ?></label>
			<label><input type="radio" name="kufi-seo[entity]" value="person" <?php checked( 'person', $entity ); ?>> <?php esc_html_e( 'A person', 'kufi-seo' ); ?></label>
		</div>
		<div class="kufi-seo-fields" data-kufi-seo-show="entity=organization">
			<div class="kufi-seo-f"><label for="kufi-seo-org_name"><?php esc_html_e( 'Organization name', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'org_name', array( 'placeholder' => get_bloginfo( 'name' ) ) ); ?></div>
			<div class="kufi-seo-f"><label><?php esc_html_e( 'Logo', 'kufi-seo' ); ?></label><?php kufi_seo_media_field( kufi_seo_name( 'org_logo' ), (int) kufi_seo_get( 'org_logo' ) ); ?><p class="description"><?php esc_html_e( 'Square, at least 112 × 112 px. Falls back to the theme logo.', 'kufi-seo' ); ?></p></div>
		</div>
		<div class="kufi-seo-fields" data-kufi-seo-show="entity=person">
			<div class="kufi-seo-f"><label for="kufi-seo-person_name"><?php esc_html_e( 'Your name', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'person_name' ); ?></div>
			<div class="kufi-seo-f"><label><?php esc_html_e( 'Photo', 'kufi-seo' ); ?></label><?php kufi_seo_media_field( kufi_seo_name( 'person_image' ), (int) kufi_seo_get( 'person_image' ) ); ?></div>
		</div>
	</div>

	<div class="kufi-seo-card" data-kufi-seo-show="entity=organization">
		<h2><?php esc_html_e( 'Local business', 'kufi-seo' ); ?></h2>
		<?php kufi_seo_switch( 'local.enabled', __( 'Customers visit us or we serve a local area', 'kufi-seo' ), __( 'Adds address, phone and opening hours for Google Maps and local results.', 'kufi-seo' ) ); ?>
		<div class="kufi-seo-fields kufi-seo-fields--2" data-kufi-seo-show="local.enabled">
			<div class="kufi-seo-f"><label for="kufi-seo-local-type"><?php esc_html_e( 'Business type', 'kufi-seo' ); ?></label><?php kufi_seo_select( 'local.type', kufi_seo_local_types() ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-local-phone"><?php esc_html_e( 'Phone', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'local.phone', array( 'type' => 'tel', 'placeholder' => '+49 30 1234567' ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-local-street"><?php esc_html_e( 'Street and number', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'local.street' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-local-city"><?php esc_html_e( 'City', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'local.city' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-local-postal"><?php esc_html_e( 'Postal code', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'local.postal' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-local-region"><?php esc_html_e( 'State or region', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'local.region' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-local-country"><?php esc_html_e( 'Country code', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'local.country', array( 'placeholder' => 'DE', 'class' => 'small-text', 'maxlength' => 2 ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-local-email"><?php esc_html_e( 'Email', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'local.email', array( 'type' => 'email' ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-local-price_range"><?php esc_html_e( 'Price range', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'local.price_range', array( 'placeholder' => '€€', 'class' => 'small-text' ) ); ?></div>
			<div class="kufi-seo-f"><label><?php esc_html_e( 'Map pin (optional)', 'kufi-seo' ); ?></label><span class="kufi-seo-inline"><?php kufi_seo_input( 'local.lat', array( 'placeholder' => __( 'Latitude', 'kufi-seo' ), 'class' => '' ) ); ?> <?php kufi_seo_input( 'local.lng', array( 'placeholder' => __( 'Longitude', 'kufi-seo' ), 'class' => '' ) ); ?></span></div>
			<div class="kufi-seo-f kufi-seo-f--wide"><label for="kufi-seo-local-hours"><?php esc_html_e( 'Opening hours', 'kufi-seo' ); ?></label>
				<textarea id="kufi-seo-local-hours" name="<?php echo esc_attr( kufi_seo_name( 'local.hours' ) ); ?>" rows="3" class="large-text code" placeholder="Mo-Fr 09:00-18:00&#10;Sa 10:00-14:00"><?php echo esc_textarea( (string) kufi_seo_get( 'local.hours' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One line per rule: days (Mo Tu We Th Fr Sa Su, ranges with a dash) then hours.', 'kufi-seo' ); ?></p></div>
		</div>
	</div>

	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Social profiles', 'kufi-seo' ); ?></h2>
		<p class="kufi-seo-lead"><?php esc_html_e( 'Linked to your site in Google’s eyes. Leave out the ones you don’t use.', 'kufi-seo' ); ?></p>
		<div class="kufi-seo-fields kufi-seo-fields--2">
			<div class="kufi-seo-f"><label for="kufi-seo-social-facebook">Facebook</label><?php kufi_seo_input( 'social.facebook', array( 'type' => 'url', 'placeholder' => 'https://facebook.com/…' ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-social-x"><?php esc_html_e( 'X (Twitter) username', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'social.x', array( 'placeholder' => '@yourname' ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-social-instagram">Instagram</label><?php kufi_seo_input( 'social.instagram', array( 'type' => 'url', 'placeholder' => 'https://instagram.com/…' ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-social-linkedin">LinkedIn</label><?php kufi_seo_input( 'social.linkedin', array( 'type' => 'url', 'placeholder' => 'https://linkedin.com/company/…' ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-social-youtube">YouTube</label><?php kufi_seo_input( 'social.youtube', array( 'type' => 'url', 'placeholder' => 'https://youtube.com/@…' ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-social-tiktok">TikTok</label><?php kufi_seo_input( 'social.tiktok', array( 'type' => 'url', 'placeholder' => 'https://tiktok.com/@…' ) ); ?></div>
			<div class="kufi-seo-f kufi-seo-f--wide"><label for="kufi-seo-social-other"><?php esc_html_e( 'Other profiles (one URL per line)', 'kufi-seo' ); ?></label><textarea id="kufi-seo-social-other" name="<?php echo esc_attr( kufi_seo_name( 'social.other' ) ); ?>" rows="2" class="large-text"><?php echo esc_textarea( (string) kufi_seo_get( 'social.other' ) ); ?></textarea></div>
		</div>
		<div class="kufi-seo-f"><label><?php esc_html_e( 'Default share image', 'kufi-seo' ); ?></label><?php kufi_seo_media_field( kufi_seo_name( 'default_image' ), (int) kufi_seo_get( 'default_image' ) ); ?><p class="description"><?php esc_html_e( 'Used when a page has no image of its own. 1200 × 630 px.', 'kufi-seo' ); ?></p></div>
	</div>

	<?php
}

/** Titles, descriptions and indexing per content type. */
function kufi_seo_settings_appearance(): void {
	$seps = array( '–', '-', '|', '·', '•', '»', '/', '~' );
	?>
	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Title separator', 'kufi-seo' ); ?></h2>
		<div class="kufi-seo-seps">
			<?php foreach ( $seps as $s ) : ?>
				<label><input type="radio" name="kufi-seo[sep]" value="<?php echo esc_attr( $s ); ?>" <?php checked( $s, (string) kufi_seo_get( 'sep' ) ); ?>><span><?php echo esc_html( $s ); ?></span></label>
			<?php endforeach; ?>
		</div>
		<details class="kufi-seo-vars"><summary><?php esc_html_e( 'Variables you can use in titles and descriptions', 'kufi-seo' ); ?></summary>
			<table><?php foreach ( kufi_seo_var_help() as $k => $v ) : ?>
				<tr><td><code><?php echo esc_html( $k ); ?></code></td><td><?php echo esc_html( $v ); ?></td></tr>
			<?php endforeach; ?></table>
		</details>
	</div>

	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Home page', 'kufi-seo' ); ?></h2>
		<div class="kufi-seo-fields">
			<div class="kufi-seo-f"><label for="kufi-seo-titles-home"><?php esc_html_e( 'Title', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'titles.home', array( 'class' => 'large-text' ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-titles-home_desc"><?php esc_html_e( 'Description', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'titles.home_desc', array( 'class' => 'large-text', 'placeholder' => get_bloginfo( 'description' ) ) ); ?><p class="description"><?php esc_html_e( 'If the home page is a page with its own SEO title and description, those win.', 'kufi-seo' ); ?></p></div>
		</div>
	</div>

	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Content types', 'kufi-seo' ); ?></h2>
		<p class="kufi-seo-lead"><?php esc_html_e( 'Defaults for every item of a type. Each page can still set its own in the SEO box.', 'kufi-seo' ); ?></p>
		<?php
		foreach ( kufi_seo_post_types() as $name => $obj ) :
			$t    = kufi_seo_type( $name );
			$base = 'types.' . $name;
			?>
			<details class="kufi-seo-type" <?php echo in_array( $name, array( 'post', 'page' ), true ) ? 'open' : ''; ?>>
				<summary><strong><?php echo esc_html( $obj->labels->name ); ?></strong><?php echo $t['noindex'] ? '<span class="kufi-seo-tag">' . esc_html__( 'Hidden from search', 'kufi-seo' ) . '</span>' : ''; ?></summary>
				<div class="kufi-seo-fields kufi-seo-fields--2">
					<div class="kufi-seo-f"><label><?php esc_html_e( 'Title', 'kufi-seo' ); ?></label><input type="text" class="regular-text" name="<?php echo esc_attr( kufi_seo_name( $base . '.title' ) ); ?>" value="<?php echo esc_attr( (string) $t['title'] ); ?>" placeholder="<?php echo esc_attr( (string) kufi_seo_get( 'titles.single' ) ); ?>"></div>
					<div class="kufi-seo-f"><label><?php esc_html_e( 'Description', 'kufi-seo' ); ?></label><input type="text" class="regular-text" name="<?php echo esc_attr( kufi_seo_name( $base . '.desc' ) ); ?>" value="<?php echo esc_attr( (string) $t['desc'] ); ?>" placeholder="{excerpt}"></div>
					<div class="kufi-seo-f"><label><?php esc_html_e( 'Content type for Google', 'kufi-seo' ); ?></label>
						<select name="<?php echo esc_attr( kufi_seo_name( $base . '.schema' ) ); ?>">
							<?php foreach ( kufi_seo_schema_types( $name ) as $k => $label ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $k, $t['schema'] ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></div>
					<div class="kufi-seo-f"><?php kufi_seo_switch( $base . '.noindex', __( 'Show in search results', 'kufi-seo' ), '', true ); ?></div>
				</div>
			</details>
		<?php endforeach; ?>
	</div>

	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Categories, tags and other groupings', 'kufi-seo' ); ?></h2>
		<?php
		foreach ( kufi_seo_taxonomies() as $name => $obj ) :
			$t    = kufi_seo_tax( $name );
			$base = 'taxonomies.' . $name;
			?>
			<details class="kufi-seo-type">
				<summary><strong><?php echo esc_html( $obj->labels->name ); ?></strong><?php echo $t['noindex'] ? '<span class="kufi-seo-tag">' . esc_html__( 'Hidden from search', 'kufi-seo' ) . '</span>' : ''; ?></summary>
				<div class="kufi-seo-fields kufi-seo-fields--2">
					<div class="kufi-seo-f"><label><?php esc_html_e( 'Title', 'kufi-seo' ); ?></label><input type="text" class="regular-text" name="<?php echo esc_attr( kufi_seo_name( $base . '.title' ) ); ?>" value="<?php echo esc_attr( (string) $t['title'] ); ?>" placeholder="<?php echo esc_attr( (string) kufi_seo_get( 'titles.term' ) ); ?>"></div>
					<div class="kufi-seo-f"><label><?php esc_html_e( 'Description', 'kufi-seo' ); ?></label><input type="text" class="regular-text" name="<?php echo esc_attr( kufi_seo_name( $base . '.desc' ) ); ?>" value="<?php echo esc_attr( (string) $t['desc'] ); ?>"></div>
					<div class="kufi-seo-f"><?php kufi_seo_switch( $base . '.noindex', __( 'Show in search results', 'kufi-seo' ), '', true ); ?></div>
				</div>
			</details>
		<?php endforeach; ?>
	</div>

	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Archives and special pages', 'kufi-seo' ); ?></h2>
		<div class="kufi-seo-fields kufi-seo-fields--2">
			<div class="kufi-seo-f"><label for="kufi-seo-titles-author"><?php esc_html_e( 'Author pages title', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'titles.author' ); ?><?php kufi_seo_switch( 'noindex.author', __( 'Show author pages in search', 'kufi-seo' ), '', true ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-titles-date"><?php esc_html_e( 'Date archives title', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'titles.date' ); ?><?php kufi_seo_switch( 'noindex.date', __( 'Show date archives in search', 'kufi-seo' ), '', true ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-titles-archive"><?php esc_html_e( 'Content type archives title', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'titles.archive' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-titles-single"><?php esc_html_e( 'Default title for single items', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'titles.single' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-titles-term"><?php esc_html_e( 'Default title for category pages', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'titles.term' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-titles-search"><?php esc_html_e( 'Search results title', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'titles.search', array( 'placeholder' => __( 'Search results for “{search}” {page} {sep} {site}', 'kufi-seo' ) ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-titles-not_found"><?php esc_html_e( '404 page title', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'titles.not_found', array( 'placeholder' => __( 'Page not found {sep} {site}', 'kufi-seo' ) ) ); ?></div>
			<div class="kufi-seo-f"><?php kufi_seo_switch( 'noindex.paged', __( 'Hide page 2, 3… of archives from search', 'kufi-seo' ), __( 'Usually best left off: later pages help search engines find older posts.', 'kufi-seo' ) ); ?></div>
		</div>
	</div>
	<?php
}

/** Sitemap settings. */
function kufi_seo_settings_sitemaps(): void {
	$types  = (array) kufi_seo_get( 'sitemap.post_types', array() );
	$taxes  = (array) kufi_seo_get( 'sitemap.taxonomies', array() );
	?>
	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'XML sitemap', 'kufi-seo' ); ?></h2>
		<?php kufi_seo_switch( 'sitemap.enabled', __( 'Publish an XML sitemap', 'kufi-seo' ), __( 'Replaces the basic WordPress sitemap with one that includes images and leaves out hidden pages.', 'kufi-seo' ) ); ?>
		<p><a class="button" href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open sitemap', 'kufi-seo' ); ?></a></p>
		<?php kufi_seo_switch( 'sitemap.images', __( 'Include images', 'kufi-seo' ) ); ?>
		<?php kufi_seo_switch( 'sitemap.authors', __( 'Include author pages', 'kufi-seo' ), __( 'Only when author pages are shown in search.', 'kufi-seo' ) ); ?>
	</div>
	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'What to include', 'kufi-seo' ); ?></h2>
		<p class="kufi-seo-lead"><?php esc_html_e( 'Leave everything unticked to include all content shown in search.', 'kufi-seo' ); ?></p>
		<div class="kufi-seo-checks-grid">
			<input type="hidden" name="kufi-seo[sitemap][post_types][]" value="">
			<?php foreach ( kufi_seo_post_types() as $name => $obj ) : ?>
				<label><input type="checkbox" name="kufi-seo[sitemap][post_types][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $types, true ) ); ?> <?php disabled( (bool) kufi_seo_type( $name )['noindex'] ); ?>> <?php echo esc_html( $obj->labels->name ); ?></label>
			<?php endforeach; ?>
			<input type="hidden" name="kufi-seo[sitemap][taxonomies][]" value="">
			<?php foreach ( kufi_seo_taxonomies() as $name => $obj ) : ?>
				<label><input type="checkbox" name="kufi-seo[sitemap][taxonomies][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $taxes, true ) ); ?> <?php disabled( (bool) kufi_seo_tax( $name )['noindex'] ); ?>> <?php echo esc_html( $obj->labels->name ); ?></label>
			<?php endforeach; ?>
		</div>
		<div class="kufi-seo-f"><label for="kufi-seo-sitemap-exclude"><?php esc_html_e( 'Leave out these IDs (comma separated)', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'sitemap.exclude', array( 'placeholder' => '12, 345' ) ); ?></div>
	</div>
	<?php
}

/** AI crawlers, llms.txt and robots.txt. */
function kufi_seo_settings_ai(): void {
	$over = (array) kufi_seo_get( 'ai_bots', array() );
	?>
	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'AI search and answers', 'kufi-seo' ); ?></h2>
		<p class="kufi-seo-lead"><?php esc_html_e( 'Two separate choices: whether AI assistants may read your pages to answer questions (and link to you), and whether AI companies may use your content to train their models.', 'kufi-seo' ); ?></p>
		<div class="kufi-seo-ai">
			<div class="kufi-seo-ai__opt">
				<?php kufi_seo_switch( 'ai_search', __( 'Let AI search tools read and cite the site', 'kufi-seo' ), __( 'ChatGPT search, Claude, Perplexity. Recommended: this is how AI answers send visitors your way.', 'kufi-seo' ) ); ?>
			</div>
			<div class="kufi-seo-ai__opt">
				<?php kufi_seo_switch( 'ai_training', __( 'Allow AI model training on the content', 'kufi-seo' ), __( 'GPTBot, ClaudeBot, Google-Extended, Common Crawl and others. Turning this off does not affect Google or Bing search.', 'kufi-seo' ) ); ?>
			</div>
		</div>
		<details class="kufi-seo-bots"><summary><?php esc_html_e( 'Choose crawler by crawler', 'kufi-seo' ); ?></summary>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Crawler', 'kufi-seo' ); ?></th><th><?php esc_html_e( 'Used for', 'kufi-seo' ); ?></th><th><?php esc_html_e( 'Access', 'kufi-seo' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( kufi_seo_ai_bots() as $bot => $info ) : ?>
					<?php $v = (string) ( $over[ $bot ] ?? 'default' ); ?>
					<tr>
						<td><code><?php echo esc_html( $bot ); ?></code><br><small><?php echo esc_html( $info['owner'] ); ?></small></td>
						<td><?php echo esc_html( $info['what'] ); ?></td>
						<td><select name="kufi-seo[ai_bots][<?php echo esc_attr( $bot ); ?>]">
							<option value="default" <?php selected( 'default', $v ); ?>><?php esc_html_e( 'Follow the switch above', 'kufi-seo' ); ?></option>
							<option value="allow" <?php selected( 'allow', $v ); ?>><?php esc_html_e( 'Allow', 'kufi-seo' ); ?></option>
							<option value="block" <?php selected( 'block', $v ); ?>><?php esc_html_e( 'Block', 'kufi-seo' ); ?></option>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'robots.txt is a request that reputable crawlers honor; it isn’t an access control.', 'kufi-seo' ); ?></p>
		</details>
	</div>

	<div class="kufi-seo-card">
		<h2>llms.txt</h2>
		<?php kufi_seo_switch( 'llms.enabled', __( 'Publish llms.txt', 'kufi-seo' ), __( 'A plain list of your key pages with short descriptions, in the format proposed for AI tools. Some assistants and agents read it; the big search engines haven’t said they use it, so treat it as a bonus, not a ranking factor.', 'kufi-seo' ) ); ?>
		<p><a class="button" href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open llms.txt', 'kufi-seo' ); ?></a></p>
		<div class="kufi-seo-f"><label for="kufi-seo-llms-intro"><?php esc_html_e( 'Introduction', 'kufi-seo' ); ?></label><textarea id="kufi-seo-llms-intro" name="<?php echo esc_attr( kufi_seo_name( 'llms.intro' ) ); ?>" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'Who you are, what you offer, who it’s for. Two or three sentences.', 'kufi-seo' ); ?>"><?php echo esc_textarea( (string) kufi_seo_get( 'llms.intro' ) ); ?></textarea></div>
		<div class="kufi-seo-checks-grid">
			<input type="hidden" name="kufi-seo[llms][post_types][]" value="">
			<?php foreach ( kufi_seo_post_types() as $name => $obj ) : ?>
				<label><input type="checkbox" name="kufi-seo[llms][post_types][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, (array) kufi_seo_get( 'llms.post_types', array() ), true ) ); ?>> <?php echo esc_html( $obj->labels->name ); ?></label>
			<?php endforeach; ?>
		</div>
		<div class="kufi-seo-f"><label for="kufi-seo-llms-limit"><?php esc_html_e( 'Items per type', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'llms.limit', array( 'type' => 'number', 'min' => 5, 'max' => 500, 'class' => 'small-text' ) ); ?></div>
	</div>

	<div class="kufi-seo-card">
		<h2>robots.txt</h2>
		<div class="kufi-seo-f"><label for="kufi-seo-robots_extra"><?php esc_html_e( 'Extra rules', 'kufi-seo' ); ?></label>
			<textarea id="kufi-seo-robots_extra" name="kufi-seo[robots_extra]" rows="4" class="large-text code" placeholder="User-agent: *&#10;Disallow: /private/"><?php echo esc_textarea( (string) kufi_seo_get( 'robots_extra' ) ); ?></textarea>
			<p class="description"><?php esc_html_e( 'Added after the WordPress defaults. Only User-agent, Allow, Disallow, Crawl-delay and Sitemap lines are kept.', 'kufi-seo' ); ?></p></div>
		<p><strong><?php esc_html_e( 'Current file', 'kufi-seo' ); ?></strong> · <a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'open', 'kufi-seo' ); ?></a></p>
		<pre class="kufi-seo-pre"><?php echo esc_html( kufi_seo_robots_preview() ); ?></pre>
	</div>
	<?php
}

/** What /robots.txt currently returns. */
function kufi_seo_robots_preview(): string {
	$public = ! kufi_seo_site_hidden();
	$out    = "User-agent: *\n";
	if ( ! $public ) {
		$out .= "Disallow: /\n";
	} else {
		$path = (string) wp_parse_url( site_url(), PHP_URL_PATH );
		$out .= 'Disallow: ' . $path . "/wp-admin/\nAllow: " . $path . "/wp-admin/admin-ajax.php\n";
	}
	return (string) apply_filters( 'robots_txt', $out, $public );
}

/** Breadcrumbs, redirect behavior, IndexNow, data. */
function kufi_seo_settings_advanced(): void {
	$last = get_option( 'kufi_seo_indexnow_last' );
	?>
	<div class="kufi-seo-card" id="verify">
		<h2><?php esc_html_e( 'Verification tags', 'kufi-seo' ); ?></h2>
		<p class="kufi-seo-lead"><?php esc_html_e( 'Google Search Console, Bing Webmaster Tools and others ask you to prove the site is yours before they show its search data. Verifying through your domain’s DNS (a TXT or CNAME record) is best and needs nothing here. If you can’t change the DNS, choose the “HTML tag” method in the tool and paste its code (or the whole tag) below. Keep a code here for as long as you use it: the tools check it again from time to time.', 'kufi-seo' ); ?> <a href="https://support.saadcorp.com/seo/verification-tags/" target="_blank" rel="noopener"><?php esc_html_e( 'How verification works', 'kufi-seo' ); ?></a></p>
		<div class="kufi-seo-fields kufi-seo-fields--2">
			<div class="kufi-seo-f"><label for="kufi-seo-verify-google">Google Search Console</label><?php kufi_seo_input( 'verify.google' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-verify-bing">Bing Webmaster Tools</label><?php kufi_seo_input( 'verify.bing' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-verify-yandex">Yandex</label><?php kufi_seo_input( 'verify.yandex' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-verify-baidu">Baidu</label><?php kufi_seo_input( 'verify.baidu' ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-verify-pinterest">Pinterest</label><?php kufi_seo_input( 'verify.pinterest' ); ?></div>
		</div>
		<?php kufi_seo_switch( 'verify.dns', __( 'This site is verified in Google Search Console through DNS', 'kufi-seo' ), __( 'Switch this on if you verified with a DNS record (TXT or CNAME) or another method, so the site check stops asking. A TXT record is also found by itself.', 'kufi-seo' ) ); ?>
	</div>
	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Breadcrumbs', 'kufi-seo' ); ?></h2>
		<p class="kufi-seo-lead"><?php esc_html_e( 'Breadcrumb data is added for Google on every page. To also show them to visitors, add the Breadcrumbs element in the Kufi builder, the [kufi_breadcrumbs] shortcode, or kufi_seo_breadcrumbs() in a theme template.', 'kufi-seo' ); ?></p>
		<div class="kufi-seo-fields kufi-seo-fields--2">
			<div class="kufi-seo-f"><label for="kufi-seo-crumbs-home"><?php esc_html_e( 'Label for the home page', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'crumbs.home', array( 'placeholder' => __( 'Home', 'kufi-seo' ) ) ); ?></div>
			<div class="kufi-seo-f"><label for="kufi-seo-crumbs-sep"><?php esc_html_e( 'Separator', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'crumbs.sep', array( 'class' => 'small-text' ) ); ?></div>
		</div>
	</div>
	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Redirects and 404s', 'kufi-seo' ); ?></h2>
		<?php kufi_seo_switch( 'redirect_slugs', __( 'Redirect automatically when an address changes', 'kufi-seo' ), __( 'Renaming a page, post or category keeps old links working.', 'kufi-seo' ) ); ?>
		<?php kufi_seo_switch( 'log_404', __( 'Keep a log of broken addresses (404)', 'kufi-seo' ) ); ?>
		<div class="kufi-seo-f"><label for="kufi-seo-log_days"><?php esc_html_e( 'Keep log entries for (days)', 'kufi-seo' ); ?></label><?php kufi_seo_input( 'log_days', array( 'type' => 'number', 'min' => 1, 'max' => 365, 'class' => 'small-text' ) ); ?></div>
		<?php kufi_seo_switch( 'attachment_page', __( 'Send media attachment pages to the file itself', 'kufi-seo' ), __( 'Attachment pages are thin pages search engines don’t need.', 'kufi-seo' ) ); ?>
	</div>
	<div class="kufi-seo-card">
		<h2>IndexNow</h2>
		<?php kufi_seo_switch( 'indexnow', __( 'Tell search engines about changes instantly', 'kufi-seo' ), __( 'Off until you turn it on. When on, the address of each page you publish or update is sent to IndexNow (api.indexnow.org), which shares it with Bing, Yandex, Seznam, Naver and other partners. Google doesn’t take part yet; it finds changes through the sitemap.', 'kufi-seo' ) ); ?>
		<?php if ( is_array( $last ) && ! empty( $last['time'] ) ) : ?>
			<p class="description">
				<?php
				/* translators: 1: time ago, 2: URL. */
				echo esc_html( sprintf( __( 'Last sent %1$s ago: %2$s', 'kufi-seo' ), human_time_diff( (int) $last['time'] ), (string) $last['url'] ) );
				?>
			</p>
		<?php endif; ?>
	</div>
	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Data', 'kufi-seo' ); ?></h2>
		<?php kufi_seo_switch( 'uninstall_purge', __( 'Delete all SEO data when the plugin is deleted', 'kufi-seo' ), __( 'Off by default, so titles, descriptions and redirects survive a reinstall.', 'kufi-seo' ) ); ?>
	</div>
	<?php
}

add_action(
	'admin_post_kufi_seo_save',
	function () {
		check_admin_referer( 'kufi_seo_save' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t change these settings.', 'kufi-seo' ), 403 );
		}
		$raw     = isset( $_POST['kufi-seo'] ) && is_array( $_POST['kufi-seo'] ) ? wp_unslash( $_POST['kufi-seo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- kufi_seo_sanitize() below.
		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : 'general';
		$clean   = kufi_seo_sanitize( $raw );
		kufi_seo_update( $clean );
		if ( 'sitemaps' === $section ) {
			update_option( 'kufi_seo_flush', 1, true );
		}
		wp_safe_redirect( add_query_arg( 'kufi_seo_msg', 'saved', admin_url( 'admin.php?page=kufi-seo-settings&tab=' . $section ) ) );
		exit;
	}
);

add_action(
	'admin_post_kufi_seo_preset',
	function () {
		check_admin_referer( 'kufi_seo_preset' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t change these settings.', 'kufi-seo' ), 403 );
		}
		$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		kufi_seo_apply_preset( $preset );
		update_option( 'kufi_seo_flush', 1, true );
		wp_safe_redirect( add_query_arg( 'kufi_seo_msg', 'preset', admin_url( 'admin.php?page=kufi-seo' ) ) );
		exit;
	}
);

/** Redirects and 404 log. */
function kufi_seo_page_redirects(): void {
	global $wpdb;
	$tabs = array(
		'redirects' => __( 'Redirects', 'kufi-seo' ),
		'404'       => __( 'Broken links (404)', 'kufi-seo' ),
	);
	$tab  = kufi_seo_current_tab( $tabs );
	kufi_seo_admin_header( __( 'Redirects', 'kufi-seo' ), 'kufi-seo-redirects', $tabs, $tab );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters and paging only.
	$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$paged  = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
	$prefill = isset( $_GET['source'] ) ? sanitize_text_field( wp_unslash( $_GET['source'] ) ) : '';
	// phpcs:enable
	$per    = 50;
	if ( 'redirects' === $tab ) {
		$table = $wpdb->prefix . 'kufi_seo_redirects';
		$like  = '%' . $wpdb->esc_like( $search ) . '%';
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source LIKE %s OR target LIKE %s', $table, $like, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE source LIKE %s OR target LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $like, $like, $per, ( $paged - 1 ) * $per ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		?>
		<div class="kufi-seo-card">
			<h2><?php esc_html_e( 'Add a redirect', 'kufi-seo' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kufi-seo-redir-form">
				<input type="hidden" name="action" value="kufi_seo_redirect_add">
				<?php wp_nonce_field( 'kufi_seo_redirect' ); ?>
				<div class="kufi-seo-f"><label for="kufi-seo-r-source"><?php esc_html_e( 'Old address', 'kufi-seo' ); ?></label><input id="kufi-seo-r-source" name="source" type="text" class="regular-text" required placeholder="/old-page" value="<?php echo esc_attr( $prefill ); ?>"></div>
				<span class="kufi-seo-arrow" aria-hidden="true">→</span>
				<div class="kufi-seo-f"><label for="kufi-seo-r-target"><?php esc_html_e( 'New address', 'kufi-seo' ); ?></label><input id="kufi-seo-r-target" name="target" type="text" class="regular-text" placeholder="/new-page <?php esc_attr_e( 'or a full URL', 'kufi-seo' ); ?>"></div>
				<div class="kufi-seo-f"><label for="kufi-seo-r-code"><?php esc_html_e( 'Type', 'kufi-seo' ); ?></label>
					<select id="kufi-seo-r-code" name="code">
						<option value="301"><?php esc_html_e( '301 Moved for good', 'kufi-seo' ); ?></option>
						<option value="302"><?php esc_html_e( '302 Moved for now', 'kufi-seo' ); ?></option>
						<option value="307"><?php esc_html_e( '307 Temporary (keeps method)', 'kufi-seo' ); ?></option>
						<option value="410"><?php esc_html_e( '410 Gone for good', 'kufi-seo' ); ?></option>
						<option value="451"><?php esc_html_e( '451 Removed for legal reasons', 'kufi-seo' ); ?></option>
					</select></div>
				<button class="button button-primary"><?php esc_html_e( 'Add redirect', 'kufi-seo' ); ?></button>
			</form>
		</div>
		<div class="kufi-seo-card kufi-seo-card--flush">
			<div class="kufi-seo-table-head">
				<form method="get"><input type="hidden" name="page" value="kufi-seo-redirects"><input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search redirects', 'kufi-seo' ); ?>"> <button class="button"><?php esc_html_e( 'Search', 'kufi-seo' ); ?></button></form>
				<span class="kufi-seo-count"><?php echo esc_html( sprintf( /* translators: %d: count. */ _n( '%d redirect', '%d redirects', $total, 'kufi-seo' ), $total ) ); ?></span>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="kufi_seo_redirect_delete">
				<?php wp_nonce_field( 'kufi_seo_redirect' ); ?>
				<table class="widefat striped kufi-seo-table">
					<thead><tr><td class="check-column"><input type="checkbox" data-kufi-seo-all></td><th><?php esc_html_e( 'Old address', 'kufi-seo' ); ?></th><th><?php esc_html_e( 'Goes to', 'kufi-seo' ); ?></th><th><?php esc_html_e( 'Type', 'kufi-seo' ); ?></th><th><?php esc_html_e( 'Hits', 'kufi-seo' ); ?></th><th><?php esc_html_e( 'Added', 'kufi-seo' ); ?></th></tr></thead>
					<tbody>
					<?php if ( ! $rows ) : ?>
						<tr><td colspan="6" class="kufi-seo-empty"><?php esc_html_e( 'No redirects yet. Renamed pages get one automatically.', 'kufi-seo' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( (array) $rows as $r ) : ?>
						<tr>
							<th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( (string) $r['id'] ); ?>"></th>
							<td><code><?php echo esc_html( (string) $r['source'] ); ?></code><?php echo 'auto' === $r['origin'] ? ' <span class="kufi-seo-tag">' . esc_html__( 'automatic', 'kufi-seo' ) . '</span>' : ( 'import' === $r['origin'] ? ' <span class="kufi-seo-tag">' . esc_html__( 'imported', 'kufi-seo' ) . '</span>' : '' ); ?></td>
							<td><?php echo (int) $r['code'] >= 400 ? '<em>' . esc_html__( 'Gone', 'kufi-seo' ) . '</em>' : '<a href="' . esc_url( kufi_seo_redirect_target_url( (string) $r['target'] ) ) . '" target="_blank" rel="noopener">' . esc_html( (string) $r['target'] ) . '</a>'; ?></td>
							<td><?php echo esc_html( (string) $r['code'] ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $r['hits'] ) ); ?></td>
							<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), (string) $r['created'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $rows ) : ?>
					<div class="kufi-seo-table-foot"><button class="button" data-kufi-seo-confirm><?php esc_html_e( 'Delete selected', 'kufi-seo' ); ?></button><?php kufi_seo_pager( $total, $per, $paged ); ?></div>
				<?php endif; ?>
			</form>
		</div>
		<?php
	} else {
		$table = $wpdb->prefix . 'kufi_seo_404';
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d', $table, $per, ( $paged - 1 ) * $per ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		?>
		<div class="kufi-seo-card kufi-seo-card--flush">
			<div class="kufi-seo-table-head">
				<p><?php esc_html_e( 'Addresses visitors or crawlers tried that don’t exist. Redirect the ones that used to be real pages; ignore bot noise.', 'kufi-seo' ); ?></p>
				<?php if ( $total ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="kufi_seo_404_clear"><?php wp_nonce_field( 'kufi_seo_redirect' ); ?><button class="button" data-kufi-seo-confirm><?php esc_html_e( 'Clear log', 'kufi-seo' ); ?></button></form>
				<?php endif; ?>
			</div>
			<table class="widefat striped kufi-seo-table">
				<thead><tr><th><?php esc_html_e( 'Address', 'kufi-seo' ); ?></th><th><?php esc_html_e( 'Hits', 'kufi-seo' ); ?></th><th><?php esc_html_e( 'Last seen', 'kufi-seo' ); ?></th><th><?php esc_html_e( 'Came from', 'kufi-seo' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="5" class="kufi-seo-empty"><?php esc_html_e( 'Nothing logged. Good news.', 'kufi-seo' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( (array) $rows as $r ) : ?>
					<tr>
						<td><code><?php echo esc_html( (string) $r['url'] ); ?></code></td>
						<td><?php echo esc_html( number_format_i18n( (int) $r['hits'] ) ); ?></td>
						<td><?php echo esc_html( human_time_diff( (int) strtotime( (string) $r['last_seen'] . ' UTC' ) ) ); ?></td>
						<td class="kufi-seo-ref"><?php echo '' !== (string) $r['referrer'] ? esc_html( (string) $r['referrer'] ) : '–'; ?></td>
						<td class="kufi-seo-actions"><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=kufi-seo-redirects&source=' . rawurlencode( (string) $r['url'] ) ) ); ?>"><?php esc_html_e( 'Redirect', 'kufi-seo' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $rows ) : ?>
				<div class="kufi-seo-table-foot"><span></span><?php kufi_seo_pager( $total, $per, $paged ); ?></div>
			<?php endif; ?>
		</div>
		<?php
	}
	echo '</div>';
}

/**
 * Simple pager links.
 *
 * @param int $total Total rows.
 * @param int $per   Per page.
 * @param int $paged Current page.
 */
function kufi_seo_pager( int $total, int $per, int $paged ): void {
	$pages = (int) ceil( $total / $per );
	if ( $pages < 2 ) {
		return;
	}
	echo '<span class="kufi-seo-pager">';
	echo wp_kses_post(
		paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $paged,
				'total'   => $pages,
			)
		)
	);
	echo '</span>';
}

add_action(
	'admin_post_kufi_seo_redirect_add',
	function () {
		check_admin_referer( 'kufi_seo_redirect' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t change redirects.', 'kufi-seo' ), 403 );
		}
		$source = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
		$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
		$code   = isset( $_POST['code'] ) ? absint( $_POST['code'] ) : 301;
		$id     = kufi_seo_redirect_add( $source, $target, $code );
		if ( is_wp_error( $id ) ) {
			set_transient( 'kufi_seo_err_' . get_current_user_id(), $id->get_error_message(), MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( add_query_arg( 'kufi_seo_msg', is_wp_error( $id ) ? 'error' : 'added', admin_url( 'admin.php?page=kufi-seo-redirects' ) ) );
		exit;
	}
);

add_action(
	'admin_post_kufi_seo_redirect_delete',
	function () {
		check_admin_referer( 'kufi_seo_redirect' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t change redirects.', 'kufi-seo' ), 403 );
		}
		$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		kufi_seo_redirect_delete( $ids );
		wp_safe_redirect( add_query_arg( 'kufi_seo_msg', 'deleted', admin_url( 'admin.php?page=kufi-seo-redirects' ) ) );
		exit;
	}
);

add_action(
	'admin_post_kufi_seo_404_clear',
	function () {
		global $wpdb;
		check_admin_referer( 'kufi_seo_redirect' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t change this.', 'kufi-seo' ), 403 );
		}
		$wpdb->query( "DELETE FROM {$wpdb->prefix}kufi_seo_404" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_safe_redirect( add_query_arg( 'kufi_seo_msg', 'cleared', admin_url( 'admin.php?page=kufi-seo-redirects&tab=404' ) ) );
		exit;
	}
);

/** Tools: import, settings backup. */
function kufi_seo_page_tools(): void {
	kufi_seo_admin_header( __( 'SEO tools', 'kufi-seo' ), 'kufi-seo-tools' );
	$sources = kufi_seo_import_sources();
	?>
	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Import from another SEO plugin', 'kufi-seo' ); ?></h2>
		<p class="kufi-seo-lead"><?php esc_html_e( 'Copies titles, descriptions, focus keywords, canonical and indexing choices, social texts and images, redirects and main settings. The other plugin’s data stays untouched, so you can run this again.', 'kufi-seo' ); ?></p>
		<?php if ( ! array_filter( wp_list_pluck( $sources, 'found' ) ) ) : ?>
			<p class="kufi-seo-empty"><?php esc_html_e( 'No data from Yoast SEO, Rank Math, All in One SEO or SEOPress found on this site.', 'kufi-seo' ); ?></p>
		<?php endif; ?>
		<div class="kufi-seo-imports">
			<?php foreach ( $sources as $key => $src ) : ?>
				<?php
				if ( ! $src['found'] ) {
					continue;
				}
				?>
				<div class="kufi-seo-import" data-kufi-seo-import="<?php echo esc_attr( $key ); ?>">
					<strong><?php echo esc_html( $src['label'] ); ?></strong>
					<span><?php echo esc_html( sprintf( /* translators: 1: posts, 2: redirects. */ __( '%1$d items with SEO data · %2$d redirects', 'kufi-seo' ), $src['posts'], $src['redirects'] ) ); ?></span>
					<label><input type="checkbox" data-kufi-seo-overwrite> <?php esc_html_e( 'Overwrite values already set here', 'kufi-seo' ); ?></label>
					<button type="button" class="button button-primary" data-kufi-seo-run><?php esc_html_e( 'Import', 'kufi-seo' ); ?></button>
					<p class="kufi-seo-import__status" aria-live="polite"></p>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<div class="kufi-seo-card">
		<h2><?php esc_html_e( 'Settings backup', 'kufi-seo' ); ?></h2>
		<p class="kufi-seo-lead"><?php esc_html_e( 'Move your SEO settings to another site, or keep a copy before big changes. Per-page data and redirects are not included.', 'kufi-seo' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=kufi_seo_export' ), 'kufi_seo_export' ) ); ?>"><?php esc_html_e( 'Download settings', 'kufi-seo' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="kufi-seo-inline">
			<input type="hidden" name="action" value="kufi_seo_import_settings">
			<?php wp_nonce_field( 'kufi_seo_import_settings' ); ?>
			<input type="file" name="file" accept=".json,application/json" required>
			<button class="button" data-kufi-seo-confirm><?php esc_html_e( 'Restore settings', 'kufi-seo' ); ?></button>
		</form>
	</div>
	</div>
	<?php
}

add_action(
	'admin_post_kufi_seo_export',
	function () {
		check_admin_referer( 'kufi_seo_export' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t export settings.', 'kufi-seo' ), 403 );
		}
		$data = get_option( 'kufi_seo_settings', array() );
		unset( $data['indexnow_key'] );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=kufi-seo-settings-' . gmdate( 'Y-m-d' ) . '.json' );
		echo wp_json_encode(
			array(
				'plugin'   => 'kufi-seo',
				'version'  => KUFI_SEO_VERSION,
				'settings' => $data,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		exit;
	}
);

add_action(
	'admin_post_kufi_seo_import_settings',
	function () {
		check_admin_referer( 'kufi_seo_import_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t import settings.', 'kufi-seo' ), 403 );
		}
		$back = admin_url( 'admin.php?page=kufi-seo-tools' );
		$file = isset( $_FILES['file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['file']['tmp_name'] ) ) : '';
		$json = '' !== $file && is_uploaded_file( $file ) && filesize( $file ) < 512000 ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded temp file.
		if ( ! is_array( $json ) || 'kufi-seo' !== ( $json['plugin'] ?? '' ) || ! is_array( $json['settings'] ?? null ) ) {
			set_transient( 'kufi_seo_err_' . get_current_user_id(), __( 'That file isn’t a Kufi SEO settings backup.', 'kufi-seo' ), MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( 'kufi_seo_msg', 'error', $back ) );
			exit;
		}
		$clean = kufi_seo_sanitize( $json['settings'] );
		if ( isset( $json['settings']['preset'] ) ) {
			$clean['preset'] = array_key_exists( (string) $json['settings']['preset'], kufi_seo_presets() ) ? (string) $json['settings']['preset'] : '';
		}
		kufi_seo_update( $clean );
		wp_safe_redirect( add_query_arg( 'kufi_seo_msg', 'imported', $back ) );
		exit;
	}
);
