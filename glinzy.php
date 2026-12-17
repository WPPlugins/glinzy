<?php
/**
 * Plugin Name:       Glinzy: See it in your room
 * Description:       Shoppers see your products in a photo of their own room before they buy. Adds a "See it in your room" button to WooCommerce product pages.
 * Version:           0.4.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Glinzy
 * Author URI:        https://glinzy.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       glinzy
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 *
 * The plugin is a thin shell (owner, 2026-11-12): it connects the site to app.glinzy.com, publishes the product
 * feed, puts the button and the optional chat bubble on the page through the Glinzy loader, adds to the
 * WooCommerce cart, and shows a short status in WordPress admin that opens the Glinzy admin in its own tab. Everything
 * else runs on app.glinzy.com.
 */

defined( 'ABSPATH' ) || exit;

define( 'GLINZY_VERSION', '0.4.0' );
define( 'GLINZY_FILE', __FILE__ );
define( 'GLINZY_DIR', plugin_dir_path( __FILE__ ) );
if ( ! defined( 'GLINZY_APP' ) ) {
	define( 'GLINZY_APP', 'https://app.glinzy.com' );
}

require_once GLINZY_DIR . 'includes/client.php';
require_once GLINZY_DIR . 'includes/rest.php';
require_once GLINZY_DIR . 'includes/frontend.php';
require_once GLINZY_DIR . 'includes/orders.php';
require_once GLINZY_DIR . 'includes/hebrew.php';
require_once GLINZY_DIR . 'includes/admin.php';

register_deactivation_hook( __FILE__, 'glinzy_on_deactivate' );

/**
 * Deactivating stops the window on app.glinzy.com and forgets the connection, keeping only the key a delete erases the
 * store with (BAS-251); activating again asks to reconnect. Not back within 30 days, Glinzy erases the store by itself.
 */
function glinzy_on_deactivate() {
	glinzy_disconnect();
	wp_clear_scheduled_hook( 'glinzy_sync_ping' );
	wp_clear_scheduled_hook( 'glinzy_hourly' );
	wp_clear_scheduled_hook( 'glinzy_orders_send' );
}

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
