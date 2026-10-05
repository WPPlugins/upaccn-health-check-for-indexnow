<?php
/**
 * Virtual IndexNow diagnostic key route.
 *
 * @package IndexSentry
 */

namespace AdTodo\WordPress\IndexSentry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns a plugin-specific IndexNow key used only for administrator diagnostics.
 */
final class Key_Route {
	/**
	 * Option storing the diagnostic key.
	 */
	public const OPTION_KEY = 'indexsentry_diagnostic_key';

	/**
	 * Generate the key during activation.
	 *
	 * @return void
	 */
	public static function activate(): void {
		$route = new self();
		$route->ensure_key();
	}

	/**
	 * Register the virtual route.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_serve' ), 0 );
	}

	/**
	 * Return a valid diagnostic key, generating one when needed.
	 *
	 * @return string
	 */
	public function ensure_key(): string {
		$key = get_option( self::OPTION_KEY, '' );
		$key = is_string( $key ) ? $key : '';

		if ( ! $this->is_valid_key( $key ) ) {
			$key = wp_generate_password( 32, false, false );
			update_option( self::OPTION_KEY, $key, false );
		}

		return $key;
	}

	/**
	 * Return the public key URL.
	 *
	 * @return string
	 */
	public function key_url(): string {
		return home_url( '/' . $this->ensure_key() . '.txt' );
	}

	/**
	 * Return a redacted key path suitable for reports.
	 *
	 * @return string
	 */
	public function redacted_path(): string {
		$url  = $this->key_url();
		$path = wp_parse_url( $url, PHP_URL_PATH );

		if ( ! is_string( $path ) || '' === $path ) {
			return '/<diagnostic-key>.txt';
		}

		$directory = trailingslashit( dirname( $path ) );
		if ( './' === $directory || '//' === $directory ) {
			$directory = '/';
		}

		return $directory . '<diagnostic-key>.txt';
	}

	/**
	 * Serve the exact diagnostic key URL as plain text.
	 *
	 * @return void
	 */
	public function maybe_serve(): void {
		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		$key_path     = wp_parse_url( $this->key_url(), PHP_URL_PATH );

		if ( ! is_string( $request_path ) || ! is_string( $key_path ) || $request_path !== $key_path ) {
			return;
		}

		$key = $this->ensure_key();

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=UTF-8' );
		echo $key; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Restricted to validated alphanumeric IndexNow key characters.
		exit;
	}

	/**
	 * Validate an IndexNow key against the protocol's published constraints.
	 *
	 * @param string $key Candidate key.
	 * @return bool
	 */
	private function is_valid_key( string $key ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9-]{8,128}$/', $key );
	}
}
