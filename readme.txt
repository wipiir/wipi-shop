=== WIPI Shop (Core) ===
Contributors: wipi
Tags: shop, store, orders, digital products, zarinpal
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.2.0

The free core of WIPI Shop: products, cart, checkout, orders, a simple account panel, one theme and the ZarinPal and Zibal gateways. More features are separate add-ons.

== Description ==

WIPI Shop does not depend on WooCommerce. Website: https://wipi.ir

Free core:

* Simple and variable products, stock, gallery, categories, protected digital downloads.
* Cart, coupons and checkout with customisable fields (physical, digital or mixed).
* Orders with statuses, notes, tracking code and a full admin order screen.
* A simple customer account: dashboard, orders, downloads, profile.
* Shipping zones and tax.
* One theme with editable colours; light, dark or auto mode; RTL ready.
* ZarinPal and Zibal gateways, card to card and cash on delivery.
* Persian, English and Arabic translations and documentation.
* Migration from WooCommerce: products, categories, coupons, reviews, orders and store settings.

Optional add-ons (separate plugins, see Shop → Add-ons):

- **Extra Payment Gateways** (`wipi-shop-gateways`) — IDPay, PayPing, NextPay, Pay.ir, Vandar and direct Saman / Mellat / Parsian bank gateways.
- **Design Themes** (`wipi-shop-themes`) — Ink, Block and Pop themes for the WIPI Shop storefront, account panel, e-mails and invoices.
- **Page Builder** (`wipi-shop-builder`) — WIPI Builder: drag-and-drop layouts for the shop, product, cart, checkout and account pages, a menu builder and Gutenberg blocks.
- **Wallet** (`wipi-shop-wallet`) — Customer balance, online top-up, paying orders from the wallet, sign-up bonus and a transaction ledger.
- **Support Tickets** (`wipi-shop-tickets`) — A support desk with departments, priorities, attachments, auto-close and reply notifications.
- **Wishlist** (`wipi-shop-wishlist`) — A heart button on product cards and a "Wishlist" section in the WIPI Shop account panel.
- **Reviews & Ratings** (`wipi-shop-reviews`) — Product reviews and star ratings, moderation and buyers-only reviews.
- **E-mail & Notifications** (`wipi-shop-email`) — Order, welcome and ticket e-mails plus in-panel notifications.
- **SMS** (`wipi-shop-sms`) — Kavenegar, Melipayamak and SMS.ir: login codes, order status messages and automatic texts.
- **Custom Login & Sign-up** (`wipi-shop-login`) — A branded login and sign-up page, SMS-code and Google sign-in, attempt limits and password policy.
- **Invoices** (`wipi-shop-invoice`) — Printable invoices for every order with a customizable look.
- **Store Controls** (`wipi-shop-extras`) — Store open/closed switch, advanced shipping fees, cart and order rules, SEO output and settings backup.
- **Stats & Reports** (`wipi-shop-insights`) — Sales charts, best sellers and revenue reports in the WIPI Shop dashboard.

All add-ons, with descriptions and prices: https://wipi.ir/addons/
Want everything in one package? Get WIPI Shop Pro: https://wipi.ir/pro/

== Installation ==

1. Upload the zip from Plugins → Add New → Upload Plugin and activate it.
2. Open Shop → Settings, choose the shop type, colours and a payment method.
3. Add products from Shop → Products.
4. Optional: install any add-on the same way. Add-ons require this core plugin.

== Changelog ==

= 1.2.0 =
* New: Shop → Migrate from WooCommerce. Moves categories, products (simple, variable, downloadable), coupons, reviews and orders (including HPOS) from this site's WooCommerce data in safe, repeatable batches, with a no-write preview and automatic price-unit conversion.
* New: import WooCommerce Blueprint settings (currency, tax, shipping zones, payment methods) after a side-by-side review.
* New docs: `docs/en/20-migrate-woocommerce.md` and `docs/fa/20-migrate-woocommerce.md`; Persian, English and Arabic translations.

= 1.1.3 =
* Pro sections are now visible in the free core as blurred, non-working previews (e.g. extra payment gateways in Settings → Payments, SMS, e-mail, tickets, wallet, themes) with a button to get the add-on or upgrade to Pro. Locked menu entries for Wallet, Tickets, Reviews and Stats.

= 1.1.2 =
* Fixed links: Pro now opens https://wipi.ir/pro/, every add-on opens its own page under https://wipi.ir/addons/.
* Shop → Add-ons: new "See all add-ons" button.
* Settings → Appearance: the "Open page builder" button no longer leads to a missing page when the Page Builder add-on is not installed; it now links to the add-on.

= 1.1.1 =
* Free core edition. Optional features moved to separate add-on plugins.
* New Shop → Add-ons screen and upgrade hints.
