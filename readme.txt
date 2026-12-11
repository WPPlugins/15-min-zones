=== 15 Min Zones – Travel-Time Delivery Zones for WooCommerce ===
Contributors: 15minzones
Tags: delivery zones, local delivery, woocommerce shipping, delivery radius, shipping zones
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.16.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Delivery zones by real travel time ("I get there in 15 min by bike"). Works in any city in the world. Delivery checker, checkout map. No Google Maps.

== Description ==

Most local shops deliver "near the shop", but customers don't know what near means. 15 Min Zones turns it into clear zones based on how long it really takes you to get there.

It works in any city in the world: no postcode lists to fill in, because postcodes don't follow streets and change in every country. Your zones are measured in minutes along real streets, in any currency.

* **Create your zones in 1 click.** We draw 3 rings from your shop (up to 10, 20 and 30 minutes) following real streets, by bike, e-bike or van. Or draw a zone by hand.
* **Different price per zone.** The further away, the more delivery costs. Add a minimum order, free delivery over an amount, and delivery days and hours per zone.
* **"Check delivery" page.** Customers type their address and instantly see whether you deliver, how much it costs and how long it takes.
* **Checkout map.** Local delivery only appears when the address is inside one of your zones. If it falls in several, the cheapest one applies.
* **Unmet demand map.** See where customers you can't reach yet are looking for you: the orders you're losing today. Nothing to set up. It needs a few weeks of visits to fill up, and the screen tells you when the data is ready.

No Google Maps and no API costs per order: zones are calculated once, when you create them.

= Free vs Pro =

* **Free, with no limits:** unlimited zones by real travel time, automatic rings, different price per zone, minimum order, free delivery over an amount, delivery days and hours, "Check delivery" page, checkout map and unmet demand map.
* **Pro (€49/year, or €149 for life as a launch offer)** is a separate add-on with extra tools to grow and organise your deliveries:
  * **Waiting list:** customers whose address you don't reach yet leave their email on "Check delivery". When you expand a zone, you tell them in one click.
  * **Daily route:** today's local orders in the order that saves the most time, respecting delivery slots. Print it or open it on the driver's phone. Calculated inside your site.
  * **Delivery slots:** customers pick a day and a time at checkout ("Tomorrow, 10:00–12:00"), with full slots shown crossed out, and you limit how many orders fit in each slot and zone.
  * **Expansion simulator:** how many orders and how much money per month you'd gain by delivering further, based on your own searches, and apply the expansion in 1 click.
* **Packs for agencies:** Pro for 5 sites (€99/year) and Agency, unlimited sites (€199/year).

Your zones always keep working, even if you leave Pro one day.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. Go to WooCommerce → 15 Min Zones and press "Create my zones".
3. For zones that follow real streets, create a free OpenRouteService account, copy the key and paste it in Settings.
4. Go to WooCommerce → Settings → Shipping, open your shipping zone and add the "15 Min Zones" method.
5. Add the "Check delivery" page to your menu. You can also use the "Check delivery" block or the `[cobertura_local_checker]` shortcode on any page.
6. Place a test order with an address inside your zones and another outside.

== Frequently Asked Questions ==

= Does it work in my country? =

Yes. It works in any country and any currency, with no postcode lists. Travel times come from OpenStreetMap, which is very detailed in cities worldwide. In some rural areas the map may have less detail.

= Do I need Google Maps? =

No. Maps use OpenStreetMap and Esri, and travel times come from OpenRouteService (free account).

= How many zones can I create for free? =

As many as you like. The free plugin has no zone limit. Pro adds separate tools: waiting list, daily route, delivery slots and the expansion simulator.

= Is travel time calculated on every order? =

No. Each zone is calculated once, when you create or expand it. At checkout we only check whether the address is inside a zone, so it's fast and costs nothing.

= When will the unmet demand map show something? =

It works on its own, with nothing to set up, but it needs visits. The first points usually arrive within a few days, and the hot spots start to make sense after 2 to 4 weeks. The screen tells you whether it's still early or there's enough data to decide.

= Do you store customers' addresses or emails? =

Not for the demand map. We only store an approximate point (about 100 m), the time and whether it came from "Check delivery" or checkout. Never the street, name or email. It deletes itself after 90 days, and you can turn it off in Settings.

The only exception is the Pro waiting list: if a customer chooses to join it, we keep their email and the address they typed, with their consent, for one year at most. They can ask you to export or delete them with the WordPress privacy tools.

= Does the daily route send my customers' addresses anywhere? =

No. The route is calculated inside your WordPress. Only if you press "Open in Google Maps" does your browser open Google Maps with the stops.

= Is it translated? =

It comes in English and Spanish.

== Screenshots ==

1. Your delivery zones, with price, minimum order and delivery days.
2. Automatic rings: 10, 20 and 30 minutes from your shop in 1 click.
3. "Check delivery" page: customers see if you deliver, the price and the time.
4. Checkout map with the delivery point.
5. Unmet demand map: where customers you can't reach are looking for you.
6. Expansion simulator (Pro).

== External services ==

This plugin connects to the following third-party services. Nothing is sent until the feature that needs it is used.

* **Nominatim (OpenStreetMap)** turns an address into map coordinates. It is used when you type your shop address in the admin, and when a customer types an address on the "Check delivery" page or at checkout. Sent: the address text typed. Results are cached in WordPress. [Usage policy](https://operations.osmfoundation.org/policies/nominatim/) · [Privacy policy](https://osmfoundation.org/wiki/Privacy_Policy)
* **OpenRouteService (HeiGIT)** calculates the travel-time areas (isochrones) for your zones. It is used only in the admin, when you create or expand a zone, with your own free API key. Sent: the shop coordinates, minutes, travel mode and your API key. Never customer data. The zones it returns are licensed CC-BY-SA 4.0, and the maps show the required "© openrouteservice by HeiGIT" credit. [Terms of service](https://openrouteservice.org/terms-of-service/) · [Privacy policy](https://heigit.org/privacy/)
* **Esri map tiles (ArcGIS Online)** draw the background map in the admin, on the "Check delivery" page and on the checkout map. The visitor's browser loads the map images directly; Esri receives the usual request data (IP address, browser, map area shown). [Terms of use](https://www.esri.com/en-us/legal/terms/full-master-agreement) · [Privacy policy](https://www.esri.com/en-us/privacy/overview)

== Privacy Policy ==

15 Min Zones may:

* Look up addresses through Nominatim (OpenStreetMap), with a local cache in WordPress.
* Call OpenRouteService only from the admin, when you create or expand a zone, with your own key.
* If "Track unmet demand" is on, store approximate points (about 100 m), the time, the source and a daily hash for 90 days. Never the street, name or email.
* Pro only, if a customer chooses to join the waiting list: store their email and the address they typed, with their consent, for one year at most. Included in the WordPress personal data export and erase tools.

No order data is sent to any server of the plugin author. If you buy Pro, Freemius handles licences and payments under its own privacy policy.

== Changelog ==

= 0.16.3 =
* Clearer name: 15 Min Zones – Travel-Time Delivery Zones for WooCommerce.
* Delivery areas sent from the zone editor are cleaned point by point before saving.
* Unique prefixes for all cached data.

= 0.16.2 =
* Installing the Pro add-on now switches over cleanly: Pro takes over and the free copy is deactivated, keeping all your zones and settings.

= 0.16.1 =
* Zones with holes (for example a park you don't deliver to) and zones made of several areas are now detected correctly.
* Much faster zone check at checkout and on "Check delivery", even with hundreds of zones.
* Orders placed without moving the map pin now get their location from the address.
* Addresses that can't be found are not looked up again on every visit.
* Empty "Check delivery" searches are no longer saved on the demand map, and an hourly limit per visitor keeps bots out of it.
* Pro: clearer delivery slot picker (days and times, full slots crossed out), no overbooking when several customers pay at the same time, waiting list emails sent only once, and the daily route always shows every order of the day.

= 0.16.0 =
* Free: unlimited zones (no more 3-zone limit).
* New Pro tools: waiting list, daily route and delivery slots with a limit per slot and zone.
* Maps show the "© openrouteservice by HeiGIT" credit.
* Maps library (Leaflet) and the Overpass font are now included in the plugin: nothing is loaded from outside CDNs.
* Stricter cleaning of every form field.
* Tested with WordPress 7.1 and WooCommerce 11.3.
* Readme: list of external services used.

= 0.15.1 =
* Readme: works in any city in the world.
* Fix: prices on the "Check delivery" page, checkout map and simulator now follow your shop's currency format.

= 0.15.0 =
* English source texts, with a full Spanish translation included.

= 0.14.1 =
* Plans page: packs for agencies (5 sites, unlimited sites).

= 0.14.0 =
* Free: once there is enough demand data, a one-time invitation shows the shop its own numbers (snooze 30 days).

= 0.13.2 =
* Demand screen: honest expectations (empty, early, ready) based on days and searches recorded.
* Simulator: reminds that figures are an estimate, warns when data is still thin.

= 0.13.1 =
* Fix: step numbers centred in their circles.

= 0.13.0 =
* Welcome screen when there are no zones, new plans page, clearer copy everywhere.
* Fix: checkout map title was hard to read.

= 0.12.2 =
* Demand screen explains how it works (3 steps) and adds a heat legend.

= 0.12.1 =
* New admin design: top bar with tabs, minute signs per zone, single typeface (Overpass).
* Fix: zone edit map no longer shows "API KEY REQUIRED".

= 0.12.0 =
* Delivery days and hours per zone (also past midnight). Outside those hours the zone doesn't appear at checkout; "Check delivery" shows the schedule.

= 0.11.0 =
* Pro: expansion simulator in Demand. Choose a zone and minutes, see searches, orders and money per month with your real average order, and apply the expansion in 1 click.
* Fix: demo data for the demand map is no longer created on real shops.

= 0.10.0 =
* Automatic rings: create 10 / 20 / 30 min zones in 1 click from your shop address, with stepped prices.

= 0.9.0 =
* Free delivery over an amount per zone; checkout tells customers how much they have left.
* The free version no longer contains Pro code.

= 0.8.0 =
* Free and Pro plans: up to 3 zones free, unlimited with Pro.

= 0.7.0 =
* OpenRouteService connection in Settings, with "Test connection".

= 0.6.0 =
* Unmet demand map with privacy-first tracking and 90-day retention.

= 0.5.0 =
* Checkout map with zones and a draggable delivery pin (classic and block checkout).

= 0.4.0 =
* "Check delivery" page: shortcode, block and full-width map.

= 0.3.0 =
* Zones by travel time (bike, e-bike, van).

= 0.2.0 =
* Several zones; when they overlap, the cheapest applies.

= 0.1.0 =
* First version: 1 zone, fixed price, address lookup with cache.

== Upgrade Notice ==

= 0.16.2 =
Smooth switch to Pro, keeping all your zones.

= 0.16.1 =
Faster zone checks and more accurate zones with holes or several areas.

= 0.16.0 =
Unlimited zones in the free plugin, and maps and font load from your own site.

= 0.15.1 =
Now in English, with Spanish included.
