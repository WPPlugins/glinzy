<?php
/**
 * WordPress admin: one "Glinzy" menu. Before the site is connected it explains what connecting shares and asks for
 * consent; after, it shows a short status screen (connected or not, the products in Glinzy, the visualizations used)
 * with an "Open Glinzy" button, and keeps two plugin settings: the chat bubble on every page, and disconnecting.
 *
 * WordPress.org does not allow an admin page in a frame (guideline 8; owner, 2026-11-23, Q44): "Open Glinzy" opens
 * the full Glinzy admin (app.glinzy.com/site-admin) in its own tab. That tab asks the WordPress tab that opened it
 * for a short token by postMessage (assets/glinzy-admin.js), the same hand-off the framed admin used; its address
 * carries no token.
 *
 * @package Glinzy
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_menu_page( 'Glinzy', 'Glinzy', 'manage_woocommerce', 'glinzy', 'glinzy_admin_page', 'dashicons-format-image', 56 );
	}
);

add_action( 'admin_post_glinzy_connect', 'glinzy_admin_connect' );
add_action( 'admin_post_glinzy_settings', 'glinzy_admin_settings' );
// Every WordPress admin page answers the Glinzy tab it opened, so the shop manager can move around WordPress admin
// while Glinzy stays signed in.
add_action( 'admin_enqueue_scripts', 'glinzy_admin_enqueue' );

/** The origin of WordPress admin: the only origin the Glinzy tab asks for a token. */
function glinzy_admin_origin() {
	$parts = wp_parse_url( admin_url() );
	return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
}

/** The full Glinzy admin for this site. No token: the tab asks this page for one. */
function glinzy_admin_open_url() {
	return add_query_arg(
		array(
			'origin'   => rawurlencode( glinzy_admin_origin() ),
			// The store's own address, folder included (BAS-336): the admin's links to the store start here.
			'store'    => rawurlencode( untrailingslashit( home_url() ) ),
			'settings' => rawurlencode( add_query_arg( array( 'page' => 'glinzy', 'tab' => 'plugin' ), admin_url( 'admin.php' ) ) ),
			'locale'   => rawurlencode( get_user_locale() ),
		),
		glinzy_app() . '/site-admin'
	);
}

/** The token responder, for a connected site and a shop manager only. */
function glinzy_admin_enqueue() {
	if ( ! glinzy_connected() || ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	wp_enqueue_script( 'glinzy-admin', plugins_url( 'assets/glinzy-admin.js', GLINZY_FILE ), array(), GLINZY_VERSION, true );
	wp_localize_script(
		'glinzy-admin',
		'glinzyAdmin',
		array(
			'app'      => glinzy_app(),
			'tokenUrl' => rest_url( 'glinzy/v1/admin-token' ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
		)
	);
}

/** Connect, after the shop manager agreed to share the catalog. */
function glinzy_admin_connect() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'glinzy' ) );
	}
	check_admin_referer( 'glinzy_connect' );
	if ( empty( $_POST['glinzy_consent'] ) ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'glinzy', 'glinzy_error' => rawurlencode( __( 'Please agree to share your product catalog with Glinzy first.', 'glinzy' ) ) ), admin_url( 'admin.php' ) ) );
		exit;
	}
	$result = glinzy_connect();
	$args   = array( 'page' => 'glinzy' );
	if ( is_wp_error( $result ) ) {
		$args['glinzy_error'] = rawurlencode( $result->get_error_message() );
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	exit;
}

/** The plugin's own settings: the chat bubble, or disconnecting. */
function glinzy_admin_settings() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'glinzy' ) );
	}
	check_admin_referer( 'glinzy_settings' );
	if ( ! empty( $_POST['glinzy_disconnect'] ) ) {
		glinzy_disconnect();
	} else {
		update_option( 'glinzy_bubble', empty( $_POST['glinzy_bubble'] ) ? 0 : 1 );
		update_option( 'glinzy_first', empty( $_POST['glinzy_first'] ) ? 0 : 1 );
	}
	wp_safe_redirect( add_query_arg( array( 'page' => 'glinzy', 'tab' => 'plugin', 'updated' => 1 ), admin_url( 'admin.php' ) ) );
	exit;
}

/** The menu page. */
function glinzy_admin_page() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	$error = isset( $_GET['glinzy_error'] ) ? sanitize_text_field( wp_unslash( $_GET['glinzy_error'] ) ) : '';
	$tab   = isset( $_GET['tab'] ) && 'plugin' === $_GET['tab'] ? 'plugin' : 'status';
	// phpcs:enable
	echo '<div class="wrap">';
	if ( $error ) {
		printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $error ) );
	}
	if ( ! glinzy_connected() ) {
		glinzy_admin_connect_screen();
	} else {
		echo '<h1>Glinzy</h1>';
		glinzy_admin_tabs( $tab );
		if ( 'plugin' === $tab ) {
			glinzy_admin_plugin_screen();
		} else {
			glinzy_admin_status_screen();
		}
	}
	echo '</div>';
}

/** Two tabs: the status screen, and the plugin's settings. */
function glinzy_admin_tabs( $current ) {
	$tabs = array(
		'status' => __( 'Status', 'glinzy' ),
		'plugin' => __( 'Plugin settings', 'glinzy' ),
	);
	echo '<nav class="nav-tab-wrapper wp-clearfix" style="margin-bottom:12px">';
	foreach ( $tabs as $key => $label ) {
		$url = add_query_arg( array( 'page' => 'glinzy', 'tab' => $key ), admin_url( 'admin.php' ) );
		printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( $url ), $key === $current ? ' nav-tab-active' : '', esc_html( $label ) );
	}
	echo '</nav>';
}

/** Not connected yet: what Glinzy does, what connecting shares, and the consent box. */
function glinzy_admin_connect_screen() {
	?>
	<h1><?php esc_html_e( 'Glinzy: see it in your room', 'glinzy' ); ?></h1>
	<p style="max-width:640px"><?php esc_html_e( 'Shoppers take a photo of their room and see your product in it, at its real size. The button appears under "Add to cart" on every product page. Every site starts with a free trial of 30 visualizations.', 'glinzy' ); ?></p>
	<?php
	glinzy_admin_connect_form();
}

/** The consent box and "Connect to Glinzy". */
function glinzy_admin_connect_form() {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:640px">
		<input type="hidden" name="action" value="glinzy_connect">
		<?php wp_nonce_field( 'glinzy_connect' ); ?>
		<p><label><input type="checkbox" name="glinzy_consent" value="1">
		<?php
		printf(
			/* translators: 1: terms URL, 2: privacy URL. */
			wp_kses( __( 'I agree to share this store\'s product catalog (names, descriptions, images, prices and dimensions) and, for orders with a product added from the Glinzy window, those products, their amounts, the order\'s total and its status (never the customer\'s details) with Glinzy, under its <a href="%1$s" target="_blank" rel="noopener">terms of use</a> and <a href="%2$s" target="_blank" rel="noopener">privacy notice</a>.', 'glinzy' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ),
			esc_url( glinzy_app() . '/terms' ),
			esc_url( glinzy_app() . '/privacy' )
		);
		?>
		</label></p>
		<?php submit_button( __( 'Connect to Glinzy', 'glinzy' ) ); ?>
	</form>
	<?php
}

/** The visualizations used, as Glinzy's own Plan screen says them. */
function glinzy_admin_images_text( $images ) {
	if ( ! is_array( $images ) || ! isset( $images['used'] ) ) {
		return __( 'Not known yet', 'glinzy' );
	}
	$used = number_format_i18n( (int) $images['used'] );
	if ( ! isset( $images['limit'] ) || null === $images['limit'] ) {
		/* translators: %s: visualizations made this month. */
		return sprintf( __( '%s visualizations this month', 'glinzy' ), $used );
	}
	$limit = number_format_i18n( (int) $images['limit'] );
	if ( isset( $images['window'] ) && 'lifetime' === $images['window'] ) {
		/* translators: 1: trial visualizations used, 2: the trial's visualizations. */
		return sprintf( __( '%1$s of %2$s trial visualizations', 'glinzy' ), $used, $limit );
	}
	/* translators: 1: visualizations used this month, 2: the plan's visualizations a month. */
	return sprintf( __( '%1$s of %2$s visualizations this month', 'glinzy' ), $used, $limit );
}

/**
 * Connected: a short status read from Glinzy (the plugin's own call, with the counts), and "Open Glinzy". Everything
 * else (products, design, analytics, settings, the plan) is in the Glinzy admin, in its own tab.
 */
function glinzy_admin_status_screen() {
	$status  = glinzy_status();
	$state   = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : null;
	$summary = is_array( $status ) && isset( $status['summary'] ) && is_array( $status['summary'] ) ? $status['summary'] : array();
	if ( 'disconnected' === $state || 'uninstalled' === $state ) {
		printf( '<div class="notice notice-warning inline"><p><strong>%s</strong> %s</p></div>', esc_html__( 'Not connected', 'glinzy' ), esc_html__( 'Glinzy no longer knows this site. Connect it again:', 'glinzy' ) );
		glinzy_admin_connect_form();
		return;
	}
	glinzy_admin_enqueue();
	if ( null === $state ) {
		$icon  = 'warning';
		$color = '#996800';
		$label = __( 'Connected', 'glinzy' );
		$note  = __( 'Glinzy did not answer. Try again in a minute.', 'glinzy' );
	} elseif ( 'active' === $state ) {
		$icon  = 'yes-alt';
		$color = '#008a20';
		$label = __( 'Connected', 'glinzy' );
		$note  = __( 'The button shows on your product pages.', 'glinzy' );
	} else {
		$icon  = 'controls-pause';
		$color = '#996800';
		$label = __( 'Paused', 'glinzy' );
		$note  = __( 'Glinzy paused the button on your store. Open Glinzy to see why.', 'glinzy' );
	}
	$products = isset( $summary['products'] ) && null !== $summary['products'] ? number_format_i18n( (int) $summary['products'] ) : __( 'Not known yet', 'glinzy' );
	?>
	<div id="glinzy-status" style="max-width:640px">
		<table class="widefat striped" style="margin:8px 0 20px">
			<tbody>
				<tr>
					<th scope="row" style="width:40%"><?php esc_html_e( 'Connection', 'glinzy' ); ?></th>
					<td>
						<span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" style="color:<?php echo esc_attr( $color ); ?>" aria-hidden="true"></span>
						<strong><?php echo esc_html( $label ); ?></strong><br>
						<span class="description"><?php echo esc_html( $note ); ?></span>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Products in Glinzy', 'glinzy' ); ?></th>
					<td><strong><?php echo esc_html( $products ); ?></strong></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Visualizations', 'glinzy' ); ?></th>
					<td><strong><?php echo esc_html( glinzy_admin_images_text( isset( $summary['images'] ) ? $summary['images'] : null ) ); ?></strong></td>
				</tr>
			</tbody>
		</table>
		<?php // A named tab, opened with its opener kept (rel="opener"; glinzy-admin.js opens it the same way): Glinzy asks this tab for its token. ?>
		<p><a id="glinzy-open" class="button button-primary button-hero" style="display:inline-flex;align-items:center;gap:6px;white-space:nowrap;max-width:100%" href="<?php echo esc_url( glinzy_admin_open_url() ); ?>" target="glinzy-admin" rel="opener"><?php esc_html_e( 'Open Glinzy', 'glinzy' ); ?><span class="dashicons dashicons-external" aria-hidden="true" style="position:static;top:auto;margin:0;line-height:1;vertical-align:middle"></span></a></p>
		<p class="description"><?php esc_html_e( 'Glinzy opens in a new tab, signed in as you: products, design, analytics, settings and your plan. Keep this WordPress tab open while you work there.', 'glinzy' ); ?></p>
	</div>
	<?php
}

/** The plugin's settings: the chat bubble, and disconnecting. */
function glinzy_admin_plugin_screen() {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:640px">
		<input type="hidden" name="action" value="glinzy_settings">
		<?php wp_nonce_field( 'glinzy_settings' ); ?>
		<h2><?php esc_html_e( 'Chat bubble', 'glinzy' ); ?></h2>
		<p><label><input type="checkbox" name="glinzy_bubble" value="1" <?php checked( (bool) get_option( 'glinzy_bubble' ) ); ?>>
		<?php esc_html_e( 'Show a round button on every page that opens the design assistant with your whole catalog.', 'glinzy' ); ?></label></p>
		<p class="description"><?php esc_html_e( 'Its text and colour are set in Glinzy, under Design.', 'glinzy' ); ?></p>
		<p><label><input type="checkbox" name="glinzy_first" value="1" <?php checked( (bool) get_option( 'glinzy_first' ) ); ?>>
		<?php esc_html_e( "Open the chat on a shopper's first visit", 'glinzy' ); ?></label></p>
		<p class="description"><?php esc_html_e( "On a computer the chat opens once by itself. On a phone the chat button wobbles once. Shoppers who already used Glinzy don't see it.", 'glinzy' ); ?></p>
		<?php submit_button( __( 'Save', 'glinzy' ) ); ?>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:640px;margin-top:24px">
		<input type="hidden" name="action" value="glinzy_settings">
		<input type="hidden" name="glinzy_disconnect" value="1">
		<?php wp_nonce_field( 'glinzy_settings' ); ?>
		<h2><?php esc_html_e( 'Disconnect', 'glinzy' ); ?></h2>
		<p><?php esc_html_e( 'The button leaves your store at once. Deleting the plugin also deletes everything Glinzy holds for this site.', 'glinzy' ); ?></p>
		<?php submit_button( __( 'Disconnect from Glinzy', 'glinzy' ), 'delete' ); ?>
	</form>
	<?php
}
