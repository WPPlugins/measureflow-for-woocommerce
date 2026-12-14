=== MeasureFlow — Measurement Price Calculator for WooCommerce ===
Contributors: berylapps
Tags: measurement price calculator, price calculator, area calculator, flooring calculator, woocommerce
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accurate measurement, area, weight, and box-coverage price calculator for WooCommerce with native HPOS, Checkout Blocks, and Elementor support.

== Description ==

**MeasureFlow** lets WooCommerce stores sell flooring, ceramic tile, wallpaper, fabric, timber, glass, and bulk materials priced by **length, area (length × width or single area), weight, or box/roll coverage** — with arbitrary-precision decimal arithmetic and authoritative server-side price recalculation.

Try the interactive calculator and no-login WooCommerce sandbox at [measureflow.berylapps.com](https://measureflow.berylapps.com/#demo) or read the [setup documentation](https://measureflow.berylapps.com/docs/).

= Free Core Features (GPLv2+, No License Key Required) =

* **Full Length, Area (L × W), Single Area, Weight & Box/Roll Coverage**: Unlike calculators that lock multi-dimension area inputs behind paid upgrades, MeasureFlow Free includes complete two-dimension area calculation and box/roll ceiling logic.
* **1-Click Industry Presets & Quick Start Sample Generator**: Configure Flooring Boxes (m²), Tile Boxes (sq ft), Curtain Fabric (m), or Bulk Weight (kg) in one click, or generate a ready-to-test sample product from *WooCommerce → MeasureFlow*.
* **Server-Side Single Source of Truth**: Recalculates every cart line authoritatively across Classic Cart, Classic Checkout, and WooCommerce Cart & Checkout Blocks (Store API). Frontend inputs never dictate cart prices — zero hidden price fields.
* **European Comma Decimals & Imperial Fractions**: Accepts `3,5`, `1.234,56`, `1 234,56`, and `12 1/2` inches using `inputmode="decimal"` without HTML5 number input rejection.
* **Box & Roll Pricing Basis**: Price products either per box/roll or per pricing unit (e.g. per m² automatically multiplied by box coverage), with clear dual catalog display.
* **Variable Products & Per-Field Validation**: Works with simple and variable WooCommerce products, with per-field Min/Max/Step rules and custom dimension labels.
* **Native HPOS & Cart/Checkout Blocks**: Declares full compatibility with High-Performance Order Storage (`custom_order_tables`) and Cart/Checkout Blocks (`cart_checkout_blocks`), exposing structured measurement metadata through Store API `ExtendSchema`.
* **Native Elementor Widget & Gutenberg Block**: Place the calculator cleanly inside any Elementor Single Product Template or Block Theme without template overrides, or use the `[measureflow_calculator]` shortcode.
* **3 Modern Built-In Skins**: Minimal Card, Architect Grid, and Soft Pill — zero jQuery, lightweight vanilla JavaScript, plus a store-wide default skin option.

= Optional Pro Add-On =

Everything listed above is permanently free and standalone under GPLv2+. For high-volume stores and WooCommerce agencies, an optional commercial add-on ([MeasureFlow Pro](https://measureflow.berylapps.com)) adds:

* **Multi-Room Measurement Totals**: Let shoppers enter multiple rooms or walls on one product page and roll up total area and boxes automatically.
* **Printable Estimate Sheet**: Generate clean customer-ready measurement and cost breakdowns directly from the product page.
* **1-Click Non-Destructive SkyVerge Migrator**: Preview and migrate existing `_wc_price_calculator` product configurations in minutes with dry-run preview and one-click rollback.
* **Additional Geometry Calculators**: Perimeter, surface area, volume (L × W × H), and Room Walls presets.
* **Cutting Overage / Waste %**: Optional checkbox or mandatory waste percentage applied before rounding up to full boxes or rolls.
* **Frontend Metric / Imperial Unit Switcher**: Let shoppers switch between `m / cm / m²` and `ft / in / sq ft` live on the product page.
* **Tiered Volume Pricing Tables & Variation Overrides**: Quantity-break pricing tables with per-variation overrides.
* **Per-Unit Decimal Inventory & Dynamic Shipping Weight**: Track stock in fractional units (e.g. `150.0 m²`) and recalculate cart item shipping weight dynamically for carrier rate calculators.
* **Area-Linked Add-On Accessories**: Offer underlay, adhesive, grout, or trim priced automatically by measured area or flat fee.
* **Category Bulk Templates & CSV Import**: Apply calculator rules across entire WooCommerce categories or import settings via CSV.

== Installation ==

1. Install **MeasureFlow — Measurement Price Calculator for WooCommerce** from the WordPress Plugins screen and activate it (requires WooCommerce 8.5+ and PHP 8.1+).
2. Go to **WooCommerce → MeasureFlow** to create a pre-configured sample product in one click or choose your store default skin.
3. Edit any WooCommerce product, open the **MeasureFlow** tab in Product Data, pick a Quick Industry Preset (or customize units and validation rules), set your Regular Price in the General tab, and save.
4. For Elementor or Block Themes, place the **MeasureFlow Calculator** widget or block inside your Single Product Template.

== Frequently Asked Questions ==

= Does MeasureFlow work with WooCommerce HPOS and Cart/Checkout Blocks? =

Yes. MeasureFlow declares full compatibility with High-Performance Order Storage (`custom_order_tables`) and Cart/Checkout Blocks (`cart_checkout_blocks`), and exposes structured cart item metadata through the WooCommerce Store API.

= Does MeasureFlow support European comma decimal inputs like 3,5? =

Yes. MeasureFlow uses text inputs with `inputmode="decimal"` and a locale-aware server parser that supports European commas (`3,5`), European thousand separators (`1.234,56` and `1 234,56`), and imperial mixed fractions (`12 1/2`).

= Can shoppers tamper with the price in browser DevTools? =

No. MeasureFlow never submits or trusts any frontend price field. All cart, checkout, and Store API totals are recalculated strictly on the server from product settings and validated dimension inputs.

= Does it work with Variable Products? =

Yes. Configure MeasureFlow on the parent variable product and each variation inherits the calculator settings while recalculating dynamically from the selected variation's own price on both the product page and server cart.

= How does Box / Roll coverage pricing work? =

Switch Pricing Mode to **Quantity-Based (Box / Roll Coverage)** and enter the coverage per box or roll (for example `1.85` m²). You can set the product Regular Price either per box/roll or per pricing unit (m² / sq ft), and MeasureFlow rounds the measured area up to whole boxes with anti-drift ceiling logic.

= Can I migrate from SkyVerge Measurement Price Calculator? =

Yes. The optional MeasureFlow Pro add-on includes a non-destructive 1-Click `_wc_price_calculator` importer with dry-run preview and per-product or full rollback, keeping your original metadata untouched.

= Is the free version fully functional without a license key? =

Yes. Length, area (L × W and single area), weight, box/roll coverage, Quick Industry Presets, Quick Start sample generator, European decimal parsing, HPOS, Checkout Blocks, Gutenberg Block, Elementor Widget, and all 3 skins work permanently without registration, time locks, or license keys.

== Screenshots ==

1. Storefront area calculator accepting European comma decimals (3,5 × 2,4 m) with live server-verified pricing.
2. WooCommerce Cart & Checkout Blocks (Store API) showing measurement breakdown and coupon compatibility.
3. Native Elementor Single Product widget rendering cleanly inside product templates.
4. Native Gutenberg Block rendering box & roll coverage calculations.
5. Clean WooCommerce Product Data — MeasureFlow tab with Quick Industry Presets and dynamic field visibility.
6. WooCommerce HPOS Order Confirmation showing exact persisted measurement metadata and coupon discount totals.

== Changelog ==

= 1.2.0 =
* Verified full compatibility with WordPress 7.2.
* Added WooCommerce -> MeasureFlow Quick Start admin page with 1-Click Sample Product creator, store-wide default calculator skin option, and Free vs. Pro capability reference.
* Added Quick Industry Presets (Flooring Box, Tile Box, Curtain Fabric, Bulk Material) and zero-jQuery dynamic field visibility in the Product Data -> MeasureFlow tab.
* Added standard gettext translation template (`languages/measureflow-for-woocommerce.pot`).

= 1.1.0 =
* Added Box / Roll Price Basis selector (price per box vs. price per pricing unit auto-multiplied by box coverage) with dual unit + box catalog price suffix.
* Added WP-Admin UI controls for per-field Min / Max / Step validation rules and custom dimension labels.
* Hardened product settings sanitization, invalid min/max bound handling, and non-fatal config construction resilience.

= 1.0.0 =
* Initial public release with arbitrary-precision decimal math engine, metric/imperial unit conversion, length/area/weight/box-coverage modes, European comma & imperial fraction parsing, authoritative server-side recalculation, HPOS & Store API Cart/Checkout Blocks support, Gutenberg Block, Elementor Widget, and 3 modern skins.

== Upgrade Notice ==

= 1.2.0 =
WordPress 7.2 compatibility, Quick Start admin page with 1-Click Sample Product generator, Quick Industry Presets with dynamic Product Data field visibility, and gettext .pot translation template.

= 1.1.0 =
Adds Box / Roll per-unit pricing basis with dual catalog display, per-field Min/Max/Step admin controls, and hardened settings sanitization and validation resilience.

= 1.0.0 =
Initial stable release of MeasureFlow — Measurement Price Calculator for WooCommerce.
