# Installation and updating

## Requirements
- WordPress 6.0 or higher
- PHP 8.1 or higher with the mbstring extension
- Recommended PHP memory: 128 MB or more
- No WooCommerce or any other plugin is required, and it does not conflict with them.

## Install
1. Go to Plugins → Add New → Upload Plugin, upload the zip and activate.
2. On activation five pages are created: Shop, Cart, Checkout, My account, Sign in and register.
3. The quick setup opens; set the shop type, colours and a payment method in four steps (later under Shop → Setup).
4. If product URLs return a 404, save Settings → Permalinks once.

## Update
1. Back up your site.
2. Deactivate the old plugin (do not delete it).
3. Upload the new zip from Plugins → Add New and choose "Replace current with uploaded".
4. Activate it. Database tables are upgraded automatically when needed.
5. Uploaded files of digital products stay in `uploads/wipishop-protected` and are never removed.

## Uninstall
By default nothing is deleted when you remove the plugin. For a full clean-up, turn on "Delete all data" in the Sign-in and support tab before removing it.
