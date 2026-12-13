=== Treuemoment ===
Contributors: iybartec
Tags: loyalty, stamp card, woocommerce, rewards, treueprogramm
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Digital stamp card by Treuemoment for WooCommerce: a stamp link in the order email and on the thank-you page, refunds handled automatically.

== Description ==

For shops with an account at Treuemoment (https://treuemoment.de), a digital loyalty stamp card service for businesses in Germany. After every paid order the customer gets a link "Stempel abholen" (collect your stamp). It adds a stamp to their digital stamp card, which also works in Apple Wallet and Google Wallet. Full cards earn the reward the shop sets in Treuemoment, for example a discount code for the shop.

* Link in the order email (once paid) and on the thank-you page
* Refund or cancellation: the stamp is taken back automatically (partial refunds only if the shop enables this in Treuemoment)
* The link is calculated inside the shop. If Treuemoment is unreachable, the shop keeps working normally
* No customer data is sent to Treuemoment: no names, email addresses, addresses, cart contents or prices. Only the order ID and technical data (refund status, public shop ID, access key, signature) are sent, see External services

The plugin is free. It needs an active Treuemoment account, which is a paid service. No plugin features are locked.

= Deutsch =

Für Läden mit einem Konto bei Treuemoment. Nach jeder bezahlten Bestellung bekommt der Kunde einen Link „Stempel abholen“. Damit landet ein Stempel auf seiner digitalen Stempelkarte (auch in Apple Wallet und Google Wallet). Volle Karten bringen die Belohnung, die der Laden in Treuemoment festlegt. Bei Storno oder Rückgabe geht der Stempel automatisch zurück. An Treuemoment gehen keine Kundendaten, nur die Bestell-ID und technische Angaben (Erstattungsart, öffentliche Shop-ID, Zugangsschlüssel, Signatur), siehe External services. Anleitung: https://treuemoment.de/hilfe.html

== External services ==

This plugin connects to Treuemoment (https://treuemoment.de), operated by iyBarTec, Germany. It is needed to put stamps on the customer's digital stamp card and to take them back after a refund.

* When the shop owner clicks "Verbindung testen" (test connection) in WooCommerce > Treuemoment: the current date, a signature and the access key are sent to treuemoment.de.
* When a paid order is refunded or cancelled: the order ID, whether it was a partial refund, the shop's public ID and an access key are sent to treuemoment.de.
* The stamp link itself is calculated locally. The customer opens it on treuemoment.de only when they click it.

No names, email addresses, addresses, cart contents or prices are sent.

Terms of service: https://treuemoment.de/agb.html
Privacy policy: https://treuemoment.de/datenschutz.html

== Installation ==

1. In Treuemoment: Onlineshop > "Zugangsdaten erstellen" > copy the setup code.
2. In WordPress: Plugins > Add New > search "Treuemoment" (or upload the zip) > Activate.
3. WooCommerce > Treuemoment > paste the setup code > Save > "Verbindung testen".
4. Place a test order and paste the link in Treuemoment under "Test-Link prüfen".

== Frequently Asked Questions ==

= Do I need a Treuemoment account? =

Yes. The plugin only connects your shop to your Treuemoment stamp card. Registration is on https://treuemoment.de (businesses in Germany only).

= What happens if Treuemoment is offline? =

Your shop keeps working. The link is calculated in your shop. Refund messages are retried automatically.

= What is removed when I delete the plugin? =

Its settings with all keys, scheduled retries and its own order notes. Nothing is left behind.

== Changelog ==

= 1.1.3 =
* Description now lists exactly the data sent to Treuemoment (same as External services).

= 1.1.2 =
* Readme in English and German, documentation of the external service. Tested with WordPress 7.2.

= 1.1.1 =
* Beim Löschen des Plugins werden auch geplante Wiederholungen und die eigenen Bestell-Notizen entfernt.

= 1.1.0 =
* Teil-Erstattungen werden gemeldet. Ob der Stempel dann zurückgeht, stellt der Laden in Treuemoment ein.

= 1.0.0 =
* Erste Fassung.
