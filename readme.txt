=== LDS SEO ===
Contributors: godardcreative
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.7
License: GPLv2 or later

Titles, descriptions, social tags, schema, sitemaps and redirects for Limantour sites. Replaces Rank Math.

== Description ==

What it does:

* Titles and meta descriptions, per post and per term, with templates for everything else. Uses Rank Math's %variable% names, so imported titles keep working.
* Robots: index or noindex per post, post type, taxonomy, search, author and date archives.
* Canonical URLs, Open Graph and Twitter tags, Google and Bing verification.
* One connected schema graph per page: the business (with address and hours), website, page, breadcrumb, and for articles the author and the article.
* XML sitemaps at /sitemap_index.xml and /{type}-sitemap.xml, the same addresses Rank Math used, with images. WordPress's own sitemap redirects there.
* Redirects: exact, starts-with, or pattern, with hit counts.
* Attachment pages redirect to their post; author and date archives can be turned off.
* External links in a new tab and an RSS credit line, both optional.
* Images printed with empty alt text get the alt text saved in the Media Library, so Divi and other builders don't lose it. Images with no Media Library alt text stay as they are. On by default.

What it leaves out on purpose: keyword scores, content analysis, analytics dashboards (use Search Console), 404 logging, and made-up image alt text.

== Switching from Rank Math ==

1. Activate LDS SEO. While Rank Math is active, LDS SEO stays in standby and prints nothing.
2. Settings › LDS SEO › Import. Preview first, then Run import. Rank Math's data is read, never changed.
3. Deactivate Rank Math. LDS SEO takes over.
4. To switch back, reactivate Rank Math. Its data is still there.

== Post fields ==

Stored as post meta: _lds_seo_title, _lds_seo_desc, _lds_seo_noindex, _lds_seo_canonical, _lds_seo_og_title, _lds_seo_og_desc, _lds_seo_og_image, _lds_seo_primary_category. Uninstalling removes settings and redirects but keeps these, so a reinstall picks up where it left off.

== Filters ==

* lds_seo_schema_graph: change the schema nodes before they print.
