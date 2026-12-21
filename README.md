# Referenssipalvelu References — WordPress plugin

[![Latest release](https://img.shields.io/github/v/release/sinaghazi/refservice-references)](https://github.com/sinaghazi/refservice-references/releases/latest)

Display your company references from [Referenssipalvelu](https://referenssipalvelu.fi)
on your WordPress website. The plugin fetches references, products, and services from
your Referenssipalvelu account over its public API and renders them in grid, list, or
carousel layouts — as a Gutenberg block or via the `[refservice]` shortcode.

Requires WordPress 5.9+ and PHP 7.4+. See `readme.txt` for the full shortcode reference,
FAQ and changelog.

## What's new in 3.0.0

- **Visitor filters:** with `[refservice filters="true"]` (or "Show visitor filters" in the
  block) your visitors search, filter by product, service and custom category, sort and
  page the list. Works without JavaScript; with it, the list updates in place and the
  address follows the view.
- **Richer cards and detail page:** every product, service and category as tags on cards,
  reviews and the contact person's role on the detail page, your company's own labels in
  the served language, and descriptions rendered as HTML (no more raw Markdown).
- **Easier editing:** the block picks products, services and categories by name.
- **Resilient:** when the API is rate limited or down, the last good copy is shown, and a
  site-wide budget keeps visitor queries from using up your API rate limit.

## Installation

1. **[Download the latest release zip](https://github.com/sinaghazi/refservice-references/releases/latest/download/refservice-references.zip)**
2. In WordPress admin, go to **Plugins → Add New → Upload Plugin**, choose the
   downloaded `refservice-references.zip`, and click **Install Now**.
3. **Activate** the plugin.
4. Go to **Settings → Referenssipalvelu References** and enter the API key provided
   by your Referenssipalvelu account manager.
5. Add the **References** block to a page, or use the `[refservice]` shortcode.

## Updating

Updates are manual for now: download the latest zip from the link above, then upload
it via **Plugins → Add New → Upload Plugin**. WordPress detects the installed copy and
offers **Replace current with uploaded** — your settings are preserved.

## Support

Inmedia Systems Oy — karri.naakka@inmedia.fi — +358 50 386 4372


## License

GPL v2 or later. See `readme.txt`
