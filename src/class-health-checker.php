<?php
/**
 * IndexNow health diagnostics.
 *
 * @package IndexSentry
 */

namespace AdTodo\WordPress\IndexSentry;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs local checks and an explicit administrator-triggered live protocol probe.
 */
final class Health_Checker {
	/**
	 * Last live-probe option.
	 */
	public const LAST_PROBE_OPTION = 'indexsentry_last_probe';

	/**
	 * Official generic IndexNow endpoint.
	 */
	private const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/**
	 * Diagnostic key route.
	 *
	 * @var Key_Route
	 */
	private Key_Route $key_route;

	/**
	 * Constructor.
	 *
	 * @param Key_Route $key_route Diagnostic key route.
	 */
	public function __construct( Key_Route $key_route ) {
		$this->key_route = $key_route;
	}

	/**
	 * Run local-only diagnostics. This method performs no HTTP requests.
	 *
	 * @return array<string,mixed>
	 */
	public function baseline(): array {
		$home_url    = home_url( '/' );
		$site_url    = site_url( '/' );
		$home_host   = $this->host( $home_url );
		$site_host   = $this->host( $site_url );
		$home_scheme = $this->scheme( $home_url );
		$site_scheme = $this->scheme( $site_url );
		$last_probe  = get_option( self::LAST_PROBE_OPTION, array() );

		return array(
			'search_visible'         => '1' === (string) get_option( 'blog_public', '1' ),
			'home_url'               => $home_url,
			'site_url'               => $site_url,
			'home_host'              => $home_host,
			'site_host'              => $site_host,
			'host_match'             => '' !== $home_host && '' !== $site_host && $home_host === $site_host,
			'scheme_match'           => '' !== $home_scheme && '' !== $site_scheme && $home_scheme === $site_scheme,
			'key_route_path'         => $this->key_route->redacted_path(),
			'potential_integrations' => $this->potential_integrations(),
			'last_probe'             => is_array( $last_probe ) ? $last_probe : array(),
		);
	}

	/**
	 * Run the explicit live test and persist only the most recent sanitized result.
	 *
	 * @return array<string,mixed>
	 */
	public function run_live_probe(): array {
		$baseline = $this->baseline();
		$key      = $this->key_route->ensure_key();
		$key_url  = $this->key_route->key_url();
		$home_url = isset( $baseline['home_url'] ) ? (string) $baseline['home_url'] : home_url( '/' );

		$route_result    = $this->probe_key_route( $key_url, $key );
		$homepage_result = $this->probe_homepage( $home_url );
		$api_result      = array(
			'status'  => 'Skipped',
			'code'    => 0,
			'message' => __( 'The IndexNow request was not sent because a prerequisite check needs attention.', 'upaccn-health-check-for-indexnow' ),
		);

		$can_submit = ! empty( $baseline['search_visible'] )
			&& 'Healthy' === (string) $route_result['status']
			&& 'Healthy' === (string) $homepage_result['status'];

		if ( $can_submit ) {
			$api_result = $this->probe_indexnow( $home_url, $key, $key_url );
		}

		$overall = $this->overall_status( $baseline, $route_result, $homepage_result, $api_result );
		$result  = array(
			'tested_at'      => time(),
			'overall_status' => $overall['status'],
			'overall_reason' => $overall['reason'],
			'route'          => $route_result,
			'homepage'       => $homepage_result,
			'api'            => $api_result,
		);

		update_option( self::LAST_PROBE_OPTION, $result, false );

		return $result;
	}

	/**
	 * Probe the virtual key URL through WordPress HTTP.
	 *
	 * @param string $key_url Public key URL.
	 * @param string $key Expected key body.
	 * @return array<string,mixed>
	 */
	private function probe_key_route( string $key_url, string $key ): array {
		$response = wp_remote_get(
			$key_url,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'user-agent'  => 'IndexNowHealthCheck/' . ADTODO_INDEXSENTRY_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'status'  => 'Critical',
				'code'    => 0,
				'message' => sprintf(
					/* translators: %s: WordPress HTTP error message. */
					__( 'WordPress could not reach the diagnostic key URL: %s', 'upaccn-health-check-for-indexnow' ),
					str_replace( $key, '<diagnostic-key>', $response->get_error_message() )
				),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = trim( wp_remote_retrieve_body( $response ) );

		if ( 200 !== $code ) {
			return array(
				'status'  => 'Critical',
				'code'    => $code,
				'message' => sprintf(
					/* translators: %d: HTTP status code. */
					__( 'The diagnostic key URL returned HTTP %d instead of 200. Check redirects, cache rules, rewrites, CDN/WAF behavior, or public routing.', 'upaccn-health-check-for-indexnow' ),
					$code
				),
			);
		}

		if ( ! hash_equals( $key, $body ) ) {
			return array(
				'status'  => 'Critical',
				'code'    => $code,
				'message' => __( 'The key URL is reachable, but its body does not match the diagnostic key. A cache, rewrite, or another handler may be intercepting the route.', 'upaccn-health-check-for-indexnow' ),
			);
		}

		return array(
			'status'  => 'Healthy',
			'code'    => 200,
			'message' => __( 'The diagnostic key route is publicly reachable and returns the expected plain-text key.', 'upaccn-health-check-for-indexnow' ),
		);
	}

	/**
	 * Probe the homepage for obvious indexability blockers.
	 *
	 * @param string $home_url Public homepage URL.
	 * @return array<string,mixed>
	 */
	private function probe_homepage( string $home_url ): array {
		$current_url = $home_url;
		$response    = null;
		$code        = 0;

		for ( $hop = 0; $hop <= 3; $hop++ ) {
			$response = wp_remote_get(
				$current_url,
				array(
					'timeout'     => 8,
					'redirection' => 0,
					'user-agent'  => 'IndexNowHealthCheck/' . ADTODO_INDEXSENTRY_VERSION . '; ' . home_url( '/' ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return array(
					'status'  => 'Review',
					'code'    => 0,
					'noindex' => false,
					'message' => sprintf(
						/* translators: %s: WordPress HTTP error message. */
						__( 'WordPress could not fetch the public homepage: %s', 'upaccn-health-check-for-indexnow' ),
						$response->get_error_message()
					),
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( ! in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
				break;
			}

			$location = trim( (string) wp_remote_retrieve_header( $response, 'location' ) );
			if ( '' === $location || 3 === $hop ) {
				break;
			}

			$next_url = $this->resolve_same_origin_redirect( $current_url, $home_url, $location );
			if ( '' === $next_url ) {
				return array(
					'status'  => 'Review',
					'code'    => $code,
					'noindex' => false,
					'message' => __( 'The public homepage redirected to a different origin or disallowed destination, so the redirect was not followed.', 'upaccn-health-check-for-indexnow' ),
				);
			}

			$current_url = $next_url;
		}

		if ( $code < 200 || $code >= 300 ) {
			return array(
				'status'  => 'Review',
				'code'    => $code,
				'noindex' => false,
				'message' => sprintf(
					/* translators: %d: HTTP status code. */
					__( 'The public homepage returned HTTP %d after WordPress followed redirects. Resolve the public response before treating IndexNow results as reliable.', 'upaccn-health-check-for-indexnow' ),
					$code
				),
			);
		}

		$robots         = (string) wp_remote_retrieve_header( $response, 'x-robots-tag' );
		$body           = wp_remote_retrieve_body( $response );
		$header_noindex = false !== stripos( $robots, 'noindex' );
		$meta_noindex   = $this->contains_meta_noindex( $body );
		$noindex        = $header_noindex || $meta_noindex;

		if ( $noindex ) {
			return array(
				'status'  => 'Review',
				'code'    => $code,
				'noindex' => true,
				'message' => __( 'The public homepage exposes a noindex directive. The plugin will not send a live IndexNow notification while this blocker is present.', 'upaccn-health-check-for-indexnow' ),
			);
		}

		return array(
			'status'  => 'Healthy',
			'code'    => $code,
			'noindex' => false,
			'message' => __( 'The homepage is reachable and no obvious robots noindex directive was detected.', 'upaccn-health-check-for-indexnow' ),
		);
	}

	/**
	 * Detect a standard robots/bingbot meta noindex directive regardless of
	 * attribute order. This intentionally avoids requiring the DOM extension.
	 *
	 * @param string $html Homepage HTML.
	 * @return bool
	 */
	private function contains_meta_noindex( string $html ): bool {
		preg_match_all( '/<meta\b[^>]*>/i', $html, $matches );

		if ( empty( $matches[0] ) ) {
			return false;
		}

		foreach ( $matches[0] as $meta ) {
			$robots_name = 1 === preg_match( '/\bname\s*=\s*(?:"(?:robots|bingbot)"|\'(?:robots|bingbot)\'|(?:robots|bingbot))(?=\s|\/?>)/i', $meta );
			$noindex     = 1 === preg_match( '/\bcontent\s*=\s*(?:"[^"]*\bnoindex\b[^"]*"|\'[^\']*\bnoindex\b[^\']*\'|[^\s>]*\bnoindex\b[^\s>]*)/i', $meta );

			if ( $robots_name && $noindex ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Submit one diagnostic notification to the generic IndexNow endpoint.
	 *
	 * @param string $home_url Public homepage URL.
	 * @param string $key Diagnostic key.
	 * @param string $key_url Public key URL.
	 * @return array<string,mixed>
	 */
	private function probe_indexnow( string $home_url, string $key, string $key_url ): array {
		$host = $this->host( $home_url );
		if ( '' === $host ) {
			return array(
				'status'  => 'Critical',
				'code'    => 0,
				'message' => __( 'WordPress home_url does not contain a valid public host, so the IndexNow probe was not sent.', 'upaccn-health-check-for-indexnow' ),
			);
		}

		$payload = array(
			'host'        => $host,
			'key'         => $key,
			'keyLocation' => $key_url,
			'urlList'     => array( $home_url ),
		);

		$response = wp_safe_remote_post(
			self::ENDPOINT,
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => wp_json_encode( $payload ),
				'user-agent'  => 'IndexNowHealthCheck/' . ADTODO_INDEXSENTRY_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'status'  => 'Review',
				'code'    => 0,
				'message' => sprintf(
					/* translators: %s: WordPress HTTP error message. */
					__( 'WordPress could not reach the IndexNow endpoint: %s', 'upaccn-health-check-for-indexnow' ),
					str_replace( $key, '<diagnostic-key>', $response->get_error_message() )
				),
			);
		}

		return $this->interpret_indexnow_code( wp_remote_retrieve_response_code( $response ) );
	}

	/**
	 * Interpret a documented IndexNow HTTP response code.
	 *
	 * @param int $code HTTP status code.
	 * @return array<string,mixed>
	 */
	private function interpret_indexnow_code( int $code ): array {
		$messages = array(
			200 => array( 'Healthy', __( 'IndexNow accepted the notification. This confirms receipt, not eventual crawling or indexing.', 'upaccn-health-check-for-indexnow' ) ),
			202 => array( 'Review', __( 'IndexNow accepted the request, but key validation is still pending. Re-test after the key route has remained publicly reachable.', 'upaccn-health-check-for-indexnow' ) ),
			400 => array( 'Critical', __( 'IndexNow rejected the request as malformed. Check the public WordPress URL and protocol payload assumptions.', 'upaccn-health-check-for-indexnow' ) ),
			403 => array( 'Critical', __( 'IndexNow could not validate the key. Check that the diagnostic key URL is publicly reachable without authentication, CDN challenge, or WAF interference.', 'upaccn-health-check-for-indexnow' ) ),
			422 => array( 'Critical', __( 'IndexNow could not process the host/URL/key combination. Check www/non-www, reverse-proxy host rewriting, scheme consistency, and the key location.', 'upaccn-health-check-for-indexnow' ) ),
			429 => array( 'Review', __( 'IndexNow rate-limited the request. Do not repeatedly resubmit unchanged URLs; wait before testing again.', 'upaccn-health-check-for-indexnow' ) ),
		);

		if ( isset( $messages[ $code ] ) ) {
			return array(
				'status'  => $messages[ $code ][0],
				'code'    => $code,
				'message' => $messages[ $code ][1],
			);
		}

		return array(
			'status'  => 'Review',
			'code'    => $code,
			'message' => sprintf(
				/* translators: %d: unexpected HTTP response code. */
				__( 'IndexNow returned unexpected HTTP %d. Treat this as inconclusive and re-test after checking network/proxy behavior.', 'upaccn-health-check-for-indexnow' ),
				$code
			),
		);
	}

	/**
	 * Derive an overall state from prerequisite and protocol evidence.
	 *
	 * @param array<string,mixed> $baseline Baseline diagnostics.
	 * @param array<string,mixed> $route Key-route result.
	 * @param array<string,mixed> $homepage Homepage result.
	 * @param array<string,mixed> $api API result.
	 * @return array{status:string,reason:string}
	 */
	private function overall_status( array $baseline, array $route, array $homepage, array $api ): array {
		if ( empty( $baseline['search_visible'] ) ) {
			return array(
				'status' => 'Review',
				'reason' => __( 'WordPress search-engine visibility is disabled, so no IndexNow notification was sent.', 'upaccn-health-check-for-indexnow' ),
			);
		}

		if ( 'Critical' === (string) $route['status'] ) {
			return array(
				'status' => 'Critical',
				'reason' => __( 'Search engines cannot reliably validate the diagnostic key route from this WordPress site.', 'upaccn-health-check-for-indexnow' ),
			);
		}

		if ( ! empty( $homepage['noindex'] ) ) {
			return array(
				'status' => 'Review',
				'reason' => __( 'The homepage currently asks search engines not to index it, so the live IndexNow request was skipped.', 'upaccn-health-check-for-indexnow' ),
			);
		}

		if ( 'Healthy' !== (string) $homepage['status'] ) {
			return array(
				'status' => 'Review',
				'reason' => isset( $homepage['message'] ) ? (string) $homepage['message'] : __( 'The public homepage prerequisite needs attention, so the live IndexNow request was skipped.', 'upaccn-health-check-for-indexnow' ),
			);
		}

		$status = isset( $api['status'] ) ? (string) $api['status'] : 'Review';
		$reason = isset( $api['message'] ) ? (string) $api['message'] : __( 'The live IndexNow result is inconclusive.', 'upaccn-health-check-for-indexnow' );

		return array(
			'status' => $status,
			'reason' => $reason,
		);
	}

	/**
	 * Return curated active plugins that may provide an IndexNow integration.
	 *
	 * @return list<string>
	 */
	private function potential_integrations(): array {
		$active = get_option( 'active_plugins', array() );
		$active = is_array( $active ) ? $active : array();

		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );
			if ( is_array( $network ) ) {
				$active = array_merge( $active, array_keys( $network ) );
			}
		}

		$known = array(
			'indexnow/'             => 'Microsoft IndexNow Plugin',
			'seo-by-rank-math/'     => 'Rank Math SEO',
			'seo-by-rank-math-pro/' => 'Rank Math SEO PRO',
			'all-in-one-seo-pack/'  => 'All in One SEO',
			'wp-seopress/'          => 'SEOPress',
		);
		$found = array();

		foreach ( $active as $plugin_file ) {
			if ( ! is_string( $plugin_file ) ) {
				continue;
			}

			foreach ( $known as $prefix => $label ) {
				if ( 0 === strpos( $plugin_file, $prefix ) ) {
					$found[] = $label;
				}
			}
		}

		return array_values( array_unique( $found ) );
	}

	/**
	 * Normalize a URL host.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function host( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) ? strtolower( $host ) : '';
	}

	/**
	 * Normalize a URL scheme.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function scheme( string $url ): string {
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		return is_string( $scheme ) ? strtolower( $scheme ) : '';
	}

	/**
	 * Resolve a redirect Location header only if it stays on the site's exact origin.
	 *
	 * Rejects cross-origin, different-port, credentialed, or non-HTTP(S) redirect targets
	 * so homepage checks never follow redirects into internal or external hosts.
	 *
	 * @param string $current_url URL that returned the redirect.
	 * @param string $home_url    Canonical site home URL.
	 * @param string $location    Raw Location header value.
	 * @return string Validated same-origin target URL, or empty string if disallowed.
	 */
	public function resolve_same_origin_redirect( string $current_url, string $home_url, string $location ): string {
		$location = trim( $location );
		if ( '' === $location || false !== strpos( $location, "\r" ) || false !== strpos( $location, "\n" ) ) {
			return '';
		}

		$home_parts = wp_parse_url( $home_url );
		if ( ! is_array( $home_parts ) || empty( $home_parts['scheme'] ) || empty( $home_parts['host'] ) ) {
			return '';
		}
		$home_scheme = strtolower( (string) $home_parts['scheme'] );
		$home_host   = strtolower( (string) $home_parts['host'] );
		$home_port   = isset( $home_parts['port'] ) ? (int) $home_parts['port'] : ( 'https' === $home_scheme ? 443 : 80 );

		if ( 0 === strpos( $location, '//' ) ) {
			$candidate = $home_scheme . ':' . $location;
		} elseif ( 0 === strpos( $location, '/' ) ) {
			$port_part = isset( $home_parts['port'] ) ? ':' . (int) $home_parts['port'] : '';
			$candidate = $home_scheme . '://' . $home_host . $port_part . $location;
		} elseif ( false === strpos( $location, '://' ) ) {
			$curr_parts = wp_parse_url( $current_url );
			$base_path  = is_array( $curr_parts ) && isset( $curr_parts['path'] ) ? (string) $curr_parts['path'] : '/';
			$dir        = rtrim( dirname( $base_path ), '/' );
			$port_part  = isset( $home_parts['port'] ) ? ':' . (int) $home_parts['port'] : '';
			$candidate  = $home_scheme . '://' . $home_host . $port_part . $dir . '/' . ltrim( $location, '/' );
		} else {
			$candidate = $location;
		}

		$target_parts = wp_parse_url( $candidate );
		if ( ! is_array( $target_parts ) || empty( $target_parts['scheme'] ) || empty( $target_parts['host'] ) ) {
			return '';
		}
		if ( isset( $target_parts['user'] ) || isset( $target_parts['pass'] ) ) {
			return '';
		}

		$target_scheme = strtolower( (string) $target_parts['scheme'] );
		$target_host   = strtolower( (string) $target_parts['host'] );
		$target_port   = isset( $target_parts['port'] ) ? (int) $target_parts['port'] : ( 'https' === $target_scheme ? 443 : 80 );

		if ( ! in_array( $target_scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}
		if ( $target_host !== $home_host || $target_port !== $home_port ) {
			return '';
		}

		return $candidate;
	}
}
