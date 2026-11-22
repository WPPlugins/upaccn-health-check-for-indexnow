<?php
/**
 * Site Health integration.
 *
 * @package IndexSentry
 */

namespace AdTodo\WordPress\IndexSentry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the last live IndexNow test in Tools → Site Health.
 *
 * The test is local only: it reads the saved result and never sends a request.
 */
final class Site_Health {
	/**
	 * Site Health test identifier.
	 */
	public const TEST_ID = 'indexsentry_indexnow';

	/**
	 * A passing result older than this is shown as worth re-testing.
	 */
	public const STALE_AFTER = 30 * DAY_IN_SECONDS;

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_test' ) );
	}

	/**
	 * Add the direct Site Health test.
	 *
	 * @param array<string,mixed> $tests Registered tests.
	 * @return array<string,mixed>
	 */
	public function add_test( array $tests ): array {
		if ( ! isset( $tests['direct'] ) || ! is_array( $tests['direct'] ) ) {
			$tests['direct'] = array();
		}
		$tests['direct'][ self::TEST_ID ] = array(
			'label' => __( 'IndexNow health', 'upaccn-health-check-for-indexnow' ),
			'test'  => array( $this, 'run_test' ),
		);
		return $tests;
	}

	/**
	 * Run the Site Health test from the saved result.
	 *
	 * @return array<string,mixed>
	 */
	public function run_test(): array {
		$probe = get_option( Health_Checker::LAST_PROBE_OPTION, array() );
		return $this->result( '1' === (string) get_option( 'blog_public', '1' ), is_array( $probe ) ? $probe : array(), time() );
	}

	/**
	 * Map visibility and the saved live test to a Site Health result.
	 *
	 * @param bool                $search_visible Whether search engines are allowed.
	 * @param array<string,mixed> $probe          Saved live test result.
	 * @param int                 $now            Current time.
	 * @return array<string,mixed>
	 */
	public function result( bool $search_visible, array $probe, int $now ): array {
		$tested_at = isset( $probe['tested_at'] ) ? (int) $probe['tested_at'] : 0;
		$status    = isset( $probe['overall_status'] ) ? (string) $probe['overall_status'] : '';
		$reason    = isset( $probe['overall_reason'] ) ? (string) $probe['overall_reason'] : '';

		if ( ! $search_visible ) {
			$site_status = 'recommended';
			$label       = __( 'Search engines are discouraged, so IndexNow notifications will not help', 'upaccn-health-check-for-indexnow' );
			$reason      = __( 'Settings → Reading asks search engines not to index this site. Change it only if the site should appear in search results.', 'upaccn-health-check-for-indexnow' );
		} elseif ( 0 === $tested_at || '' === $status ) {
			$site_status = 'recommended';
			$label       = __( 'IndexNow has not been tested on this site yet', 'upaccn-health-check-for-indexnow' );
			$reason      = __( 'Run the live IndexNow test once to confirm the key can be verified and a notification is accepted.', 'upaccn-health-check-for-indexnow' );
		} elseif ( 'Critical' === $status ) {
			$site_status = 'critical';
			$label       = __( 'The last IndexNow test failed', 'upaccn-health-check-for-indexnow' );
		} elseif ( 'Healthy' !== $status ) {
			$site_status = 'recommended';
			$label       = __( 'The last IndexNow test needs review', 'upaccn-health-check-for-indexnow' );
		} elseif ( ( $now - $tested_at ) > self::STALE_AFTER ) {
			$site_status = 'recommended';
			$label       = __( 'The last passing IndexNow test is more than 30 days old', 'upaccn-health-check-for-indexnow' );
		} else {
			$site_status = 'good';
			$label       = __( 'IndexNow accepted the last test notification', 'upaccn-health-check-for-indexnow' );
		}

		$description = '' === $reason ? '' : '<p>' . esc_html( $reason ) . '</p>';
		if ( $tested_at > 0 ) {
			/* translators: %s: date and time of the last live test. */
			$description .= '<p>' . esc_html( sprintf( __( 'Last live test: %s', 'upaccn-health-check-for-indexnow' ), (string) wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $tested_at ) ) ) . '</p>';
		}

		return array(
			'label'       => $label,
			'status'      => $site_status,
			'badge'       => array(
				'label' => __( 'Search engines', 'upaccn-health-check-for-indexnow' ),
				'color' => 'blue',
			),
			'description' => $description,
			'actions'     => sprintf(
				'<p><a href="%1$s">%2$s</a></p>',
				esc_url( admin_url( 'tools.php?page=' . Admin_Page::PAGE_SLUG ) ),
				esc_html__( 'Open IndexNow Health', 'upaccn-health-check-for-indexnow' )
			),
			'test'        => self::TEST_ID,
		);
	}
}
