<?php
/**
 * Plugin Name:       ModelGain Health Check for IndexNow
 * Description:       Diagnose IndexNow key access, host mismatches, and protocol responses before changing your indexing setup.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            ModelGain
 * Text Domain:       upaccn-health-check-for-indexnow
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package IndexSentry
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ADTODO_INDEXSENTRY_FILE', __FILE__ );
define( 'ADTODO_INDEXSENTRY_VERSION', '1.0.0' );

require_once __DIR__ . '/src/class-key-route.php';
require_once __DIR__ . '/src/class-health-checker.php';
require_once __DIR__ . '/src/class-admin-page.php';
require_once __DIR__ . '/src/class-site-health.php';
require_once __DIR__ . '/src/class-plugin.php';

register_activation_hook( __FILE__, array( '\AdTodo\WordPress\IndexSentry\Key_Route', 'activate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		\AdTodo\WordPress\IndexSentry\Plugin::instance()->register();
	}
);
