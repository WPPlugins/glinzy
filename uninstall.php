<?php
/**
 * Deleting the plugin deletes everything Glinzy holds for this site (app.glinzy.com purges the store), then the
 * plugin's own options. WordPress has deactivated the plugin first, so the call is signed with the purge key the
 * deactivate kept (BAS-251; includes/client.php glinzy_uninstall).
 *
 * @package Glinzy
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/client.php';
if ( ! defined( 'GLINZY_APP' ) ) {
	define( 'GLINZY_APP', 'https://app.glinzy.com' );
}
glinzy_uninstall();
