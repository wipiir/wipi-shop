# WIPI Shop (Core)

The free core of WIPI Shop — a fast, standalone online shop for WordPress, no WooCommerce needed.

Website: [wipi.ir](https://wipi.ir)

**Version:** 1.2.0 · **Requires:** WordPress 6.0+, PHP 8.1+ (mbstring)

## What the free core includes
- Simple and variable **products**, stock, gallery, categories and protected digital downloads.
- **Cart**, coupons and **checkout** with customisable fields (physical, digital or mixed shop).
- **Orders**: statuses, notes, tracking code, stock handling, admin order screen.
- A simple **customer account** (dashboard, orders, downloads, profile).
- Shipping zones and tax.
- **One theme** (Luxe) with editable colours, light / dark / auto mode.
- **ZarinPal and Zibal** gateways, card-to-card and cash on delivery.
- Persian, English and Arabic translations and documentation.

## Add-ons (separate plugins)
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

All add-ons, with descriptions and prices: <https://wipi.ir/addons/>.
Everything above, together and fully supported, is the **Pro** edition: <https://wipi.ir/pro/>.
Shop → Add-ons inside WordPress lists them and shows what is installed.

## Documentation
`docs/en` (and `docs/fa`). Start with *19-core-addons-pro.md*.

## Changelog
**1.2.0 — Migrate from WooCommerce**
* New: Shop → Migrate from WooCommerce. Moves categories, products (simple, variable, downloadable), coupons, reviews and orders (including HPOS) from this site's WooCommerce data in safe, repeatable batches, with a no-write preview and automatic price-unit conversion.
* New: import WooCommerce Blueprint settings (currency, tax, shipping zones, payment methods) after a side-by-side review.
* New docs: `docs/en/20-migrate-woocommerce.md` and `docs/fa/20-migrate-woocommerce.md`; Persian, English and Arabic translations.

**1.1.3 — Locked Pro previews**
* Pro sections show as blurred, non-working previews inside the free core (extra gateways, SMS, e-mail, tickets, wallet, themes…) with buttons to get the add-on or upgrade to Pro; locked menu entries for Wallet, Tickets, Reviews, Stats.

**1.1.2 — Link fixes**
* Pro opens `https://wipi.ir/pro/`; every add-on opens its own page under `https://wipi.ir/addons/`.
* Shop → Add-ons: new "See all add-ons" button.
* Settings → Appearance: the page-builder button no longer points to a missing page when that add-on is not installed.

**1.1.1 — Core edition**
* The plugin is now the free core. Wallet, tickets, wishlist, reviews, e-mail, SMS, custom login, invoices, store controls, stats, extra themes, extra gateways and the page builder moved to separate add-ons.
* New Shop → Add-ons screen and upgrade hints where a feature is missing.
