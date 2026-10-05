<?php
/**
 * Uninstall handler for Upaccn Health Check for IndexNow.
 *
 * Add explicit cleanup only when the product contract defines which data is owned by this plugin.
 *
 * @package Indexsentry
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'indexsentry_diagnostic_key' );
delete_option( 'indexsentry_last_probe' );
