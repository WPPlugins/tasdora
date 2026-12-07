=== Tasdora – COD Order Confirmation, Fake Order Blocker & Courier Tracking for WooCommerce ===
Contributors: mujahidwp
Tags: cash on delivery, cod, fake orders, cod fee, courier tracking
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stop fake cash on delivery orders: one-tap COD confirmation, WhatsApp, risk score, COD fee and rules, and courier tracking with CSV import.

== Description ==

Every refused cash on delivery parcel costs you shipping both ways. Tasdora stops fake and careless COD orders before they reach the courier, sets the rules for who may pay on delivery, and keeps your customers informed after.

Made for stores where cash on delivery is common: Pakistan, Bangladesh, India, Nepal, Sri Lanka, the UAE, Saudi Arabia and Egypt – and useful for any store that offers COD. Everything runs on your own site: no account, no API keys, no monthly fee.

= Dashboard =

* How many COD orders came in, how many customers **confirmed**, how many were **stopped before shipping**, and your **return rate** for the last 30 days.
* **Money saved**: the stopped orders × what a returned parcel costs you.
* Orders waiting right now, and how many have waited for more than a day.
* A chart of COD orders and confirmations per day.

= One-tap order confirmation =

* New cash on delivery orders wait in **"Awaiting confirmation"** instead of "Processing".
* The customer confirms with one tap on the thank-you page, in the email Tasdora sends, or with your WhatsApp message.
* Optional **"Confirm on WhatsApp"** button that opens a chat with your shop.
* **"Ask on WhatsApp"** next to each waiting order: WhatsApp opens with your message, the customer's name, order and confirmation link ready. You press send. No WhatsApp API or paid account needed. Write the message in any language – Roman Urdu, Bangla, Hindi, Arabic.
* **Confirm many orders at once** with the "Confirm (Tasdora)" bulk action, or one by one after a phone call.
* Unconfirmed orders are **cancelled automatically** after the hours you choose, and the stock comes back.

= Risk score for every COD order =

Each cash on delivery order gets a score from 0 to 100 with the reasons, shown in the order list and on the order screen:

* parcels the customer returned or orders they cancelled before – and orders they accepted, which lower the score,
* a made-up looking name or address ("test", "asdf", "aaaa"), a very short address or one without a house number,
* a throwaway email address,
* several orders from one number in a day, a large first order, a number that is not a mobile number.

High-risk customers can always be asked to confirm, whatever the order amount.

= Fake order protection =

* **Valid mobile numbers only**, for the countries you choose. Every way of typing a number is understood: 0300 1234567, +92 300 1234567, 01712-345678, 050 123 4567…
* **Customer check** in the order list: earlier orders, delivered and returned – found by phone number, however it was typed.
* Customers who **returned** too many parcels can be flagged, lose cash on delivery (must pay in advance), or be blocked.
* **Daily limit** of orders per phone number.
* **Block** phone numbers and email addresses, also with one click from an order.

= COD fee and rules =

* **Cash on delivery fee**: a fixed amount or a percentage, with its own name, and no fee above an amount you choose. Works with the classic and the block checkout.
* **Lowest and highest amount** for cash on delivery.
* **Delivery area**: COD only in – or everywhere except – the provinces, cities and postcodes you choose (wildcards like 750* and ranges like 44000...44999 work).
* **Delivery method**: COD only with, or not with, chosen shipping methods.
* **No COD** for chosen product categories or customer roles (for example guests).

When a rule says no, cash on delivery is hidden at checkout and the customer sees why.

= Courier tracking =

* Choose the courier and enter the tracking number on each order. Ready-made courier lists for Pakistan (TCS, Leopards, PostEx, Trax, M&P, Call Courier, BlueEX, Swyft, Pakistan Post), Bangladesh, India, the UAE, Saudi Arabia and Egypt – or add your own.
* **Import tracking numbers from a CSV file**: order number, courier, tracking number – up to 500 orders at once, marked as shipped if you like.
* **"Mark as shipped"** sends the customer an email with the courier, the number and a tracking link.
* **"Send tracking on WhatsApp"** on shipped orders, with your own message.
* Tracking shows in the customer's account and in WooCommerce emails.
* A **tracking page** for your site with the `[tasdora_tracking]` shortcode: customers enter their order number and phone number.

= New order statuses =

"Awaiting confirmation", "Shipped" and "Returned". Mark refused parcels as "Returned": the stock comes back and the customer's record is updated.

= Works with =

* The classic checkout and the block checkout.
* WooCommerce High-Performance Order Storage (HPOS) and the classic order storage.
* Any theme. The emails can be edited under WooCommerce → Settings → Emails.

= For developers =

Filters: `tasdora_risk` (change the score), `tasdora_cod_rules` (your own COD rules), `tasdora_import_order_id` (match custom order numbers in the import).

= Privacy =

Tasdora stores nothing new about customers: it reads the phone number, email and address of their orders. The dashboard keeps daily totals only (no names or numbers). It makes no requests to other servers. WhatsApp opens only when you or your customer click a WhatsApp button.

== Installation ==

1. Install and activate Tasdora (WooCommerce must be active).
2. Go to **WooCommerce → Tasdora**. The dashboard shows what is left to set up.
3. In **Confirmation**, add your WhatsApp number if you want the WhatsApp buttons. In **Fake order protection**, choose the countries whose mobile numbers are checked.
4. Optional: set a COD fee and rules, and create a page with the `[tasdora_tracking]` shortcode for parcel tracking.

== Frequently Asked Questions ==

= Does it send WhatsApp messages automatically? =

No. Sending WhatsApp messages automatically needs a paid WhatsApp Business API account. Tasdora opens WhatsApp with the message ready, and you press send. Most customers confirm with the one-tap link anyway.

= What happens to stock while an order waits for confirmation? =

The stock is reserved, like for a processing order. If the order is cancelled – by the customer, by you or automatically – the stock comes back.

= Which orders need confirmation? =

Cash on delivery orders. You can limit it to orders above an amount; high-risk customers can still be asked every time. Paid orders are never held.

= How is the risk score worked out? =

From the customer's earlier orders on your store (by phone number), how the name, address and email look, and how many orders the number placed today. The reasons are listed on the order. Nothing is sent to another service.

= How does Tasdora recognize a customer? =

By phone number. 0300 1234567, 03001234567, +92 300 1234567 and 923001234567 are the same customer. Orders from before you installed Tasdora are found too.

= Which countries are supported? =

Mobile numbers are checked for Pakistan, Bangladesh, India, Nepal, Sri Lanka, the UAE, Saudi Arabia and Egypt. Customers from other countries can order normally; their numbers are simply not checked.

= Is the COD fee shown before the customer orders? =

Yes. The totals update as soon as the customer chooses cash on delivery, in the classic and the block checkout.

= Does Tasdora book parcels with the courier? =

Not yet. Book in the courier's portal, then import the tracking numbers from the file the portal gives you, or enter them on the order. Booking through the courier's own system needs a merchant account and API keys from each courier.

= Why does the tracking link open the courier's home page? =

Most couriers do not publish a tracking address that includes the number. Customers open the page and enter the number shown in the email. If your courier has such an address, add {number} to it in the courier list, and the link goes straight to the parcel.

= What happens when I delete the plugin? =

Your orders keep their notes and tracking numbers. Orders still in Tasdora's statuses keep them too; change them to a WooCommerce status before you delete the plugin. Switch on "Also delete the settings" to remove the settings and the dashboard counts.

== Screenshots ==

1. The dashboard: confirmations, stopped orders, return rate and money saved.
2. Orders with the risk score, the customer check and "Ask on WhatsApp".
3. The Tasdora box on an order: confirm, risk reasons, courier tracking and WhatsApp.
4. The confirmation box on the thank-you page.
5. COD fee and rules.
6. Importing tracking numbers from a CSV file.
7. The order tracking page for customers ([tasdora_tracking] shortcode).

== Changelog ==

= 1.0.1 =
* New name: the plugin is now called Tasdora (slug, text domain and prefixes changed).
* Admin notices now show only where they belong: action results on the order screens, and the WooCommerce notice on the Plugins screen.

= 1.0.0 =
* First release: dashboard, COD order confirmation (link, email, WhatsApp, bulk), automatic cancellation, risk score, fake order protection for eight countries, COD fee and rules, customer check by phone, courier tracking with CSV import, "Shipped" email and WhatsApp, tracking page and three order statuses.

== Upgrade Notice ==

= 1.0.1 =
The plugin has a new name, Tasdora, and shows fewer admin notices.

= 1.0.0 =
First release.
