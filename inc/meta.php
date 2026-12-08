<?php
/**
 * Per-post and per-term SEO fields.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post field definitions: key => sanitize type.
 *
 * @return array<string, string>
 */
function kufi_seo_post_fields(): array {
	return array(
		'title'     => 'text',
		'desc'      => 'textarea',
		'keywords'  => 'keywords',
		'canonical' => 'url',
		'noindex'   => 'bool',
		'nofollow'  => 'bool',
		'og_title'  => 'text',
		'og_desc'   => 'textarea',
		'og_image'  => 'int',
		'schema'    => 'schema',
		'crumb'     => 'text',
		'score'     => 'score',
	);
}

/**
 * Term field definitions.
 *
 * @return array<string, string>
 */
function kufi_seo_term_fields(): array {
	return array(
		'title'    => 'text',
		'desc'     => 'textarea',
		'noindex'  => 'bool',
		'og_image' => 'int',
	);
}

add_action(
	'init',
	function () {
		foreach ( kufi_seo_post_fields() as $key => $type ) {
			register_meta(
				'post',
				'_kufi_seo_' . $key,
				array(
					'single'            => true,
					'type'              => in_array( $type, array( 'int', 'score' ), true ) ? 'integer' : 'string',
					'show_in_rest'      => false,
					'auth_callback'     => fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id ),
					'sanitize_callback' => fn( $v ) => kufi_seo_sanitize_field( $type, $v ),
				)
			);
		}
	},
	20
);

/**
 * Sanitize one field value.
 *
 * @param string $type  Field type.
 * @param mixed  $value Raw value.
 * @return string|int
 */
function kufi_seo_sanitize_field( string $type, $value ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	switch ( $type ) {
		case 'textarea':
			return trim( (string) preg_replace( '/\s+/u', ' ', sanitize_textarea_field( $value ) ) );
		case 'url':
			return esc_url_raw( trim( $value ), array( 'http', 'https' ) );
		case 'bool':
			return '' === $value || '0' === $value || 'false' === $value ? '' : '1';
		case 'int':
			return absint( $value );
		case 'score':
			return max( 0, min( 100, (int) $value ) );
		case 'schema':
			return array_key_exists( $value, kufi_seo_schema_types( 'product' ) ) ? $value : '';
		case 'keywords':
			$list = array_filter( array_map( fn( $k ) => trim( sanitize_text_field( $k ) ), explode( ',', $value ) ) );
			return implode( ', ', array_slice( array_values( array_unique( $list ) ), 0, 5 ) );
		default:
			return sanitize_text_field( $value );
	}
}

/**
 * All SEO fields for a post.
 *
 * @param int $post_id Post ID.
 * @return array<string, string|int>
 */
function kufi_seo_post_meta( int $post_id ): array {
	$out = array();
	foreach ( kufi_seo_post_fields() as $key => $type ) {
		$v           = get_post_meta( $post_id, '_kufi_seo_' . $key, true );
		$out[ $key ] = in_array( $type, array( 'int', 'score' ), true ) ? (int) $v : (string) $v;
	}
	return $out;
}

/**
 * One SEO field of a post.
 *
 * @param int    $post_id Post ID.
 * @param string $key     Field key.
 * @return string
 */
function kufi_seo_meta( int $post_id, string $key ): string {
	return (string) get_post_meta( $post_id, '_kufi_seo_' . $key, true );
}

/**
 * Save SEO fields for a post. Empty values delete the meta row.
 *
 * @param int                  $post_id Post ID.
 * @param array<string, mixed> $data    Field values (unslashed).
 */
function kufi_seo_save_post_meta( int $post_id, array $data ): void {
	$fields = kufi_seo_post_fields();
	$was    = kufi_seo_meta( $post_id, 'noindex' );
	foreach ( $data as $key => $value ) {
		if ( ! isset( $fields[ $key ] ) ) {
			continue;
		}
		$clean = kufi_seo_sanitize_field( $fields[ $key ], $value );
		if ( '' === $clean || ( 0 === $clean && 'score' !== $fields[ $key ] ) ) {
			delete_post_meta( $post_id, '_kufi_seo_' . $key );
		} else {
			update_post_meta( $post_id, '_kufi_seo_' . $key, $clean );
		}
	}
	if ( array_key_exists( 'noindex', $data ) && kufi_seo_meta( $post_id, 'noindex' ) !== $was ) {
		kufi_seo_bump_cache();
	}
}

/**
 * SEO fields for a term.
 *
 * @param int $term_id Term ID.
 * @return array<string, string|int>
 */
function kufi_seo_term_meta( int $term_id ): array {
	$out = array();
	foreach ( kufi_seo_term_fields() as $key => $type ) {
		$v           = get_term_meta( $term_id, '_kufi_seo_' . $key, true );
		$out[ $key ] = 'int' === $type ? (int) $v : (string) $v;
	}
	return $out;
}

/**
 * Save SEO fields for a term.
 *
 * @param int                  $term_id Term ID.
 * @param array<string, mixed> $data    Values (unslashed).
 */
function kufi_seo_save_term_meta( int $term_id, array $data ): void {
	foreach ( kufi_seo_term_fields() as $key => $type ) {
		if ( ! array_key_exists( $key, $data ) ) {
			continue;
		}
		$clean = kufi_seo_sanitize_field( $type, $data[ $key ] );
		if ( '' === $clean || 0 === $clean ) {
			delete_term_meta( $term_id, '_kufi_seo_' . $key );
		} else {
			update_term_meta( $term_id, '_kufi_seo_' . $key, $clean );
		}
	}
	kufi_seo_bump_cache();
}

/**
 * Whether a post is kept out of search (its own setting or its type's).
 *
 * @param WP_Post $post Post.
 */
function kufi_seo_post_noindex( WP_Post $post ): bool {
	if ( '1' === kufi_seo_meta( $post->ID, 'noindex' ) ) {
		return true;
	}
	if ( 'attachment' === $post->post_type ) {
		return (bool) kufi_seo_get( 'noindex.attachment' );
	}
	return (bool) kufi_seo_type( $post->post_type )['noindex'];
}

/**
 * Whether a term archive is kept out of search.
 *
 * @param WP_Term $term Term.
 */
function kufi_seo_term_noindex( WP_Term $term ): bool {
	if ( '1' === (string) get_term_meta( $term->term_id, '_kufi_seo_noindex', true ) ) {
		return true;
	}
	return (bool) kufi_seo_tax( $term->taxonomy )['noindex'];
}
