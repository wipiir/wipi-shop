# راهنمای توسعه‌دهنده

## اکشن‌ها
| هوک | آرگومان‌ها |
|---|---|
| `wipishop_order_created` | شناسهٔ سفارش |
| `wipishop_order_status` | شناسه، وضعیت قبلی، وضعیت تازه، یادداشت |
| `wipishop_payment_complete` | شناسهٔ سفارش |
| `wipishop_wallet_changed` | شناسهٔ کاربر، مبلغ، مانده، نوع |

## فیلترها
| هوک | کار |
|---|---|
| `wipishop_gateways` | افزودن یا حذف روش پرداخت (آرایهٔ شناسه ⇒ عنوان) |
| `wipishop_gateway_process` | پردازش درگاه سفارشی؛ آرایهٔ `ok` و `redirect` برگردانید |
| `wipishop_shipping_cost` | تغییر هزینهٔ ارسال (آرگومان‌ها: هزینه، سطرهای سبد، استان) |
| `wipishop_send_sms` | ارسال پیامک با سرویس دلخواه؛ `true` برگردانید |
| `wipishop_cap` | سطح دسترسی صفحه‌های مدیریت (پیش‌فرض `manage_options`) |
| `wipishop_gateway_unit` | `toman` یا `rial` |

## نمونه: درگاه سفارشی
```php
add_filter('wipishop_gateways', function ($g) { $g['my'] = 'درگاه من'; return $g; });
add_filter('wipishop_gateway_process', function ($res, $order, $gateway) {
    if ('my' !== $gateway) { return $res; }
    return ['ok' => true, 'redirect' => $gateway_url];
}, 10, 3);
// پس از تأیید پرداخت: WIPIShop_Orders::payment_complete($order_id, $ref, 'my');
```

## داده‌ها
جدول‌ها با پیشوند `wipishop_`: orders، order_items، wallet، tickets، ticket_msgs، notifs، coupons، reviews. محصولات نوع نوشتهٔ `wipishop_product` با دسته‌بندی `wipishop_cat` هستند.


## افزودنی‌ها (هسته)
نگاه کنید به [19-core-addons-pro.md](19-core-addons-pro.md): ثابت‌ها، هوک‌ها و نحوهٔ نوشتن یک افزودنی (فایل اصلی با ثابت `WIPISHOP_ADDON_*`، بارگذاری کلاس‌ها روی `plugins_loaded` با اولویت ۵ و راه‌اندازی روی `wipishop_booted`).
