<?php
/**
 * Orders from Glinzy (BAS-144, owner 2026-11-24). The Glinzy window's add keeps the image's job id on the cart line,
 * so it lasts as long as WooCommerce keeps the cart and a product added with the store's own button gets none. At
 * checkout (classic or block) it is written on the order line and on the order as _glinzy_job. Each change to such an
 * order (paid, refunded, cancelled, edited, trashed, deleted) marks it due; a minute later the plugin tells Glinzy the
 * whole order as it is then: its id, status, whether WooCommerce counts it as paid, the currency, its total less refunds
 * and the Glinzy lines (product, variation, quantity, value). Never a name, an email, an address or a phone. What Glinzy did not take is sent
 * again at the next hourly run. Nothing is sent during checkout or payment.
 *
 * @package Glinzy
 */

defined( 'ABSPATH' ) || exit;

/** At most this many orders wait to be sent; past it a new one waits for room (a store whose Glinzy is gone for days). */
const GLINZY_ORDERS_DUE_MAX = 2000;
/** Orders in one call to Glinzy. */
const GLINZY_ORDERS_BATCH = 50;

/** A job id as Glinzy makes them (a UUID), in lower case, or ''. */
function glinzy_job_id( $value ) {
	return is_string( $value ) && preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value ) ? strtolower( $value ) : '';
}

/**
 * The cart line a window's add makes names its image (frontend.php sets the job id for that one request). Cart item
 * data is part of the line's key, so the same product added with the store's own button is a line of its own.
 */
function glinzy_cart_item_data( $data ) {
	if ( ! empty( $GLOBALS['glinzy_adding_job'] ) && is_array( $data ) ) {
		$data['glinzy_job'] = $GLOBALS['glinzy_adding_job'];
	}
	return $data;
}
add_filter( 'woocommerce_add_cart_item_data', 'glinzy_cart_item_data', 10, 1 );

/** Checkout: the Glinzy line's job on the order line, and every job of the order on the order. */
function glinzy_order_line_item( $item, $cart_item_key, $values, $order ) {
	$job = glinzy_job_id( is_array( $values ) && isset( $values['glinzy_job'] ) ? $values['glinzy_job'] : '' );
	if ( ! $job ) {
		return;
	}
	$item->add_meta_data( '_glinzy_job', $job, true );
	$jobs = array_filter( explode( ',', (string) $order->get_meta( '_glinzy_job' ) ) );
	$order->update_meta_data( '_glinzy_job', implode( ',', array_unique( array_merge( $jobs, array( $job ) ) ) ) );
}
add_action( 'woocommerce_checkout_create_order_line_item', 'glinzy_order_line_item', 10, 4 );

/**
 * Marks an order with a Glinzy line due to be sent, once however many hooks fire for one change. `$gone`: the order is
 * being deleted, so it is reported as gone (it cannot be read once it is). A refund marks its order.
 */
function glinzy_order_due( $order_id, $gone = false ) {
	if ( ! function_exists( 'wc_get_order' ) ) {
		return;
	}
	$order = $order_id instanceof WC_Order ? $order_id : wc_get_order( $order_id );
	if ( $order && 'shop_order_refund' === $order->get_type() && method_exists( $order, 'get_parent_id' ) ) {
		$order = wc_get_order( $order->get_parent_id() );
	}
	if ( ! $order || '' === (string) $order->get_meta( '_glinzy_job' ) ) {
		return;
	}
	$id  = (string) $order->get_id();
	$due = (array) get_option( 'glinzy_orders_due', array() );
	if ( ! isset( $due[ $id ] ) && count( $due ) >= GLINZY_ORDERS_DUE_MAX ) {
		return;
	}
	// A stamp, so a change while a send is under way is sent again; "gone" stays gone.
	$due[ $id ] = $gone || ( isset( $due[ $id ] ) && 'gone' === $due[ $id ] ) ? 'gone' : time();
	update_option( 'glinzy_orders_due', $due, false );
	if ( ! wp_next_scheduled( 'glinzy_orders_send' ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'glinzy_orders_send' );
	}
}
// WooCommerce's order hooks, for orders kept in its own tables (HPOS) and as posts alike.
add_action( 'woocommerce_order_status_changed', function ( $order_id ) { glinzy_order_due( $order_id ); } );
add_action( 'woocommerce_update_order', function ( $order_id ) { glinzy_order_due( $order_id ); } );
add_action( 'woocommerce_order_refunded', function ( $order_id ) { glinzy_order_due( $order_id ); } );
add_action( 'woocommerce_refund_deleted', function ( $refund_id, $order_id = 0 ) { glinzy_order_due( $order_id ); }, 10, 2 );
add_action( 'woocommerce_trash_order', function ( $order_id ) { glinzy_order_due( $order_id ); } );
add_action( 'woocommerce_untrash_order', function ( $order_id ) { glinzy_order_due( $order_id ); } );
add_action( 'woocommerce_before_delete_order', function ( $order_id ) { glinzy_order_due( $order_id, true ); } );

/** One order as Glinzy is told it: the Glinzy lines only, each worth its total after coupons and refunds. */
function glinzy_order_report( $id, $order ) {
	$now = gmdate( 'c' );
	if ( ! $order ) {
		return array( 'id' => $id, 'status' => 'deleted', 'paid' => false, 'paid_at' => null, 'modified' => $now, 'currency' => get_woocommerce_currency(), 'total' => null, 'lines' => array() );
	}
	// A subscription renewal copies its first order's lines, image included: only the first order came from Glinzy.
	$renewal  = function_exists( 'wcs_order_contains_renewal' ) && wcs_order_contains_renewal( $order );
	$status   = (string) $order->get_status();
	$with_tax = wc_prices_include_tax();
	// A refund of a plain amount, tied to no line, lowers each Glinzy line by its share of the order (owner, 2026-11-25).
	$plain = 0.0;
	foreach ( (array) $order->get_refunds() as $refund ) {
		if ( ! $refund->get_items( array( 'line_item', 'shipping', 'fee' ) ) ) {
			$plain += (float) $refund->get_amount();
		}
	}
	$total = (float) $order->get_total();
	$share = $plain > 0 && $total > 0 ? max( 0.0, 1 - $plain / $total ) : 1.0;
	$lines = array();
	foreach ( $order->get_items() as $item_id => $item ) {
		$job = glinzy_job_id( $item->get_meta( '_glinzy_job' ) );
		if ( ! $job ) {
			continue;
		}
		$line = (float) $item->get_total();
		$tax  = (float) $item->get_total_tax();
		// Refunded on the line, without its tax; with tax added back in the line's own proportion when the store enters
		// its prices with tax, so the value is what the shopper saw.
		$left  = max( 0.0, $line - (float) $order->get_total_refunded_for_item( $item_id ) );
		$value = $with_tax && $line > 0 ? $left * ( $line + $tax ) / $line : $left;
		$lines[] = array(
			'product'   => (string) $item->get_product_id(),
			'variation' => $item->get_variation_id() ? (string) $item->get_variation_id() : null,
			'qty'       => max( 0, (int) $item->get_quantity() + (int) $order->get_qty_refunded_for_item( $item_id ) ),
			'value'     => round( $value * $share, wc_get_price_decimals() ),
			'job'       => $job,
		);
	}
	$paid     = $order->get_date_paid();
	$modified = $order->get_date_modified();
	return array(
		'id'       => $id,
		'status'   => substr( preg_replace( '/[^a-z0-9_-]/', '', strtolower( $status ) ), 0, 40 ),
		'paid'     => ! $renewal && in_array( $status, (array) wc_get_is_paid_statuses(), true ),
		'paid_at'  => $paid ? $paid->date( 'c' ) : null,
		'modified' => $modified ? $modified->date( 'c' ) : $now,
		'currency' => (string) $order->get_currency(),
		// The whole order as WooCommerce shows it (every line, shipping, fees, tax), less refunds (owner, 2026-11-25).
		'total'    => round( max( 0.0, $total - (float) $order->get_total_refunded() ), wc_get_price_decimals() ),
		'lines'    => $lines,
	);
}

/**
 * Sends the orders due, 50 at a time. Kept for the next run when Glinzy cannot be reached, is busy, failed to keep one
 * or the site is not connected; dropped when Glinzy took them, or refused them for good (an order it cannot read, not a
 * call it reads, or another site's address).
 */
function glinzy_orders_send() {
	$due = (array) get_option( 'glinzy_orders_due', array() );
	if ( ! $due || ! glinzy_connected() ) {
		return;
	}
	$batch  = array_slice( $due, 0, GLINZY_ORDERS_BATCH, true );
	$orders = array();
	foreach ( $batch as $id => $mark ) {
		$order    = 'gone' === $mark ? null : wc_get_order( $id );
		$orders[] = glinzy_order_report( (string) $id, $order ? $order : null );
	}
	$home  = wp_parse_url( home_url() );
	$token = glinzy_token( 'site' );
	$reply = wp_remote_post(
		glinzy_app() . '/api/wp/orders',
		array(
			'timeout' => 10,
			'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array( 'site' => isset( $home['host'] ) ? strtolower( $home['host'] ) : '', 'orders' => $orders ) ),
		)
	);
	$code   = is_wp_error( $reply ) ? 0 : (int) wp_remote_retrieve_response_code( $reply );
	$answer = 0 === $code ? null : json_decode( (string) wp_remote_retrieve_body( $reply ), true );
	// Taken: every order but one Glinzy failed to keep. Refused for good: not a call Glinzy reads (400), or Glinzy's own
	// answer that this is another site's address (a 403 from anything else on the way, a firewall, is passing).
	$results = 200 === $code && is_array( $answer ) && isset( $answer['results'] ) && is_array( $answer['results'] ) ? $answer['results'] : array();
	$done    = 200 === $code || 400 === $code || ( 403 === $code && is_array( $answer ) && isset( $answer['error'] ) && 'other_site' === $answer['error'] );
	// Read again: an order changed while this call was under way has a new stamp, and is sent again.
	$due  = (array) get_option( 'glinzy_orders_due', array() );
	$back = array();
	foreach ( $batch as $id => $mark ) {
		if ( ! isset( $due[ $id ] ) ) {
			continue;
		}
		$failed = ! $done || ( isset( $results[ (string) $id ] ) && 'failed' === $results[ (string) $id ] );
		if ( $failed || $due[ $id ] !== $mark ) {
			// Kept, at the back of the queue, so an order Glinzy can never take does not hold the ones after it.
			$back[ $id ] = $due[ $id ];
		}
		unset( $due[ $id ] );
	}
	$due += $back;
	if ( $due ) {
		update_option( 'glinzy_orders_due', $due, false );
	} else {
		delete_option( 'glinzy_orders_due' );
	}
	if ( $due && 200 === $code && count( $due ) > count( $back ) && ! wp_next_scheduled( 'glinzy_orders_send' ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'glinzy_orders_send' );
	}
}
add_action( 'glinzy_orders_send', 'glinzy_orders_send' );
add_action( 'glinzy_hourly', 'glinzy_orders_send' );

// The hourly run, while the site is connected: what Glinzy could not take is sent again then.
add_action(
	'init',
	function () {
		if ( glinzy_connected() && ! wp_next_scheduled( 'glinzy_hourly' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'glinzy_hourly' );
		}
	}
);
