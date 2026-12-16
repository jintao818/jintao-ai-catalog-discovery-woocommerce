# Jintao AI Catalog Discovery for WooCommerce

[![WordPress.org Official Plugin Directory](https://img.shields.io/badge/WordPress.org-Official%20Plugin%20Directory-21759b?style=for-the-badge&logo=wordpress&logoColor=white)](https://wordpress.org/plugins/jintao-ai-catalog-discovery/)
[![Version 1.0.0](https://img.shields.io/badge/Version-1.0.0-10b981?style=for-the-badge)](https://wordpress.org/plugins/jintao-ai-catalog-discovery/)
[![WooCommerce 8.0+ HPOS](https://img.shields.io/badge/WooCommerce-8.0%2B%20HPOS-7f54b3?style=for-the-badge&logo=woocommerce&logoColor=white)](https://wordpress.org/plugins/jintao-ai-catalog-discovery/)
[![License: GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue?style=for-the-badge)](./LICENSE)

Official open-source mirror of **[Jintao AI Catalog Discovery for WooCommerce](https://wordpress.org/plugins/jintao-ai-catalog-discovery/)** — now live on the official WordPress.org Plugin Directory.

Expose published WooCommerce products directly to AI shopping agents via **WordPress Abilities API (`wp_register_ability`)**, browser-native **WebMCP (`document.modelContext` / `navigator.modelContext`)**, read-only **JSON REST API (`jacd/v1`)**, and transient-cached **`/llms.txt` & `/llms-full.txt`** feeds.

---

## 1-Click Official Install (100% Free & Unlocked)

- **WordPress Admin**: Go to **Plugins → Add New**, search **`Jintao AI Catalog Discovery`**, click **Install Now → Activate**.
- **Official WordPress.org Directory**: [https://wordpress.org/plugins/jintao-ai-catalog-discovery/](https://wordpress.org/plugins/jintao-ai-catalog-discovery/)
- **Direct Official ZIP**: [https://downloads.wordpress.org/plugin/jintao-ai-catalog-discovery.1.0.0.zip](https://downloads.wordpress.org/plugin/jintao-ai-catalog-discovery.1.0.0.zip)
- **WP-CLI**:
  ```bash
  wp plugin install jintao-ai-catalog-discovery --activate
  ```

---

## Free Official WP.org Plugin vs. Pro Companion ($29) vs. Done-For-You ($149)

The WordPress.org plugin is **100% complete and unlocked**—zero crippled features, zero phone-home, zero upsell nags. Add the decoupled **Pro Companion Add-on** when you need automated multi-language Schema.org batch feeds, CDN-friendly static snapshots, and signed n8n/Make sync webhooks:

| Capability | Free on WP.org (`$0`) | Pro Companion (`$29` One-Time) | Done-For-You Async (`$149` Fixed) |
| :--- | :--- | :--- | :--- |
| **WordPress Abilities API + WebMCP JS + `jacd/v1` REST** | Included (100% unlocked) | Included + auto-appends static feed URLs | Installed, tuned & verified on live store |
| **Dynamic `/llms.txt` & `/llms-full.txt`** | Up to 10,000 products, transient-cached | Auto-links static JSON-LD & NDJSON snapshots | Full permalink, CDN & `robots.txt` tuning |
| **Multi-Language AI Schema.org Export** | Single-locale Markdown | **WPML / Polylang auto-detect** → JSON-LD, NDJSON & formula-safe CSV | Multi-locale feeds verified end-to-end |
| **Scheduled WP-Cron Static Snapshots** | Transient cache only | Hourly / twice-daily / daily static CDN-ready feeds | Edge cache rules + crawler verification |
| **Signed n8n / Make Webhook Sync** | Manual flush | **HMAC-SHA256 signed + SSRF-hardened** + ready-to-import n8n JSON bonus | Wired into your live n8n / Make / Slack |
| **Billing & Guarantee** | Free forever (GPLv2+) | **[$29 One-Time Download](https://jintaoauto.itch.io/woo-ai-catalog-pro-addon)** (14-day compatibility guarantee) | **[$149 on Contra (0% Escrow, 48h Async, zero calls)](https://contra.com/w/w_wa_m1lqs6cs)** |

---

## Security & Privacy Architecture (Verified by WordPress.org Plugin Review)
- **Strict Public-Only Catalog Filtering**: Draft, private, trashed, password-protected, hidden-catalog, and excluded-category products (including parent-product inheritance for variations) are never exposed.
- **Exact Stock Privacy (`woocommerce_stock_format`)**: Honors WooCommerce stock visibility settings (`no_amount`, `low_amount`, or exact stock) across both parent products and variations.
- **Zero PII Tracking**: AI agent visibility counters (`GPTBot`, `OAI-SearchBot`, `ChatGPT-User`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`, WebMCP) store aggregate counts only—no IPs, no cookies, no user IDs.
- **Zero External Dependencies**: No jQuery, no external CDNs, full WooCommerce HPOS & Cart/Checkout Blocks compatibility.

## Extensibility Hooks (Used by Pro Companion & Custom Integrations)
- Actions: `jacd_loaded`, `jacd_llms_cache_flushed`
- Filters: `jacd_llms_txt_max_products`, `jacd_llms_txt_product_line`, `jacd_llms_txt_content`, `jacd_rest_store_info_payload`, `jacd_rest_product_payload`, `jacd_webmcp_config`

## Links
- **Official WordPress.org Plugin Page**: [https://wordpress.org/plugins/jintao-ai-catalog-discovery/](https://wordpress.org/plugins/jintao-ai-catalog-discovery/)
- **Pro Companion Add-on ($29 One-Time, Instant Download)**: [https://jintaoauto.itch.io/woo-ai-catalog-pro-addon](https://jintaoauto.itch.io/woo-ai-catalog-pro-addon)
- **Done-For-You 48h Async Store Setup ($149 Fixed, Zero Calls)**: [https://contra.com/w/w_wa_m1lqs6cs](https://contra.com/w/w_wa_m1lqs6cs)
