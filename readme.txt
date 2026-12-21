=== Referenssipalvelu References ===
Contributors: inmediasystems
Tags: references, testimonials, portfolio, case studies, api
Requires at least: 5.9
Tested up to: 7.0
Stable tag: 3.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display your company references from Referenssipalvelu on your WordPress website. Lightweight plugin that integrates seamlessly with your Referenssipalvelu account.

== Description ==

Referenssipalvelu References is a lightweight WordPress plugin that allows you to display your company references, testimonials, and case studies from your Referenssipalvelu account directly on your WordPress website.

Referenssipalvelu is a modern reference management system built with Laravel, featuring multilingual support, real-time components, and a comprehensive admin interface. This plugin connects your WordPress site to that service over its public API.

**Features:**

* Easy integration with the Referenssipalvelu API
* Display references in grid, list, or carousel layout
* Gutenberg block with live preview, plus shortcode support
* Filter by products, services, or custom categories
* Optional visitor filters: your visitors search, filter, sort and page the list themselves
* Every product, service and custom category of a reference shown as tags on its card
* Detail page with the contact person and role, and the customer's reviews
* Your company's own names for products, services and custom categories, in the served language
* Automatic language detection based on your company's enabled languages
* Responsive design that works on all devices
* Customizable styling with company branding colors
* Built-in caching, plus a last good copy that is shown when the API is busy or unreachable
* No external dependencies

**How it works:**

1. Request activation of the API Service and obtain an API key from your Referenssipalvelu account manager
2. Configure the plugin in WordPress Settings
3. Use the shortcode `[refservice]` or the "Referenssipalvelu References" block to display references
4. Customize with attributes like `limit`, `layout`, `products`, `filters`, etc. (see the shortcode reference below)

== Shortcode reference ==

**Reference list:** `[refservice]` (alias `[refservice_references]`)

* `layout`: `grid`, `list` or `carousel`. Default: the "Default Layout" setting.
* `limit`: how many references to show. Default: the "Default References Limit" setting (empty shows all). Ignored when `filters="true"`, which pages the list instead.
* `columns`: cards per row in the grid, or cards per slide in the carousel. Default `3`.
* `products`, `services`, `custom_category_1`, `custom_category_2`: comma-separated ids, e.g. `products="1,2"`. Only references with those ids are shown. With visitor filters on, a group you fix here is always applied and is not shown in the panel.
* `language`: a two-letter language code such as `fi` or `en`. Default: detected from the site language and your company's enabled languages.
* `default_sort`: the initial order: `date_desc` (newest first, the default), `date_asc` (oldest first), `customer_asc` (customer A to Z) or `customer_desc` (customer Z to A). Works with and without visitor filters.
* `show_tags`: `true` (default) or `false`. Shows every product, service and custom category of a reference as tags on its card.
* `filters`: `true` or `false` (default). Turns on the visitor filter panel (see "Visitor filters" below).
* `search`: `true` (default) or `false`. The search box in the panel.
* `sort_control`: `true` (default) or `false`. The sort choice in the panel.
* `filter_groups`: which groups the panel offers: `all` (default) or a comma-separated list of `products`, `services`, `custom_category_1`, `custom_category_2`. Groups your company has switched off, or that have no references, are never shown.
* `match`: `any` (default) shows references that have any of the selected options; `all` only those that have every selected option. Applies to the fixed groups too.
* `per_page`: references per page with visitor filters, 1 to 50. Default: the "References per Page" setting (12).

Example: `[refservice filters="true" filter_groups="services,custom_category_1" per_page="9" layout="grid" columns="3"]`

**Single reference:** `[refservice_detail id="10"]` (alias `[refservice_reference]`)

* `id`: the reference id (required).
* `language`: a two-letter language code; detected automatically when left out.

The detail page shows the reference's description, gallery, products, services and custom categories under your company's labels, the contact person (name, role, and e-mail and phone when published) and the customer's reviews. A reference that does not exist shows "Reference not found." and, on the built-in `/references/{id}/` route, answers with a real 404.

**Block:** the "Referenssipalvelu References" block has the same options in its sidebar. Products, services and custom categories are picked by name; the block stores the same ids as the shortcode.

== Visitor filters ==

With `filters="true"` (or "Show visitor filters" in the block), the list gets a panel where your visitors:

* search the references by text,
* tick products, services and your custom categories (each group titled with your company's own label),
* choose the order (newest, oldest, customer A to Z or Z to A),
* page through the results, with a result count and a "Clear filters" link.

The panel works without JavaScript as a plain form. With JavaScript, the list updates in place without reloading the page, and the address bar follows, so reloading, the back button and shared links all show the same view. Several lists on one page each keep their own state (the address parameters start with `rs_`, then `rs2_`, `rs3_` and so on).

Things to know:

* A carousel with filters shows the panel and the count, but no paging.
* Pages that show a visitor's search results get a `noindex` robots tag; filtered and paged views stay indexable.
* To protect your API rate limit, visitor queries that are not cached share a site-wide budget of 60 requests a minute. Beyond it, visitors see your unfiltered list with the notice "Filtering is busy right now, try again in a moment." until the next minute.

**Support & inquiries**

Inmedia Systems Oy
Business ID: 1906813-6
Email: karri.naakka@inmedia.fi
Phone: +358 50 386 4372

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/refservice-references` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Go to Settings > Referenssipalvelu References to configure your API key.
4. Use the `[refservice]` shortcode on any page or post to display your references.

== Frequently Asked Questions ==

= How do I get my API key? =

Based on your package, you can request activation of the API Service and obtain an API key from your Referenssipalvelu account manager.

= What is the API endpoint URL? =

The endpoint is pre-configured to the hosted service (`https://referenssipalvelu.fi/api/v1`) and is locked by default. Use the "Edit" link next to the field only if you are connecting to a different or local installation.

= Can I customize the appearance? =

Yes! The plugin uses CSS custom properties for colors, allowing you to override styles with your theme's CSS. The plugin also respects your company branding colors from Referenssipalvelu. The settings page includes one-click Custom CSS presets to get you started.

= How do I filter references? =

Use shortcode attributes to filter:
* `products="1,2"` - Show only references for specific products
* `services="3"` - Show only references for specific services
* `limit="6"` - Limit the number of references displayed

To let your visitors filter, search, sort and page the list themselves, add `filters="true"` (see "Visitor filters" above).

= Does the plugin cache data? =

Yes. Every API response is cached for the "Cache Duration" you set (30 minutes by default); a list with a visitor's search text is cached for at most 5 minutes. The "Clear Cache" button on the settings page removes everything the plugin has cached, including the last good copies described below. A failed request is remembered for about a minute, so an outage does not slow down every page view.

= What happens when the API is busy, rate limited or down? =

The API allows 120 requests a minute per API key. When a request is rate limited (HTTP 429), fails or times out, the plugin shows the last good copy of that list or reference instead of an error, if it has one. These copies are kept for 7 days (filter `refservice_stale_ttl`), and only for the lists and pages you configured, not for visitors' own filter combinations. After a 429 the plugin waits as long as the API asks (the `Retry-After` header, at most 5 minutes) before trying again.

A filtered, searched, sorted or paged view that is not in the cache shows your unfiltered list with the short notice "Filtering is busy right now, try again in a moment." while filtering is busy or the API is limited or failing. During a 429 wait, visitors' new queries do not reach the API at all.

When there is no copy to show, visitors see a short "References are unavailable right now." Logged-in administrators see the API's own error message instead, to help find the cause.

= What is the visitor budget? =

Visitors' searches and filter combinations can create endless distinct API requests. So that they never use up your rate limit, uncached visitor queries share a site-wide budget of 60 requests a minute, half of the key's limit, which leaves room for your own lists and the detail pages. Queries already in the cache never count. When the budget is spent, visitors see your unfiltered list with the notice "Filtering is busy right now, try again in a moment." Developers can change the budget with the `refservice_visitor_budget` filter.

= Are search result pages indexed by search engines? =

Pages that show a visitor's search text get a `noindex` robots tag through WordPress's own robots output (`wp_robots`). Filtered and paged views stay indexable. Note that SEO plugins which replace WordPress's robots output (for example Yoast SEO) may ignore this `noindex` for search result pages; if that matters to you, exclude addresses containing `rs_q=` in your SEO plugin, plus `rs2_q=`, `rs3_q=` and so on (the pattern `rsN_q=`) when a page has more than one list.

== Screenshots ==

1. Plugin settings page
2. References displayed in grid layout
3. References displayed in list layout
4. Single reference card with customer logo

== Changelog ==

= 3.0.0 =
* Fixed: descriptions are rendered as HTML. Before, Markdown formatting from Referenssipalvelu showed up as raw text such as `**bold**`.
* Cards show every product, service and custom category of a reference as tags (new `.refservice-reference-tags` element; hide with `show_tags="false"`). The category line above the title is unchanged.
* New visitor filter panel (`filters="true"`, or "Show visitor filters" in the block): search, filters by product, service and custom category, sort and numbered paging with a result count. It works without JavaScript and updates the list in place when JavaScript is on; addresses follow the view, so reload, back button and shared links work.
* New shortcode and block options: `filters`, `search`, `sort_control`, `filter_groups`, `match`, `per_page`, `show_tags` and `default_sort`.
* New setting: References per Page for lists with visitor filters (default 12).
* Detail page: the customer's reviews (rating, text in the served language, author, date and a verified mark), and the contact person's role.
* Panel groups and detail page headings use your company's own labels for products, services and custom categories, in the served language.
* Block editor: products, services and custom categories are picked by name instead of typed ids. Saved blocks keep working.
* When the API is rate limited or unreachable, the last good copy of a list or reference is shown instead of an error. Visitor queries that are not cached share a site-wide budget of 60 requests a minute to protect your rate limit.
* Friendlier error messages: visitors see a short generic text, administrators see the API's own message.
* A reference that does not exist shows "Reference not found."
* Block editor labels are translated (Finnish included).
* The plugin's CSS and JavaScript files are reloaded by browsers after the update (version 3.0.0 in the asset addresses).

= 2.0.1 =
* Performance: plugin CSS is now loaded only on pages that actually display references, instead of on every page
* Security hardening: company brand colors from the API are now validated as hex colors on the reference detail page
* Added an Update URI plugin header so wordpress.org can never offer an unrelated same-slug plugin as an update
* Fixed the category label falling back incorrectly when the API returns an empty product name alongside a service name
* Confirmed compatibility with WordPress 7.0

= 2.0.0 =
* Fixed bugs and improved the plugin

= 1.0.0 =
* Initial release
* API integration with RefService
* Shortcode support
* Grid and list layouts
* Filtering by products, services, and custom categories
* Responsive design
* Caching support

== Upgrade Notice ==

= 3.0.0 =
Visitor filters, search, sort and paging; reviews and contact role on the detail page; tags on cards; descriptions rendered as HTML instead of raw Markdown. Existing shortcodes and blocks keep their settings.

= 2.0.1 =
Performance and hardening release: conditional CSS loading, stricter color validation, WordPress 7.0 compatibility.

= 2.0.0 =
Initial release of Public RefService References plugin for WordPress.

