=== ModelGain Health Check for IndexNow ===
Contributors: upaccn
Tags: indexnow, bing, seo, indexing, site health
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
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
* Check the public homepage for obvious `noindex` evidence.
* Send one administrator-triggered test notification for the homepage to the generic IndexNow endpoint when prerequisites pass.
* Explain HTTP 200, 202, 400, 403, 422, 429, transport failures, and unexpected responses in plain language.
* Copy a privacy-conscious support report without exposing the diagnostic key.
* Show the last live test in **Tools → Site Health**, so a failed or outdated IndexNow check appears next to other site problems. The Site Health check only reads the saved result and sends no request.

Nothing runs automatically. Opening the dashboard makes no outbound request. The live test only runs after an administrator explicitly clicks **Run live IndexNow test**.

IndexNow acceptance does not guarantee crawling, indexing, ranking, or traffic. HTTP 200 only confirms that the endpoint received the notification.

== External services ==

ModelGain Health Check for IndexNow uses the public IndexNow protocol only when an administrator explicitly clicks **Run live IndexNow test**. It does not contact IndexNow during installation, activation, normal page loads, or simply by opening the IndexNow Health screen.

When the live test reaches the final protocol step, the plugin sends one HTTPS request to the generic IndexNow endpoint at `https://api.indexnow.org/indexnow`. The request contains:

* the site's public homepage URL;
* the public hostname derived from that URL;
* a plugin-generated diagnostic key; and
* the public URL where that diagnostic key can be verified.

The diagnostic key is a protocol verification value, not a WordPress password or account credential. The plugin does not send visitor data, customer data, post contents, cookies, WordPress user details, or credentials to IndexNow. As with any HTTPS request, the receiving service can observe the originating server IP address.

IndexNow is a third-party protocol/service operated by its sponsors and participating search engines. Submitted URLs may be shared among participating search engines as part of the protocol.

* IndexNow documentation: https://www.indexnow.org/documentation
* IndexNow terms and privacy information: https://www.indexnow.org/terms

Before contacting IndexNow, the live test also makes HTTPS requests to this WordPress site's own public diagnostic-key URL and public homepage. Those are requests back to the site being diagnosed, not third-party telemetry.

== Installation ==

1. Upload the plugin or install it from WordPress.org when available.
2. Activate ModelGain Health Check for IndexNow from the Plugins screen.
3. Open **Tools → IndexNow Health** and run the live test when you want an end-to-end check.

== Frequently Asked Questions ==

= Does this replace the official IndexNow plugin or my SEO plugin? =

No. This is a diagnostic utility. It does not automatically submit post or page changes.

= Does the live test submit my whole site? =

No. It submits only the public homepage URL, and only after the diagnostic key route and basic indexability prerequisites pass.

= What does HTTP 200 mean? =

It means the IndexNow endpoint received the notification. It does not guarantee that a search engine will crawl, index, rank, or display the page.

= Does this plugin read API keys from other plugins? =

No. It uses its own dedicated diagnostic key and does not read, export, or modify keys owned by other plugins.

= Does the plugin send data automatically? =

No. Activation and dashboard viewing are local-only. The explicit live test requests the plugin-owned key URL and public homepage, then sends one IndexNow notification only when prerequisites pass.

= What information is sent to IndexNow during a live test? =

Only the public homepage URL, its hostname, the plugin-generated diagnostic key, and the public key-location URL required by the IndexNow protocol. See the External services section above for links to IndexNow documentation and terms/privacy information.

== Changelog ==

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

