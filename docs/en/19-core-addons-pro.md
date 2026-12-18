# Core, add-ons and Pro

WIPI Shop is split into three layers:

| Layer | Includes |
|---|---|
| **Free core** (this plugin) | Products (simple and variable), cart, checkout with customisable fields, **orders**, a simple account panel (orders, downloads, my account), coupons, shipping zones and tax, **one theme** (Luxe) and the **ZarinPal and Zibal** gateways (plus card-to-card and cash on delivery) |
| **Add-ons** | Every other feature, installed and activated separately |
| **Pro edition** | All add-ons and full support in one package |

## Add-ons

| Add-on | Plugin folder | What it adds |
|---|---|---|
| Extra Payment Gateways | `wipi-shop-gateways` | IDPay, PayPing, NextPay, Pay.ir, Vandar and direct Saman / Mellat / Parsian bank gateways. |
| Design Themes | `wipi-shop-themes` | Ink, Block and Pop themes for the WIPI Shop storefront, account panel, e-mails and invoices. |
| Page Builder | `wipi-shop-builder` | WIPI Builder: drag-and-drop layouts for the shop, product, cart, checkout and account pages, a menu builder and Gutenberg blocks. |
| Wallet | `wipi-shop-wallet` | Customer balance, online top-up, paying orders from the wallet, sign-up bonus and a transaction ledger. |
| Support Tickets | `wipi-shop-tickets` | A support desk with departments, priorities, attachments, auto-close and reply notifications. |
| Wishlist | `wipi-shop-wishlist` | A heart button on product cards and a "Wishlist" section in the WIPI Shop account panel. |
| Reviews & Ratings | `wipi-shop-reviews` | Product reviews and star ratings, moderation and buyers-only reviews. |
| E-mail & Notifications | `wipi-shop-email` | Order, welcome and ticket e-mails plus in-panel notifications. |
| SMS | `wipi-shop-sms` | Kavenegar, Melipayamak and SMS.ir: login codes, order status messages and automatic texts. |
| Custom Login & Sign-up | `wipi-shop-login` | A branded login and sign-up page, SMS-code and Google sign-in, attempt limits and password policy. |
| Invoices | `wipi-shop-invoice` | Printable invoices for every order with a customizable look. |
| Store Controls | `wipi-shop-extras` | Store open/closed switch, advanced shipping fees, cart and order rules, SEO output and settings backup. |
| Stats & Reports | `wipi-shop-insights` | Sales charts, best sellers and revenue reports in the WIPI Shop dashboard. |

## Installing an add-on
1. Install and activate the core plugin (`wipi-shop`).
2. Upload the add-on zip under Plugins → Add New → Upload Plugin and activate it. An add-on needs the core; without it you only get a notice instead of an error.
3. Shop → Add-ons shows the state of every add-on in one place.

Without an add-on its tabs and menus are hidden, and a hint such as "Want more payment gateways? Get the add-on or upgrade to Pro" is shown where the feature would be (gateways, appearance, general settings, orders …).

## Upgrading to Pro
Pro is the complete package. When you install Pro, **deactivate the separate add-ons**: Pro already contains them, and an add-on with the same name steps aside automatically if its feature was already loaded by Pro.
Your data (orders, users, settings) stays compatible in every case; database tables are created when the core is activated, so installing or removing an add-on never deletes data.

## Technical notes
- The core runs cleanly with no add-ons: classes of missing add-ons are replaced by neutral stand-ins (`includes/compat`).
- Check for an add-on with the constant `WIPISHOP_ADDON_<NAME>` or `WIPIShop_Addons::has('wallet')`.
- Add-on hooks: `wipishop_booted`, `wipishop_account_core_menu`, `wipishop_account_section`, `wipishop_account_action`, `wipishop_online_gateways`, `wipishop_gateway_request`, `wipishop_gateway_verify`, `wipishop_gateway_go`, `wipishop_addon_active`.
- Each add-on ships its own `languages` folder (Persian is the source language; English and Arabic included).
