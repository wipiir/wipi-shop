# Troubleshooting and FAQ

**A product page shows 404.** Save Settings → Permalinks once without changing anything.

**Cart or sign-in says "session expired" after a few hours.** Exclude the Cart, Checkout, My account and Sign-in pages from page caching; they contain a security nonce.

**Downloads do not work.** The order must be Processing, Shipped or Completed, the download limit must not be used up, and the customer must own the order. If the file is missing on the server, upload it again.

**The online gateway does not return to the site.** The site must be reachable over HTTPS and the merchant code must be correct. Use a sandbox merchant code in test mode.

**Emails do not arrive.** WordPress must be able to send email; set up SMTP.

**Does it conflict with WooCommerce?** No; tables, post types and URLs are separate.

**Is there a time limit or trial?** No. Access to the purchased version is permanent.

**How do I move from WooCommerce to WIPI Shop?** Use “Shop → Migrate from WooCommerce”; guide: [20-migrate-woocommerce.md](20-migrate-woocommerce.md). Back up the database first and run the Preview before you start.
