=== Glinzy: See it in your room ===
Contributors: glinzy
Tags: woocommerce, room visualizer, virtual try on, furniture, ai
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shoppers see your products in a photo of their own room before they buy.

== Description ==

Glinzy adds a "See it in your room" button under "Add to cart" on every WooCommerce product page. A shopper takes a
photo of their room and sees your product placed in it at its real size, with the room's own
light. They can try other products from your store in the same photo, ask the design assistant for something that
fits, add to cart from the window, or send the image to you.

* The button appears on every product page by itself.
* Your catalog stays in sync; dimensions come from WooCommerce's product dimensions.
* A short status in WordPress admin (connected, your products in Glinzy, visualizations used) and "Open Glinzy" for the
  full dashboard in its own tab: images made, adds to cart after an image, and the cart value they bring.
* An optional chat bubble on every page that opens the design assistant. It is off until you turn it on.
* Ten languages, right to left where it should be.
* A free trial of 30 visualizations with every feature, then paid plans (see below).

== External services ==

This plugin connects your store to Glinzy (https://app.glinzy.com), a service run by Glinzy, which makes the
visualizations. It is needed for the plugin to do anything. Nothing is sent before you tick the consent box and
click "Connect to Glinzy".

* When you connect, the plugin sends your site's address, its name and the site's admin email (where shopper
  messages go until you change it in Glinzy). Glinzy then reads your product catalog (names, descriptions, images
  and their alt text, prices, dimensions, tags, categories, brand, the attributes shown on product pages, whether each
  is in stock, and how many sold-out products your store hides) from this plugin's feed at /wp-json/glinzy/v1/feed, once a day and a minute after a product
  changes (the plugin tells Glinzy that something changed; it sends no product data itself).
* Orders from Glinzy: a product added from the Glinzy window keeps the visualization's id on its line in
  WooCommerce's cart (no cookie of Glinzy's), and the order gets it at checkout. When such an order is paid,
  refunded, cancelled, changed or deleted, the plugin sends Glinzy its number, status, currency, total and, for
  those products only, product, quantity, value and visualization id; never the customer's details. Glinzy shows the
  paid ones under Analytics, with their worth and the whole orders' worth. What it could not receive is sent again hourly.
* On your store's pages the plugin loads the Glinzy script from https://app.glinzy.com/loader.js. The script tells
  Glinzy that a page with the button or the bubble was shown (your store's key, no shopper data). When a shopper
  opens the Glinzy window, the window is served by Glinzy with a random id kept in the shopper's browser, and the
  photo they choose and what they type in the window are sent to Glinzy to make the visualization and answer. The
  window states this before the shopper adds a photo.
* The plugin asks Glinzy for the button's and the bubble's look about once every ten minutes, when a page is shown.
  Your logo, if you upload one, loads from https://app.glinzy.com/api/logo/. The window says "powered by Glinzy"
  in its own header only.
* When you open the "Glinzy" page in your WordPress admin, the plugin asks Glinzy for your store's status: connected
  or not, how many products Glinzy has, and the visualizations used.
* "Open Glinzy" opens Glinzy's own admin at https://app.glinzy.com/site-admin in a new browser tab. To sign you in
  there, the plugin gives that tab a short-lived token (ten minutes) with your WordPress user id, passed between the
  two tabs in your browser, never in a web address; no password is sent.
* When you deactivate the plugin, it tells Glinzy to stop showing the window on your site. It then keeps only your
  store's id and a key that can do one thing: ask Glinzy to delete your store's data. When you delete the plugin, it
  uses that key to ask Glinzy to delete everything it holds for your site, at once, and removes the key. A store
  whose plugin stays deactivated is deleted by Glinzy 30 days later.

Glinzy's terms of use: https://app.glinzy.com/terms
Glinzy's privacy notice: https://app.glinzy.com/privacy

== Plans ==

Glinzy is a service: the visualizations are made on Glinzy's servers. Every site starts with a free trial of 30
visualizations with every feature, no card and no time limit. After that, paid plans give more visualizations each
month and open the design chat and design advice: https://www.glinzy.com/pricing. Refunds:
https://www.glinzy.com/refunds.

== Installation ==

1. Install and activate the plugin. Your site must use https.
2. Open "Glinzy" in the WordPress menu, tick the consent box and click "Connect to Glinzy".
3. Open any product page: the button is under "Add to cart".
4. Back on the "Glinzy" page, "Open Glinzy" opens the full Glinzy admin in a new tab, signed in: the button's look,
   your products, analytics and your plan.

== Frequently Asked Questions ==

= Does it change my theme? =

No. The button is added through WooCommerce's product page hook, and the window opens over the page.

= What happens when I deactivate or delete the plugin? =

Deactivating removes the button at once; activate and connect again within 30 days and everything is as you left it.
Deleting the plugin also deletes everything Glinzy holds for your site, at once. If the plugin stays deactivated for
30 days without being deleted, Glinzy deletes your store's data by itself. If your site stops contacting Glinzy for
30 days (no page shown, no product change, the site down or gone), Glinzy counts the plugin as deactivated, and deletes
your store's data 60 days after the site's last contact; connect again before then and everything is as you left it.

= Is the chat bubble shown by default? =

No. It appears only after you turn it on in the Glinzy menu, under "Plugin settings".

= Why does Glinzy open in a new tab? =

Its full admin runs on Glinzy's servers. The "Glinzy" page in WordPress shows the status; "Open Glinzy" opens the rest
in its own tab, already signed in. Keep the WordPress tab open while you work there: it is what signs you in.

= Does Glinzy need an account? =

No separate sign-up: connecting the plugin creates your store on Glinzy, with a free trial of 30 visualizations.

== Screenshots ==

1. The "See it in your room" button under "Add to cart" on a product page, and the optional chat bubble.
2. The Glinzy window on a product page, with a finished visualization: the shopper's room with the sofa in it, its size, the chat, and "Add to cart".
3. The "Glinzy" page in WordPress admin: connected, your products in Glinzy, visualizations used, and "Open Glinzy".
4. Design, in Glinzy's own tab: the button's text, place, colour and look, and your own logo.
5. Plan and billing: the free trial of 30 visualizations and the paid plans.
6. The "Glinzy" page in WordPress admin in Hebrew.

== Changelog ==

= 0.4.0 =
* Glinzy reads your whole catalog, however large, a page at a time.
* Glinzy's search also knows each product's tags, categories, brand, image alt text and the attributes shown on its page.
* Tested with WordPress 7.2.

= 0.3.4 =
* "Add to cart" in the Glinzy window adds the variation already chosen on the product page, instead of asking again.
* Deleting the plugin erases everything Glinzy holds for your store at once; a plugin left deactivated, 30 days later.
* Glinzy follows your stock, and hides sold-out products when your store hides them, even when all are sold out.
* Your logo heads the Glinzy window, and can go on saved images.
* Analytics shows the paid orders from the Glinzy window and their worth (see External services).

= 0.3.3 =
* On a WordPress installed in a folder (example.com/shop/), Glinzy's links to the store keep the folder.

= 0.3.2 =
* The chat bubble sits where you place it in Glinzy under Design: the bottom left or right corner, and its distance from the bottom and the side.

= 0.3.1 =
* "Add to cart" in the Glinzy window says "Added" only once WooCommerce has put the product in the cart; when it could not, the window says so and offers the product page.
* A product with variations and none chosen is not added: the shopper goes to its page to choose one.
* Product dimensions reach Glinzy more reliably: a decimal comma, the unit in any case, a variable product's first variation.

= 0.3.0 =
* The "Glinzy" page in WordPress admin is a short status (connected, your products in Glinzy, visualizations used) with "Open Glinzy", which opens the full Glinzy admin in its own tab, already signed in. Glinzy's own screens no longer show inside a WordPress page.
* The plugin's admin pages are in Hebrew as well as English.
* Your own logo: upload it in Glinzy under Design and it shows on the button, the chat bubble and at the top of the window, in place of the Glinzy mark.
* Deleting the plugin now erases everything Glinzy holds for your store at once.
* The chat bubble's default words name no brand, in Hebrew or English as your site's language.

== Upgrade Notice ==

= 0.4.0 =
Glinzy reads your whole catalog, however large, and its search also knows your products' tags, categories, brand, image alt text and visible attributes.

= 0.3.4 =
The window adds the options already chosen on the product page. Deleting the plugin erases your data in Glinzy at once. Glinzy follows your stock. Your logo heads the window. Analytics shows the paid orders from Glinzy: the plugin now reports those orders, never the customer's details.
