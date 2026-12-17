<?php
/**
 * The storefront: the Glinzy loader, the button under "Add to cart" on every product page, the optional chat bubble,
 * and adding to the WooCommerce cart from the Glinzy window. The loader (app.glinzy.com/loader.js) does the rest.
 *
 * @package Glinzy
 */

defined( 'ABSPATH' ) || exit;

/** True when the window should show: connected, and the store is active on app.glinzy.com. */
function glinzy_live() {
	$config = glinzy_config();
	return is_array( $config ) && isset( $config['status'] ) && 'active' === $config['status'];
}

/** The shopper's language for the button, from the site's locale ("he_IL" → "he"). */
function glinzy_lang() {
	return substr( determine_locale(), 0, 2 );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! glinzy_live() ) {
			return;
		}
		// The bubble is drawn only where the plugin puts a .glinzy-chat element (data-chat="false" turns off the page-wide default).
		wp_enqueue_script( 'glinzy-loader', glinzy_app() . '/loader.js', array(), null, array( 'strategy' => 'defer', 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the loader is versioned by its own contract.
		// Versioned by its contents too: a changed script is a new address for every cache, even within one release (#261).
		$glinzy_cart = plugin_dir_path( GLINZY_FILE ) . 'assets/glinzy-cart.js';
		$glinzy_ver  = GLINZY_VERSION . ( is_readable( $glinzy_cart ) ? '-' . substr( md5_file( $glinzy_cart ), 0, 8 ) : '' );
		wp_enqueue_script( 'glinzy-cart', plugins_url( 'assets/glinzy-cart.js', GLINZY_FILE ), array(), $glinzy_ver, array( 'strategy' => 'defer', 'in_footer' => true ) );
		wp_localize_script( 'glinzy-cart', 'glinzyCart', array( 'cartUrl' => wc_get_cart_url(), 'ajaxUrl' => WC_AJAX::get_endpoint( 'glinzy_add_to_cart' ) ) );
	}
);

/**
 * "Add to cart" from the Glinzy window (assets/glinzy-cart.js). A variable product with no variation chosen is not
 * added: the answer says to choose, with the product's page (owner, 2026-11-22). Anything else is WooCommerce's own
 * add_to_cart, whose refusal carries the product's page too.
 */
function glinzy_ajax_add_to_cart() {
	$id      = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce's own add_to_cart takes no nonce either.
	// The image the shopper added from (BAS-144): kept on the cart line WooCommerce makes in this request (orders.php).
	$GLOBALS['glinzy_adding_job'] = glinzy_job_id( isset( $_POST['glinzy_job'] ) ? wp_unslash( $_POST['glinzy_job'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$product = $id ? wc_get_product( $id ) : false;
	// Products whose page asks for a choice first (review, 2026-11-23): variable ones (subscriptions too), a group of
	// products, and a variation with an "Any …" option whose value the store's form did not send (BAS-307).
	if ( $product && ( $product->is_type( 'variable' ) || $product->is_type( 'variable-subscription' ) || $product->is_type( 'grouped' ) ) ) {
		wp_send_json( array( 'error' => true, 'choose' => true, 'product_url' => get_permalink( $id ) ) );
	}
	if ( $product && $product->is_type( 'variation' ) && in_array( '', (array) $product->get_variation_attributes(), true ) ) {
		glinzy_add_any_variation( $product );
	}
	// An external (affiliate) product is bought on its own page, never in this cart.
	if ( $product && $product->is_type( 'external' ) ) {
		wp_send_json( array( 'error' => true, 'product_url' => get_permalink( $id ) ) );
	}
	WC_AJAX::add_to_cart();
}
/**
 * A variation with an "Any" option names its value only in the store's form on the product page, which the cart script
 * sends with the add (BAS-307). WooCommerce's own add_to_cart takes the options from the variation alone, so this one
 * is added here, through WooCommerce's cart, which refuses a value the product does not have. With an option still
 * empty, the answer is to choose on the product's page, as before.
 */
function glinzy_add_any_variation( $variation ) {
	// As WooCommerce's own add_to_cart: its product filter, and only a published product is reported as added.
	$parent  = apply_filters( 'woocommerce_add_to_cart_product_id', $variation->get_parent_id() );
	$options = (array) $variation->get_variation_attributes();
	foreach ( $options as $key => $value ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce's own add_to_cart takes no nonce either.
		if ( '' === $value && isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ) {
			$options[ $key ] = wc_clean( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
	}
	if ( in_array( '', $options, true ) ) {
		wp_send_json( array( 'error' => true, 'choose' => true, 'product_url' => get_permalink( $parent ) ) );
	}
	$qty = empty( $_POST['quantity'] ) ? 1 : wc_stock_amount( wp_unslash( $_POST['quantity'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	// The same checks and signals as WooCommerce's own add_to_cart, so other plugins see this add as any other.
	$passed = apply_filters( 'woocommerce_add_to_cart_validation', true, $parent, $qty, $variation->get_id(), $options );
	if ( $passed && false !== WC()->cart->add_to_cart( $parent, $qty, $variation->get_id(), $options ) && 'publish' === get_post_status( $parent ) ) {
		do_action( 'woocommerce_ajax_added_to_cart', $parent );
		WC_AJAX::get_refreshed_fragments();
	}
	// WooCommerce's cart keeps its own reason as a notice, shown on the product page the window offers (Q20).
	wp_send_json( array( 'error' => true, 'product_url' => get_permalink( $parent ) ) );
}
// WooCommerce's own endpoints (/?wc-ajax=…) run for every visitor, signed in or not.
add_action( 'wc_ajax_glinzy_add_to_cart', 'glinzy_ajax_add_to_cart' );

add_filter(
	'script_loader_tag',
	function ( $tag, $handle ) {
		if ( 'glinzy-loader' !== $handle ) {
			return $tag;
		}
		$attrs = sprintf( ' data-glinzy-app="%s" data-glinzy-key="%s" data-chat="false"', esc_attr( glinzy_app() ), esc_attr( get_option( 'glinzy_public_key' ) ) );
		return str_replace( ' src=', $attrs . ' src=', $tag );
	},
	10,
	2
);

/** The look set in the Glinzy admin, as the loader's data attributes. */
function glinzy_look_attrs( $look, $with_place ) {
	$out = '';
	if ( ! empty( $look['label'] ) ) {
		$out .= sprintf( ' data-label="%s"', esc_attr( $look['label'] ) );
	}
	if ( ! empty( $look['accent'] ) && preg_match( '/^#[0-9a-f]{6}$/i', $look['accent'] ) ) {
		$out .= sprintf( ' data-glinzy-accent="%s"', esc_attr( $look['accent'] ) );
	}
	// Text, the Glinzy mark or both, and filled with the store's colour (set in the Glinzy admin).
	if ( isset( $look['style'] ) && in_array( $look['style'], array( 'text', 'icon', 'both' ), true ) ) {
		$out .= sprintf( ' data-glinzy-style="%s"', esc_attr( $look['style'] ) );
	}
	if ( isset( $look['fill'] ) && '1' === $look['fill'] ) {
		$out .= ' data-glinzy-fill="1"';
	}
	// The store's own logo (set in the Glinzy admin), drawn in place of the Glinzy mark: an https address only.
	if ( ! empty( $look['logo'] ) && is_string( $look['logo'] ) && 0 === strpos( $look['logo'], 'https://' ) ) {
		$out .= sprintf( ' data-glinzy-logo="%s"', esc_attr( $look['logo'] ) );
	}
	// The chat bubble's place (set in the Glinzy admin): the left corner, and a distance from the bottom and from the side
	// of 0 to 200 px. Nothing is printed for the default, bottom right and 20 px, which is what the loader draws.
	if ( ! $with_place ) {
		if ( isset( $look['corner'] ) && 'bottom-left' === $look['corner'] ) {
			$out .= ' data-glinzy-corner="bottom-left"';
		}
		foreach ( array( 'bottom', 'side' ) as $key ) {
			if ( isset( $look[ $key ] ) && is_scalar( $look[ $key ] ) && preg_match( '/^\d{1,3}$/', (string) $look[ $key ] ) && (int) $look[ $key ] <= 200 ) {
				$out .= sprintf( ' data-glinzy-%s="%d"', $key, (int) $look[ $key ] );
			}
		}
	}
	// The three switches (BAS-1160): only the admin's "on" or "off" is printed; unset prints nothing, so the plugin's own
	// option or the loader's default decides.
	if ( ! $with_place ) {
		foreach ( array( 'lift', 'drag', 'first' ) as $key ) {
			if ( isset( $look[ $key ] ) && in_array( $look[ $key ], array( 'on', 'off' ), true ) ) {
				$out .= sprintf( ' data-glinzy-%s="%s"', $key, $look[ $key ] );
			}
		}
	}
	if ( $with_place && isset( $look['position'] ) && 'image' === $look['position'] ) {
		$out .= ' data-glinzy-position="image"';
		if ( ! empty( $look['corner'] ) && preg_match( '/^(top|bottom)-(left|right)$/', $look['corner'] ) ) {
			$out .= sprintf( ' data-glinzy-corner="%s"', esc_attr( $look['corner'] ) );
		}
	}
	return $out;
}

// The button, once, under the add-to-cart form of every product page.
add_action(
	'woocommerce_after_add_to_cart_form',
	function () {
		global $product;
		if ( ! glinzy_live() || ! $product instanceof WC_Product || ! $product->get_image_id() ) {
			return;
		}
		$config = glinzy_config();
		$image  = wp_get_attachment_image_url( $product->get_image_id(), 'large' );
		printf(
			'<div class="glinzy-root" data-glinzy-button data-glinzy-product="%1$s" data-glinzy-title="%2$s" data-glinzy-image="%3$s" data-glinzy-locale="%4$s" data-glinzy-currency="%5$s"%6$s></div>',
			esc_attr( $product->get_id() ),
			esc_attr( wp_strip_all_tags( $product->get_name() ) ),
			esc_url( $image ),
			esc_attr( glinzy_lang() ),
			esc_attr( get_woocommerce_currency() ),
			glinzy_look_attrs( isset( $config['button'] ) ? $config['button'] : array(), true ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in glinzy_look_attrs.
		);
	}
);

// The chat bubble on every page, only when the store owner turned it on. Its default text names no brand.
add_action(
	'wp_footer',
	function () {
		if ( ! get_option( 'glinzy_bubble' ) || ! glinzy_live() ) {
			return;
		}
		$config = glinzy_config();
		$look   = isset( $config['bubble'] ) ? $config['bubble'] : array();
		if ( empty( $look['label'] ) ) {
			$look['label'] = 'he' === glinzy_lang() ? 'עזרה בעיצוב' : __( 'Design help', 'glinzy' );
		}
		// A shopper can drag the bubble only where the admin turned it on (owner, 2026-12-17).
		if ( ! isset( $look['drag'] ) || ! in_array( $look['drag'], array( 'on', 'off' ), true ) ) {
			$look['drag'] = 'off';
		}
		// The chat on a shopper's first visit, where the store owner turned it on (BAS-1101; the loader's first.js).
		printf( '<div class="glinzy-chat" hidden data-glinzy-locale="%s"%s%s></div>', esc_attr( glinzy_lang() ), glinzy_look_attrs( $look, false ), get_option( 'glinzy_first' ) && empty( $look['first'] ) ? ' data-glinzy-first="on"' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in glinzy_look_attrs.
	}
);
