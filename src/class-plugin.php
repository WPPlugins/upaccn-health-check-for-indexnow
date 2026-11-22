<?php
/**
 * Main plugin service.
 *
 * @package IndexSentry
 */

namespace AdTodo\WordPress\IndexSentry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin coordinator.
 */
final class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Diagnostic key route.
	 *
	 * @var Key_Route|null
	 */
	private ?Key_Route $key_route = null;

	/**
	 * Health checker.
	 *
	 * @var Health_Checker|null
	 */
	private ?Health_Checker $health_checker = null;

	/**
	 * Admin page.
	 *
	 * @var Admin_Page|null
	 */
	private ?Admin_Page $admin_page = null;

	/**
	 * Get the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register plugin hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->key_route      = new Key_Route();
		$this->health_checker = new Health_Checker( $this->key_route );
		$this->admin_page     = new Admin_Page( $this->health_checker );

		$this->key_route->register();
		$this->admin_page->register();
		( new Site_Health() )->register();
	}

	/**
	 * Prevent direct construction.
	 */
	private function __construct() {}
}
