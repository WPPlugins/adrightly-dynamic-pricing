=== AdRightly: Dynamic Pricing & Conditional Discounts for WooCommerce ===
Contributors: adrightly
Tags: dynamic pricing, conditional discounts, bulk discounts, quantity discounts, role based pricing
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 6.0
WC tested up to: 9.5
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automated bulk quantity tiers, wholesale customer role pricing, and cart subtotal discount rules for WooCommerce. 100% HPOS native.

== Description ==

AdRightly gives store owners a fast, reliable rules engine to configure volume pricing, tiered quantity discounts, customer role deals, and cart subtotal discounts without bloating the database or slowing down catalog browsing.

Unlike legacy discount plugins that alter product queries globally, AdRightly uses an isolated cart-level calculation engine. Your catalog pages remain 100% cacheable by edge CDNs (Cloudflare APO, Varnish, Redis), preventing stale price leaks to guest visitors.

= Core Capabilities =

* **Bulk Quantity Tiers:** Define custom discount brackets (e.g. Buy 2-5 get 10% off, Buy 6+ get 20% off).
* **Customer Role Pricing:** Reward VIP members, wholesale buyers, or logged-in customers with targeted discount rates.
* **Cart Subtotal Thresholds:** Trigger store-wide or targeted savings once the cart subtotal passes a minimum amount (e.g. Spend $100 get $15 off).
* **Flexible Discount Modes:** Support for percentage discounts (% off), fixed amount discounts ($ off per item), and fixed unit prices.
* **Product & Category Scoping:** Apply rules store-wide, restrict to specific product or variation IDs, or target specific product categories.
* **Single Product Pricing Table:** Show an attractive, accessible volume pricing table directly on product pages above or below the Add to Cart button.
* **High-Speed Compiled Cache:** Rules compile to a single autoloaded option upon save, eliminating repetitive database queries during checkout.
* **WooCommerce HPOS Compatible:** Full compatibility with High-Performance Order Storage (custom order tables) and Cart Blocks.
* **Clean Line Item Auditing:** Applied discount rules and savings totals are recorded directly in order item metadata for clean reporting.

== Installation ==

1. Upload the plugin folder to the `/wp-content/plugins/adrightly-dynamic-pricing` directory, or install the ZIP file via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Navigate to **WooCommerce -> Dynamic Pricing** to create your first discount rule.
4. Adjust global preferences under **WooCommerce -> Pricing Settings**.

== Frequently Asked Questions ==

= Does this plugin work with variable products? =
Yes. Rules can target parent variable products, specific variation IDs, or categories. The quantity aggregation mode allows you to count quantities either per individual variation or summed across all variations of the same product.

= Will this plugin slow down my store catalog? =
No. The engine does not hook into catalog display filters or loop queries. Instead, prices are evaluated strictly inside the cart session and compiled rules are cached in memory.

= Is High-Performance Order Storage (HPOS) supported? =
Yes. The plugin officially declares compatibility with custom order tables and saves discount records using native WooCommerce order item metadata.

= What happens if multiple rules match the same item? =
You can configure conflict resolution under WooCommerce -> Pricing Settings. By default, the plugin applies the Best Discount (highest savings for the customer). Alternatively, you can enforce First Priority based on menu order.

== Screenshots ==

1. Visual rule configuration panel for bulk tiers and customer roles.
2. Volume pricing table displayed on single product pages.
3. Cart item view showing strikethrough price and discount badges.
4. Global conflict resolution and quantity grouping settings.

== Changelog ==

= 1.0.0 =
* Initial public release.
* Automated bulk quantity brackets and tiered discounts.
* Customer role-based pricing engine.
* Cart subtotal threshold rules.
* High-Performance Order Storage (HPOS) declaration and native order item metadata.
* High-speed compiled rules caching.

== Upgrade Notice ==

= 1.0.0 =
Initial release. No upgrade steps required.
