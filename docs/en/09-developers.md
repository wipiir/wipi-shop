# Developer guide

## Actions
| Hook | Arguments |
|---|---|
| `wipishop_order_created` | order ID |
| `wipishop_order_status` | ID, old status, new status, note |
| `wipishop_payment_complete` | order ID |
| `wipishop_wallet_changed` | user ID, amount, balance, type |

## Filters
| Hook | Purpose |
|---|---|
| `wipishop_gateways` | Add or remove payment methods (array of ID ⇒ title) |
| `wipishop_gateway_process` | Process a custom gateway; return an array with `ok` and `redirect` |
| `wipishop_shipping_cost` | Change the shipping cost (arguments: cost, cart lines, state) |
| `wipishop_send_sms` | Send SMS through your own service; return `true` |
| `wipishop_cap` | Capability for admin screens (default `manage_options`) |
| `wipishop_gateway_unit` | `toman` or `rial` |

## Example: custom gateway
```php
add_filter('wipishop_gateways', function ($g) { $g['my'] = 'My gateway'; return $g; });
add_filter('wipishop_gateway_process', function ($res, $order, $gateway) {
    if ('my' !== $gateway) { return $res; }
    return ['ok' => true, 'redirect' => $gateway_url];
}, 10, 3);
// After the payment is verified: WIPIShop_Orders::payment_complete($order_id, $ref, 'my');
```

## Data
Tables use the `wipishop_` prefix: orders, order_items, wallet, tickets, ticket_msgs, notifs, coupons, reviews. Products are the `wipishop_product` post type with the `wipishop_cat` taxonomy.


## Add-ons (core)
See [19-core-addons-pro.md](19-core-addons-pro.md): constants, hooks and how to write an add-on (main file defining `WIPISHOP_ADDON_*`, load classes on `plugins_loaded` priority 5, initialise on `wipishop_booted`).
