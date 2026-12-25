=== ModelGain Health Check for IndexNow ===
Contributors: upaccn
Tags: indexnow, bing, seo, indexing, site health
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check whether IndexNow can verify and accept a notification from your WordPress site, then see what to fix if it cannot.

== Description ==

IndexNow is easy to enable but difficult to troubleshoot when submissions fail, Bing Webmaster Tools looks stale, or a key cannot be verified.

ModelGain Health Check for IndexNow adds a focused diagnostic screen under **Tools → IndexNow Health**. It does not replace your SEO or IndexNow submission plugin. Instead, it independently checks the protocol path so you can separate a WordPress/public-routing problem from an IndexNow response.

The plugin can:

* Show WordPress search-engine visibility and public URL consistency.
* Create a dedicated diagnostic IndexNow key route without writing a physical file.
* Detect a small curated set of active plugins that may provide IndexNow functionality.
* Verify that the diagnostic key route is publicly reachable and returns the expected plain-text value.
* Test the homepage or one of your 20 most recently updated published posts or pages, so you can check the URL that is not showing up in Bing.
* Check the tested page for obvious `noindex` evidence and for a canonical tag that points to a different URL, a common reason why a submitted page is never indexed.
* Send one administrator-triggered test notification for the tested page to the generic IndexNow endpoint when prerequisites pass.
* Explain HTTP 200, 202, 400, 403, 422, 429, transport failures, and unexpected responses in plain language.
* Preview, copy, or download an **anonymous closed-schema indexing configuration check summary** (plain text or self-contained offline HTML) for your SEO team, agency, or host support — using vetted status labels, numeric check counts and HTTP codes, UTC timestamps, fixed troubleshooting steps, and an explicit note that IndexNow is not proof of Google indexing. Site hostname and tool credit are separate opt-ins, both off by default.
* Show the last live test in **Tools → Site Health**, so a failed or outdated IndexNow check appears next to other site problems. The Site Health check only reads the saved result and sends no request.

Nothing runs automatically. Opening the dashboard makes no outbound request. The live test only runs after an administrator explicitly clicks **Run live IndexNow test**.

IndexNow acceptance does not guarantee crawling, indexing, ranking, or traffic. HTTP 200 only confirms that the endpoint received the notification.

== External services ==

ModelGain Health Check for IndexNow uses the public IndexNow protocol only when an administrator explicitly clicks **Run live IndexNow test**. It does not contact IndexNow during installation, activation, normal page loads, or simply by opening the IndexNow Health screen.

When the live test reaches the final protocol step, the plugin sends one HTTPS request to the generic IndexNow endpoint at `https://api.indexnow.org/indexnow`. The request contains:

* the public URL of the tested page (the homepage, or the published post or page you chose);
* the public hostname derived from that URL;
* a plugin-generated diagnostic key; and
* the public URL where that diagnostic key can be verified.

The diagnostic key is a protocol verification value, not a WordPress password or account credential. The plugin does not send visitor data, customer data, post contents, cookies, WordPress user details, or credentials to IndexNow. As with any HTTPS request, the receiving service can observe the originating server IP address.

IndexNow is a third-party protocol/service operated by its sponsors and participating search engines. Submitted URLs may be shared among participating search engines as part of the protocol.

* IndexNow documentation: https://www.indexnow.org/documentation
* IndexNow terms and privacy information: https://www.indexnow.org/terms

Before contacting IndexNow, the live test also makes HTTPS requests to this WordPress site's own public diagnostic-key URL and public homepage. Those are requests back to the site being diagnosed, not third-party telemetry. Generating, copying, or downloading a check summary is completely local and makes no network requests.

== Installation ==

1. Upload the plugin or install it from WordPress.org when available.
2. Activate ModelGain Health Check for IndexNow from the Plugins screen.
3. Open **Tools → IndexNow Health** and run the live test when you want an end-to-end check.

== Frequently Asked Questions ==

= Does this replace the official IndexNow plugin or my SEO plugin? =

No. This is a diagnostic utility. It does not automatically submit post or page changes.

= Does the live test submit my whole site? =

No. It submits one URL: the homepage, or the single published post or page you chose, and only after the diagnostic key route and basic indexability prerequisites pass.

= What does HTTP 200 mean? =

It means the IndexNow endpoint received the notification. It does not guarantee that a search engine will crawl, index, rank, or display the page.

= Why was my page skipped because of a canonical URL? =

The page tells search engines that another URL is the main version, so search engines index that URL instead. Submitting the page would not help. Test the canonical URL, or correct the canonical setting in your SEO plugin. A URL with and without a trailing slash counts as two different URLs here, as it does for search engines.

= Does this plugin read API keys from other plugins? =

No. It uses its own dedicated diagnostic key and does not read, export, or modify keys owned by other plugins.

= Does the plugin send data automatically? =

No. Activation and dashboard viewing are local-only. The explicit live test requests the plugin-owned key URL and the tested page, then sends one IndexNow notification only when prerequisites pass.

= What information is sent to IndexNow during a live test? =

Only the tested page URL, its hostname, the plugin-generated diagnostic key, and the public key-location URL required by the IndexNow protocol. See the External services section above for links to IndexNow documentation and terms/privacy information.

= What is included in the shareable check summary? =

By default, the shareable summary is completely anonymous and uses a strict closed schema: vetted pass/review/critical labels, numeric check counts and HTTP response codes, UTC timestamps, fixed troubleshooting steps, and a clear reminder that IndexNow is not used by Google and HTTP 200 is not indexing proof. Site hostname, page URLs, canonical URLs, diagnostic key, key path, plugin names, WordPress/PHP versions, and raw provider messages are omitted by default. Two separate optional checkboxes (both off by default) let an administrator explicitly opt in to add the site hostname only or the ModelGain tool credit and link. Recipients can open the downloaded HTML file offline in any browser without signing in.

== Screenshots ==

1. Tools > IndexNow Health showing local routing checks, the virtual diagnostic key route, and detected IndexNow integrations.
2. Latest live IndexNow test for a chosen page, with plain-language HTTP diagnostics and a copyable support report.
3. Tools > Site Health displaying the saved IndexNow Health status check.

== Upgrade Notice ==

= 2.1.0 =
Preview, copy, or download an anonymous closed-schema HTML indexing configuration check summary with fixed troubleshooting steps for your SEO team or agency. Local-only; site hostname and tool credit are separate opt-ins, both off by default. Your saved results and diagnostic key are kept.

= 2.0.0 =
Test the homepage or a recently updated published post or page, and see when a canonical tag sends search engines to a different URL. Your saved results and diagnostic key are kept.

== Changelog ==

= 2.1.0 =
* New: anonymous closed-schema shareable indexing configuration check summary under Tools → IndexNow Health, with an on-screen preview, copyable plain-text output, and a self-contained offline HTML download (zero external requests, zero scripts, print-ready with `@page { margin: 0 }` so browser URL headers/footers stay suppressed).
* New: numeric check summary (passed/review/critical/not tested counts) and fixed troubleshooting steps selected strictly from structured check outcomes and HTTP status codes.
* New: explicit notice in both the dashboard and shared summaries clarifying that IndexNow is used by participating search engines (such as Bing and Yandex, not Google) and that HTTP 200 confirms receipt rather than indexing proof.
* Privacy & compliance: default shared summaries (preview, clipboard, HTML title/body, and date-only filename) omit site hostname, page URLs, canonical URLs, diagnostic key, key path, plugin names, WordPress/PHP versions, and raw provider messages by construction. Two separate optional checkboxes — site hostname only and ModelGain tool credit/links — are both off by default.
* Security: HTML summary downloads and live preview refreshes require `manage_options` capability and a valid WordPress nonce, send `Content-Security-Policy: default-src 'none'` and `X-Content-Type-Options: nosniff`, and make zero outbound requests.

= 2.0.0 =
* New: choose the homepage or one of the 20 most recently updated published posts or pages for the live test. Drafts, private and password-protected content are never offered or sent.
* New: canonical check. When the tested page names a different canonical URL, the test explains it and does not send an IndexNow request for the wrong URL.
* The support report includes the tested page and any canonical mismatch.
* Fixed: a canonical URL that differs only by a trailing slash now counts as a different URL, so the test no longer reports Healthy or sends the tested URL in that case.
* Fixed: a redirect to a relative address such as ?lang=en is resolved against the page that redirected (for example /docs/guide?lang=en), as browsers do.
* Fixed: redirects and relative canonical URLs are resolved by the URL standard (RFC 3986). A query that contains another address, such as ?return=https://..., stays on the same page, a canonical of #part keeps the page's query, and ./ and ../ segments are removed everywhere.
* Security: the tested URL must be on the site's own origin before the first request, and IndexNow is only ever sent the final URL that was actually checked after same-origin redirects (never the original URL).
* Tested with WordPress 7.2.
* Fixed: screen readers now announce the support report field by its heading.
* Fixed: canonical and robots tags are read with the WordPress HTML API, the way browsers read them. Tags inside HTML comments and look-alike attributes such as data-href are ignored, so they can no longer hide the page's real canonical URL or noindex directive. A robots meta value of "none" counts as noindex, and relative canonical URLs are resolved against the tested page.
* Security: a redirect must keep the site's scheme as well as its host and port.

= 1.0.1 =
* Added canonical Plugin URI and Author URI headers so WordPress.org displays the product homepage link.
* Packaging: excluded internal `STATE.md` from the release archive.
* Security: restricted homepage probe redirects to same-origin targets only (`redirection => 0` manual bounded loop) and switched the IndexNow API probe to `wp_safe_remote_post()` with `redirection => 0`.

= 1.0.0 =
* Added a Site Health check that shows the last live IndexNow test (passed, needs review, failed, older than 30 days or never run). It reads the saved result only and sends no request.
* Clarified readme wording.

= 0.1.1 =
* Unified the public plugin name and publisher branding under ModelGain. No change to plugin slug, settings, stored data, or behavior.

= 0.1.0 =
* Added local IndexNow health checks and a dedicated diagnostic key route.
* Added administrator-triggered homepage, key-route, and IndexNow protocol probes.
* Added plain-language response guidance and privacy-conscious support report.

