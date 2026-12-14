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
	 * @param int $post_id Published post to test instead of the homepage, or 0 for the homepage.
	 * @return array<string,mixed>
	 */
	public function run_live_probe( int $post_id = 0 ): array {
		$baseline = $this->baseline();
		$key      = $this->key_route->ensure_key();
		$key_url  = $this->key_route->key_url();
		$home_url = isset( $baseline['home_url'] ) ? (string) $baseline['home_url'] : home_url( '/' );
		$post_id  = self::is_testable_post( $post_id ) ? $post_id : 0;
		$target   = 0 < $post_id ? (string) get_permalink( $post_id ) : $home_url;

		$route_result    = $this->probe_key_route( $key_url, $key );
		$homepage_result = $this->probe_homepage( $target, $home_url );
		$api_result      = array(
			'status'  => 'Skipped',
			'code'    => 0,
			'message' => __( 'The IndexNow request was not sent because a prerequisite check needs attention.', 'upaccn-health-check-for-indexnow' ),
		);

		// Only the URL whose final response was checked is ever notified.
		$verified_url = isset( $homepage_result['verified_url'] ) ? (string) $homepage_result['verified_url'] : '';
		$can_submit   = ! empty( $baseline['search_visible'] )
			&& 'Healthy' === (string) $route_result['status']
			&& 'Healthy' === (string) $homepage_result['status']
			&& '' !== $verified_url;

		if ( $can_submit ) {
			$api_result = $this->probe_indexnow( $verified_url, $key, $key_url );
		}

		$overall = $this->overall_status( $baseline, $route_result, $homepage_result, $api_result );
		$result  = array(
			'tested_at'      => time(),
			'overall_status' => $overall['status'],
			'overall_reason' => $overall['reason'],
			'route'          => $route_result,
			'homepage'       => $homepage_result,
			'api'            => $api_result,
			'target'         => array(
				'url'           => esc_url_raw( $target ),
				'post_id'       => $post_id,
				'submitted_url' => $can_submit ? esc_url_raw( $verified_url ) : '',
			),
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
	 * Probe the tested page for obvious indexability blockers.
	 *
	 * @param string $target_url Public URL of the tested page (homepage or a published post).
	 * @param string $home_url   Public homepage URL, which defines the allowed origin.
	 * @return array<string,mixed>
	 */
	private function probe_homepage( string $target_url, string $home_url ): array {
		// The first request gets the same origin check as every redirect hop.
		$current_url = $this->resolve_same_origin_redirect( $home_url, $home_url, $target_url );
		$response    = null;
		$code        = 0;

		if ( '' === $current_url ) {
			return array(
				'status'  => 'Review',
				'code'    => 0,
				'noindex' => false,
				'message' => __( 'The tested page is not on the same origin as the WordPress home URL, so it was not fetched and no IndexNow request was sent.', 'upaccn-health-check-for-indexnow' ),
			);
		}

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
						__( 'WordPress could not fetch the tested page: %s', 'upaccn-health-check-for-indexnow' ),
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
					'message' => __( 'The tested page redirected to a different origin or disallowed destination, so the redirect was not followed.', 'upaccn-health-check-for-indexnow' ),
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
					__( 'The tested page returned HTTP %d after WordPress followed redirects. Resolve the public response before treating IndexNow results as reliable.', 'upaccn-health-check-for-indexnow' ),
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
				'message' => __( 'The tested page exposes a noindex directive. The plugin will not send a live IndexNow notification while this blocker is present.', 'upaccn-health-check-for-indexnow' ),
			);
		}

		$canonical = $this->canonical_url( $body, $current_url );
		if ( '' !== $canonical && ! self::same_page( $canonical, $current_url ) ) {
			return array(
				'status'    => 'Review',
				'code'      => $code,
				'noindex'   => false,
				'canonical' => $canonical,
				'message'   => sprintf(
					/* translators: %s: canonical URL found in the page. */
					__( 'The tested page names a different canonical URL (%s). Search engines index the canonical URL, so the live IndexNow request was skipped. Test the canonical URL, or correct the canonical tag in your SEO plugin.', 'upaccn-health-check-for-indexnow' ),
					$canonical
				),
			);
		}

		$message = __( 'The tested page is reachable, has no obvious robots noindex directive and does not point to a different canonical URL.', 'upaccn-health-check-for-indexnow' );
		if ( ! self::same_page( $current_url, $target_url ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: URL reached after same-origin redirects. */
				__( 'It redirects to %s; that final URL is the one that was checked and the one sent to IndexNow.', 'upaccn-health-check-for-indexnow' ),
				$current_url
			);
		}

		return array(
			'status'       => 'Healthy',
			'code'         => $code,
			'noindex'      => false,
			'verified_url' => $current_url,
			'message'      => $message,
		);
	}

	/**
	 * First rel=canonical link in the page, resolved to an absolute URL.
	 *
	 * @param string $html     Page HTML.
	 * @param string $page_url URL the HTML was fetched from.
	 * @return string Absolute canonical URL, or empty string.
	 */
	private function canonical_url( string $html, string $page_url ): string {
		// The HTML API reads attributes the way browsers do: comments are not tags, and
		// data-href or data-rel are separate attributes from href and rel.
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( array( 'tag_name' => 'LINK' ) ) ) {
			$rel = $tags->get_attribute( 'rel' );
			if ( ! is_string( $rel ) || ! in_array( 'canonical', self::tokens( $rel ), true ) ) {
				continue;
			}
			$href = $tags->get_attribute( 'href' );
			if ( ! is_string( $href ) ) {
				continue;
			}
			$value = trim( $href );
			if ( '' === $value ) {
				continue;
			}
			return esc_url_raw( self::resolve_reference( $page_url, $value ) );
		}
		return '';
	}

	/**
	 * Whether two URLs name the same page.
	 *
	 * Scheme and host case, a default port, an empty path versus "/" and the fragment are ignored.
	 * A trailing slash is not: /docs/guide and /docs/guide/ are different URLs to search engines.
	 *
	 * @param string $a First URL.
	 * @param string $b Second URL.
	 * @return bool
	 */
	public static function same_page( string $a, string $b ): bool {
		$norm = static function ( string $url ): string {
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
				return $url;
			}
			$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
			$port   = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
			if ( ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port ) ) {
				$port = 0;
			}
			$path = isset( $parts['path'] ) && '' !== $parts['path'] ? (string) $parts['path'] : '/';
			return $scheme . '://' . strtolower( (string) $parts['host'] ) . ( $port ? ':' . $port : '' ) . $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		};
		return $norm( $a ) === $norm( $b );
	}

	/**
	 * Whether a post can be offered for a live test: published, public, viewable and without a password.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_testable_post( int $post_id ): bool {
		if ( $post_id <= 0 ) {
			return false;
		}
		$post = get_post( $post_id );
		return $post instanceof \WP_Post
			&& 'publish' === $post->post_status
			&& '' === $post->post_password
			&& is_post_type_viewable( $post->post_type );
	}

	/**
	 * Recently published public posts and pages that can be tested.
	 *
	 * @param int $limit Maximum entries.
	 * @return list<array{id:int, title:string, type:string}>
	 */
	public static function testable_posts( int $limit = 20 ): array {
		$types = array_values( get_post_types( array( 'public' => true ), 'names' ) );
		$types = array_values( array_diff( $types, array( 'attachment' ) ) );
		$ids   = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => $limit,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);
		$out   = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( ! self::is_testable_post( $id ) ) {
				continue;
			}
			$type  = get_post_type_object( (string) get_post_type( $id ) );
			$out[] = array(
				'id'    => $id,
				'title' => '' !== get_the_title( $id ) ? wp_strip_all_tags( get_the_title( $id ) ) : __( '(no title)', 'upaccn-health-check-for-indexnow' ),
				'type'  => $type ? (string) $type->labels->singular_name : '',
			);
		}
		return $out;
	}

	/**
	 * Detect a robots or bingbot meta tag with a noindex (or none) directive.
	 *
	 * Uses the WordPress HTML API, so attribute order, quoting, comments and
	 * look-alike attributes such as data-content are handled as browsers do.
	 *
	 * @param string $html Homepage HTML.
	 * @return bool
	 */
	private function contains_meta_noindex( string $html ): bool {
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( array( 'tag_name' => 'META' ) ) ) {
			$name    = $tags->get_attribute( 'name' );
			$content = $tags->get_attribute( 'content' );
			if ( ! is_string( $name ) || ! is_string( $content ) || ! in_array( strtolower( trim( $name ) ), array( 'robots', 'bingbot' ), true ) ) {
				continue;
			}
			$directives = self::tokens( $content );
			if ( in_array( 'noindex', $directives, true ) || in_array( 'none', $directives, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Lower-case tokens of an attribute value separated by spaces or commas.
	 *
	 * @param string $value Attribute value.
	 * @return string[]
	 */
	private static function tokens( string $value ): array {
		$parts = preg_split( '/[\s,]+/', strtolower( $value ), -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $parts ) ? $parts : array();
	}

	/**
	 * Submit one diagnostic notification to the generic IndexNow endpoint.
	 *
	 * @param string $home_url Public URL to notify (homepage or tested post).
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
				'reason' => __( 'The tested page currently asks search engines not to index it, so the live IndexNow request was skipped.', 'upaccn-health-check-for-indexnow' ),
			);
		}

		if ( 'Healthy' !== (string) $homepage['status'] ) {
			return array(
				'status' => 'Review',
				'reason' => isset( $homepage['message'] ) ? (string) $homepage['message'] : __( 'The tested page needs attention, so the live IndexNow request was skipped.', 'upaccn-health-check-for-indexnow' ),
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

		$candidate = self::resolve_reference( $current_url, $location );
		if ( '' === $candidate ) {
			return '';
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
		if ( $target_scheme !== $home_scheme || $target_host !== $home_host || $target_port !== $home_port ) {
			return '';
		}

		return $candidate;
	}

	/**
	 * Resolve a URI reference against an absolute base URL (RFC 3986 section 5.2).
	 *
	 * A reference is absolute only when it starts with a scheme, so "?return=https://..." stays
	 * a same-page query. Dot segments are removed from every resolved path.
	 *
	 * @param string $base      Absolute base URL.
	 * @param string $reference URI reference.
	 * @return string Absolute URL, or empty string when the base is not absolute.
	 */
	public static function resolve_reference( string $base, string $reference ): string {
		$reference = trim( $reference );
		if ( 1 === preg_match( '#^[A-Za-z][A-Za-z0-9+.\-]*:#', $reference ) ) {
			return self::clean_absolute( $reference );
		}
		if ( 1 !== preg_match( '#^([A-Za-z][A-Za-z0-9+.\-]*:)(//[^/?\#]*)([^?\#]*)(\?[^\#]*)?#', $base, $b ) ) {
			return '';
		}
		$scheme = $b[1];
		$origin = $b[1] . $b[2];
		$path   = '' === $b[3] ? '/' : $b[3];
		$query  = isset( $b[4] ) ? $b[4] : '';
		if ( 0 === strpos( $reference, '//' ) ) {
			return self::clean_absolute( $scheme . $reference );
		}
		if ( '' === $reference ) {
			return $origin . $path . $query;
		}
		if ( 0 === strpos( $reference, '/' ) ) {
			return $origin . self::remove_dot_segments( $reference );
		}
		if ( 0 === strpos( $reference, '?' ) ) {
			return $origin . $path . $reference;
		}
		if ( 0 === strpos( $reference, '#' ) ) {
			return $origin . $path . $query . $reference;
		}
		$dir = substr( $path, 0, (int) strrpos( $path, '/' ) + 1 );
		return $origin . self::remove_dot_segments( $dir . $reference );
	}

	/**
	 * Remove dot segments from the path of an absolute URL that has an authority.
	 *
	 * @param string $url Absolute URL.
	 * @return string
	 */
	private static function clean_absolute( string $url ): string {
		if ( 1 !== preg_match( '#^([A-Za-z][A-Za-z0-9+.\-]*://[^/?\#]*)(.*)$#s', $url, $m ) ) {
			return $url;
		}
		return $m[1] . self::remove_dot_segments( $m[2] );
	}

	/**
	 * Remove "." and ".." segments from a path that may carry a query or fragment (RFC 3986 section 5.2.4).
	 *
	 * @param string $reference Path, optionally followed by ?query or #fragment.
	 * @return string
	 */
	private static function remove_dot_segments( string $reference ): string {
		$cut    = strcspn( $reference, '?#' );
		$path   = substr( $reference, 0, $cut );
		$suffix = (string) substr( $reference, $cut );
		$output = array();
		$parts  = explode( '/', $path );
		$last   = count( $parts ) - 1;
		foreach ( $parts as $i => $segment ) {
			if ( '.' === $segment || '..' === $segment ) {
				if ( '..' === $segment && count( $output ) > 1 ) {
					array_pop( $output );
				}
				if ( $i === $last ) {
					$output[] = '';
				}
				continue;
			}
			$output[] = $segment;
		}
		$clean = implode( '/', $output );
		if ( '' === $clean || '/' !== $clean[0] ) {
			$clean = '/' . ltrim( $clean, '/' );
		}
		return $clean . $suffix;
	}
}
