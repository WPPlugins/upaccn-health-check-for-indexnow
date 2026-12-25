<?php
/**
 * Closed-schema shareable IndexNow configuration check summary builder.
 *
 * @package IndexSentry
 */

namespace AdTodo\WordPress\IndexSentry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formats anonymous closed-schema configuration check summaries for sharing.
 *
 * Performs no HTTP requests. By default, every share surface (preview, plain text,
 * downloaded HTML, document title, metadata, and filename) is constructed exclusively
 * from finite vetted enums, numeric counts/HTTP codes, UTC timestamps, and fixed copy.
 * Arbitrary site fields, URLs, paths, queries, keys, versions, plugin names, and
 * free-text probe messages are suppressed by construction.
 */
final class Summary_Builder {
	/**
	 * Canonical ModelGain product guide URL.
	 */
	public const PRODUCT_URL = 'https://modelgain.com/products/indexnow-health-check/';

	/**
	 * Canonical WordPress.org Plugin Directory URL.
	 */
	public const WPORG_URL = 'https://wordpress.org/plugins/upaccn-health-check-for-indexnow/';

	/**
	 * Fixed generic IndexNow endpoint URL.
	 */
	private const ENDPOINT_URL = 'https://api.indexnow.org/indexnow';

	/**
	 * Curated allowlist of known IndexNow-capable integration labels.
	 *
	 * Only entries matching this finite allowlist are counted; arbitrary strings
	 * are ignored and plugin names are never emitted in share surfaces.
	 *
	 * @var list<string>
	 */
	private const VETTED_INTEGRATIONS = array(
		'Microsoft IndexNow Plugin',
		'Rank Math SEO',
		'Rank Math SEO PRO',
		'All in One SEO',
		'SEOPress',
	);

	/**
	 * Build normalized closed-schema summary data shared across preview, text, and HTML.
	 *
	 * @param array<string,mixed> $baseline          Local baseline checks.
	 * @param array<string,mixed> $probe             Most recent live probe result.
	 * @param bool                $include_credit    Explicit opt-in for ModelGain/WP.org credit (default off).
	 * @param bool                $include_site_host Explicit opt-in for sanitized site hostname only (default off).
	 * @return array<string,mixed>
	 */
	public function build_data(
		array $baseline,
		array $probe,
		bool $include_credit = false,
		bool $include_site_host = false
	): array {
		$search_visible    = ! empty( $baseline['search_visible'] );
		$host_match        = ! empty( $baseline['host_match'] );
		$scheme_match      = ! empty( $baseline['scheme_match'] );
		$integration_count = $this->count_vetted_integrations(
			isset( $baseline['potential_integrations'] ) && is_array( $baseline['potential_integrations'] )
				? $baseline['potential_integrations']
				: array()
		);

		$has_probe = ! empty( $probe );
		$tested_ts = $has_probe && isset( $probe['tested_at'] ) ? absint( $probe['tested_at'] ) : 0;

		$route    = $has_probe && isset( $probe['route'] ) && is_array( $probe['route'] ) ? $probe['route'] : array();
		$homepage = $has_probe && isset( $probe['homepage'] ) && is_array( $probe['homepage'] ) ? $probe['homepage'] : array();
		$api      = $has_probe && isset( $probe['api'] ) && is_array( $probe['api'] ) ? $probe['api'] : array();
		$target   = $has_probe && isset( $probe['target'] ) && is_array( $probe['target'] ) ? $probe['target'] : array();

		$route_status = $has_probe
			? $this->allow_enum( isset( $route['status'] ) ? (string) $route['status'] : '', array( 'Healthy', 'Critical', 'Review' ), 'Review' )
			: 'Not tested';
		$route_code   = $has_probe ? $this->allow_http_code( $route['code'] ?? 0 ) : 0;

		$page_status     = $has_probe
			? $this->allow_enum( isset( $homepage['status'] ) ? (string) $homepage['status'] : '', array( 'Healthy', 'Review', 'Critical' ), 'Review' )
			: 'Not tested';
		$page_code       = $has_probe ? $this->allow_http_code( $homepage['code'] ?? 0 ) : 0;
		$page_noindex    = $has_probe && ! empty( $homepage['noindex'] );
		$page_canonical  = $has_probe && ! empty( $homepage['canonical'] );
		$target_post_id  = $has_probe && isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0;
		$target_category = ! $has_probe
			? 'not_tested'
			: ( $target_post_id > 0 ? 'post_or_page' : 'homepage' );

		$target_url_raw  = isset( $target['url'] ) && is_string( $target['url'] ) ? $target['url'] : '';
		$verified_raw    = isset( $homepage['verified_url'] ) && is_string( $homepage['verified_url'] ) ? $homepage['verified_url'] : '';
		$page_redirected = $has_probe
			&& '' !== $target_url_raw
			&& '' !== $verified_raw
			&& ! Health_Checker::same_page( $target_url_raw, $verified_raw );

		$api_status    = $has_probe
			? $this->allow_enum( isset( $api['status'] ) ? (string) $api['status'] : '', array( 'Healthy', 'Review', 'Critical', 'Skipped' ), 'Review' )
			: 'Not tested';
		$api_code      = $has_probe && 'Skipped' !== $api_status ? $this->allow_http_code( $api['code'] ?? 0 ) : 0;
		$api_submitted = $has_probe && 'Skipped' !== $api_status && ! empty( $target['submitted_url'] );

		$overall_status = $this->derive_overall_status(
			$has_probe,
			$search_visible,
			$route_status,
			$page_status,
			$page_noindex,
			$page_canonical,
			$api_status
		);

		$counts = $this->count_check_outcomes(
			$search_visible,
			$host_match,
			$scheme_match,
			$has_probe,
			$route_status,
			$page_status,
			$api_status
		);

		$site_host = $include_site_host ? $this->sanitize_optional_host( $baseline ) : '';

		return array(
			'generated_at'      => gmdate( 'Y-m-d H:i \U\T\C' ),
			'tested_at'         => $tested_ts > 0 ? gmdate( 'Y-m-d H:i \U\T\C', $tested_ts ) : '',
			'has_probe'         => $has_probe,
			'overall_status'    => $overall_status,
			'overall_summary'   => $this->fixed_overall_summary(
				$has_probe,
				$search_visible,
				$host_match,
				$scheme_match,
				$route_status,
				$page_status,
				$page_noindex,
				$page_canonical,
				$api_status,
				$api_code
			),
			'counts'            => $counts,
			'search_visible'    => $search_visible,
			'host_match'        => $host_match,
			'scheme_match'      => $scheme_match,
			'integration_count' => $integration_count,
			'target_category'   => $target_category,
			'target_label'      => $this->target_category_label( $target_category ),
			'page_redirected'   => $page_redirected,
			'route_status'      => $route_status,
			'route_code'        => $route_code,
			'route_summary'     => $this->format_probe_summary( $route_status, $route_code ),
			'route_detail'      => $this->fixed_route_detail( $has_probe, $route_status, $route_code ),
			'page_status'       => $page_status,
			'page_code'         => $page_code,
			'page_noindex'      => $page_noindex,
			'page_canonical'    => $page_canonical,
			'page_summary'      => $this->format_probe_summary( $page_status, $page_code ),
			'page_detail'       => $this->fixed_page_detail( $has_probe, $page_status, $page_code, $page_noindex, $page_canonical, $page_redirected ),
			'api_status'        => $api_status,
			'api_code'          => $api_code,
			'api_submitted'     => $api_submitted,
			'api_summary'       => $this->format_probe_summary( $api_status, $api_code ),
			'api_detail'        => $this->fixed_api_detail( $has_probe, $api_status, $api_code ),
			'troubleshooting'   => $this->troubleshooting_steps_from_state(
				$has_probe,
				$search_visible,
				$host_match,
				$scheme_match,
				$integration_count,
				$route_status,
				$page_status,
				$page_noindex,
				$page_canonical,
				$api_status,
				$api_code
			),
			'scope_notice'      => $this->scope_notice(),
			'privacy_notice'    => $this->privacy_notice( '' !== $site_host ),
			'include_site_host' => '' !== $site_host,
			'site_host'         => $site_host,
			'include_credit'    => $include_credit,
			'credit_text'       => $this->credit_text(),
			'product_url'       => self::PRODUCT_URL,
			'wporg_url'         => self::WPORG_URL,
		);
	}

	/**
	 * Build a clean, copyable plain-text summary using the closed schema.
	 *
	 * @param array<string,mixed> $baseline          Local baseline checks.
	 * @param array<string,mixed> $probe             Most recent live probe result.
	 * @param bool                $include_credit    Explicit opt-in for ModelGain/WP.org credit (default off).
	 * @param bool                $include_site_host Explicit opt-in for sanitized site hostname only (default off).
	 * @return string
	 */
	public function plain_text(
		array $baseline,
		array $probe,
		bool $include_credit = false,
		bool $include_site_host = false
	): string {
		$data   = $this->build_data( $baseline, $probe, $include_credit, $include_site_host );
		$counts = $data['counts'];

		$lines = array(
			'IndexNow Configuration Check Summary',
			'Generated: ' . (string) $data['generated_at'],
			'Last live test: ' . ( '' !== (string) $data['tested_at'] ? (string) $data['tested_at'] : 'Not run yet' ),
			'Overall status: ' . (string) $data['overall_status'],
			sprintf(
				'Checks summary: %d/%d passed | %d review | %d critical | %d not tested',
				(int) $counts['passed'],
				(int) $counts['total'],
				(int) $counts['review'],
				(int) $counts['critical'],
				(int) $counts['not_tested']
			),
			'Summary: ' . (string) $data['overall_summary'],
		);

		if ( ! empty( $data['include_site_host'] ) && '' !== (string) $data['site_host'] ) {
			$lines[] = 'Site hostname (explicit opt-in): ' . (string) $data['site_host'];
		}

		$lines[] = '';
		$lines[] = 'Configuration Checks';
		$lines[] = '- Search visibility: ' . ( ! empty( $data['search_visible'] ) ? 'Public' : 'Discouraged in WordPress' );
		$lines[] = '- Host consistency: ' . ( ! empty( $data['host_match'] ) ? 'Consistent' : 'Mismatch detected' );
		$lines[] = '- Scheme consistency: ' . ( ! empty( $data['scheme_match'] ) ? 'Consistent' : 'Mismatch detected' );
		$lines[] = '- Potential IndexNow integrations detected: ' . (string) (int) $data['integration_count'];

		$lines[] = '';
		$lines[] = 'Verification & Provider Response';
		$lines[] = '- Diagnostic key verification: ' . (string) $data['route_summary'] . ' (key value and path omitted)';
		$lines[] = '- Key verification detail: ' . (string) $data['route_detail'];
		$lines[] = '- Tested target type: ' . (string) $data['target_label'];
		$lines[] = '- Same-origin redirect before check: ' . ( empty( $data['has_probe'] ) ? 'Not tested' : ( ! empty( $data['page_redirected'] ) ? 'Yes' : 'No' ) );
		$lines[] = '- Page indexability: ' . (string) $data['page_summary'];
		$lines[] = '- Noindex blocker detected: ' . ( empty( $data['has_probe'] ) ? 'Not tested' : ( ! empty( $data['page_noindex'] ) ? 'Yes' : 'No' ) );
		$lines[] = '- Canonical mismatch detected: ' . ( empty( $data['has_probe'] ) ? 'Not tested' : ( ! empty( $data['page_canonical'] ) ? 'Yes (different canonical URL)' : 'No' ) );
		$lines[] = '- IndexNow endpoint (' . self::ENDPOINT_URL . '): ' . (string) $data['api_summary'];
		$lines[] = '- Notification sent: ' . ( empty( $data['has_probe'] ) ? 'Not tested' : ( ! empty( $data['api_submitted'] ) ? 'Yes (1 test notification)' : 'No (skipped)' ) );
		$lines[] = '- Provider outcome: ' . (string) $data['api_detail'];

		$lines[] = '';
		$lines[] = 'Recommended Troubleshooting Steps';

		foreach ( $data['troubleshooting'] as $index => $step ) {
			$lines[] = sprintf( '%d. %s', $index + 1, (string) $step );
		}

		$lines[] = '';
		$lines[] = 'Scope & Privacy Notes';
		$lines[] = '- ' . (string) $data['scope_notice'];
		$lines[] = '- ' . (string) $data['privacy_notice'];

		if ( ! empty( $data['include_credit'] ) ) {
			$lines[] = '';
			$lines[] = (string) $data['credit_text'];
		}

		return implode( "\n", $lines );
	}

	/**
	 * Return a portable, self-contained HTML summary string.
	 *
	 * @param array<string,mixed> $baseline          Local baseline checks.
	 * @param array<string,mixed> $probe             Most recent live probe result.
	 * @param bool                $include_credit    Explicit opt-in for ModelGain/WP.org credit (default off).
	 * @param bool                $include_site_host Explicit opt-in for sanitized site hostname only (default off).
	 * @return string
	 */
	public function html(
		array $baseline,
		array $probe,
		bool $include_credit = false,
		bool $include_site_host = false
	): string {
		ob_start();
		$this->render_html( $baseline, $probe, $include_credit, $include_site_host );
		return (string) ob_get_clean();
	}

	/**
	 * Render a portable, self-contained HTML summary directly to output with per-context escaping.
	 *
	 * Contains zero external assets, zero scripts, zero hidden site data, and suppresses
	 * browser print headers/footers via @page { margin: 0 }.
	 *
	 * @param array<string,mixed> $baseline          Local baseline checks.
	 * @param array<string,mixed> $probe             Most recent live probe result.
	 * @param bool                $include_credit    Explicit opt-in for ModelGain/WP.org credit (default off).
	 * @param bool                $include_site_host Explicit opt-in for sanitized site hostname only (default off).
	 * @return void
	 */
	public function render_html(
		array $baseline,
		array $probe,
		bool $include_credit = false,
		bool $include_site_host = false
	): void {
		$data         = $this->build_data( $baseline, $probe, $include_credit, $include_site_host );
		$counts       = $data['counts'];
		$status_class = sanitize_html_class( strtolower( str_replace( ' ', '-', (string) $data['overall_status'] ) ) );
		?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none';">
<title><?php esc_html_e( 'IndexNow Configuration Check Summary', 'upaccn-health-check-for-indexnow' ); ?></title>
<style>
:root{color-scheme:light;--bg:#f8fafc;--surface:#ffffff;--ink:#0f172a;--muted:#475569;--line:#dbe2ea;--good-bg:#ecfdf3;--good-ink:#14532d;--good-line:#86efac;--review-bg:#fffbeb;--review-ink:#78350f;--review-line:#fcd34d;--bad-bg:#fef2f2;--bad-ink:#7f1d1d;--bad-line:#fca5a5;--neutral-bg:#f1f5f9;--neutral-ink:#334155;--neutral-line:#cbd5e1;--accent:#1d4ed8}
*{box-sizing:border-box}
body{margin:0;padding:32px 20px;background:var(--bg);color:var(--ink);font:15px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
main{max-width:860px;margin:0 auto;background:var(--surface);border:1px solid var(--line);border-radius:10px;overflow:hidden}
header{padding:28px 32px 22px;border-bottom:1px solid var(--line);display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:16px}
.eyebrow{margin:0 0 6px;font-size:12px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--muted)}
h1{margin:0;font-size:24px;line-height:1.25;letter-spacing:-.01em}
.meta{margin:8px 0 0;color:var(--muted);font-size:13px}
.badge{display:inline-flex;align-items:center;padding:6px 14px;border-radius:999px;border:1px solid var(--neutral-line);background:var(--neutral-bg);color:var(--neutral-ink);font-size:13px;font-weight:700;white-space:nowrap}
.badge--healthy{background:var(--good-bg);color:var(--good-ink);border-color:var(--good-line)}
.badge--review,.badge--not-tested{background:var(--review-bg);color:var(--review-ink);border-color:var(--review-line)}
.badge--critical{background:var(--bad-bg);color:var(--bad-ink);border-color:var(--bad-line)}
.metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:16px 0 0}
.metric{padding:10px 12px;border:1px solid var(--line);border-radius:6px;background:var(--bg)}
.metric__label{display:block;font-size:11.5px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)}
.metric__value{display:block;margin-top:2px;font-size:20px;font-weight:700;color:var(--ink)}
.section{padding:22px 32px;border-bottom:1px solid var(--line)}
.section:last-of-type{border-bottom:0}
h2{margin:0 0 12px;font-size:16px;line-height:1.3}
.verdict{margin:0;font-size:15px;color:var(--ink)}
.notice{margin:16px 0 0;padding:12px 14px;border-radius:6px;border:1px solid var(--neutral-line);background:var(--neutral-bg);color:var(--ink);font-size:13.5px}
.notice strong{display:block;margin-bottom:2px}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{padding:10px 12px;border-top:1px solid var(--line);text-align:left;vertical-align:top}
tr:first-child th,tr:first-child td{border-top:0}
th{width:240px;color:var(--muted);font-weight:600}
td code{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:13px;word-break:break-all}
.detail{margin-top:4px;color:var(--muted);font-size:13px}
ol{margin:0;padding-left:20px}
li{margin:0 0 8px}
li:last-child{margin-bottom:0}
footer{padding:18px 32px;background:var(--bg);border-top:1px solid var(--line);color:var(--muted);font-size:12.5px}
footer p{margin:0 0 6px}
footer p:last-child{margin-bottom:0}
footer a{color:var(--accent);text-decoration:underline}
@media (max-width:640px){body{padding:12px}header,.section,footer{padding:18px}.metrics{grid-template-columns:repeat(2,minmax(0,1fr))}th,td{display:block;width:100%;padding:6px 0}th{padding-top:10px;border-top:1px solid var(--line)}td{border-top:0}}
@page{margin:0}
@media print{body{padding:14mm;background:#fff}main{max-width:none;border:0;border-radius:0}header,.section,footer{padding-left:0;padding-right:0}.notice,.metric,footer{background:#fff}}
</style>
</head>
<body>
<main>
	<header>
		<div>
			<p class="eyebrow"><?php esc_html_e( 'IndexNow Protocol Diagnostic', 'upaccn-health-check-for-indexnow' ); ?></p>
			<h1><?php esc_html_e( 'IndexNow Configuration Check Summary', 'upaccn-health-check-for-indexnow' ); ?></h1>
			<p class="meta">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: summary generation time (UTC), 2: last live test time (UTC) or "Not run yet". */
						__( 'Summary generated: %1$s · Last live test: %2$s', 'upaccn-health-check-for-indexnow' ),
						(string) $data['generated_at'],
						'' !== (string) $data['tested_at'] ? (string) $data['tested_at'] : __( 'Not run yet', 'upaccn-health-check-for-indexnow' )
					)
				);
				?>
			</p>
		</div>
		<span class="badge badge--<?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( (string) $data['overall_status'] ); ?></span>
	</header>

	<section class="section">
		<h2><?php esc_html_e( 'Status summary', 'upaccn-health-check-for-indexnow' ); ?></h2>
		<p class="verdict"><?php echo esc_html( (string) $data['overall_summary'] ); ?></p>

		<div class="metrics" aria-label="<?php esc_attr_e( 'Numeric check counts', 'upaccn-health-check-for-indexnow' ); ?>">
			<div class="metric">
				<span class="metric__label"><?php esc_html_e( 'Passed', 'upaccn-health-check-for-indexnow' ); ?></span>
				<span class="metric__value"><?php echo esc_html( sprintf( '%d/%d', (int) $counts['passed'], (int) $counts['total'] ) ); ?></span>
			</div>
			<div class="metric">
				<span class="metric__label"><?php esc_html_e( 'Review', 'upaccn-health-check-for-indexnow' ); ?></span>
				<span class="metric__value"><?php echo esc_html( (string) (int) $counts['review'] ); ?></span>
			</div>
			<div class="metric">
				<span class="metric__label"><?php esc_html_e( 'Critical', 'upaccn-health-check-for-indexnow' ); ?></span>
				<span class="metric__value"><?php echo esc_html( (string) (int) $counts['critical'] ); ?></span>
			</div>
			<div class="metric">
				<span class="metric__label"><?php esc_html_e( 'Not tested', 'upaccn-health-check-for-indexnow' ); ?></span>
				<span class="metric__value"><?php echo esc_html( (string) (int) $counts['not_tested'] ); ?></span>
			</div>
		</div>

		<div class="notice">
			<strong><?php esc_html_e( 'Not proof of Google or search-engine indexing', 'upaccn-health-check-for-indexnow' ); ?></strong>
			<span><?php echo esc_html( (string) $data['scope_notice'] ); ?></span>
		</div>
	</section>

	<section class="section">
		<h2><?php esc_html_e( 'Verification & provider response', 'upaccn-health-check-for-indexnow' ); ?></h2>
		<table>
			<tbody>
				<?php if ( ! empty( $data['include_site_host'] ) && '' !== (string) $data['site_host'] ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Site hostname', 'upaccn-health-check-for-indexnow' ); ?></th>
					<td>
						<code><?php echo esc_html( (string) $data['site_host'] ); ?></code>
						<div class="detail"><?php esc_html_e( 'Included via explicit administrator opt-in.', 'upaccn-health-check-for-indexnow' ); ?></div>
					</td>
				</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Diagnostic key verification', 'upaccn-health-check-for-indexnow' ); ?></th>
					<td>
						<strong><?php echo esc_html( (string) $data['route_summary'] ); ?></strong>
						<div class="detail"><?php esc_html_e( 'Diagnostic key value and key path are omitted.', 'upaccn-health-check-for-indexnow' ); ?></div>
						<div class="detail"><?php echo esc_html( (string) $data['route_detail'] ); ?></div>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Tested target type', 'upaccn-health-check-for-indexnow' ); ?></th>
					<td>
						<?php echo esc_html( (string) $data['target_label'] ); ?>
						<?php if ( ! empty( $data['has_probe'] ) ) : ?>
							<div class="detail">
								<?php
								echo esc_html(
									! empty( $data['page_redirected'] )
										? __( 'Same-origin redirect followed before check: Yes.', 'upaccn-health-check-for-indexnow' )
										: __( 'Same-origin redirect followed before check: No.', 'upaccn-health-check-for-indexnow' )
								);
								?>
							</div>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Page indexability', 'upaccn-health-check-for-indexnow' ); ?></th>
					<td>
						<strong><?php echo esc_html( (string) $data['page_summary'] ); ?></strong>
						<div class="detail"><?php echo esc_html( (string) $data['page_detail'] ); ?></div>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'IndexNow endpoint', 'upaccn-health-check-for-indexnow' ); ?></th>
					<td>
						<strong><?php echo esc_html( (string) $data['api_summary'] ); ?></strong>
						<div class="detail"><code><?php echo esc_html( self::ENDPOINT_URL ); ?></code></div>
						<div class="detail"><?php echo esc_html( (string) $data['api_detail'] ); ?></div>
					</td>
				</tr>
			</tbody>
		</table>
	</section>

	<section class="section">
		<h2><?php esc_html_e( 'Configuration checks', 'upaccn-health-check-for-indexnow' ); ?></h2>
		<table>
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Search visibility', 'upaccn-health-check-for-indexnow' ); ?></th>
					<td><?php echo esc_html( ! empty( $data['search_visible'] ) ? __( 'Public', 'upaccn-health-check-for-indexnow' ) : __( 'Discouraged in WordPress', 'upaccn-health-check-for-indexnow' ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Host consistency', 'upaccn-health-check-for-indexnow' ); ?></th>
					<td><?php echo esc_html( ! empty( $data['host_match'] ) ? __( 'Consistent', 'upaccn-health-check-for-indexnow' ) : __( 'Mismatch detected', 'upaccn-health-check-for-indexnow' ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Scheme consistency', 'upaccn-health-check-for-indexnow' ); ?></th>
					<td><?php echo esc_html( ! empty( $data['scheme_match'] ) ? __( 'Consistent', 'upaccn-health-check-for-indexnow' ) : __( 'Mismatch detected', 'upaccn-health-check-for-indexnow' ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Potential integrations', 'upaccn-health-check-for-indexnow' ); ?></th>
					<td>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: count of detected vetted IndexNow-capable plugins. */
								__( '%d detected (names omitted)', 'upaccn-health-check-for-indexnow' ),
								(int) $data['integration_count']
							)
						);
						?>
					</td>
				</tr>
			</tbody>
		</table>
	</section>

	<section class="section">
		<h2><?php esc_html_e( 'Recommended troubleshooting steps', 'upaccn-health-check-for-indexnow' ); ?></h2>
		<ol>
			<?php foreach ( $data['troubleshooting'] as $step ) : ?>
				<li><?php echo esc_html( (string) $step ); ?></li>
			<?php endforeach; ?>
		</ol>
	</section>

	<footer>
		<p><?php echo esc_html( (string) $data['privacy_notice'] ); ?></p>
		<?php if ( ! empty( $data['include_credit'] ) ) : ?>
			<p>
				<?php esc_html_e( 'Generated with ModelGain Health Check for IndexNow (free WordPress plugin):', 'upaccn-health-check-for-indexnow' ); ?>
				<a href="<?php echo esc_url( (string) $data['product_url'] ); ?>"><?php esc_html_e( 'Plugin guide', 'upaccn-health-check-for-indexnow' ); ?></a>
				·
				<a href="<?php echo esc_url( (string) $data['wporg_url'] ); ?>"><?php esc_html_e( 'WordPress.org directory', 'upaccn-health-check-for-indexnow' ); ?></a>
			</p>
		<?php endif; ?>
	</footer>
</main>
</body>
</html>
		<?php
	}

	/**
	 * Build an anonymous, date-only download filename for the portable HTML summary.
	 *
	 * Never includes site hostname, slug, path, or arbitrary site data.
	 *
	 * @return string
	 */
	public function filename(): string {
		return sanitize_file_name( 'indexnow-health-summary-' . gmdate( 'Y-m-d' ) . '.html' );
	}

	/**
	 * Return the explicit opt-in plain-text credit line.
	 *
	 * @return string
	 */
	public function credit_text(): string {
		return sprintf(
			/* translators: 1: canonical ModelGain product URL, 2: canonical WordPress.org plugin directory URL. */
			__( 'Generated with ModelGain Health Check for IndexNow (free WordPress plugin): %1$s | WordPress.org: %2$s', 'upaccn-health-check-for-indexnow' ),
			self::PRODUCT_URL,
			self::WPORG_URL
		);
	}

	/**
	 * Derive closed-schema troubleshooting steps from baseline and probe data.
	 *
	 * @param array<string,mixed> $baseline Local baseline checks.
	 * @param array<string,mixed> $probe    Most recent live probe result.
	 * @return list<string>
	 */
	public function troubleshooting_steps( array $baseline, array $probe ): array {
		$data = $this->build_data( $baseline, $probe, false, false );
		return is_array( $data['troubleshooting'] ) ? array_values( array_map( 'strval', $data['troubleshooting'] ) ) : array();
	}

	/**
	 * Derive strictly allowlisted troubleshooting steps from validated structured state only.
	 *
	 * @param bool   $has_probe         Whether a live test exists.
	 * @param bool   $search_visible    Whether WordPress search visibility is public.
	 * @param bool   $host_match        Whether home_url and site_url share a host.
	 * @param bool   $scheme_match      Whether home_url and site_url share a scheme.
	 * @param int    $integration_count Count of detected vetted IndexNow-capable plugins.
	 * @param string $route_status      Allowlisted key-route status.
	 * @param string $page_status       Allowlisted page-check status.
	 * @param bool   $page_noindex      Whether noindex was detected.
	 * @param bool   $page_canonical    Whether a canonical mismatch was detected.
	 * @param string $api_status        Allowlisted IndexNow API status.
	 * @param int    $api_code          Validated IndexNow HTTP response code.
	 * @return list<string>
	 */
	private function troubleshooting_steps_from_state(
		bool $has_probe,
		bool $search_visible,
		bool $host_match,
		bool $scheme_match,
		int $integration_count,
		string $route_status,
		string $page_status,
		bool $page_noindex,
		bool $page_canonical,
		string $api_status,
		int $api_code
	): array {
		$steps = array();

		if ( ! $search_visible ) {
			$steps[] = __( 'In Settings → Reading, uncheck "Discourage search engines from indexing this site" only if this site is meant to be indexed publicly, then re-run the live test.', 'upaccn-health-check-for-indexnow' );
		}

		if ( ! $host_match || ! $scheme_match ) {
			$steps[] = __( 'Review Settings → General (WordPress Address and Site Address), www/non-www redirects, and reverse-proxy HTTPS headers so public URLs use one consistent host and scheme.', 'upaccn-health-check-for-indexnow' );
		}

		if ( ! $has_probe ) {
			$steps[] = __( 'Open Tools → IndexNow Health, choose the homepage or a published post or page, and click "Run live IndexNow test" to verify public key reachability and provider acceptance.', 'upaccn-health-check-for-indexnow' );
		} else {
			if ( 'Critical' === $route_status ) {
				$steps[] = __( 'Verify that the public diagnostic key route returns HTTP 200 with Content-Type text/plain and the exact key body without CDN challenges, WAF rules, basic auth, redirects, or HTML cache wrappers.', 'upaccn-health-check-for-indexnow' );
			}

			if ( $page_noindex ) {
				$steps[] = __( 'Remove the noindex directive from the page\'s robots/bingbot meta tag or X-Robots-Tag HTTP header (commonly set by an SEO plugin, staging rule, or server configuration), then re-test.', 'upaccn-health-check-for-indexnow' );
			} elseif ( $page_canonical ) {
				$steps[] = __( 'The tested page declares a different rel="canonical" URL. Test the canonical URL directly or fix the canonical setting in your SEO plugin (trailing-slash differences count as different URLs).', 'upaccn-health-check-for-indexnow' );
			} elseif ( 'Healthy' !== $page_status ) {
				$steps[] = __( 'Confirm the tested page returns a 2xx HTTP response on the site\'s own origin without cross-origin redirects or server errors, then run the live test again.', 'upaccn-health-check-for-indexnow' );
			}

			if ( 'Skipped' !== $api_status ) {
				$steps[] = $this->api_troubleshooting_step( $api_code );
			}
		}

		if ( $integration_count > 1 ) {
			$steps[] = __( 'Multiple potentially IndexNow-capable plugins are active on this site. Confirm only one plugin is actively submitting URLs to avoid duplicate pings or HTTP 429 rate limits.', 'upaccn-health-check-for-indexnow' );
		}

		if ( empty( $steps ) ) {
			$steps[] = __( 'Configuration checks passed. If a URL is still absent from Bing or Yandex, inspect the URL in Bing Webmaster Tools and review crawlability, sitemaps, and internal links rather than resubmitting unchanged URLs.', 'upaccn-health-check-for-indexnow' );
		}

		return array_values( array_unique( $steps ) );
	}

	/**
	 * Map a validated IndexNow HTTP status code to a fixed troubleshooting step.
	 *
	 * @param int $code HTTP response code (0 on transport failure).
	 * @return string
	 */
	private function api_troubleshooting_step( int $code ): string {
		if ( 200 === $code ) {
			return __( 'IndexNow accepted the test notification (HTTP 200). Do not resubmit unchanged URLs repeatedly; check Bing Webmaster Tools URL Inspection if a page is still not crawled or indexed.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 202 === $code ) {
			return __( 'IndexNow accepted the request with key validation pending (HTTP 202). Wait a few minutes, keep the public diagnostic key route reachable without bot challenges, and re-test once.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 400 === $code ) {
			return __( 'IndexNow returned HTTP 400 (malformed request). Check that WordPress home_url and the tested permalink are valid public HTTP(S) URLs.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 403 === $code ) {
			return __( 'IndexNow could not validate the key (HTTP 403). Allow search-engine crawlers to fetch the public diagnostic key route with HTTP 200 and no WAF, firewall, geo-block, or CDN challenge.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 422 === $code ) {
			return __( 'IndexNow rejected the host/URL/key match (HTTP 422). Verify www/non-www consistency, HTTPS scheme, reverse-proxy host headers, and that the key route shares the submitted host.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 429 === $code ) {
			return __( 'IndexNow rate-limited this host (HTTP 429). Pause testing and verify that no SEO or submission plugin is flooding IndexNow with repeated submissions.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 0 === $code ) {
			return __( 'WordPress could not reach api.indexnow.org over HTTPS. Check server outbound firewall rules, DNS resolution, and TLS certificates with your host.', 'upaccn-health-check-for-indexnow' );
		}

		return sprintf(
			/* translators: %d: unexpected numeric HTTP status code. */
			__( 'IndexNow returned unexpected HTTP %d. Review server or proxy logs and run one follow-up test after confirming network stability.', 'upaccn-health-check-for-indexnow' ),
			$code
		);
	}

	/**
	 * Derive the allowlisted overall status strictly from structured check outcomes.
	 *
	 * @param bool   $has_probe      Whether a live test exists.
	 * @param bool   $search_visible Whether search engines are allowed.
	 * @param string $route_status   Allowlisted route status.
	 * @param string $page_status    Allowlisted page status.
	 * @param bool   $page_noindex   Whether noindex was found.
	 * @param bool   $page_canonical Whether canonical mismatch was found.
	 * @param string $api_status     Allowlisted API status.
	 * @return string
	 */
	private function derive_overall_status(
		bool $has_probe,
		bool $search_visible,
		string $route_status,
		string $page_status,
		bool $page_noindex,
		bool $page_canonical,
		string $api_status
	): string {
		if ( ! $has_probe ) {
			return 'Not tested';
		}

		if ( ! $search_visible ) {
			return 'Review';
		}

		if ( 'Critical' === $route_status ) {
			return 'Critical';
		}

		if ( $page_noindex || $page_canonical || 'Healthy' !== $page_status ) {
			return 'Review';
		}

		return $this->allow_enum( $api_status, array( 'Healthy', 'Review', 'Critical' ), 'Review' );
	}

	/**
	 * Build a fixed overall summary sentence from structured outcomes only (never free text).
	 *
	 * @param bool   $has_probe      Whether a live test exists.
	 * @param bool   $search_visible Whether search visibility is public.
	 * @param bool   $host_match     Whether host matches.
	 * @param bool   $scheme_match   Whether scheme matches.
	 * @param string $route_status   Allowlisted key-route status.
	 * @param string $page_status    Allowlisted page status.
	 * @param bool   $page_noindex   Whether noindex was detected.
	 * @param bool   $page_canonical Whether canonical mismatch was detected.
	 * @param string $api_status     Allowlisted API status.
	 * @param int    $api_code       Validated API HTTP code.
	 * @return string
	 */
	private function fixed_overall_summary(
		bool $has_probe,
		bool $search_visible,
		bool $host_match,
		bool $scheme_match,
		string $route_status,
		string $page_status,
		bool $page_noindex,
		bool $page_canonical,
		string $api_status,
		int $api_code
	): string {
		if ( ! $has_probe ) {
			if ( ! $search_visible ) {
				return __( 'WordPress currently discourages search engines from indexing this site; no live test has been run yet.', 'upaccn-health-check-for-indexnow' );
			}
			if ( ! $host_match || ! $scheme_match ) {
				return __( 'WordPress public host or scheme settings differ; run a live test to verify the protocol path.', 'upaccn-health-check-for-indexnow' );
			}
			return __( 'No live IndexNow test has been run yet; only local WordPress configuration checks are shown.', 'upaccn-health-check-for-indexnow' );
		}

		if ( ! $search_visible ) {
			return __( 'WordPress search-engine visibility is disabled, so no IndexNow notification was sent.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 'Critical' === $route_status ) {
			return __( 'Search engines cannot reliably validate the diagnostic key route from this WordPress site.', 'upaccn-health-check-for-indexnow' );
		}

		if ( $page_noindex ) {
			return __( 'The tested page exposes a noindex directive, so the live IndexNow request was skipped.', 'upaccn-health-check-for-indexnow' );
		}

		if ( $page_canonical ) {
			return __( 'The tested page points to a different canonical URL, so the live IndexNow request was skipped.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 'Healthy' !== $page_status ) {
			return __( 'The tested page did not return a clean same-origin 2xx response, so the live IndexNow request was skipped.', 'upaccn-health-check-for-indexnow' );
		}

		return $this->fixed_api_detail( true, $api_status, $api_code );
	}

	/**
	 * Build a fixed key-route verification description from status and HTTP code only.
	 *
	 * @param bool   $has_probe    Whether a live test exists.
	 * @param string $route_status Allowlisted route status.
	 * @param int    $route_code   Validated HTTP code.
	 * @return string
	 */
	private function fixed_route_detail( bool $has_probe, string $route_status, int $route_code ): string {
		if ( ! $has_probe ) {
			return __( 'Run a live test to confirm the public key route returns HTTP 200 with the expected plain-text key.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 'Healthy' === $route_status ) {
			return __( 'The diagnostic key route returned HTTP 200 with the expected plain-text key.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 200 === $route_code ) {
			return __( 'The diagnostic key route returned HTTP 200, but its response body did not match the expected key.', 'upaccn-health-check-for-indexnow' );
		}

		if ( $route_code > 0 ) {
			return sprintf(
				/* translators: %d: numeric HTTP status code. */
				__( 'The diagnostic key route returned HTTP %d instead of 200.', 'upaccn-health-check-for-indexnow' ),
				$route_code
			);
		}

		return __( 'WordPress could not reach the diagnostic key route over HTTP(S).', 'upaccn-health-check-for-indexnow' );
	}

	/**
	 * Build a fixed page-indexability description from structured flags only.
	 *
	 * @param bool   $has_probe       Whether a live test exists.
	 * @param string $page_status     Allowlisted page status.
	 * @param int    $page_code       Validated HTTP code.
	 * @param bool   $page_noindex    Whether noindex was found.
	 * @param bool   $page_canonical  Whether canonical mismatch was found.
	 * @param bool   $page_redirected Whether a same-origin redirect was followed.
	 * @return string
	 */
	private function fixed_page_detail(
		bool $has_probe,
		string $page_status,
		int $page_code,
		bool $page_noindex,
		bool $page_canonical,
		bool $page_redirected
	): string {
		if ( ! $has_probe ) {
			return __( 'Not tested yet.', 'upaccn-health-check-for-indexnow' );
		}

		if ( $page_noindex ) {
			return __( 'A robots noindex directive was detected on the tested page; IndexNow submission was skipped.', 'upaccn-health-check-for-indexnow' );
		}

		if ( $page_canonical ) {
			return __( 'A rel="canonical" tag pointing to a different URL was detected; IndexNow submission was skipped.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 'Healthy' === $page_status ) {
			if ( $page_redirected ) {
				return __( 'Reachable after a same-origin redirect with no obvious noindex directive or canonical mismatch.', 'upaccn-health-check-for-indexnow' );
			}
			return __( 'Reachable with a 2xx response and no obvious noindex directive or canonical mismatch.', 'upaccn-health-check-for-indexnow' );
		}

		if ( $page_code > 0 ) {
			return sprintf(
				/* translators: %d: numeric HTTP status code. */
				__( 'The tested page returned HTTP %d or a disallowed redirect; IndexNow submission was skipped.', 'upaccn-health-check-for-indexnow' ),
				$page_code
			);
		}

		return __( 'The tested page could not be fetched on the site\'s origin; IndexNow submission was skipped.', 'upaccn-health-check-for-indexnow' );
	}

	/**
	 * Build a fixed IndexNow provider outcome description from status and HTTP code only.
	 *
	 * @param bool   $has_probe  Whether a live test exists.
	 * @param string $api_status Allowlisted API status.
	 * @param int    $api_code   Validated HTTP code.
	 * @return string
	 */
	private function fixed_api_detail( bool $has_probe, string $api_status, int $api_code ): string {
		if ( ! $has_probe ) {
			return __( 'Not tested yet.', 'upaccn-health-check-for-indexnow' );
		}

		if ( 'Skipped' === $api_status ) {
			return __( 'The IndexNow request was skipped because a prerequisite check needs attention.', 'upaccn-health-check-for-indexnow' );
		}

		$catalog = array(
			200 => __( 'IndexNow accepted the notification (HTTP 200). This confirms receipt, not crawling or indexing.', 'upaccn-health-check-for-indexnow' ),
			202 => __( 'IndexNow accepted the request with key validation pending (HTTP 202).', 'upaccn-health-check-for-indexnow' ),
			400 => __( 'IndexNow rejected the request as malformed (HTTP 400).', 'upaccn-health-check-for-indexnow' ),
			403 => __( 'IndexNow could not validate the key (HTTP 403).', 'upaccn-health-check-for-indexnow' ),
			422 => __( 'IndexNow rejected the host/URL/key combination (HTTP 422).', 'upaccn-health-check-for-indexnow' ),
			429 => __( 'IndexNow rate-limited the request (HTTP 429).', 'upaccn-health-check-for-indexnow' ),
		);

		if ( isset( $catalog[ $api_code ] ) ) {
			return $catalog[ $api_code ];
		}

		if ( 0 === $api_code ) {
			return __( 'WordPress could not reach the IndexNow endpoint over HTTPS (transport failure).', 'upaccn-health-check-for-indexnow' );
		}

		return sprintf(
			/* translators: %d: unexpected numeric HTTP status code. */
			__( 'IndexNow returned unexpected HTTP %d.', 'upaccn-health-check-for-indexnow' ),
			$api_code
		);
	}

	/**
	 * Count structured check outcomes across the 6 protocol checks.
	 *
	 * @param bool   $search_visible Whether search visibility is public.
	 * @param bool   $host_match     Whether host matches.
	 * @param bool   $scheme_match   Whether scheme matches.
	 * @param bool   $has_probe      Whether a live test exists.
	 * @param string $route_status   Allowlisted route status.
	 * @param string $page_status    Allowlisted page status.
	 * @param string $api_status     Allowlisted API status.
	 * @return array{total:int,passed:int,review:int,critical:int,not_tested:int}
	 */
	private function count_check_outcomes(
		bool $search_visible,
		bool $host_match,
		bool $scheme_match,
		bool $has_probe,
		string $route_status,
		string $page_status,
		string $api_status
	): array {
		$states = array(
			$search_visible ? 'Healthy' : 'Review',
			$host_match ? 'Healthy' : 'Review',
			$scheme_match ? 'Healthy' : 'Review',
			$has_probe ? $route_status : 'Not tested',
			$has_probe ? $page_status : 'Not tested',
			$has_probe ? $api_status : 'Not tested',
		);

		$passed     = 0;
		$review     = 0;
		$critical   = 0;
		$not_tested = 0;

		foreach ( $states as $state ) {
			if ( 'Healthy' === $state ) {
				++$passed;
			} elseif ( 'Critical' === $state ) {
				++$critical;
			} elseif ( 'Not tested' === $state ) {
				++$not_tested;
			} else {
				++$review;
			}
		}

		return array(
			'total'      => count( $states ),
			'passed'     => $passed,
			'review'     => $review,
			'critical'   => $critical,
			'not_tested' => $not_tested,
		);
	}

	/**
	 * Count only entries matching the curated vetted integration allowlist.
	 *
	 * @param array<int|string,mixed> $raw Raw integration entries.
	 * @return int
	 */
	private function count_vetted_integrations( array $raw ): int {
		$matched = array();

		foreach ( $raw as $entry ) {
			if ( is_string( $entry ) && in_array( $entry, self::VETTED_INTEGRATIONS, true ) ) {
				$matched[ $entry ] = true;
			}
		}

		return count( $matched );
	}

	/**
	 * Map a tested-target enum to a fixed display label.
	 *
	 * @param string $category Closed target category.
	 * @return string
	 */
	private function target_category_label( string $category ): string {
		if ( 'post_or_page' === $category ) {
			return __( 'Single published post or page (URL omitted)', 'upaccn-health-check-for-indexnow' );
		}

		if ( 'homepage' === $category ) {
			return __( 'Site homepage (URL omitted)', 'upaccn-health-check-for-indexnow' );
		}

		return __( 'Not tested yet', 'upaccn-health-check-for-indexnow' );
	}

	/**
	 * Format an allowlisted status and validated numeric HTTP code.
	 *
	 * @param string $status Allowlisted status.
	 * @param int    $code   Validated HTTP code.
	 * @return string
	 */
	private function format_probe_summary( string $status, int $code ): string {
		return $code > 0 ? sprintf( '%1$s (HTTP %2$d)', $status, $code ) : $status;
	}

	/**
	 * Validate an arbitrary string against a finite enum allowlist.
	 *
	 * @param string $value    Candidate value.
	 * @param array  $allowed  Allowed values.
	 * @param string $fallback Safe fallback value.
	 * @return string
	 * @phpstan-param list<string> $allowed
	 */
	private function allow_enum( string $value, array $allowed, string $fallback ): string {
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Validate an HTTP status code as 0 or an integer in 100..599.
	 *
	 * @param mixed $raw Candidate value.
	 * @return int
	 */
	private function allow_http_code( $raw ): int {
		$code = is_numeric( $raw ) ? (int) $raw : 0;
		return ( $code >= 100 && $code <= 599 ) ? $code : 0;
	}

	/**
	 * Extract and strictly validate the site hostname only when explicitly opted in.
	 *
	 * Rejects schemes, paths, queries, ports, credentials, and non-hostname characters.
	 *
	 * @param array<string,mixed> $baseline Local baseline checks.
	 * @return string
	 */
	private function sanitize_optional_host( array $baseline ): string {
		$candidate = '';
		if ( isset( $baseline['home_host'] ) && is_string( $baseline['home_host'] ) && '' !== $baseline['home_host'] ) {
			$candidate = $baseline['home_host'];
		} elseif ( isset( $baseline['home_url'] ) && is_string( $baseline['home_url'] ) ) {
			$parsed    = wp_parse_url( $baseline['home_url'], PHP_URL_HOST );
			$candidate = is_string( $parsed ) ? $parsed : '';
		}

		$candidate = strtolower( trim( $candidate ) );
		if ( 1 !== preg_match( '/^[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?$/', $candidate ) ) {
			return '';
		}

		return $candidate;
	}

	/**
	 * Explicit scope notice clarifying IndexNow is not Google indexing proof.
	 *
	 * @return string
	 */
	private function scope_notice(): string {
		return __( 'IndexNow is used by participating search engines such as Bing, Yandex, Seznam, and Naver — not Google. An HTTP 200 response confirms only that the IndexNow endpoint received the notification; it is not proof of Google indexing, Bing indexing, crawling, or ranking.', 'upaccn-health-check-for-indexnow' );
	}

	/**
	 * Explicit privacy notice reflecting whether optional site hostname was included.
	 *
	 * @param bool $has_site_host Whether optional site hostname was explicitly opted in.
	 * @return string
	 */
	private function privacy_notice( bool $has_site_host ): string {
		if ( $has_site_host ) {
			return __( 'Closed-schema summary: page URLs, canonical URLs, diagnostic key, key path, plugin names, WordPress/PHP versions, cookies, credentials, and raw provider messages are excluded. Only the site hostname was included by explicit administrator opt-in.', 'upaccn-health-check-for-indexnow' );
		}

		return __( 'Anonymous closed-schema summary: site hostname, page URLs, canonical URLs, diagnostic key, key path, plugin names, WordPress/PHP versions, cookies, credentials, and raw provider messages are omitted.', 'upaccn-health-check-for-indexnow' );
	}
}
