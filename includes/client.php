<?php
/**
 * The connection to app.glinzy.com: the site's keys, the tokens the plugin signs with the site secret, and calls.
 *
 * @package Glinzy
 */

defined( 'ABSPATH' ) || exit;

/** Whether this site is connected (it holds a store id, a public key and a secret). */
function glinzy_connected() {
	return (bool) ( get_option( 'glinzy_store_id' ) && get_option( 'glinzy_public_key' ) && get_option( 'glinzy_secret' ) );
}

/**
 * Forget the connection (deactivation, uninstall, a refused token). The purge key a disconnect kept stays: only
 * uninstall.php and a new connection remove it.
 */
function glinzy_forget() {
	foreach ( array( 'glinzy_store_id', 'glinzy_public_key', 'glinzy_secret', 'glinzy_app' ) as $key ) {
		delete_option( $key );
	}
	delete_transient( 'glinzy_config' );
}

/** The Glinzy app's address (fixed unless a developer defines GLINZY_APP in wp-config.php). */
function glinzy_app() {
	return untrailingslashit( GLINZY_APP );
}

/** Base64url without padding, as in a JWT. */
function glinzy_b64url( $raw ) {
	return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
}

/**
 * A short HS256 token signed with the site secret: for the shop manager (their user id) or for the plugin ("site").
 * app.glinzy.com accepts at most 15 minutes; this signs 10.
 *
 * @param string $sub Who the token speaks for.
 * @return string|null
 */
function glinzy_token( $sub ) {
	$secret = get_option( 'glinzy_secret' );
	$store  = get_option( 'glinzy_store_id' );
	if ( ! $secret || ! $store ) {
		return null;
	}
	return glinzy_sign( $store, $sub, $secret );
}

/**
 * The key that only erases (BAS-251): derived from the site secret, the way app.glinzy.com derives it. Glinzy takes a
 * token signed with it on the erase call only, and the secret cannot be found from it.
 *
 * @param string $secret The site secret.
 * @return string
 */
function glinzy_purge_key( $secret ) {
	return hash_hmac( 'sha256', 'glinzy-purge', $secret );
}

/**
 * The token uninstall.php sends: signed with the purge key a disconnect kept, for the erase only. Null when none was kept.
 *
 * @return string|null
 */
function glinzy_purge_token() {
	$kept = get_option( 'glinzy_purge' );
	if ( ! is_array( $kept ) || empty( $kept['sid'] ) || empty( $kept['key'] ) ) {
		return null;
	}
	return glinzy_sign( $kept['sid'], 'purge', $kept['key'] );
}

/**
 * Sign a short HS256 token.
 *
 * @param string $store The store id.
 * @param string $sub   Who the token speaks for.
 * @param string $key   The key it is signed with.
 * @return string
 */
function glinzy_sign( $store, $sub, $key ) {
	$now    = time();
	$header = glinzy_b64url( wp_json_encode( array( 'alg' => 'HS256', 'typ' => 'JWT' ) ) );
	$claims = glinzy_b64url(
		wp_json_encode(
			array(
				'iss' => 'glinzy-wp',
				'sid' => (string) $store,
				'sub' => (string) $sub,
				'iat' => $now,
				'exp' => $now + 600,
			)
		)
	);
	return $header . '.' . $claims . '.' . glinzy_b64url( hash_hmac( 'sha256', $header . '.' . $claims, $key, true ) );
}

/**
 * Disconnect (the plugin deactivated, or the Disconnect button): Glinzy stops the window, and the site forgets its keys
 * but one. WordPress deactivates a plugin before it deletes it, so the store id and the purge key are kept for
 * uninstall.php to erase the store with (BAS-251); they are kept even when Glinzy did not answer here.
 */
function glinzy_disconnect() {
	if ( glinzy_connected() ) {
		update_option(
			'glinzy_purge',
			array(
				'sid' => (string) get_option( 'glinzy_store_id' ),
				'key' => glinzy_purge_key( get_option( 'glinzy_secret' ) ),
			),
			false
		);
		glinzy_call( 'POST', '/api/wp/disconnect' );
	}
	glinzy_forget();
}

/**
 * The plugin is deleted: Glinzy erases everything it holds for the site, then the plugin's own options go. Always
 * signed with the purge key: derived from the secret if the site is somehow still connected (Glinzy may already have
 * marked a silent site removed, and then refuses the secret), else the one the deactivate kept.
 */
function glinzy_uninstall() {
	$token = glinzy_connected() ? glinzy_sign( (string) get_option( 'glinzy_store_id' ), 'purge', glinzy_purge_key( get_option( 'glinzy_secret' ) ) ) : glinzy_purge_token();
	if ( $token ) {
		wp_remote_request(
			glinzy_app() . '/api/wp/disconnect?purge=1',
			array(
				'method'  => 'POST',
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);
	}
	glinzy_forget();
	delete_option( 'glinzy_purge' );
	delete_option( 'glinzy_bubble' );
	delete_option( 'glinzy_first' );
	// Orders from Glinzy not sent yet (BAS-144): the store is erased on Glinzy, so they have nowhere to go.
	delete_option( 'glinzy_orders_due' );
}

/**
 * Call app.glinzy.com as the plugin. Returns the decoded JSON, or null. A 401 means the site was disconnected there.
 *
 * @param string $method GET or POST.
 * @param string $path   Path on the app.
 * @return array|null
 */
function glinzy_call( $method, $path ) {
	$token = glinzy_token( 'site' );
	if ( ! $token ) {
		return null;
	}
	$response = wp_remote_request(
		glinzy_app() . $path,
		array(
			'method'  => $method,
			'timeout' => 5,
			'headers' => array( 'Authorization' => 'Bearer ' . $token ),
		)
	);
	if ( is_wp_error( $response ) ) {
		return null;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( 401 === $code ) {
		return array( 'unauthorized' => true );
	}
	if ( $code < 200 || $code >= 300 ) {
		return null;
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	return is_array( $body ) ? $body : null;
}

/**
 * Connect this site. app.glinzy.com calls our verify route back with the nonce before it answers.
 *
 * @return true|WP_Error
 */
function glinzy_connect() {
	$rest = rest_url( 'glinzy/v1/' );
	if ( 0 !== strpos( $rest, 'https://' ) ) {
		return new WP_Error( 'glinzy_https', __( 'Glinzy needs your site to use https.', 'glinzy' ) );
	}
	$nonce = wp_generate_password( 40, false, false );
	set_transient( 'glinzy_connect_nonce', $nonce, 5 * MINUTE_IN_SECONDS );
	$response = wp_remote_post(
		glinzy_app() . '/api/wp/connect',
		array(
			'timeout' => 20,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'restBase' => $rest,
					'name'     => wp_strip_all_tags( get_bloginfo( 'name' ) ),
					'nonce'    => $nonce,
					// Where shopper messages go until the owner changes it in Glinzy's Settings.
					'email'    => sanitize_email( get_option( 'admin_email' ) ),
				)
			),
		)
	);
	delete_transient( 'glinzy_connect_nonce' );
	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'glinzy_network', __( 'Could not reach Glinzy. Try again in a minute.', 'glinzy' ) );
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || empty( $body['secret'] ) ) {
		$code = is_array( $body ) && isset( $body['error'] ) ? $body['error'] : 'error';
		/* translators: %s: an error code from Glinzy. */
		return new WP_Error( 'glinzy_refused', sprintf( __( 'Glinzy could not connect this site (%s).', 'glinzy' ), $code ) );
	}
	update_option( 'glinzy_store_id', sanitize_text_field( $body['store_id'] ), false );
	update_option( 'glinzy_public_key', sanitize_text_field( $body['public_key'] ), false );
	update_option( 'glinzy_secret', $body['secret'], false );
	// The new secret makes an earlier purge key worthless (BAS-251).
	delete_option( 'glinzy_purge' );
	delete_transient( 'glinzy_config' );
	return true;
}

/**
 * What the status screen in WordPress admin shows (owner, 2026-11-23, Q44): the same call as glinzy_config(), asked
 * fresh and with the counts (?summary=1). It refreshes the look the store's pages use, without the counts.
 * Null when Glinzy did not answer; status "disconnected" when Glinzy no longer knows this site.
 *
 * @return array|null
 */
function glinzy_status() {
	if ( ! glinzy_connected() ) {
		return null;
	}
	$config = glinzy_call( 'GET', '/api/wp/config?summary=1' );
	if ( isset( $config['unauthorized'] ) ) {
		$config = array( 'status' => 'disconnected' );
		set_transient( 'glinzy_config', $config, 10 * MINUTE_IN_SECONDS );
		return $config;
	}
	if ( ! is_array( $config ) ) {
		return null;
	}
	$summary = isset( $config['summary'] ) && is_array( $config['summary'] ) ? $config['summary'] : null;
	unset( $config['summary'] );
	set_transient( 'glinzy_config', $config, 10 * MINUTE_IN_SECONDS );
	$config['summary'] = $summary;
	return $config;
}

/**
 * The button's and the bubble's look as set in the Glinzy admin, cached ten minutes. Null when not connected.
 *
 * @return array|null
 */
function glinzy_config() {
	if ( ! glinzy_connected() ) {
		return null;
	}
	$cached = get_transient( 'glinzy_config' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$config = glinzy_call( 'GET', '/api/wp/config' );
	if ( isset( $config['unauthorized'] ) ) {
		$config = array( 'status' => 'disconnected' );
	} elseif ( ! is_array( $config ) ) {
		// Glinzy did not answer: show the button with its defaults; try again in a minute.
		set_transient( 'glinzy_config', array( 'status' => 'active' ), MINUTE_IN_SECONDS );
		return array( 'status' => 'active' );
	}
	set_transient( 'glinzy_config', $config, 10 * MINUTE_IN_SECONDS );
	return $config;
}
