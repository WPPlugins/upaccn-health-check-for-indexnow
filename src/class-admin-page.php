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
	 * Summary builder.
	 *
	 * @var Summary_Builder
	 */
	private Summary_Builder $summary;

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
		$this->summary = new Summary_Builder();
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
		add_action( 'admin_post_indexsentry_download_summary', array( $this, 'download_summary' ) );
		add_action( 'admin_post_indexsentry_preview_summary', array( $this, 'preview_summary' ) );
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
			wp_die( esc_html__( 'You do not have permission to run this test.', 'upaccn-health-check-for-indexnow' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'indexsentry_run_probe' );
		$post_id = isset( $_POST['indexsentry_target'] ) ? absint( wp_unslash( $_POST['indexsentry_target'] ) ) : 0;
		$this->checker->run_live_probe( Health_Checker::is_testable_post( $post_id ) ? $post_id : 0 );

		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE_SLUG . '&indexsentry_tested=1' ) );
		exit;
	}

	/**
	 * Return an updated plain-text summary preview for the admin share panel.
	 *
	 * Strictly local-only: performs no outbound HTTP requests and avoids embedding
	 * opt-in site scope or credit strings in default page HTML attributes.
	 *
	 * @return void
	 */
	public function preview_summary(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to preview this summary.', 'upaccn-health-check-for-indexnow' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'indexsentry_download_summary' );

		$include_credit    = isset( $_POST['indexsentry_include_credit'] )
			&& '1' === sanitize_text_field( wp_unslash( $_POST['indexsentry_include_credit'] ) );
		$include_site_host = isset( $_POST['indexsentry_include_site_host'] )
			&& '1' === sanitize_text_field( wp_unslash( $_POST['indexsentry_include_site_host'] ) );

		$baseline   = $this->checker->baseline();
		$last_probe = isset( $baseline['last_probe'] ) && is_array( $baseline['last_probe'] ) ? $baseline['last_probe'] : array();
		$data       = $this->summary->build_data( $baseline, $last_probe, $include_credit, $include_site_host );
		$text       = $this->summary->plain_text( $baseline, $last_probe, $include_credit, $include_site_host );

		nocache_headers();
		wp_send_json_success(
			array(
				'text'        => $text,
				'site_host'   => ! empty( $data['include_site_host'] ) ? (string) $data['site_host'] : '',
				'credit_text' => ! empty( $data['include_credit'] ) ? (string) $data['credit_text'] : '',
			)
		);
	}

	/**
	 * Download a portable, self-contained HTML configuration check summary.
	 *
	 * Local-only: performs no outbound HTTP requests; both optional site hostname
	 * and optional tool credit default to off.
	 *
	 * @return void
	 */
	public function download_summary(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to download this summary.', 'upaccn-health-check-for-indexnow' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'indexsentry_download_summary' );

		$include_credit    = isset( $_POST['indexsentry_include_credit'] )
			&& '1' === sanitize_text_field( wp_unslash( $_POST['indexsentry_include_credit'] ) );
		$include_site_host = isset( $_POST['indexsentry_include_site_host'] )
			&& '1' === sanitize_text_field( wp_unslash( $_POST['indexsentry_include_site_host'] ) );

		$baseline   = $this->checker->baseline();
		$last_probe = isset( $baseline['last_probe'] ) && is_array( $baseline['last_probe'] ) ? $baseline['last_probe'] : array();
		$filename   = $this->summary->filename();

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'" );

		$this->summary->render_html( $baseline, $last_probe, $include_credit, $include_site_host );
		exit;
	}

	/**
	 * Render the dashboard.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'upaccn-health-check-for-indexnow' ), '', array( 'response' => 403 ) );
		}

		$baseline     = $this->checker->baseline();
		$last_probe   = isset( $baseline['last_probe'] ) && is_array( $baseline['last_probe'] ) ? $baseline['last_probe'] : array();
		$status       = ! empty( $last_probe ) && isset( $last_probe['overall_status'] ) ? (string) $last_probe['overall_status'] : 'Not tested';
		$status_class = sanitize_html_class( strtolower( str_replace( ' ', '-', $status ) ) );
		$integrations = isset( $baseline['potential_integrations'] ) && is_array( $baseline['potential_integrations'] ) ? $baseline['potential_integrations'] : array();
		$summary_data = $this->summary->build_data( $baseline, $last_probe, false, false );
		$summary_stat = (string) $summary_data['overall_status'];
		$summary_cls  = sanitize_html_class( strtolower( str_replace( ' ', '-', $summary_stat ) ) );
		$counts       = $summary_data['counts'];
		$report       = $this->summary->plain_text( $baseline, $last_probe, false, false );
		$posts        = Health_Checker::testable_posts();
		$last_target  = isset( $last_probe['target']['post_id'] ) ? absint( $last_probe['target']['post_id'] ) : 0;
		$steps        = isset( $summary_data['troubleshooting'] ) && is_array( $summary_data['troubleshooting'] ) ? $summary_data['troubleshooting'] : array();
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
				<p class="description"><?php esc_html_e( 'A live test requests your diagnostic key URL and the page you chose from this site (following same-site redirects) and, only when prerequisites pass, one request to the generic IndexNow endpoint for the page you chose. Nothing runs automatically.', 'upaccn-health-check-for-indexnow' ); ?></p>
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
				<p><?php esc_html_e( 'IndexNow is used by participating search engines such as Bing, Yandex, Seznam, and Naver — not Google. HTTP 200 confirms only that the IndexNow endpoint received the notification; it does not prove Google indexing, Bing indexing, crawling, or ranking.', 'upaccn-health-check-for-indexnow' ); ?></p>
			</section>

			<section class="indexsentry-panel indexsentry-share-panel">
				<div class="indexsentry-panel__heading">
					<div>
						<h2 id="indexsentry-support-report-title"><?php esc_html_e( 'Shareable check summary', 'upaccn-health-check-for-indexnow' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Anonymous closed-schema summary by default: site hostname, URLs, diagnostic key, key path, plugin names, software versions, and raw provider messages are omitted unless you explicitly opt in below.', 'upaccn-health-check-for-indexnow' ); ?></p>
					</div>
				</div>

				<div class="indexsentry-preview" aria-label="<?php esc_attr_e( 'Summary preview', 'upaccn-health-check-for-indexnow' ); ?>">
					<div class="indexsentry-preview__meta">
						<span class="indexsentry-pill indexsentry-pill--<?php echo esc_attr( $summary_cls ); ?>"><?php echo esc_html( $summary_stat ); ?></span>
						<span>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: passed checks, 2: total checks, 3: key verification summary, 4: provider response summary, 5: UTC timestamp. */
									__( 'Checks: %1$d/%2$d passed · Key: %3$s (key & path omitted) · Provider: %4$s · Checked: %5$s', 'upaccn-health-check-for-indexnow' ),
									(int) $counts['passed'],
									(int) $counts['total'],
									(string) $summary_data['route_summary'],
									(string) $summary_data['api_summary'],
									(string) $summary_data['generated_at']
								)
							);
							?>
						</span>
					</div>

					<h3 class="indexsentry-preview__subheading"><?php esc_html_e( 'Recommended troubleshooting steps', 'upaccn-health-check-for-indexnow' ); ?></h3>
					<ol class="indexsentry-steps">
						<?php foreach ( $steps as $step ) : ?>
							<li><?php echo esc_html( (string) $step ); ?></li>
						<?php endforeach; ?>
					</ol>

					<p class="indexsentry-scope-note">
						<strong><?php esc_html_e( 'Not Google indexing proof:', 'upaccn-health-check-for-indexnow' ); ?></strong>
						<?php echo esc_html( (string) $summary_data['scope_notice'] ); ?>
					</p>
					<p class="indexsentry-preview__extra" data-indexsentry-host-preview hidden></p>
					<p class="indexsentry-preview__extra" data-indexsentry-credit-preview hidden></p>
				</div>

				<label for="indexsentry-support-report" class="indexsentry-field-label"><?php esc_html_e( 'Plain-text summary preview (exact text copied)', 'upaccn-health-check-for-indexnow' ); ?></label>
				<textarea
					id="indexsentry-support-report"
					aria-labelledby="indexsentry-support-report-title"
					class="large-text code indexsentry-report"
					rows="18"
					readonly
				><?php echo esc_textarea( $report ); ?></textarea>

				<form
					method="post"
					action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
					class="indexsentry-share-form"
					data-preview-action="indexsentry_preview_summary"
					data-host-prefix="<?php esc_attr_e( 'Site hostname (explicit opt-in):', 'upaccn-health-check-for-indexnow' ); ?>"
					data-preview-error="<?php esc_attr_e( 'Could not refresh preview. Download HTML summary still reflects your selections.', 'upaccn-health-check-for-indexnow' ); ?>"
				>
					<input type="hidden" name="action" value="indexsentry_download_summary">
					<?php wp_nonce_field( 'indexsentry_download_summary', '_wpnonce', false ); ?>

					<fieldset class="indexsentry-optins">
						<legend class="screen-reader-text"><?php esc_html_e( 'Optional additions to shared summary', 'upaccn-health-check-for-indexnow' ); ?></legend>

						<label class="indexsentry-credit-toggle" for="indexsentry-include-site-host">
							<input
								type="checkbox"
								id="indexsentry-include-site-host"
								name="indexsentry_include_site_host"
								value="1"
								data-indexsentry-optin
							>
							<span><?php esc_html_e( 'Include site hostname only in shared summary (optional, off by default — leave unchecked to share anonymously)', 'upaccn-health-check-for-indexnow' ); ?></span>
						</label>

						<label class="indexsentry-credit-toggle" for="indexsentry-include-credit">
							<input
								type="checkbox"
								id="indexsentry-include-credit"
								name="indexsentry_include_credit"
								value="1"
								data-indexsentry-optin
							>
							<span><?php esc_html_e( 'Include ModelGain tool credit and link in shared summary (optional, off by default)', 'upaccn-health-check-for-indexnow' ); ?></span>
						</label>
					</fieldset>

					<div class="indexsentry-share-actions">
						<button
							type="button"
							class="button button-primary"
							data-indexsentry-copy="#indexsentry-support-report"
							data-copied-label="<?php esc_attr_e( 'Summary copied to clipboard.', 'upaccn-health-check-for-indexnow' ); ?>"
							data-copy-failed-label="<?php esc_attr_e( 'Could not access clipboard. Select the summary text above and copy it manually.', 'upaccn-health-check-for-indexnow' ); ?>"
						><?php esc_html_e( 'Copy summary', 'upaccn-health-check-for-indexnow' ); ?></button>
						<button type="submit" class="button"><?php esc_html_e( 'Download HTML summary', 'upaccn-health-check-for-indexnow' ); ?></button>
						<span class="indexsentry-copy-status" role="status" aria-live="polite"></span>
					</div>
					<p class="description"><?php esc_html_e( 'The downloaded HTML file is self-contained, opens offline in any browser without signing in, prints cleanly without browser URL headers, and makes no network requests.', 'upaccn-health-check-for-indexnow' ); ?></p>
				</form>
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
}
