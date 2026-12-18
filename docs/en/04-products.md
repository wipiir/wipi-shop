# Products

Under Shop → Products each product supports:

- **Price and sale price**, with the discount percentage shown on the card
- **Product type** (physical or digital; in mixed mode)
- **SKU** and a custom **badge** on the card
- **Stock management**: reduced when an order is paid and restored on cancellation or refund
- **Sold individually**: one unit per order
- **Image gallery** next to the featured image
- **Variable products** (colour, size …) with a price and stock per combination
- **Reviews and ratings**
- **Tax exemption**
- **Attributes and specifications** shown as a table
- **Categories**
- **Wishlist** for signed-in customers

## Digital products
Upload the file straight into the protected folder or give an external file URL. Only the owner of a paid order can download, through a temporary link. The download limit can be set per product or as a default.

> On Nginx the `.htaccess` file in the protected folder has no effect; block direct access to `uploads/wipishop-protected/` in your server configuration.
