# Migrate from WooCommerce

Under **Shop → Migrate from WooCommerce** you can move a WooCommerce store to WIPI Shop. The screen has two sources:

1. **From this site's WooCommerce** — data is read directly from this site's database (even if WooCommerce is inactive or removed but its tables remain). Nothing in WooCommerce is changed.
2. **From a Blueprint file** — carries store *settings* only (currency, tax, shipping, payment methods).

> A WooCommerce Blueprint holds no products, orders or customers. Use the “From this site's WooCommerce” tab for those.

## What is migrated

| Item | Details |
|---|---|
| Categories | With parent/child structure and slugs |
| Products | Simple, variable (attributes and combinations), downloadable, regular and sale price, stock, weight, SKU, attributes, featured image and gallery |
| Coupons | Percent and fixed amount, minimum spend, usage limit, times used, expiry date |
| Reviews | Rated reviews (with approved/pending status and “verified buyer”) |
| Orders | Customer, items, amounts, status, payment method and transaction ID, dates and billing address. Orders stored in HPOS tables are supported too |

## Steps

1. Click **Preview**. Everything is read and counted but nothing is saved; read the warnings.
2. Under “What should be migrated?” choose what you want.
3. Check **Price unit conversion**. “Automatic” compares the WooCommerce currency (rial, toman, …) with this shop's unit (Settings → Payments). If the WooCommerce currency is unknown, prices are migrated unchanged; pick a factor manually in that case.
4. Optionally keep **WooCommerce order numbers** (only when that number is free in WIPI Shop).
5. Click **Start migration** and keep the page open until it finishes. Work is done in small batches so it also completes on weak hosting.

**Running again is safe:** products, orders and coupons that were already migrated are not created again, so if a run is interrupted just run it again.

## Mappings and limits

- **Order status:** pending, on-hold, processing, completed, cancelled, refunded, failed and shipped map one-to-one. Custom statuses go to the closest status (and are listed in the final report), otherwise “on hold”.
- **Order payment gateway:** ZarinPal, Zibal, IDPay, PayPing, NextPay, Pay.ir, Vandar, Saman, Mellat, Parsian, bank transfer/cheque, cash on delivery and wallet are recognised; any other is stored without a gateway and the original payment method is kept in the order's admin note.
- **Province:** WooCommerce state codes (e.g. `THR`) become the Persian province name.
- **Weight:** converted to grams.
- **Variable products:** without a valid combination they are migrated as simple products. More than 300 combinations are truncated.
- **Grouped and external products:** they have no price or buy link; they are migrated as simple products (as drafts when no price).
- **Products without a price:** become drafts.
- **Downloadable files:** WIPI Shop supports one file per product, so only the first is migrated. Files in this site's uploads folder are copied to the protected folder; others are stored as a URL.
- **Images:** files are not uploaded again; the same media-library attachments are used.
- **Coupons:** “per-product discount” becomes a whole-cart discount; product/category restrictions and “individual use” do not exist in WIPI Shop and are ignored; a coupon without a discount amount (e.g. free shipping only) is not migrated. All of this is reported as warnings.
- **Reviews:** only rated reviews are migrated. A second review by the same user for one product is skipped. Displaying reviews requires the Reviews add-on or Pro.

## Blueprint tab

1. In WooCommerce export **Settings → Advanced → Blueprint** (a JSON file, 5 MB max).
2. Upload it in the “From a Blueprint file” tab. The file is not stored.
3. Review the “Now / After applying” table, tick what you want and click **Apply**.

Supported: currency and price format (symbol position, thousand separator, decimals), tax, on/off and titles of payment methods, shipping zones and their costs. Gateway merchant IDs and keys are not in a Blueprint; enter them under Settings → Payments. The current shipping zones are **replaced** by the file's list; check the values before applying. Plugins and themes listed in the file are not installed.

## Before you start

- Take a **database backup**.
- Run the **Preview** first and read the warnings.
- Product permalinks differ between WooCommerce and WIPI Shop; set up redirects if needed.

## Developers

Class `WIPIShop_Migrate` in `includes/admin/class-wipishop-migrate.php`. Every migrated product carries the `_ws_wc_id` meta (the WooCommerce ID); category and order mappings live in the `wipishop_migrate_map` option and the last run date in `wipishop_migrate_last`. Both options are removed by the “Delete data on uninstall” setting. Each run is also logged in Activity.
