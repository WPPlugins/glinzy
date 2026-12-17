<?php
/**
 * The plugin's REST routes (namespace glinzy/v1):
 * - verify: answers the one-time nonce while a connect is in progress (proof the request came from this site);
 * - feed: the product catalog in the Glinzy product feed v1 format, only once the site is connected;
 * - admin-token: a short token for the signed-in shop manager, for the Glinzy admin opened from WordPress admin.
 *
 * @package Glinzy
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'glinzy/v1',
			'/verify',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => 'glinzy_rest_verify',
			)
		);
		register_rest_route(
			'glinzy/v1',
			'/feed',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => 'glinzy_rest_feed',
			)
		);
		register_rest_route(
			'glinzy/v1',
			'/admin-token',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_woocommerce' );
				},
				'callback'            => 'glinzy_rest_admin_token',
			)
		);
	}
);

/** Echo the connect nonce only while it is pending, and only when the caller already knows it. */
function glinzy_rest_verify( WP_REST_Request $request ) {
	$pending = get_transient( 'glinzy_connect_nonce' );
	$asked   = (string) $request->get_param( 'nonce' );
	if ( ! $pending || '' === $asked || ! hash_equals( $pending, $asked ) ) {
		return new WP_Error( 'glinzy_no_connect', 'No connect in progress.', array( 'status' => 404 ) );
	}
	return rest_ensure_response( array( 'nonce' => $pending ) );
}

/**
 * Centimetres from the store's dimension unit (WooCommerce, Settings, Products: mm, cm, m, in or yd).
 * A decimal comma ("180,5") is a decimal point; beside a point, a comma is a thousands separator ("1,235.0").
 */
function glinzy_cm( $value ) {
	$s = str_replace( ' ', '', trim( (string) $value ) );
	$s = false !== strpos( $s, '.' ) ? str_replace( ',', '', $s ) : str_replace( ',', '.', $s );
	if ( ! is_numeric( $s ) ) {
		return null;
	}
	$n = (float) $s;
	if ( $n <= 0 ) {
		return null;
	}
	$factor = array(
		'mm' => 0.1,
		'cm' => 1,
		'm'  => 100,
		'in' => 2.54,
		'yd' => 91.44,
	);
	$unit   = strtolower( trim( (string) get_option( 'woocommerce_dimension_unit', 'cm' ) ) );
	$cm     = round( $n * ( isset( $factor[ $unit ] ) ? $factor[ $unit ] : 1 ), 1 );
	return $cm > 0 && $cm <= 1000 ? $cm : null;
}

/**
 * A product's dimensions in centimetres: w is WooCommerce's Length (the width across), d its Width, h its Height.
 * Without a Length, the Width is the width across. A variable product without its own dimensions takes those of its
 * first variation that has them (a variation without its own inherits the parent's, so the parent comes first).
 */
function glinzy_dims( $product ) {
	$length = glinzy_cm( $product->get_length() );
	$width  = glinzy_cm( $product->get_width() );
	$dims   = array_filter(
		array(
			'w' => null !== $length ? $length : $width,
			'd' => null !== $length ? $width : null,
			'h' => glinzy_cm( $product->get_height() ),
		)
	);
	if ( ! $dims && $product->is_type( 'variable' ) && function_exists( 'wc_get_product' ) ) {
		foreach ( array_slice( $product->get_children(), 0, 50 ) as $child_id ) {
			$child = wc_get_product( $child_id );
			$dims  = $child ? glinzy_dims( $child ) : null;
			if ( $dims ) {
				return $dims;
			}
		}
	}
	return $dims ? $dims : null;
}

/**
 * The catalog: published, visible products with an image. Ids are WooCommerce product ids. Each says whether it is in
 * stock (BAS-359: WooCommerce's own is_in_stock(), so back-order is in stock and a variable product is in stock while
 * any variation is). A store that hides sold-out products from its catalog hides them from Glinzy too (BAS-357):
 * WC_Product_Query does not apply that setting by itself. The feed then says how many it hid (BAS-425).
 */
/** Products per page of the feed; every page names the next (BAS-996 step 4: no limit at any size). */
define( 'GLINZY_FEED_PAGE', 500 );

/**
 * The names of a product's terms of one taxonomy, or none.
 *
 * @param int    $id  The product.
 * @param string $tax The taxonomy.
 */
function glinzy_term_names( $id, $tax ) {
	$terms = get_the_terms( $id, $tax );
	return is_array( $terms ) ? array_values( array_filter( array_map( function ( $t ) { return mb_substr( wp_strip_all_tags( $t->name ), 0, 120 ); }, $terms ) ) ) : array();
}

/**
 * What the store says of a product beyond its words (BAS-996 step 4): its tags, every category, its brand (WooCommerce's
 * own brands), its images' alt text and the attributes shown on its page. An attribute hidden from the page stays out,
 * and so does every ACF field: none says whether it is public.
 *
 * @param WC_Product $product The product.
 */
function glinzy_details( $product ) {
	$id   = $product->get_id();
	$alts = array();
	$imgs = array_merge( array( $product->get_image_id() ), (array) $product->get_gallery_image_ids() );
	foreach ( array_slice( array_filter( $imgs ), 0, 10 ) as $img ) {
		$alt = trim( wp_strip_all_tags( (string) get_post_meta( $img, '_wp_attachment_image_alt', true ) ) );
		if ( '' !== $alt ) {
			$alts[] = mb_substr( $alt, 0, 300 );
		}
	}
	$attributes = array();
	foreach ( (array) $product->get_attributes() as $attr ) {
		if ( ! is_object( $attr ) || ! $attr->get_visible() || count( $attributes ) >= 20 ) {
			continue;
		}
		$values = $attr->is_taxonomy() ? wc_get_product_terms( $id, $attr->get_name(), array( 'fields' => 'names' ) ) : $attr->get_options();
		$value  = implode( ', ', array_filter( array_map( 'wp_strip_all_tags', (array) $values ) ) );
		if ( '' !== $value ) {
			$attributes[ mb_substr( wp_strip_all_tags( wc_attribute_label( $attr->get_name() ) ), 0, 64 ) ] = mb_substr( $value, 0, 200 );
		}
	}
	$brands = taxonomy_exists( 'product_brand' ) ? glinzy_term_names( $id, 'product_brand' ) : array();
	return array(
		'tags'       => array_slice( glinzy_term_names( $id, 'product_tag' ), 0, 100 ),
		'categories' => array_slice( glinzy_term_names( $id, 'product_cat' ), 0, 20 ),
		'brand'      => $brands ? $brands[0] : null,
		'image_alts' => $alts,
		'attributes' => $attributes ? $attributes : new stdClass(),
	);
}

/**
 * One page of the catalog in feed v1; `next` is the next page's address, null on the last.
 *
 * @param WP_REST_Request|null $request The request; its `page` (from 1) picks the page.
 */
function glinzy_rest_feed( $request = null ) {
	if ( ! glinzy_connected() || ! function_exists( 'wc_get_products' ) ) {
		return new WP_Error( 'glinzy_not_connected', 'Not connected.', array( 'status' => 404 ) );
	}
	$page  = $request ? max( 1, absint( $request->get_param( 'page' ) ) ) : 1;
	$query = array(
		'status'     => 'publish',
		'visibility' => 'catalog',
		'limit'      => GLINZY_FEED_PAGE,
		'orderby'    => 'date',
		'order'      => 'DESC',
	);
	$hide = 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' );
	if ( $hide ) {
		$query['stock_status'] = array( 'instock', 'onbackorder' );
	}
	$found    = wc_get_products( array_merge( $query, array( 'page' => $page, 'paginate' => true ) ) );
	$products = $found->products;
	// Glinzy reads an empty list as a moment's failure and keeps the store's products (BAS-353), unless the list is
	// empty because every product is sold out and hidden (BAS-425): the feed then says how many it hid. Only when
	// WooCommerce found no product to list, and only when every catalog product is one of those sold out, so a moment
	// where it answers no product in stock, or no image resolves, still hides none.
	$hidden = 0;
	if ( $hide && ! $products && 1 === $page ) {
		$ids  = array( 'stock_status' => 'outofstock', 'limit' => 5000, 'return' => 'ids' );
		$sold = count( wc_get_products( array_merge( $query, $ids ) ) );
		unset( $query['stock_status'] );
		// One more than the sold-out count can reach: a store past the cap is never read as all sold out.
		$all    = count( wc_get_products( array_merge( $query, array( 'limit' => 5001, 'return' => 'ids' ) ) ) );
		$hidden = $sold === $all ? $sold : 0;
	}
	$out      = array();
	foreach ( $products as $product ) {
		// The feed is public: a password-protected product, its description included, stays out of it.
		$password = is_callable( array( $product, 'get_post_password' ) ) ? $product->get_post_password() : get_post_field( 'post_password', $product->get_id() );
		if ( '' !== (string) $password ) {
			continue;
		}
		$image = wp_get_attachment_image_url( $product->get_image_id(), 'large' );
		if ( ! $image ) {
			continue;
		}
		$terms = get_the_terms( $product->get_id(), 'product_cat' );
		$text  = wp_strip_all_tags( $product->get_short_description() . "\n" . $product->get_description() );
		$price = $product->get_price();
		$out[] = array_merge( array(
			'id'          => (string) $product->get_id(),
			'title'       => mb_substr( wp_strip_all_tags( $product->get_name() ), 0, 200 ),
			'category'    => is_array( $terms ) && $terms ? mb_substr( $terms[0]->name, 0, 120 ) : null,
			'description' => mb_substr( trim( $text ), 0, 5000 ),
			'image'       => $image,
			'price'       => '' === $price ? null : (float) $price,
			// The price before the sale, while the product is on sale (Glinzy shows it while an image is made).
			'compare_at_price' => $product->is_on_sale() && '' !== $product->get_regular_price() ? (float) $product->get_regular_price() : null,
			'dims'        => glinzy_dims( $product ),
			'in_stock'    => (bool) $product->is_in_stock(),
		), glinzy_details( $product ) );
	}
	return rest_ensure_response(
		array(
			'version'             => 1,
			'currency'            => get_woocommerce_currency(),
			'products'            => $out,
			'hidden_out_of_stock' => $hidden,
			'next'                => $page < (int) $found->max_num_pages ? add_query_arg( array( 'page' => $page + 1 ), rest_url( 'glinzy/v1/feed' ) ) : null,
		)
	);
}

/** A token for the signed-in shop manager (cookie + REST nonce, manage_woocommerce). */
function glinzy_rest_admin_token() {
	$token = glinzy_token( get_current_user_id() );
	if ( ! $token ) {
		return new WP_Error( 'glinzy_not_connected', 'Not connected.', array( 'status' => 409 ) );
	}
	return rest_ensure_response( array( 'token' => $token ) );
}

// The catalog changed: tell Glinzy once, a minute later, however many products were saved. A stock status that changes
// (an order sells a product out, a restock) counts too (BAS-359): it can change without a product save.
// So does turning WooCommerce's "Hide out of stock items" on or off (BAS-357): the feed then lists other products.
foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_delete_product', 'woocommerce_trash_product', 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'update_option_woocommerce_hide_out_of_stock_items', 'add_option_woocommerce_hide_out_of_stock_items' ) as $glinzy_hook ) {
	add_action( $glinzy_hook, 'glinzy_schedule_ping' );
}

/** Schedule one ping for the next minute. */
function glinzy_schedule_ping() {
	if ( glinzy_connected() && ! wp_next_scheduled( 'glinzy_sync_ping' ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'glinzy_sync_ping' );
	}
}

add_action(
	'glinzy_sync_ping',
	function () {
		glinzy_call( 'POST', '/api/wp/sync' );
	}
);
