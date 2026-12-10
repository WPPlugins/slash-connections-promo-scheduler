=== Slash Connections Promo Scheduler for WooCommerce ===
Contributors: slashconnections
Tags: woocommerce, sale, discount, promotion, schedule
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Schedule WooCommerce sales per product: percentage or fixed discounts, badges, automatic tags and sale tracking. Built for large catalogues.

== Description ==

Running a sale in WooCommerce usually means one of two things: editing hundreds of sale prices by hand (and remembering to undo them), or installing a discount plugin that recalculates prices on every page load. Slash Connections Promo Scheduler does neither.

You set up a promotion once: which products, how much off, when it starts and when it ends. At the start time the plugin writes the discounted price into WooCommerce's own sale price field, in small background batches. At the end time it puts every price back exactly as it was. In between, your store runs as fast as it always does.

= What you can do =

* **Put products or whole categories on sale.** Add categories (with or without their subcategories) and pick individual products on top.
* **Set the discount per product.** Percentage or fixed amount, per category or row by row. The editor shows the regular price and the promo price side by side before anything goes live.
* **Schedule it.** Start and end dates use your store's time zone. Nothing happens until the start date, and the end is automatic.
* **Show a custom badge.** Replace the default "Sale!" flash with your own text and colour, like "HOLIDAY SALE" or "-20%".
* **Tag the products.** A product tag is added while the promotion runs and removed when it ends, so `/product-tag/holiday-sale/` becomes a ready-made landing page for your ads and newsletters.
* **Change things mid-promotion.** Add a category, change a discount, remove a product, then click "Reprocess now". Only the products that actually changed are touched.
* **See what sold on promotion.** Every order line bought at a promotional price is recorded and shown on the order screen, so you know which sales came from which promotion.

= How a promotion is managed =

1. **Draft.** Build the promotion: name, dates, badge, tag and products. Nothing on the store changes yet.
2. **Scheduled.** Once it has dates, the start and end are queued with Action Scheduler, the same job runner WooCommerce uses.
3. **Active.** At the start time, products are discounted in batches of 100 (you can change this). The editor shows progress live: batches done, queue, failures.
4. **Daily check.** Once a day the plugin checks that promo prices are still in place. If someone edited a price by hand, the product is flagged for review instead of being silently overwritten.
5. **Ended.** At the end time every product gets back its original regular and sale price, including any sale price it had before the promotion. The tag is removed only from products where the promotion added it.

If a product is in two active promotions at once, the bigger discount wins, and it falls back to the other one when the first ends. Variations are handled individually, while the badge and tag go on the parent product.

= Why it is different =

* **Real WooCommerce prices, not on-the-fly math.** The discount is stored in the product's native sale price, so it works with everything that reads WooCommerce prices: themes, page caches, search, product feeds, the REST API and the block checkout. Product pages run no extra price calculations.
* **Built for big catalogues on ordinary hosting.** Categories are expanded with a few SQL queries, and prices are updated in small chained background jobs, one per promotion. The full catalogue is never loaded into memory, so large promotions don't time out on shared hosting.
* **It cleans up after itself.** Original prices are saved before anything changes and restored exactly at the end. No leftover sale prices, no leftover tags.
* **Edits don't start over.** Reprocessing works out the difference and applies only that, instead of rewriting every product again.
* **Sales history you can trust.** Attribution is frozen at checkout, so later price changes or edits to the promotion don't rewrite what was sold.
* **Nothing leaves your site.** No external services, no tracking, no account to create. All data lives in your own database.

= Who it's for =

Install it if you run regular sales (seasonal clearance, Black Friday, holiday campaigns, brand weeks) and you're tired of editing prices by hand, forgetting to end a sale, or watching your store slow down under a discount plugin. It's especially useful for stores with hundreds or thousands of products.

= Developers =

Everything is also available from WP-CLI: `wp promo list`, `wp promo start <id>`, `wp promo end <id>`, `wp promo reprocess <id>` and `wp promo verify`.

= Slash Connections Promo Scheduler Pro =

[Slash Connections Promo Scheduler Pro](https://slashconnections.com/en/promo-scheduler) adds CSV import (load products with `sku, type, value`, with unknown SKUs reported without stopping the import) and promotion analytics: orders, units, revenue and discount per promotion compared with the previous period, a daily revenue chart, best-selling products, sales per promotion on the promotion list, and CSV export. Pro reads the same data, so every sale this plugin has already recorded shows up in the reports from day one.

= Requirements =

* WooCommerce 8.2 or later with High-Performance Order Storage (HPOS) enabled.
* PHP 8.0 or later.

== Installation ==

1. Install and activate WooCommerce, and make sure High-Performance Order Storage is on (WooCommerce → Settings → Advanced → Features).
2. Install Slash Connections Promo Scheduler for WooCommerce from Plugins → Add New, or upload the zip, and activate it.
3. Go to Promo Scheduler → Promotions → New promotion.
4. Give it a name and dates, add categories or products with their discount, and click "Save and schedule".

== Frequently Asked Questions ==

= What happens to prices when a promotion ends? =

Every product gets back exactly the regular and sale price it had before the promotion. The promotion tag is removed only if the promotion added it.

= A product already had a sale price. What happens to it? =

It is saved before the promotion starts and put back when the promotion ends.

= Will it slow down my shop pages? =

No. Prices are stored in WooCommerce's own sale price field, so there is nothing extra to calculate when a page loads. Badges are read from a cached map (up to 5,000 products by default; above that, one indexed lookup per product).

= My catalogue has thousands of products. Is that a problem? =

That is what the plugin is designed for. Categories are expanded with a few database queries and prices are updated in small background batches. You can lower or raise the batch size in Settings.

= What if I change a price by hand while a promotion is running? =

The daily check notices it and flags the product for review instead of overwriting your change. "Reprocess now" applies the promotional price again if you want it back.

= Can two promotions include the same product? =

Yes. The bigger discount wins while both are active, and the sale is attributed to the winning promotion.

= Does it work without HPOS? =

No. The plugin only supports High-Performance Order Storage.

= Does it send any data outside my site? =

No. The plugin makes no external requests. Everything it stores stays in your WordPress database, and you can choose to delete it on uninstall in Settings.

= Is it translated? =

The plugin is fully translatable, and translations are managed on translate.wordpress.org. A Spanish translation is on its way.

== Screenshots ==

1. All promotions at a glance: status, dates, number of products, badge and tag, and the background job health.
2. The promotion editor: dates in your store time zone, badge with live preview, automatic tag, and live processing status.
3. Products on promotion: whole categories plus individual products, each with its own discount type, value and promo price.
4. The shop: the custom badge and discounted prices on a category page.
5. The product page with the promotion badge, the crossed-out regular price and the promotion tag.
6. The order screen shows which lines were sold during a promotion.
7. Settings: batch size, daily check time, default badge colour and uninstall behaviour.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
