<?php
/**
 * Structured data: one JSON-LD graph per page.
 *
 * @package KufiSEO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp',
	function () {
		if ( is_admin() || ! kufi_seo_front_active() || is_feed() || is_robots() ) {
			return;
		}
		add_action( 'wp_head', 'kufi_seo_print_schema', 30 );
		if ( function_exists( 'WC' ) && isset( WC()->structured_data ) ) {
			remove_action( 'wp_footer', array( WC()->structured_data, 'output_structured_data' ), 10 );
		}
	}
);

/** Print the graph. */
function kufi_seo_print_schema(): void {
	$graph = kufi_seo_schema_graph();
	if ( ! $graph ) {
		return;
	}
	$json = wp_json_encode(
		array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		),
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
	);
	if ( $json ) {
		wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json' ) );
	}
}

/**
 * Build the graph for the current request.
 *
 * @return array<int, array<string, mixed>>
 */
function kufi_seo_schema_graph(): array {
	$ctx = kufi_seo_context();
	if ( '404' === $ctx['kind'] ) {
		return array();
	}
	$home   = home_url( '/' );
	$graph  = array();
	$entity = kufi_seo_schema_entity();
	$graph[] = $entity;
	$website = array(
		'@type'      => 'WebSite',
		'@id'        => $home . '#website',
		'url'        => $home,
		'name'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'publisher'  => array( '@id' => $entity['@id'] ),
		'inLanguage' => get_bloginfo( 'language' ),
	);
	$tagline = wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
	if ( '' !== $tagline ) {
		$website['description'] = $tagline;
	}
	$website['potentialAction'] = array(
		'@type'       => 'SearchAction',
		'target'      => array(
			'@type'       => 'EntryPoint',
			'urlTemplate' => add_query_arg( 's', '{search_term_string}', $home ),
		),
		'query-input' => 'required name=search_term_string',
	);
	$graph[] = $website;

	$post     = $ctx['post'] instanceof WP_Post ? $ctx['post'] : null;
	$override = $post ? kufi_seo_meta( $post->ID, 'schema' ) : '';
	$schema   = $post ? ( '' !== $override ? $override : kufi_seo_type( $post->post_type )['schema'] ) : '';
	if ( 'none' === $schema ) {
		return (array) apply_filters( 'kufi_seo_schema_graph', $graph, $ctx );
	}

	$url     = '' !== $ctx['canonical'] ? (string) $ctx['canonical'] : home_url( add_query_arg( array() ) );
	$page_id = $url . '#webpage';
	$types   = array(
		'term'    => 'CollectionPage',
		'archive' => 'CollectionPage',
		'posts'   => 'CollectionPage',
		'home'    => 'CollectionPage',
		'date'    => 'CollectionPage',
		'author'  => 'ProfilePage',
		'search'  => 'SearchResultsPage',
	);
	$is_post   = $post && in_array( $ctx['kind'], array( 'single', 'front' ), true );
	$page_type = $types[ $ctx['kind'] ] ?? 'WebPage';
	if ( $is_post && in_array( $schema, array( 'AboutPage', 'ContactPage' ), true ) ) {
		$page_type = $schema;
	}
	$page = array(
		'@type'      => $page_type,
		'@id'        => $page_id,
		'url'        => $url,
		'name'       => (string) $ctx['title'],
		'isPartOf'   => array( '@id' => $home . '#website' ),
		'inLanguage' => get_bloginfo( 'language' ),
	);
	if ( '' !== $ctx['desc'] ) {
		$page['description'] = (string) $ctx['desc'];
	}
	if ( in_array( $ctx['kind'], array( 'home', 'front' ), true ) ) {
		$page['about'] = array( '@id' => $entity['@id'] );
	}
	$img = $ctx['image'];
	if ( is_array( $img ) && '' !== $img['url'] && ( $post || 'term' === $ctx['kind'] ) ) {
		$graph[]                     = kufi_seo_schema_image( $img, $url . '#primaryimage' );
		$page['primaryImageOfPage'] = array( '@id' => $url . '#primaryimage' );
	}
	if ( $is_post ) {
		$page['datePublished'] = get_post_time( 'c', true, $post );
		$page['dateModified']  = get_post_modified_time( 'c', true, $post );
	}
	$trail = kufi_seo_breadcrumb_trail();
	if ( count( $trail ) > 1 && ! in_array( $ctx['kind'], array( 'home', 'front' ), true ) ) {
		$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		$items              = array();
		foreach ( $trail as $i => $crumb ) {
			$item = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $crumb['name'],
			);
			if ( $i < count( $trail ) - 1 && '' !== $crumb['url'] ) {
				$item['item'] = $crumb['url'];
			}
			$items[] = $item;
		}
		$graph[] = array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . '#breadcrumb',
			'itemListElement' => $items,
		);
	}
	$graph[] = $page;

	if ( $post && 'single' === $ctx['kind'] ) {
		if ( in_array( $schema, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) ) {
			$graph = array_merge( $graph, kufi_seo_schema_article( $post, $schema, $url, $entity['@id'], is_array( $img ) ) );
		} elseif ( 'Product' === $schema && function_exists( 'wc_get_product' ) ) {
			$product = kufi_seo_schema_product( $post, $url, $entity['@id'] );
			if ( $product ) {
				$graph[] = $product;
			}
		}
	}
	return (array) apply_filters( 'kufi_seo_schema_graph', $graph, $ctx );
}

/**
 * Organization, local business or person behind the site.
 *
 * @return array<string, mixed>
 */
function kufi_seo_schema_entity(): array {
	$home   = home_url( '/' );
	$person = 'person' === kufi_seo_get( 'entity' );
	$node   = array(
		'@type' => $person ? 'Person' : 'Organization',
		'@id'   => $home . ( $person ? '#person' : '#organization' ),
		'name'  => kufi_seo_entity_name(),
		'url'   => $home,
	);
	$logo = kufi_seo_image( kufi_seo_entity_image_id() );
	if ( $logo ) {
		$node[ $person ? 'image' : 'logo' ] = kufi_seo_schema_image( $logo, $home . '#logo' );
	}
	$same = kufi_seo_same_as();
	if ( $same ) {
		$node['sameAs'] = $same;
	}
	$l = (array) kufi_seo_get( 'local', array() );
	if ( ! $person && ! empty( $l['enabled'] ) ) {
		$node['@type'] = array( 'Organization', (string) ( $l['type'] ?? 'LocalBusiness' ) );
		$address       = array_filter(
			array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => (string) ( $l['street'] ?? '' ),
				'addressLocality' => (string) ( $l['city'] ?? '' ),
				'addressRegion'   => (string) ( $l['region'] ?? '' ),
				'postalCode'      => (string) ( $l['postal'] ?? '' ),
				'addressCountry'  => (string) ( $l['country'] ?? '' ),
			)
		);
		if ( count( $address ) > 1 ) {
			$node['address'] = $address;
		}
		foreach ( array( 'phone' => 'telephone', 'email' => 'email', 'price_range' => 'priceRange' ) as $k => $prop ) {
			if ( ! empty( $l[ $k ] ) ) {
				$node[ $prop ] = (string) $l[ $k ];
			}
		}
		$hours = array_values( array_filter( array_map( 'trim', (array) preg_split( '/\R/u', (string) ( $l['hours'] ?? '' ) ) ) ) );
		if ( $hours ) {
			$node['openingHours'] = $hours;
		}
		if ( '' !== (string) ( $l['lat'] ?? '' ) && '' !== (string) ( $l['lng'] ?? '' ) ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $l['lat'],
				'longitude' => (float) $l['lng'],
			);
		}
		if ( $logo ) {
			$node['image'] = array( '@id' => $home . '#logo' );
		}
	}
	return $node;
}

/**
 * ImageObject node.
 *
 * @param array<string, mixed> $img Image data.
 * @param string               $id  Node ID.
 * @return array<string, mixed>
 */
function kufi_seo_schema_image( array $img, string $id ): array {
	$node = array(
		'@type'      => 'ImageObject',
		'@id'        => $id,
		'url'        => $img['url'],
		'contentUrl' => $img['url'],
	);
	if ( ! empty( $img['width'] ) ) {
		$node['width']  = (int) $img['width'];
		$node['height'] = (int) $img['height'];
	}
	if ( '' !== (string) ( $img['alt'] ?? '' ) ) {
		$node['caption'] = (string) $img['alt'];
	}
	return $node;
}

/**
 * Article node plus its author.
 *
 * @param WP_Post $post      Post.
 * @param string  $type      Article, BlogPosting or NewsArticle.
 * @param string  $url       Page URL.
 * @param string  $publisher Publisher node ID.
 * @param bool    $has_image Primary image node exists.
 * @return array<int, array<string, mixed>>
 */
function kufi_seo_schema_article( WP_Post $post, string $type, string $url, string $publisher, bool $has_image ): array {
	$home      = home_url( '/' );
	$author_id = (int) $post->post_author;
	$person_id = $home . '#/schema/person/' . substr( md5( 'kufi-seo' . $author_id ), 0, 12 );
	$author    = array(
		'@type' => 'Person',
		'@id'   => $person_id,
		'name'  => (string) get_the_author_meta( 'display_name', $author_id ),
	);
	$authors_open = ! ( function_exists( 'kufi_setting' ) && kufi_setting( 'block_authors' ) ) && ! kufi_seo_get( 'noindex.author' );
	if ( $authors_open ) {
		$author['url'] = get_author_posts_url( $author_id );
	}
	$bio = (string) get_the_author_meta( 'description', $author_id );
	if ( '' !== $bio ) {
		$author['description'] = kufi_seo_trim( $bio, 300 );
	}
	$site = (string) get_the_author_meta( 'user_url', $author_id );
	if ( '' !== $site ) {
		$author['sameAs'] = array( $site );
	}
	$article = array(
		'@type'            => $type,
		'@id'              => $url . '#article',
		'headline'         => mb_substr( wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ), 0, 110 ),
		'datePublished'    => get_post_time( 'c', true, $post ),
		'dateModified'     => get_post_modified_time( 'c', true, $post ),
		'author'           => array( '@id' => $person_id ),
		'publisher'        => array( '@id' => $publisher ),
		'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
		'isPartOf'         => array( '@id' => $url . '#webpage' ),
		'inLanguage'       => get_bloginfo( 'language' ),
	);
	$ctx = kufi_seo_context();
	if ( '' !== $ctx['desc'] ) {
		$article['description'] = (string) $ctx['desc'];
	}
	if ( $has_image ) {
		$article['image'] = array( '@id' => $url . '#primaryimage' );
	}
	$words = kufi_seo_word_count( (string) $post->post_content );
	if ( $words ) {
		$article['wordCount'] = $words;
	}
	$cat = kufi_seo_primary_term( $post );
	if ( $cat ) {
		$article['articleSection'] = wp_specialchars_decode( $cat->name, ENT_QUOTES );
	}
	$tags = get_the_tags( $post->ID );
	if ( is_array( $tags ) && $tags ) {
		$article['keywords'] = implode( ', ', wp_list_pluck( $tags, 'name' ) );
	}
	return array( $article, $author );
}

/**
 * Product node for a WooCommerce product.
 *
 * @param WP_Post $post   Post.
 * @param string  $url    Page URL.
 * @param string  $seller Seller node ID.
 * @return array<string, mixed>|null
 */
function kufi_seo_schema_product( WP_Post $post, string $url, string $seller ): ?array {
	$product = wc_get_product( $post->ID );
	if ( ! $product ) {
		return null;
	}
	$node = array(
		'@type'            => 'Product',
		'@id'              => $url . '#product',
		'name'             => wp_specialchars_decode( $product->get_name(), ENT_QUOTES ),
		'url'              => $url,
		'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
	);
	$desc = kufi_seo_trim( kufi_seo_plain( $product->get_short_description() ? $product->get_short_description() : $product->get_description() ), 500 );
	if ( '' !== $desc ) {
		$node['description'] = $desc;
	}
	if ( $product->get_sku() ) {
		$node['sku'] = $product->get_sku();
	}
	$images = array();
	foreach ( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) as $id ) {
		$img = kufi_seo_image( (int) $id );
		if ( $img ) {
			$images[] = $img['url'];
		}
	}
	if ( $images ) {
		$node['image'] = $images;
	}
	if ( taxonomy_exists( 'product_brand' ) ) {
		$brands = get_the_terms( $post->ID, 'product_brand' );
		if ( is_array( $brands ) && $brands ) {
			$node['brand'] = array(
				'@type' => 'Brand',
				'name'  => $brands[0]->name,
			);
		}
	}
	$currency = get_woocommerce_currency();
	$stock    = array(
		'instock'     => 'https://schema.org/InStock',
		'outofstock'  => 'https://schema.org/OutOfStock',
		'onbackorder' => 'https://schema.org/BackOrder',
	);
	$avail    = $stock[ $product->get_stock_status() ] ?? 'https://schema.org/InStock';
	if ( $product->is_type( 'variable' ) ) {
		$prices = $product->get_variation_prices( true );
		$list   = array_filter( array_map( 'floatval', (array) ( $prices['price'] ?? array() ) ) );
		if ( $list ) {
			$node['offers'] = array(
				'@type'         => 'AggregateOffer',
				'lowPrice'      => wc_format_decimal( min( $list ), wc_get_price_decimals() ),
				'highPrice'     => wc_format_decimal( max( $list ), wc_get_price_decimals() ),
				'offerCount'    => count( $list ),
				'priceCurrency' => $currency,
				'availability'  => $avail,
				'seller'        => array( '@id' => $seller ),
			);
		}
	} elseif ( '' !== (string) $product->get_price() ) {
		$until = $product->is_on_sale() && $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->date( 'Y-m-d' ) : gmdate( 'Y-12-31', strtotime( '+1 year' ) );
		$node['offers'] = array(
			'@type'           => 'Offer',
			'price'           => wc_format_decimal( wc_get_price_to_display( $product ), wc_get_price_decimals() ),
			'priceCurrency'   => $currency,
			'priceValidUntil' => $until,
			'availability'    => $avail,
			'url'             => $url,
			'seller'          => array( '@id' => $seller ),
		);
	}
	if ( $product->get_review_count() > 0 && $product->get_average_rating() > 0 ) {
		$node['aggregateRating'] = array(
			'@type'       => 'AggregateRating',
			'ratingValue' => (float) $product->get_average_rating(),
			'reviewCount' => (int) $product->get_review_count(),
		);
	}
	return $node;
}
