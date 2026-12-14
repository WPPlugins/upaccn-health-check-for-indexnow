<?php
/**
 * WordPress admin page for IndexNow diagnostics.
 *
 * @package IndexSentry
 */

namespace AdTodo\WordPress\IndexSentry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders Tools → IndexNow Health.
 */
final class Admin_Page {
	/**
	 * Admin page slug.
	 */
	public const PAGE_SLUG = 'upaccn-health-check-for-indexnow';

	/**
	 * Health checker.
	 *
	 * @var Health_Checker
	 */
	private Health_Checker $checker;

	/**
	 * WordPress hook suffix.
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param Health_Checker $checker Health checker.
	 */
	public function __construct( Health_Checker $checker ) {
		$this->checker = $checker;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_indexsentry_run_probe', array( $this, 'run_probe' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ADTODO_INDEXSENTRY_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Add Tools page.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook = add_management_page(
			__( 'IndexNow Health', 'upaccn-health-check-for-indexnow' ),
			__( 'IndexNow Health', 'upaccn-health-check-for-indexnow' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' )
		);

		if ( is_string( $hook ) ) {
			$this->hook_suffix = $hook;
		}
	}

	/**
	 * Add a direct Health link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 * @phpstan-param list<string> $links
	 * @phpstan-return list<string>
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) ),
				esc_html__( 'Health', 'upaccn-health-check-for-indexnow' )
			)
		);

		return $links;
	}

	/**
	 * Load page assets only on this diagnostic screen.
	 *
	 * @param string $hook_suffix Current admin hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'indexsentry-admin',
			plugins_url( 'assets/admin.css', ADTODO_INDEXSENTRY_FILE ),
			array(),
			ADTODO_INDEXSENTRY_VERSION
		);
		wp_enqueue_script(
			'indexsentry-admin',
			plugins_url( 'assets/admin.js', ADTODO_INDEXSENTRY_FILE ),
			array(),
			ADTODO_INDEXSENTRY_VERSION,
			true
		);
	}

	/**
	 * Handle the explicit live probe.
	 *
	 * @return void
	 */
	public function run_probe(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to run this test.', 'upaccn-health-check-for-indexnow' ) );
		}

		check_admin_referer( 'indexsentry_run_probe' );
		$post_id = isset( $_POST['indexsentry_target'] ) ? absint( wp_unslash( $_POST['indexsentry_target'] ) ) : 0;
		$this->checker->run_live_probe( Health_Checker::is_testable_post( $post_id ) ? $post_id : 0 );

		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE_SLUG . '&indexsentry_tested=1' ) );
		exit;
	}

	/**
	 * Render the dashboard.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'upaccn-health-check-for-indexnow' ) );
		}

		$baseline     = $this->checker->baseline();
		$last_probe   = isset( $baseline['last_probe'] ) && is_array( $baseline['last_probe'] ) ? $baseline['last_probe'] : array();
		$status       = ! empty( $last_probe ) && isset( $last_probe['overall_status'] ) ? (string) $last_probe['overall_status'] : 'Not tested';
		$status_class = sanitize_html_class( strtolower( str_replace( ' ', '-', $status ) ) );
		$integrations = isset( $baseline['potential_integrations'] ) && is_array( $baseline['potential_integrations'] ) ? $baseline['potential_integrations'] : array();
		$report       = $this->support_report( $baseline, $last_probe );
		$posts        = Health_Checker::testable_posts();
		$last_target  = isset( $last_probe['target']['post_id'] ) ? absint( $last_probe['target']['post_id'] ) : 0;
		?>
		<div class="wrap indexsentry-wrap">
			<div class="indexsentry-heading">
				<div>
					<h1><?php esc_html_e( 'IndexNow Health', 'upaccn-health-check-for-indexnow' ); ?></h1>
					<p class="description"><?php esc_html_e( 'Diagnose the IndexNow protocol path without changing another plugin\'s settings or automatically submitting your content.', 'upaccn-health-check-for-indexnow' ); ?></p>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="indexsentry_run_probe">
					<?php wp_nonce_field( 'indexsentry_run_probe' ); ?>
					<p class="indexsentry-target">
						<label for="indexsentry-target"><?php esc_html_e( 'Page to test', 'upaccn-health-check-for-indexnow' ); ?></label>
						<select id="indexsentry-target" name="indexsentry_target">
							<option value="0"><?php esc_html_e( 'Homepage', 'upaccn-health-check-for-indexnow' ); ?></option>
							<?php foreach ( $posts as $item ) : ?>
								<option value="<?php echo esc_attr( (string) $item['id'] ); ?>" <?php selected( $last_target, $item['id'] ); ?>><?php echo esc_html( '' !== $item['type'] ? $item['type'] . ': ' . $item['title'] : $item['title'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<?php submit_button( __( 'Run live IndexNow test', 'upaccn-health-check-for-indexnow' ), 'primary', 'submit', false ); ?>
					<p class="description"><?php esc_html_e( 'This explicit action checks this site publicly and contacts the IndexNow endpoint only when prerequisites pass.', 'upaccn-health-check-for-indexnow' ); ?></p>
				</form>
			</div>

			<section class="indexsentry-status indexsentry-status--<?php echo esc_attr( $status_class ); ?>">
				<div class="indexsentry-status__label"><?php esc_html_e( 'Protocol health', 'upaccn-health-check-for-indexnow' ); ?></div>
				<div class="indexsentry-status__value"><?php echo esc_html( $status ); ?></div>
				<p><?php echo esc_html( $this->status_reason( $baseline, $last_probe ) ); ?></p>
			</section>

			<div class="indexsentry-grid">
				<section class="indexsentry-panel">
					<h2><?php esc_html_e( 'Local checks', 'upaccn-health-check-for-indexnow' ); ?></h2>
					<table class="widefat striped indexsentry-table"><tbody>
						<?php $this->row( __( 'Search visibility', 'upaccn-health-check-for-indexnow' ), ! empty( $baseline['search_visible'] ) ? __( 'Public', 'upaccn-health-check-for-indexnow' ) : __( 'Discouraged in WordPress', 'upaccn-health-check-for-indexnow' ) ); ?>
						<?php $this->row( __( 'Public home URL', 'upaccn-health-check-for-indexnow' ), isset( $baseline['home_url'] ) ? (string) $baseline['home_url'] : '—' ); ?>
						<?php $this->row( __( 'WordPress site URL', 'upaccn-health-check-for-indexnow' ), isset( $baseline['site_url'] ) ? (string) $baseline['site_url'] : '—' ); ?>
						<?php $this->row( __( 'Host consistency', 'upaccn-health-check-for-indexnow' ), ! empty( $baseline['host_match'] ) ? __( 'Same host', 'upaccn-health-check-for-indexnow' ) : __( 'Different hosts — review proxy/public URL configuration', 'upaccn-health-check-for-indexnow' ) ); ?>
						<?php $this->row( __( 'Scheme consistency', 'upaccn-health-check-for-indexnow' ), ! empty( $baseline['scheme_match'] ) ? __( 'Consistent', 'upaccn-health-check-for-indexnow' ) : __( 'Different schemes — review HTTPS/proxy configuration', 'upaccn-health-check-for-indexnow' ) ); ?>
						<?php $this->row( __( 'Diagnostic key route', 'upaccn-health-check-for-indexnow' ), isset( $baseline['key_route_path'] ) ? (string) $baseline['key_route_path'] : '/<diagnostic-key>.txt' ); ?>
					</tbody></table>
				</section>

				<section class="indexsentry-panel">
					<h2><?php esc_html_e( 'Potential IndexNow integrations', 'upaccn-health-check-for-indexnow' ); ?></h2>
					<?php if ( empty( $integrations ) ) : ?>
						<p><?php esc_html_e( 'No curated IndexNow-capable integration was detected among active plugins.', 'upaccn-health-check-for-indexnow' ); ?></p>
					<?php else : ?>
						<ul class="indexsentry-list">
							<?php foreach ( $integrations as $integration ) : ?>
								<li><?php echo esc_html( (string) $integration ); ?></li>
							<?php endforeach; ?>
						</ul>
						<p class="description"><?php esc_html_e( 'Detection means the plugin can provide IndexNow functionality; it does not prove that the feature is enabled.', 'upaccn-health-check-for-indexnow' ); ?></p>
					<?php endif; ?>
				</section>
			</div>

			<section class="indexsentry-panel">
				<h2><?php esc_html_e( 'Latest live test', 'upaccn-health-check-for-indexnow' ); ?></h2>
				<p class="description"><?php esc_html_e( 'A live test requests your homepage and the page you chose from this site (following same-site redirects) and, only when prerequisites pass, one request to the generic IndexNow endpoint for the page you chose. Nothing runs automatically.', 'upaccn-health-check-for-indexnow' ); ?></p>
				<?php if ( empty( $last_probe ) ) : ?>
					<p><?php esc_html_e( 'No live test has been run yet.', 'upaccn-health-check-for-indexnow' ); ?></p>
				<?php else : ?>
					<table class="widefat striped indexsentry-table"><tbody>
						<?php $this->row( __( 'Tested page', 'upaccn-health-check-for-indexnow' ), isset( $last_probe['target']['url'] ) ? (string) $last_probe['target']['url'] : ( isset( $baseline['home_url'] ) ? (string) $baseline['home_url'] : '—' ) ); ?>
						<?php if ( ! empty( $last_probe['target']['submitted_url'] ) ) : ?>
							<?php $this->row( __( 'URL sent to IndexNow', 'upaccn-health-check-for-indexnow' ), (string) $last_probe['target']['submitted_url'] ); ?>
						<?php endif; ?>
						<?php $this->probe_row( __( 'Diagnostic key route', 'upaccn-health-check-for-indexnow' ), isset( $last_probe['route'] ) && is_array( $last_probe['route'] ) ? $last_probe['route'] : array() ); ?>
						<?php $this->probe_row( __( 'Page indexability', 'upaccn-health-check-for-indexnow' ), isset( $last_probe['homepage'] ) && is_array( $last_probe['homepage'] ) ? $last_probe['homepage'] : array() ); ?>
						<?php $this->probe_row( __( 'IndexNow endpoint', 'upaccn-health-check-for-indexnow' ), isset( $last_probe['api'] ) && is_array( $last_probe['api'] ) ? $last_probe['api'] : array() ); ?>
					</tbody></table>
					<p class="description"><?php echo esc_html( $this->tested_at_label( $last_probe ) ); ?></p>
				<?php endif; ?>
			</section>

			<section class="indexsentry-panel">
				<h2><?php esc_html_e( 'What a successful test means', 'upaccn-health-check-for-indexnow' ); ?></h2>
				<p><?php esc_html_e( 'HTTP 200 means the IndexNow endpoint received the notification. It does not guarantee that Bing, Yandex, or another participating search engine will crawl, index, rank, or show the URL.', 'upaccn-health-check-for-indexnow' ); ?></p>
			</section>

			<section class="indexsentry-panel">
				<div class="indexsentry-panel__heading">
					<div>
						<h2 id="indexsentry-support-report-title"><?php esc_html_e( 'Support report', 'upaccn-health-check-for-indexnow' ); ?></h2>
						<p class="description"><?php esc_html_e( 'The diagnostic key value is deliberately excluded.', 'upaccn-health-check-for-indexnow' ); ?></p>
					</div>
					<button type="button" class="button" data-indexsentry-copy="#indexsentry-support-report"><?php esc_html_e( 'Copy report', 'upaccn-health-check-for-indexnow' ); ?></button>
				</div>
				<textarea id="indexsentry-support-report" aria-labelledby="indexsentry-support-report-title" class="large-text code indexsentry-report" rows="14" readonly><?php echo esc_textarea( $report ); ?></textarea>
				<p class="indexsentry-copy-status" aria-live="polite"></p>
			</section>
		</div>
		<?php
	}

	/**
	 * Render a diagnostic row.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return void
	 */
	private function row( string $label, string $value ): void {
		?>
		<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
		<?php
	}

	/**
	 * Render one live-probe row.
	 *
	 * @param string              $label Label.
	 * @param array<string,mixed> $result Probe result.
	 * @return void
	 */
	private function probe_row( string $label, array $result ): void {
		$status  = isset( $result['status'] ) ? (string) $result['status'] : 'Unknown';
		$code    = isset( $result['code'] ) ? absint( $result['code'] ) : 0;
		$message = isset( $result['message'] ) ? (string) $result['message'] : '';
		$value   = 0 < $code ? sprintf( '%1$s · HTTP %2$d', $status, $code ) : $status;
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td><strong><?php echo esc_html( $value ); ?></strong><div class="indexsentry-subtle"><?php echo esc_html( $message ); ?></div></td>
		</tr>
		<?php
	}

	/**
	 * Explain the current top-level state.
	 *
	 * @param array<string,mixed> $baseline Baseline.
	 * @param array<string,mixed> $last_probe Last probe.
	 * @return string
	 */
	private function status_reason( array $baseline, array $last_probe ): string {
		if ( ! empty( $last_probe['overall_reason'] ) ) {
			return (string) $last_probe['overall_reason'];
		}

		if ( empty( $baseline['search_visible'] ) ) {
			return __( 'WordPress currently discourages search engines from indexing this site.', 'upaccn-health-check-for-indexnow' );
		}

		if ( empty( $baseline['host_match'] ) || empty( $baseline['scheme_match'] ) ) {
			return __( 'The WordPress public URL and site URL differ. Run the live test to see whether the public protocol path still validates.', 'upaccn-health-check-for-indexnow' );
		}

		return __( 'Run a live test to verify the public key route and the IndexNow endpoint end to end.', 'upaccn-health-check-for-indexnow' );
	}

	/**
	 * Human label for test time.
	 *
	 * @param array<string,mixed> $probe Probe result.
	 * @return string
	 */
	private function tested_at_label( array $probe ): string {
		if ( empty( $probe['tested_at'] ) ) {
			return '';
		}

		return sprintf(
			/* translators: %s: site-local test timestamp. */
			__( 'Last tested: %s', 'upaccn-health-check-for-indexnow' ),
			wp_date( 'Y-m-d H:i:s T', absint( $probe['tested_at'] ) )
		);
	}

	/**
	 * Build a privacy-conscious support report.
	 *
	 * @param array<string,mixed> $baseline Baseline.
	 * @param array<string,mixed> $probe Last probe.
	 * @return string
	 */
	private function support_report( array $baseline, array $probe ): string {
		$lines = array(
			'Upaccn Health Check for IndexNow ' . ADTODO_INDEXSENTRY_VERSION,
			'Generated: ' . wp_date( 'Y-m-d H:i:s T' ),
			'WordPress: ' . get_bloginfo( 'version' ),
			'PHP: ' . PHP_VERSION,
			'Home URL: ' . ( isset( $baseline['home_url'] ) ? (string) $baseline['home_url'] : '—' ),
			'Site URL: ' . ( isset( $baseline['site_url'] ) ? (string) $baseline['site_url'] : '—' ),
			'Search visibility: ' . ( ! empty( $baseline['search_visible'] ) ? 'public' : 'discouraged' ),
			'Host match: ' . ( ! empty( $baseline['host_match'] ) ? 'yes' : 'no' ),
			'Scheme match: ' . ( ! empty( $baseline['scheme_match'] ) ? 'yes' : 'no' ),
			'Diagnostic key route: ' . ( isset( $baseline['key_route_path'] ) ? (string) $baseline['key_route_path'] : '/<diagnostic-key>.txt' ),
			'Potential integrations: ' . $this->integration_report_line( $baseline ),
		);

		if ( empty( $probe ) ) {
			$lines[] = 'Live test: not run';
		} else {
			$lines[] = 'Overall: ' . ( isset( $probe['overall_status'] ) ? (string) $probe['overall_status'] : 'Unknown' );
			$lines[] = 'Reason: ' . ( isset( $probe['overall_reason'] ) ? (string) $probe['overall_reason'] : '' );
			$lines[] = $this->probe_report_line( 'Key route', isset( $probe['route'] ) && is_array( $probe['route'] ) ? $probe['route'] : array() );
			$lines[] = 'Tested page: ' . ( isset( $probe['target']['url'] ) ? (string) $probe['target']['url'] : 'homepage' );
			if ( ! empty( $probe['target']['submitted_url'] ) ) {
				$lines[] = 'URL sent to IndexNow: ' . (string) $probe['target']['submitted_url'];
			}
			$lines[] = $this->probe_report_line( 'Page', isset( $probe['homepage'] ) && is_array( $probe['homepage'] ) ? $probe['homepage'] : array() );
			if ( ! empty( $probe['homepage']['canonical'] ) ) {
				$lines[] = 'Canonical points to: ' . (string) $probe['homepage']['canonical'];
			}
			$lines[] = $this->probe_report_line( 'IndexNow', isset( $probe['api'] ) && is_array( $probe['api'] ) ? $probe['api'] : array() );
		}

		$lines[] = '';
		$lines[] = 'Diagnostic key value intentionally excluded.';
		$lines[] = 'A successful IndexNow response confirms receipt, not indexing or ranking.';

		return implode( "\n", $lines );
	}

	/**
	 * Render potential integrations as one support-report line.
	 *
	 * @param array<string,mixed> $baseline Baseline.
	 * @return string
	 */
	private function integration_report_line( array $baseline ): string {
		$integrations = isset( $baseline['potential_integrations'] ) && is_array( $baseline['potential_integrations'] ) ? $baseline['potential_integrations'] : array();
		if ( empty( $integrations ) ) {
			return 'none detected';
		}

		return implode( ', ', array_map( 'strval', $integrations ) );
	}

	/**
	 * Format one probe result for support.
	 *
	 * @param string              $label Label.
	 * @param array<string,mixed> $result Result.
	 * @return string
	 */
	private function probe_report_line( string $label, array $result ): string {
		$status = isset( $result['status'] ) ? (string) $result['status'] : 'Unknown';
		$code   = isset( $result['code'] ) ? absint( $result['code'] ) : 0;
		return 0 < $code ? sprintf( '%1$s: %2$s / HTTP %3$d', $label, $status, $code ) : sprintf( '%1$s: %2$s', $label, $status );
	}
}
