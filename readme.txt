=== Jintao AI Catalog Discovery for WooCommerce ===
Contributors: jintaozhang
Tags: woocommerce, abilities-api, webmcp, ai-catalog, llms-txt
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Expose published WooCommerce products to AI agents via WordPress Abilities API (wp_register_ability), browser WebMCP, JSON, and /llms.txt.

== Description ==

**Jintao AI Catalog Discovery for WooCommerce** gives AI agents structured, read-only access to your published WooCommerce product catalog through the **WordPress Abilities API (`wp_register_ability`)**, browser-native **WebMCP** tools, and clean public JSON endpoints, alongside dynamic `/llms.txt` and `/llms-full.txt` companion feeds.

Unlike generic `/llms.txt` text-file generators, this plugin registers typed WordPress Abilities and read-only catalog endpoints so AI shopping and browser agents can query live inventory, prices, categories, attributes, and store policies directly:

* **WordPress Abilities API Integration (WP 6.9+ / 7.0+)** — Automatically registers typed read-only storefront abilities (`jacd/search-products`, `jacd/get-product-details`, `jacd/get-store-info`) with `readonly` annotations whenever WordPress core or the official Abilities API is available.
* **Lightweight Browser WebMCP Bridge (Deferred Vanilla JS)** — Zero jQuery and zero external dependencies (~2KB gzipped). Feature-detects browser WebMCP support (`document.modelContext` and `navigator.modelContext`) and registers structured read-only tools (`jacd_search_products`, `jacd_get_product_details`, `jacd_get_store_info`).
* **Read-Only Public JSON API (`jacd/v1`)** — Typed JSON endpoints (`/products/search`, `/products/{id}`, `/store-info`) with rate-safe pagination (`per_page` capped at 25) and strict published/visible product filtering. Draft, private, password-protected, order, and customer records are never exposed.
* **Dynamic & Cached `/llms.txt` and `/llms-full.txt`** — Serves clean Markdown catalogs of your published products (up to 10,000 configurable products, free for all users) plus store policies, cached with WordPress transients and invalidated automatically on product or stock updates.
* **Privacy-Friendly AI Agent Visibility** — Lightweight aggregate counter tracking recognized AI crawler user-agents (GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, PerplexityBot, Google-Extended, Applebot-Extended, Meta-ExternalAgent) and browser WebMCP requests. Stores aggregate totals only—no IP addresses, cookies, or personal data.

= Built for Performance, Security, and Modern WooCommerce =

* **100% Free & Full-Featured** — All catalog discovery surfaces, configurable product limits, category exclusions, and visibility counters are included with zero license keys or locked features.
* **WooCommerce HPOS & Cart/Checkout Blocks compatible** (declared via `FeaturesUtil::declare_compatibility`).
* **Zero external phone-home** — Runs entirely on your own WordPress server with zero external API keys, zero third-party CDNs, and clean uninstall cleanup.
* **Extensible hooks** — PHP filters (`jacd_llms_txt_product_line`, `jacd_llms_txt_content`, `jacd_rest_product_payload`, `jacd_webmcp_config`) and browser JS event hook (`jacd:register_tools`) for custom integrations.

*Trademark Notice: WooCommerce is a trademark of Automattic Inc. This independent plugin is not affiliated with or endorsed by WooCommerce or Automattic.*

== Installation ==

1. Install and activate **WooCommerce** (8.0 or newer).
2. Upload the `jintao-ai-catalog-discovery` folder to `/wp-content/plugins/`, or install the plugin directly from **Plugins > Add New** in WordPress.
3. Activate **Jintao AI Catalog Discovery for WooCommerce** on the **Plugins** screen. Activation automatically registers and flushes the `/llms.txt` and `/llms-full.txt` rewrite rules.
4. Visit **WooCommerce > AI Catalog** to configure product limits, excluded categories, store policies, preview your live `/llms.txt`, and review AI agent visibility.

*Note:* If `/llms.txt` returns a 404 on a custom server rewrite setup, visit **Settings > Permalinks** and click **Save Changes** once to refresh WordPress rewrite rules.

== Frequently Asked Questions ==

= Does this plugin expose draft, private, or hidden products? =

No. Both `/llms.txt` and the `jacd/v1` REST API query strictly published, non-password-protected, catalog-visible products only. Draft, pending, trashed, hidden, and excluded-category products are never exposed, and zero customer, order, or admin data is accessible.

= What is WebMCP and does it impact speed for regular shoppers? =

WebMCP (Web Model Context Protocol) is a browser-native API (`document.modelContext` / `navigator.modelContext`) letting AI browser agents call structured storefront tools instead of scraping DOM markup. The plugin loads a tiny deferred vanilla JavaScript file with zero jQuery dependency and exits immediately when a browser does not expose WebMCP.

= Does the AI Agent Visibility counter store visitor IP addresses or personal data? =

No. The plugin increments aggregate counters only when a request matches a known AI crawler User-Agent (such as GPTBot, ClaudeBot, PerplexityBot, or OAI-SearchBot) or sends the `X-JACD-Client: webmcp` header. No IP addresses, cookies, user IDs, or personal data are stored. You can disable or reset counters anytime under **WooCommerce > AI Catalog**.

= Is it compatible with WooCommerce HPOS (High-Performance Order Storage)? =

Yes. It declares compatibility with WooCommerce Custom Order Tables (HPOS) and Cart/Checkout Blocks, and runs zero raw SQL queries against legacy order tables.

= Will `/llms.txt` stay fresh when I edit product prices or stock? =

Yes. `/llms.txt` and `/llms-full.txt` are cached in WordPress transients and cleared automatically whenever a WooCommerce product is created, updated, trashed, deleted, or has its stock status changed.

== Screenshots ==

1. General & Catalog Settings — Live endpoint status badges, 1-click Flush Cache button, category exclusions, policy notes, and real-time /llms.txt preview.
2. AI Agent Visibility — Privacy-friendly aggregate breakdown of visits from GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot, and browser WebMCP agents.

== Changelog ==

= 1.0.0 =
* Initial release on WordPress.org.
* Added WordPress Abilities API registration (`jacd/search-products`, `jacd/get-product-details`, `jacd/get-store-info`).
* Added read-only public REST API (`jacd/v1`) with `/products/search`, `/products/{id}`, and `/store-info` endpoints and rate-safe pagination (`per_page` capped at 25).
* Added zero-dependency vanilla JS browser WebMCP bridge supporting `document.modelContext` and `navigator.modelContext`.
* Added dynamic, transient-cached `/llms.txt` and `/llms-full.txt` companion endpoints with automatic WooCommerce cache invalidation.
* Added privacy-friendly aggregate AI crawler and WebMCP visibility counter under **WooCommerce > AI Catalog**.
