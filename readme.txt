=== Checkout Lift for WooCommerce ===
Contributors: mahmoudgammal
Tags: abandoned cart, cart recovery, order bump, checkout, woocommerce
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.0
WC requires at least: 10.0
WC tested up to: 11.3
Stable tag: 1.5.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WooCommerce abandoned cart tracking, checkout analytics and an order bump. Add Pro for abandoned cart recovery emails.

== Description ==

**Checkout Lift for WooCommerce** finds your abandoned carts, shows what they are worth and where the checkout loses sales, and adds an order bump to the checkout. No page builder and no outside analytics service.

* **Abandoned cart tracking.** See every unfinished checkout: what the shopper entered, how far they got, and the value of the cart they left
* **Abandoned cart recovery** with the Pro add-on: a four-email sequence, a link that restores the cart, and an optional single-use coupon
* **Order bump.** Offer one more product just above the Place order button, added with one tick
* **Checkout analytics.** How many checkouts start, how many become orders, and which fields stop shoppers most
* **Checkout field editor.** Edit, add, reorder and hide checkout fields, and show a field only when it applies

All of it works on Classic Checkout and the Checkout block; the FAQ lists where the block differs.

= Abandoned cart tracking and recovery =

Lite records checkout activity so a merchant can see where customers stop:

* **See what the customer actually typed** — name, email, phone, country, how far they got, and what was in their cart
* **Potential abandoned checkout value** based on the captured cart total, clearly separated from guaranteed lost or recoverable revenue
* **Captures supported checkout activity** on Classic Checkout and supported Checkout block flows

The separately installed Pro add-on sends a four-email sequence, restores saved carts through protected links, and attributes recovered product value from final WooCommerce order lines.

= Failed payment reminders =

When a card or other online payment fails, the order stays in WooCommerce as Failed. Lite can email the customer one reminder with a link back to the payment page of that same order:

* **Off until you turn it on** in Settings > Checkout Recovery > Failed payments, sent 15 minutes to 72 hours after the failure (1 hour by default)
* **Only for checkout orders paid online**: cash on delivery, bank transfer, cheque and gateways in test mode get no reminder, and nor does an order without a valid email address
* **Stops on its own** when the order is paid, cancelled, refunded, trashed or deleted, when the customer pays another order, or unsubscribes. A store manager can stop it from the order screen
* **The link works for 7 days.** It opens WooCommerce's own order-pay page; a registered customer is asked to sign in. If an item is out of stock, that reminder is not sent and the link sends the shopper to the shop instead
* **Figures for the last 30 days** on the Recovery screen: failed payments, reminders sent, orders paid through a reminder link and orders paid after a reminder. Paid after a reminder shows timing, not that the reminder caused the payment

A reminder starts only when the payment gateway marks the order Failed. No particular payment gateway is claimed as supported.

= Cash on delivery confirmation =

Parcels refused at the door cost shipping both ways. Lite can ask each cash on delivery customer to confirm the order first:

* **Off until you turn it on** in Settings > Cash on delivery
* **One email with Confirm and Cancel buttons.** Opening the link changes nothing; the customer presses a button on the page it opens, so mail scanners cannot confirm or cancel an order. The link works for 7 days after it was sent
* **Cancel cancels the order at once** and restores stock. Confirm notes the order
* **Never cancelled on its own.** An order not confirmed in time (24 hours by default) is flagged on the order for you to decide. An order you refund first counts as cancelled by the store and is not flagged
* **Send it again:** while the customer has not answered, a button on the order sends a new link and the old one stops working; at most once an hour and 3 times per order
* **Orders list:** a confirmation column, and a filter for orders not confirmed in time
* **Wrong links slow down:** a device that opens 20 links that are not valid within an hour is asked to wait
* **Optional hold:** new orders wait On hold until the customer confirms, then move to Processing
* **Returned on delivery:** a new order status that restores stock and stays out of WooCommerce Analytics revenue. Other statuses can count as returns too
* **Figures for the last 30 days**, per currency: confirmed, cancelled by the customer, not confirmed, delivered and returned, with their values

Works with the classic checkout, the Checkout block and the order payment page. The records keep keyed codes made from the email and phone, never the values, and follow the store's retention period.

= Order bump on the checkout =

Offer one more product just above the Place order button. The shopper adds it with one tick, without leaving the checkout. Works on Classic Checkout and the Checkout block.

* **One product**, simple or with variations; the shopper picks the variation in the offer
* **Your title, description and image**
* **Not offered** when the product is already in the cart, cannot be bought, is out of stock or on backorder
* **An ordinary order line**: stock, tax, coupons, refunds and emails are WooCommerce's own
* **Revenue Analytics** shows checkouts that saw the offer, acceptances, orders with the bump and bump revenue after refunds, tax included
* **Off switch** under Checkout Lift → Settings removes the offer and its assets

A Checkout block placed on a page other than the store's checkout page still shows the offer, but records no figures for it.

= Revenue Analytics =

When checkout recording is enabled, the plugin measures a privacy-minimized checkout lifecycle without copying names, contact details, addresses, cart contents, IP addresses, or user-agent strings into analytics:

* **Four tabs and one period for the whole page**: Overview, Checkout health, Order bump and Revenue, for the last 7 or 30 days, in your store's currency
* **The change against the period just before** next to each figure, and a one-line summary of how many finished checkouts ended in an order
* **Checkout attempts, placed orders, placement rate, abandoned attempts, and potential abandoned checkout value**
* **Checkout health** on both checkouts: the share of attempts stopped by a field error, the fields that fail most and whether they were left empty or not accepted, the step where abandoned attempts stopped, and the share of attempts with a field error against the period before. Shown once a period has 30 attempts, and a field or step with fewer than 30 attempts behind it gets no number. To show when shoppers go back to correct a field, a small script on the checkout reports the name of a field a shopper returns to after filling it in; the value is never sent
* **Pro analytics** adds any range of up to a year, daily trend charts drawn against the period before, recognized revenue, recovery attribution, and CSV breakdowns
* **No external analytics service** and no invented historical backfill; reporting starts with measured activity

= The field editor =

Everything WooCommerce puts on the checkout, plus anything you want to add:

* **Reorder** fields by dragging them, within a section or across sections
* **Show, hide, and require** any field
* **Rename** labels and set placeholders
* **Set the width** of each field, from a quarter to full width, on either checkout
* **Add your own fields** in six Lite types: Text, Number, Email, URL, Select, and Textarea
* **Remove the shipping section** entirely, for stores that do not ship
* **Validate phone numbers** per country, with flags
* **Export, import, and reset** your whole configuration
* **Translate everything** through WPML or Polylang

= Conditional fields =

A field can appear only when it is relevant. In Lite, conditions can be built on:

* the billing or shipping **country**
* the **value of another field**, evaluated as the customer types

The separately installed Pro add-on adds conditions based on cart products, product categories, cart total, payment method, and shipping method.

= With the Pro add-on =

The separately installed **Pro add-on** adds Google Places Address Autocomplete, Date, Time, DateTime, File Upload, Fee, and Repeater fields; cart/payment/shipping conditions; up to ten order bumps with discounts and cart rules; a four-email recovery sequence; secure cart resume; and advanced revenue analytics. Lite does not ship or load those implementations, and its settings show one contextual upgrade prompt instead of locked controls.

= Built for privacy =

Recovery is off until you turn it on, and how it behaves is yours to decide:

* an opt-in **consent box** on the checkout, unticked, with your wording
* every stored record carries **why it exists** and when consent was given
* a **retention period**, after which records are deleted automatically
* full support for WordPress's **personal data export and erasure** tools for recovery/contact records
* recovery records and analytics stay on your server; Pro's optional Google Places feature sends address-search requests from the shopper's browser to Google when enabled
* analytics attempts contain a random-token hash and operational/revenue facts only, and use the same retention period as recovery records; with recording on, every checkout visit by a shopper is counted this way, whether or not they tick the consent box
* for each checkout attempt the plugin also stores a device class (mobile or desktop) and, when the store's own WooCommerce geolocation can tell, a two-letter country code. The IP address and user-agent are read on the store's server to work these out and are not stored. No lookup is sent to an outside service
* checkout health events record which field failed and why (left empty, not accepted, refused, other), the chosen shipping and payment method ids, and when Place order was pressed; never what the shopper typed. They are deleted with their attempt
* failed payment reminders, when turned on, keep the order number, amount, payment method, when each reminder was sent and whether its link was followed, and a keyed code made from the email address rather than the address. They are deleted with the other checkout records after the retention period, never before the 7 days a reminder can be sent, and are included in personal data export and erasure
* cash on delivery confirmation, when turned on, keeps a count of links that are not valid opened from one network address for at most an hour, stored under a keyed code made from the address rather than the address itself
* with the Pro add-on: when recovery coupons are on, a single-use coupon restricted to the customer's email address is created in WooCommerce for a recovery email; unused coupons are deleted after they expire

= External service: Google Maps Platform =

Address Autocomplete requires the separately installed Pro add-on and remains disabled until a merchant enables it and supplies a Google API key. When enabled on checkout, the shopper's browser loads the Google Maps JavaScript API from `maps.googleapis.com`. Address searches are sent to Google Places; using Locate Me also sends the shopper's browser-provided coordinates to Google's geocoder. Google necessarily receives network information such as the shopper's IP address with those requests. Recovery does not send its stored customer records to Google.

This service is provided by Google, not by this plugin. Its use is subject to the [Google Maps Platform Terms of Service](https://cloud.google.com/maps-platform/terms) and [Google Privacy Policy](https://policies.google.com/privacy). The merchant is responsible for deciding whether and how to disclose or obtain consent for that service in the jurisdictions where the store operates.

= What it does to your site's speed =

* the checkout scripts are **plain JavaScript**, not a frontend framework
* the Checkout block recovery path does not load jQuery; classic-checkout modules use WordPress's bundled jQuery where their WooCommerce integrations require it
* nothing is loaded on pages that do not need it
* recovery writes are throttled and never block the customer. A failure there can never stop an order being placed
* cart contents and totals are always read on the server. What the browser reports is never trusted with anything that touches money

= Where to find it =

After activating, look for **Checkout Lift** in the admin menu:

* **Checkout Lift → Recovery** — captured checkouts and recovery results
* **Checkout Lift → Order Bump** — the list of order bumps and each bump's page: product, text, image and preview
* **Checkout Lift → Revenue Analytics** — Lite checkout funnel and potential abandoned value; Pro adds custom date ranges, trend charts, recognized revenue, recovery attribution, and breakdowns
* **Checkout Lift → Checkout Fields** — the field editor and import/export/reset tools
* **Checkout Lift → Settings** — module switches, checkout experience, recovery, and privacy settings

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen
2. Activate it through the **Plugins** screen
3. Go to **Checkout Lift → Settings → Recovery** and enable tracking. Read the privacy settings on that screen first: they decide whether a consent box appears and how long records are kept
4. Open **Checkout Lift → Revenue Analytics** as checkouts come in. Figures start from the moment tracking is on; nothing is filled in for the time before
5. Add an order bump under **Checkout Lift → Order Bump**, and change what the checkout asks for under **Checkout Lift → Checkout Fields**

== Frequently Asked Questions ==

= Does this work with the new Checkout block? =

Yes. The plugin declares compatibility with the WooCommerce Checkout block.

**Works on the block checkout:** checkout activity capture; hiding, requiring, renaming, reordering and resizing built-in address fields; custom Text, Select, Number, Email, URL and Textarea fields, with Number, Email and URL answers checked; country conditions and conditions on other fields, with every comparison except "greater than" and "less than"; the phone field with country flags and per-country validation; one "Billing and shipping address" form when the shipping address is switched off; and the answers on the order screens and in order emails.

**Differs from Classic Checkout:**

* WooCommerce uses one set of address settings for billing and shipping there, so a built-in address field that is required, renamed or moved in one section is required, renamed or moved in both, and it is hidden only when it is hidden in both. When the shipping address is switched off, only the billing settings count
* placeholders and default values are not shown
* Number, Email and URL fields use a plain text input, although their answers are still checked, and a Textarea field is shown as a single line
* custom fields are shown at full width
* the block arranges the address form itself: fields that fit share a row, and a 50% field with nothing beside it fills its row. The editor says so next to the width and never changes a width you typed
* an order that does not pass through the phone field, such as one that a payment button submits itself, may carry a phone number without a country code; the server refuses only a malformed number there, while Classic Checkout requires the country code
* "greater than" and "less than" conditions do not apply

Each of these is **marked in the editor** when your store uses the Checkout block, so you see it while you are configuring rather than afterwards. The classic checkout is unaffected. The Pro add-on's Date, Time, File upload, Fee and Repeater field types and its product-category conditions remain classic-checkout only.

Making Order notes required also applies only to Classic Checkout. The Checkout block offers notes through an optional "Add a note to your order" box, so the setting has no effect there, and the editor marks it.

= Will it work with my theme? =

Yes. The plugin works through WooCommerce's own hooks and filters rather than replacing templates, so anything that renders a normal WooCommerce checkout will render this.

= Where does the data go? =

Recovery records and privacy-minimized revenue analytics stay in your own database. Lite does not send recovery emails. When the separately installed Pro add-on is active, recovery emails are sent by the merchant's WordPress installation. Analytics does not copy contact details, addresses, cart contents, IP addresses, or user-agent strings. For each checkout attempt the plugin also stores a device class (mobile or desktop) and, when the store's own WooCommerce geolocation can tell, a two-letter country code. The IP address and user-agent are read on the store's server to work these out and are not stored. No lookup is sent to an outside service. If Pro Address Autocomplete is enabled, the shopper's browser loads Google Maps Platform and sends address or location requests to Google under Google's terms and privacy policy. The plugin does not include its own external analytics service.

= How long is a captured checkout kept? =

As long as you choose, and no longer. The default is 60 days. Scheduled bounded sweeps delete recovery and analytics facts past the limit. Contact-linked recovery records are also covered by WordPress's personal data export and erasure tools; anonymous analytics rows cannot be matched back to a person.

= Does the customer have to agree before anything is stored? =

That is your decision for recovery/contact data, and the plugin makes it explicit. With the consent box on, no name, email, phone, address, or recoverable cart record is stored until the customer ticks it, and the box is never pre-ticked. When checkout recording is enabled, a separate anonymous analytics row records each checkout visit, its lifecycle and server-confirmed order facts, without contact details, whether or not the box is ticked. Store managers, known bots and orders paid in a gateway's test mode are not recorded. The merchant remains responsible for deciding the appropriate legal basis and disclosure for measurement in their jurisdiction.

= Does it send abandoned cart recovery emails? =

Not on its own. Lite records eligible abandoned carts and shows their potential cart value. Automated abandoned cart recovery emails and protected cart-resume links require the separately installed Pro add-on.

= What happens when a card payment fails? =

With Failed payments switched on, the customer gets an email with a link to pay for the same order, by default one hour after the failure. Nothing is sent for cash on delivery, bank transfer, cheque or a gateway in test mode. The Pro add-on can send two more reminders and preselect another payment method on the payment page.

= Do coupons apply to an order bump? =

Yes, as to any product. A Pro discount is applied first, then the coupon.

= Can a customer's browser fake an order total? =

No. Every capture reads the cart, its contents, and its total on the server. Recovered revenue is calculated later from the final WooCommerce order lines and only for quantities added by the recovery link. Anything the browser claims about money is discarded.

= What field types can I add in Lite? =

Text, Number, Email, URL, Select, and Textarea. The separately installed Pro add-on supplies Date, Time, Date and time, File upload, Fee, and Repeater.

= Are uploaded files safe? =

File Upload fields require the separately installed Pro add-on. Pro checks uploads against the file types and size limit the merchant allows, and validates their actual contents rather than trusting the file name.

= Is it compatible with WPML or Polylang? =

Yes. Labels, placeholders, and select options are registered for translation when you save. Translate them in WPML String Translation or in Polylang's Strings screen.

= Can I move a configuration between sites? =

Yes. **Checkout Fields → Tools** exports your whole configuration to a file and imports it again, so a staging site can be set up once and copied over.

== Screenshots ==

1. The field editor, with fields grouped by section and reordered by dragging
2. Adding a custom field and choosing its type
3. Building a condition, so a field appears only when it is relevant
4. The Recovery screen, showing captured checkout activity and potential abandoned value
5. Recovery settings, including recording, consent, abandonment timing, and retention
6. The checkout, with field widths laid out on a responsive grid
7. Lite Revenue Analytics, with the period, checkout funnel, and potential abandoned checkout value

== Changelog ==

= 1.5.2 =
* Tweak: A/B test results name a test of Checkout Lift Pro 1.3.0's exit offers
* Change: Uninstalling with data deletion on also removes Checkout Lift Pro's exit offer settings and table. The discount codes they gave are ordinary WooCommerce coupons and stay

= 1.5.1 =
* Dev: New action `scfe_cod_guard_order_total_changed`. An extension that adds to an order after checkout fires it with the order, and the cash on delivery figures then use the order's new total. Checkout Lift Pro 1.2.0 fires it when a post-purchase offer is accepted
* Change: Uninstalling with data deletion on also removes Checkout Lift Pro's post-purchase offer settings and table

= 1.5.0 =
* New: Cash on delivery confirmation. A new cash on delivery order sends the customer one email with Confirm and Cancel buttons; opening the link changes nothing until a button is pressed, and the link works for 7 days. Confirm notes the order and, if it was held, moves it to Processing. Cancel cancels the order at once and restores stock. An order not confirmed in time (24 hours by default) is flagged for the merchant, never cancelled. Optionally, orders wait On hold until confirmed. Off by default; see Settings > Cash on delivery
* New: Order status "Returned on delivery", which restores stock and is left out of WooCommerce Analytics revenue. Other statuses can also count as returns
* New: Cash on delivery figures for the last 30 days, per currency: confirmed, cancelled by the customer, not confirmed, delivered and returned, with their values
* New: Orders paid by cash on delivery from the order payment page are asked to confirm too
* New: A "Send the request again" button on a cash on delivery order that has not been answered. It sends a new link and the old link stops working; at most once an hour and 3 times per order
* New: A cash on delivery confirmation column in the WooCommerce orders list, and a filter for orders not confirmed in time
* New: A device that opens 20 cash on delivery links that are not valid within an hour is asked to wait an hour before the next one is looked up
* Change: Order bump records are deleted after the retention period the store sets, like other tracked records
* Dev: New filters `scfe_cod_guard_needs_confirmation`, `scfe_cod_guard_deliver` and `scfe_cod_guard_stats`, and actions `scfe_cod_guard_confirmed` and `scfe_cod_guard_returned`
* Note: Database schema 9 adds one table for cash on delivery confirmations. Uninstalling with data deletion on removes it, and also Checkout Lift Pro's cash on delivery settings and block list
* Change: A payment reminder whose customer unsubscribed from the emails can still go by another channel the customer agreed to, such as WhatsApp or SMS from Checkout Lift Pro; the email itself is never sent to that address.
* Dev: New filter `scfe_payment_rescue_other_channel`.
* Fix: A payment reminder link that is wrong or can no longer be used no longer starts a guest session.
* Fix: Green and orange text on the analytics screen is darker, for readable contrast.

= 1.4.3 =
* New: Failed payment reminders. When a card or online payment fails, one email links the customer back to the payment page of the same order. Off by default; see Settings > Checkout Recovery > Failed payments
* New: The order screen shows a Payment reminders box with each reminder's state and a Stop reminders button
* New: Failed payment figures for the last 30 days on the Recovery screen
* Change: The unsubscribe page now covers every email this store sends about orders not finished at checkout, and moved from Pro into Lite. Existing opt-outs keep working
* Dev: New action `scfe_email_unsubscribed`, filters `scfe_recovery_settings_sections` and `scfe_payment_rescue_offline_methods`, and the payment reminder hooks `scfe_payment_rescue_messages`, `scfe_payment_rescue_email`, `scfe_payment_rescue_link_followed` and `scfe_payment_rescue_paid`
* Note: Database schema 8 adds two tables for payment reminders. Uninstalling with data deletion on removes them
* Change: Checkout friction recording keeps one more kind of event for Checkout Lift Pro's address checks: which check matched which address field. No address is stored
* Fix: Uninstalling with data deletion on now also removes Checkout Lift Pro's address autocomplete settings, which hold the Google API key
* Fix: Uninstalling with data deletion on now also removes Checkout Lift Pro's order bump settings: the bumps, how many show, their discounts and their targeting rules
* Dev: New filter `scfe_payment_rescue_deliver`, which lets another channel deliver a payment reminder; the email still goes when nothing answers it
* Change: Uninstalling with data deletion on also removes Checkout Lift Pro's WhatsApp and SMS settings, sealed provider keys and its three message tables
* Change: Uninstalling with data deletion on also removes Checkout Lift Pro's license key and saved license answers. Deactivate the license in Pro first so the key can be used on another site
* Note: Update Checkout Lift Pro at the same time

= 1.4.2 =
* New: The A/B tests of Checkout Lift Pro. Lite adds what they rely on: the order bump can be shown in one of four places (above the Place order button, below the order summary, above the payment methods or below the contact details). The place stays above the Place order button unless a Pro test shows another one
* New: Settings > A/B tests lists the A/B tests that have ended, with their result, also after Pro is turned off
* Change: While a Pro A/B test compares checkout fields, an order bump or the recovery emails, saving those settings is refused with a message naming the test. Stop the test to edit them
* Change: On the Checkout block, the order bump block may also sit inside the order totals block
* Dev: New filters `scfe_checkout_fields`, `scfe_order_bump_placement` and `scfe_settings_save_blocked`. The `scfe_checkout_activity_captured` action now also passes the cart id
* Note: Uninstalling with data deletion on also removes A/B test data
* Note: Update Checkout Lift Pro to 1.4.2 at the same time

= 1.4.1 =
* Fix: A checkout that has ended in an order keeps that outcome. Before, activity or the abandoned-cart scan arriving at the same moment as the order could write over it
* Fix: Erasing a customer's personal data with WordPress's tool now also removes the queued recovery messages of every cart of that address. Before, an address with more than 50 carts kept the messages of the carts after the first 50
* New: Checkout health shows the share of attempts with a field error against the period just before, from 30 attempts in each period
* New: Checkout health records when a shopper goes back to a field they had already filled in: only the field's name, never its value, at most three times per field in one attempt. On the classic checkout a small script is now loaded for this
* Fix: Checkout health in Revenue Analytics loads much faster on a store with many checkouts. The update adds an index to the plugin's checkout events table; on a large table this takes a moment the first time the site loads after updating
* Fix: Refunding an order bump line now always takes it off order bump revenue. Before, on stores where WooCommerce had not yet listed the new refund when it announced it (seen on WooCommerce 10.9.4), the refunded bump stayed counted
* Change: A cancelled order no longer counts in order bump orders and revenue, as in Pro's net revenue. Its bump is counted again if the order is reopened. Orders cancelled before this update keep counting until their checkout data reaches the end of its retention period
* Change: The Recovery screen says that the value of abandoned checkouts is captured cart value, potential and not guaranteed lost or recoverable revenue
* Note: Update Checkout Lift Pro to 1.4.1 at the same time

= 1.4.0 =
* New: Revenue Analytics is arranged in four tabs (Overview, Checkout health, Order bump, Revenue) with one period for the whole page and a one-line summary of the period
* New: Each overview figure shows its change against the 7 or 30 days just before, with a note that a change between periods is not proof of its cause. A rate is compared only when both periods have at least 30 finished checkouts
* Change: Revenue Analytics is shown in your store's currency and the currency list is gone. Checkouts recorded in another currency are not shown on the page
* Change: Amounts on Revenue Analytics and the Recovery screen are shown without decimals. A currency with three decimals keeps them for amounts under 100. CSV files keep the exact amounts
* New: The Revenue Analytics tabs can be moved through with the arrow, Home and End keys
* Fix: A shopper who leaves a cart and later orders with the same email address in another session or on another device no longer stays on the abandoned list. Their unfinished carts are marked completed
* New: Order bump: after the shopper adds or removes the offer, a screen reader hears "Added to your order" or "Removed from your order" with the new order total, and keyboard focus stays on the offer
* Fix: Only simple and variable products can be an order bump. A product type from another plugin that builds on them is no longer offered
* Note: Update Checkout Lift Pro to 1.4.0 at the same time
* Change: Uninstalling with data deletion on also removes the Pro add-on's per-email recovery table, its weekly summary settings and the summary's scheduled event. Coupons made by Pro are kept, because orders may refer to them
* Change: Tested up to WordPress 7.2
* Change: The plugin description now leads with abandoned cart tracking, abandoned cart recovery (Pro) and the order bump

= 1.3.1 =
* New: With the Pro add-on, a deleted order bump moves to an Archive under the list on the Order Bump screen. Its figures stay in Revenue Analytics until you delete it permanently from the Archive, which removes its figures too. Orders are not changed
* Change: With the Pro add-on, the choice of how many order bumps one checkout shows is now under Checkout Lift → Settings → Order bumps
* Fix: When deleting the first order bump failed part-way, it could leave its discount and rules behind for the next bump. The bump now stays saved and switched off until a delete succeeds

= 1.3.0 =
* New: Order bump. Offer one product above the Place order button on Classic Checkout and the Checkout block; the shopper adds it with one tick. Simple and variable products, your own title, description and image, and its figures on Revenue Analytics
* New: The Order Bump screen lists your order bumps with their product, an on/off switch and their dates; each bump opens on its own page with a live preview
* New: For each checkout attempt Revenue Analytics also stores a device class (mobile or desktop) and, when WooCommerce's own geolocation can tell, a two-letter country code. The IP address and user-agent are not stored, and no outside lookup is made
* Fix: On WooCommerce 11.3 the Checkout block could refuse an order with "Your cart changed during checkout" while checkout events were being recorded. Recording no longer writes to the shopper's session
* Fix: Checkout events sent about two seconds apart were sometimes refused (HTTP 429)
* Fix: Core field labels you never changed now follow the site language. Before, a store saved in English kept English labels after switching language
* Fix: After an update, the database tables are brought up to date on the first request of any kind, not only on the first admin page

= 1.2.2 =
* New: The phone field works on the Checkout block: country flag and dial code, validation for the chosen country shown in the block's own error style, and the number saved with its country code. Before, flags and validation worked on Classic Checkout only
* Fix: In the field editor on a store that uses the Checkout block, a width you type now stays as typed. 1.2.1 changed widths by itself there: it showed fields as 100% that the checkout showed at 50%, turned a neighbouring field to 100%, and put a typed 50 back to 100, and saving then changed the checkout. If you saved field widths with 1.2.1 on a block store, check them once
* Fix: With the shipping address switched off, the Checkout block now shows one "Billing and shipping address" form instead of a "Shipping address" form with a "Use same address for billing" box
* Fix: With the shipping address switched off, widths set in the shipping section no longer affect the Checkout block
* Tweak: The phone script no longer loads jQuery on the Checkout block

= 1.2.1 =
* Fix: On the Checkout block, a built-in address field set to 100% wide is now full width. Before, first name, last name, city, state, postcode and phone kept the block's half width whatever the setting said. So that no checkout changes on update, a block store's stored 100% for those six fields is set once to 50%, what the block already shows, on the first admin page after updating; choose 100% again where you want a full row. On a block store the editor now shows widths as the block lays them out: fields the block puts side by side change together (setting first name to 100% sets last name to 100% too), a change applies to the billing and shipping forms alike, and a field left alone in its row shows 100%
* Fix: On the Checkout block, a built-in address field hidden, required or renamed in billing now follows that setting when the shipping address is switched off in the plugin. Before, the unused shipping settings still counted, so a field hidden only in billing stayed visible

= 1.2.0 =
* Security: On a store that uses the classic checkout, an order sent straight to WooCommerce's Store API checkout route is refused when a required custom field applies to it, after the field's display conditions, or when Order notes are required and the order has none. That route cannot carry these fields, so before this such an order was placed without them. Anything else that places orders through that route, such as a payment button that uses it, is refused in the same case. Stores using the Checkout block are unchanged
* New: Checkout health in Revenue Analytics shows the share of checkout attempts stopped by a field error, the fields that fail most, and where abandoned attempts stopped, on the classic checkout and the Checkout block. It needs checkout recording on and at least 30 attempts in the period, and records no field values
* Tweak: With checkout recording on, Revenue Analytics counts every checkout visit by a shopper, not only shoppers who agreed to recovery emails and gave a contact detail. Before, a shopper who left without agreeing was not counted while one who bought was, so the placement rate could read too high; new periods show the rate across all checkouts. No personal data is added
* Tweak: Revenue Analytics no longer records checkouts by store managers, by known bots and crawlers, or orders paid in a payment gateway's test or sandbox mode. Earlier attempts are unchanged; the placement rate of new periods may differ slightly
* Fix: A custom field's answers stay on the order screens and in emails after the field is deleted from the settings, for orders placed from this version on. A deleted select field shows the stored value
* Fix: On a store that uses the classic checkout, making the billing phone required no longer makes the shipping phone required too, on the checkout, in My Account address forms and for Store API orders. The shipping phone follows WooCommerce's own phone setting. Stores using the Checkout block keep one phone setting for both addresses, as the FAQ explains
* Tweak: When the store uses the Checkout block, the editor marks Required on Order notes as not applying there
* Fix: Uninstalling with data deletion on now also removes Checkout Lift Pro's revenue table version and its recovery email opt-out data, so after a reinstall Pro creates its revenue table again. Before, the table was dropped but Pro still thought it existed

= 1.1.1 =
* Fix: The Checkout Recovery screen no longer offers the recovery add-on when it is already active
* New: On Checkout block orders, answers an add-on saves from its own checkout block (such as Checkout Lift Pro time fields) are shown on the order screens and in emails
* Dev: New filter `scfe_order_field_display_value` lets an add-on change how its field types are shown on order screens and in emails

= 1.1.0 =
* New: The plugin now declares compatibility with the WooCommerce Checkout block. The FAQ lists how that checkout differs from Classic Checkout
* New: Number, Email and URL fields check the answer on both checkouts. A number must be a whole number, and a web address must start with http:// or https://
* New: On the Checkout block, conditions on another field support every comparison except "greater than" and "less than", and can use custom billing and shipping fields
* New: Custom field answers from Classic Checkout orders are included in order emails
* New: On a Checkout block store, the field editor explains that billing and shipping share one set of address settings there
* Fix: On the Checkout block, a built-in field you required, renamed, hid or moved now behaves the same on the page as when the order is placed, for every country. Before, a field you made required could be missing from the page for customers outside a few countries, who then could not place the order
* Fix: On the Checkout block, a field shown "when another field is …" stays hidden until that field is answered
* Fix: On the Checkout block, conditions ignore upper and lower case, as on Classic Checkout
* Fix: Order screens and emails show a select option's label instead of its stored value
* Fix: Checkout block orders no longer show custom field answers twice on the order confirmation and admin order screens

= 1.0.4 =
* Fix: On the Checkout block, a customer who has just placed an order is no longer tracked as a new unfinished checkout, so they no longer receive a recovery email for it
* Tweak: The reset description in Tools no longer mentions multi-step checkout

= 1.0.3 =
* New: Unfinished checkouts are marked abandoned after the idle time you set, so abandoned totals are counted
* New: Recent checkout activity lists the products that were in each cart
* New: Arabic translation included with the plugin
* Fix: Country flags now show in the phone field
* Fix: Phone numbers are saved with their country code
* Fix: Saving fields no longer shows "The shipping setting could not be saved" when the shipping section is removed
* Tweak: Shipping fields are hidden in the editor while the shipping section is removed
* Tweak: Settings is now the last item in the Checkout Lift menu
* Tweak: Condition operators, module names, field types and checkout steps in the admin can now be translated

= 1.0.2 =
* Fix: The phone field now stays where you place it in the checkout fields editor instead of moving to the end of the form
* Fix: A saved phone number without a country code now shows the customer's country flag and code instead of a wrong country

= 1.0.1 =
* Fix: A saved phone number is no longer re-read as a number from another country when the checkout page reloads
* Fix: A condition rule saved without an operator is now treated as "is" everywhere, so a field hidden in the browser can no longer block checkout as a required field
* Fix: Changing a field's width no longer removes WooCommerce classes, so checkout totals refresh again when the address changes
* Fix: Potential abandoned checkout value now records the cart total of unfinished checkouts instead of zero
* Fix: A checkout that ended in an order is no longer reopened by later activity in the same session
* Fix: When the consent checkbox is shown and the customer unticks it, the saved unfinished checkout and its queued messages are deleted

= 1.0.0 =
* Initial release
* Drag and drop reordering, show, hide, and require
* Custom labels, placeholders, and field widths
* Custom fields: Text, Number, Email, URL, Select, and Textarea
* Country-based conditional fields
* Field dependencies based on another checkout field's value
* International phone field with per-country validation
* Option to remove the shipping section
* Custom field values shown on the order screen
* Export and import of checkout settings
* WPML and Polylang support
* Consent-aware unfinished-checkout tracking and potential abandoned cart value
* Privacy-minimized checkout funnel analytics with date and currency filters
* Atomic per-session, per-address, and site-wide capture limits with bounded retention
* Complete removal of plugin-created options when data deletion is enabled on uninstall

== Upgrade Notice ==

= 1.5.2 =
Small update for Checkout Lift Pro 1.3.0's exit offers: A/B test results name them, and uninstalling removes their data. Update both at the same time.

= 1.5.1 =
Small update for Checkout Lift Pro 1.2.0's post-purchase offers: cash on delivery figures follow an order's new total, and uninstalling removes the offers' data. Update both at the same time.

= 1.5.0 =
Adds cash on delivery confirmation: one email with Confirm and Cancel buttons for each new cash on delivery order. Off by default. Database schema 9 adds one table. Update Checkout Lift Pro to 1.1.0 at the same time for its cash on delivery protection.

= 1.4.3 =
Adds failed payment reminders: one email that links the customer back to the payment page when a card or online payment fails. Off by default. Update Checkout Lift Pro at the same time.

= 1.4.2 =
Prepares the checkout for the A/B tests of Checkout Lift Pro and lists past tests. Nothing changes on your checkout until a Pro test runs. Update Checkout Lift Pro to 1.4.2 at the same time.

= 1.4.1 =
Checkout health loads much faster and shows fields shoppers go back to. The update adds an index to the checkout events table, which takes a moment on a large store. Update Checkout Lift Pro to 1.4.1 at the same time.

= 1.4.0 =
Revenue Analytics has a new layout in tabs, in your store's currency. Update Checkout Lift Pro to 1.4.0 at the same time. Tested up to WordPress 7.2.

= 1.3.1 =
With the Pro add-on, deleted order bumps keep their figures in an Archive until you delete them permanently. Also fixes a failed delete of the first order bump.

= 1.3.0 =
Adds the order bump on both checkouts, and fixes "Your cart changed during checkout" on the Checkout block with WooCommerce 11.3. Revenue Analytics now also stores a device class and country per checkout attempt, never the IP address.

= 1.2.2 =
Fixes the field editor on Checkout block stores, where 1.2.1 changed field widths by itself: a width you type now stays. Adds the phone field with flags and validation to the Checkout block. If you saved widths with 1.2.1, check them once.

= 1.2.1 =
Checkout block fixes: fields hidden in billing now hide when the shipping address is off, and 100% width works. Your current block layout is kept: widths of fields shown side by side are set to 50% once.

= 1.2.0 =
Adds Checkout health to Revenue Analytics and a new checkout events table. On classic-checkout stores, orders sent to the Store API checkout route are now refused when a required custom field or required order notes are missing. Update Checkout Lift Pro to 1.2.0 at the same time.

= 1.1.1 =
Shows answers that an add-on saves from its own Checkout block on order screens and in emails. Needed by Checkout Lift Pro 1.1.0 for Time and Date and time fields on the Checkout block.

= 1.1.0 =
Adds Checkout block support and fixes block orders failing for most countries. Number, Email and URL fields now reject malformed answers on both checkouts, so check your fields after updating.

= 1.0.4 =
Stops customers who just ordered on the Checkout block from being tracked as unfinished checkouts. Recommended for stores using the Checkout block.

= 1.0.3 =
Marks abandoned checkouts on the free version, shows cart products, fixes phone flags and saved phone numbers, and adds an Arabic translation.

= 1.0.2 =
Fixes the phone field moving to the end of the checkout form and saved phone numbers showing the wrong country. Recommended for all stores.

= 1.0.1 =
Fixes checkout being blocked by a hidden required field, totals not refreshing after a width change, and saved phone numbers changing country. Recommended for all stores.

= 1.0.0 =
Initial release of the checkout field editor, unfinished-checkout tracking, and privacy-minimized funnel analytics.

== Additional Info ==

**Support and documentation:** [CheckoutLift](https://mahmoudgamal.net/products/checkout-lift-for-woocommerce)

**Requirements:** WordPress 7.0 or newer, WooCommerce 10.0 or newer, PHP 8.0 or newer.

**Development source:** Editable JavaScript sources and build tooling are maintained in the public [GitHub repository](https://github.com/mahmoudgammal/Checkout-Lift-for-WooCommerce). From the main branch, run `npm install` and then `npm run build` to reproduce the dashboard bundle.
