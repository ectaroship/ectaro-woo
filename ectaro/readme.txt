=== Ectaro for WooCommerce ===
Contributors: ectaro
Tags: shipping, woocommerce, pickup point, checkout, dpd
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 11.3
Stable tag: 0.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Live Ectaroship shipping rates and pickup point selection (list and map) in the WooCommerce checkout.

== Description ==

Ectaro for WooCommerce shows your Ectaroship shipping rates to your customers at checkout, and lets them choose a pickup point (for example a DPD or PostNL pickup location) from a list and a map.

* Live rates from your Ectaroship account, based on the cart, the destination and your Ectaroship shipping rules.
* Works with the WooCommerce Checkout block and with the classic (shortcode) checkout.
* Pickup point picker with a list and a map; the nearest point is preselected.
* The chosen pickup point is saved on the order, so the label is printed to that point.
* Compatible with High-Performance Order Storage (HPOS).
* If Ectaroship cannot be reached, checkout keeps working: the Ectaroship rates are simply not shown and your other shipping methods remain.

You need an Ectaroship account. The plugin does nothing until it is connected.

== Installation ==

1. Install and activate the plugin (Plugins > Add New, or upload the zip). WooCommerce 8.0 or newer is required. If your store is already connected in Ectaroship, click **Connect** in the notice that appears after activation (or **Try again** under WooCommerce > Settings > Shipping > Ectaroship): your store address (URL) is sent to Ectaroship, and after a few seconds the settings page shows "Connected to Ectaroship". Nothing is sent before you click.
2. Otherwise, go to WooCommerce > Settings > Shipping > Ectaroship and click **Connect your store to Ectaroship**. Ectaroship opens in your browser: log in and confirm the store there, then approve the access request in WordPress. (If you were given a connection key, you can also paste it in the "Connection key" field.)
3. Go to WooCommerce > Settings > Shipping, open a shipping zone, click **Add shipping method** and add **Ectaroship**.
4. Turn on "Show Ectaroship rates" for your store in your Ectaroship account.

== Frequently Asked Questions ==

= Do I need an Ectaroship account? =

Yes. The rates come from your Ectaroship account and follow the settings you make there.

= What happens when Ectaroship is down or slow? =

Requests stop after 5 seconds. After two failures within a minute the plugin stops asking for a minute and shows no Ectaroship rates, so the checkout is never blocked. Other shipping methods keep working.

= How are taxes handled? =

Ectaroship returns the price the customer pays including VAT. If your store calculates taxes and the shipping method is "Taxable", the plugin hands WooCommerce the price without VAT and WooCommerce adds its own tax. For non-EU deliveries with duties included, the price is used as is and no tax is added. When your store's shipping tax rate differs from the VAT rate in your Ectaroship account, your store's tax rate wins.

= Can I use a different API address (staging)? =

Developers can define `ECTAROSHIP_API_BASE` in wp-config.php. The address is not shown on the settings page.

= Which data is stored in my shop? =

The connection key, the map settings from the last answer, the time and result of the last request, and short-lived cached answers. On the order: the shipping line (Ectaroship service) and the chosen pickup point. The plugin's own settings, cached answers and the connection key are removed when you delete the plugin; the pickup point already saved on an order stays with the order.

== External services ==

This plugin connects to services outside your website.

= Ectaroship API (api.ectaro.com) =

Used to calculate shipping rates and to find pickup points.

* What is sent: the store URL, the store currency and locale, the delivery country, state, postcode and city (not the street address), the cart lines (product id, SKU, EAN, name, quantity, weight, dimensions, price) and the cart total, and your connection key as part of the request address.
* When: every time WooCommerce calculates shipping for a cart or checkout that uses the Ectaroship shipping method (results are cached for up to 10 minutes).
* Service provided by Ectaro. Terms of service: https://ectaroship.nl/terms-of-use/ - Privacy policy: https://ectaroship.nl/privacy-policy/

= Ectaroship API: announcing the plugin =

Used to let Ectaroship know the plugin is installed on your store, so a store that is already connected in Ectaroship gets its connection key without any copying. This is only done when you ask for it.

* What is sent: the store URL only. The answer carries no data; if your store is already connected in Ectaroship, Ectaroship then writes the connection key into your store through the plugin's own settings API.
* When: only when you click **Connect** in the notice shown after activation, or **Try again** on the plugin's settings page. Activating the plugin, loading admin pages and showing the notice send nothing. Never on a schedule or in the background.
* Address: https://api.ectaro.com/platform/v1/callback/woocommerce_plugin_hello (same service, terms and privacy policy as above).

= Ectaroship API: checkout switch =

Used to switch "Show Ectaroship rates at checkout" on or off from the plugin's settings page, in addition to the Ectaroship panel.

* What is sent: your connection key, the store URL and the wanted value (on or off).
* When: only when you click the switch on the plugin's settings page. Never on page load, on a schedule or in the background.
* Address: https://api.ectaro.com/platform/v1/callback/woocommerce_checkout_toggle (same service, terms and privacy policy as above).

The **Connect your store to Ectaroship** button only opens an Ectaroship address in your browser (with your store URL). There you log in and confirm the store; Ectaroship then starts WooCommerce's standard API access request, and nothing more is shared until you approve it in WordPress.

The address defaults to https://api.ectaro.com and can be overridden by the store owner with the `ECTAROSHIP_API_BASE` constant.

= Map tiles (default host: tile.openstreetmap.org) =

Used to draw the map in the pickup point picker. The map is only loaded when the customer opens the picker on the checkout page.

* What is sent: the customer's browser requests map images directly from the tile host, so the host receives the customer's IP address and the map area being viewed (tile coordinates).
* The tile host is only used to load map images (PNG tiles), never scripts or styles, and must be an https address with {z}/{x}/{y} placeholders; anything else is ignored.
* The tile host is chosen by Ectaroship's server and is sent with the shipping rates, so Ectaroship can change it without a plugin update. The default is OpenStreetMap: https://tile.openstreetmap.org - Tile usage policy: https://operations.osmfoundation.org/policies/tiles/ - Privacy policy: https://wiki.osmfoundation.org/wiki/Privacy_Policy
* The map library Leaflet 1.9.4 (BSD 2-Clause) is bundled with the plugin and loaded from your own site. `assets/vendor/leaflet/leaflet.js` is the official release build (only the trailing source-map comment removed); the unminified source is bundled next to it as `assets/vendor/leaflet/leaflet-src.js` (not loaded by the plugin), and also at https://github.com/Leaflet/Leaflet/tree/v1.9.4 (see also https://leafletjs.com).

== Source code ==

The full, unminified source of this plugin is public at https://github.com/ectaroship/ectaro-woo . Everything in the plugin is human-readable; the bundled Leaflet library ships both as the release build (leaflet.js) and as unminified source (leaflet-src.js), see External services above.

== Changelog ==

= 0.1.4 =
* First release on WordPress.org; plugin name is now "Ectaro for WooCommerce".

= 0.1.3 =
* Connecting to Ectaroship now needs an explicit click: after activation a notice offers **Connect** (or **Not now**); nothing is sent to Ectaroship before that.
* Translations are no longer bundled; they come from translate.wordpress.org.
* The unminified Leaflet source (leaflet-src.js) is included; coding standards cleanup.

= 0.1.2 =
* Connecting from Ectaroship now asks you to confirm the shop and account before keys are created.
* Settings: the connection key is always shown masked; saving an empty key over the REST API clears it.
* Checkout: rates and pickup points follow the on/off switch immediately; the checkout sends its context in a header instead of relying on the Referer.
* Translations and Plugin Check fixes.

= 0.1.1 =
* The plugin tells Ectaroship it was installed (once after Activate, and on the Try again button), so stores already connected in Ectaroship get their connection key automatically.
* Settings page: clear connected / not connected state, Try again button, sign-up link.

= 0.1.0 =
* First release: live rates, pickup point picker (list and map) for the block and classic checkout, connection settings.

== Upgrade Notice ==

= 0.1.4 =
First WordPress.org release; name changed to Ectaro for WooCommerce, no functional changes.

= 0.1.3 =
Connecting to Ectaroship now needs an explicit click; translations come from translate.wordpress.org.

= 0.1.2 =
Safer connection flow and settings fixes.

= 0.1.1 =
Automatic connection for stores already connected in Ectaroship.

= 0.1.0 =
First release.
