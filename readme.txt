=== Kufi SEO ===
Contributors: saadcorp
Tags: seo, schema, sitemap, redirects, ai crawlers
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 2.0.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Search and AI visibility: titles, descriptions, social cards, schema, XML sitemaps, redirects, robots.txt, AI crawler controls and live checks.

== Description ==

Kufi SEO helps search engines and AI assistants understand your site. It works with any theme and adds an SEO panel to the Kufi page builder.

* Google preview, SEO title, meta description and up to five focus keywords for every post, page and term, with live checks and a score.
* Open Graph and X cards, verification tags, canonical and robots settings.
* One schema graph: Organization, LocalBusiness or Person, WebSite, WebPage, BreadcrumbList, Article and WooCommerce Product.
* XML sitemaps with images, a readable sitemap style and the core sitemap redirected.
* robots.txt additions, switches for AI search and AI training crawlers, and an llms.txt file.
* Redirects (301, 302, 307, 410, 451), automatic redirects when an address changes, and a 404 log.
* Site-type presets, a site check with one-click fixes, and importers for Yoast SEO, Rank Math, All in One SEO and SEOPress.
* Optional IndexNow notifications, off until you turn them on.

Every feature in this plugin is free. Kufi SEO Pro, a separate add-on sold on saadcorp.com, adds automatic translation of SEO fields between language versions.

== Installation ==

1. Install Kufi SEO from Plugins > Add New, or upload the plugin folder to `wp-content/plugins`.
2. Activate it. The plugin creates its two tables (redirects and 404 log).
3. Open Kufi > SEO and pick your site type, or fine-tune everything under Settings.

== Frequently Asked Questions ==

= Can I run it next to another SEO plugin? =

It pauses its front-end output while another SEO plugin is active and offers to import that plugin's data first.

= Does it send data anywhere? =

Only if you turn on IndexNow. See External services below.

= What happens to my data when I delete the plugin? =

Nothing, unless you turned on "Delete all SEO data when the plugin is deleted" in the settings.

== External services ==

This plugin connects to one external service, and only when you turn it on.

**IndexNow (api.indexnow.org).** Off by default. When you turn it on under Kufi > SEO > Settings, each time you publish or update a post the plugin sends that post's address, your site's host name and your IndexNow key (the key file it serves at `/{key}.txt`) to https://api.indexnow.org/indexnow. IndexNow shares the address with participating search engines such as Bing, Yandex, Seznam and Naver. Nothing else is sent. Terms and privacy: https://www.indexnow.org/terms and https://www.bing.com/new/termsofuse (the service is run by Microsoft Bing on behalf of the participating engines).

The site check also looks up your own domain's DNS TXT records for a Google verification record and loads pages of your own site to confirm missing-page reports. These requests go to your own domain and its DNS servers only.

== Changelog ==

= 2.0.6 =
* First release on WordPress.org.
* Admin error notices no longer take their text from the address bar.
* Rank Math redirect import refuses serialized objects.
* Finding fixed 404 links only fetches pages on the site itself through the safe HTTP functions.

= 2.0.5 =
* The sitemap index and author sitemap ignore extra query parameters, so each is built and cached once.

= 2.0.4 =
* Automatic redirects after a slug change can no longer take over a post type archive or the posts page when the change is made by a user who cannot manage options.

= 2.0.3 =
* Admin list column styles and the structured data tag now load through the WordPress script and style functions.

= 2.0.2 =
* Redirects to addresses in Arabic or other non-Latin scripts keep the whole address when it is given percent-encoded.

= 2.0.1 =
* Table names in database queries use prepared placeholders.
* Sitemaps, llms.txt and the site check list every language with WPML and Polylang without bypassing query filters.

= 2.0.0 =
* SEO pages live under the shared Kufi menu.
* IndexNow is off until you turn it on.
* Automatic translation of SEO fields is in the separate Kufi SEO Pro add-on. This plugin has no license checks and no updater of its own.
