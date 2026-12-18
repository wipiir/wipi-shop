<?php
defined('ABSPATH') || exit;

/**
 * Settings: defaults, schema (drives the admin form), sanitising and the checkout field list.
 */
final class WIPIShop_Settings
{
    const OPT        = 'wipishop_settings';
    const OPT_FIELDS = 'wipishop_fields';

    private static $cache = null;

    public static function defaults(): array
    {
        return (array) apply_filters('wipishop_defaults', self::base_defaults());
    }

    public static function base_defaults(): array
    {
        return [
            'general'  => [
                'store_mode'            => 'mixed',
                'currency'              => wipishop_t('تومان'),
                'currency_pos'          => 'after',
                'thousand_sep'          => ',',
                'decimals'              => 0,
                'persian_digits'        => 1,
                'calendar'              => 'jalali',
                'per_page'              => 12,
                'columns'               => 4,
                'floating_cart'         => 1,
                'account_layout'        => 'app',
                'auto_complete_digital' => 1,
                'download_limit'        => 0,
                'topup_min'             => 10000,
                'topup_max'             => 50000000,
            ],
            'brand'    => array_merge([
                'name'         => wipishop_t('فروشگاه'),
                'logo_url'     => '',
                'primary'      => '#0B7A4F',
                'primary_dark' => '#08603D',
                'primary_soft' => '#E6F2EC',
                'bg'           => '#F5F6F4',
                'surface'      => '#FFFFFF',
                'text'         => '#14201B',
                'text_second'  => '#3A4842',
                'muted'        => '#5F6D66',
                'muted_2'      => '#94A09A',
                'border'       => '#E1E6E3',
                'border_2'     => '#C9D1CD',
                'success'      => '#1F8A5B',
                'warning'      => '#C98A12',
                'danger'       => '#C0392B',
                'font_family'  => '',
                'radius_sm'    => 6,
                'radius_md'    => 8,
                'radius_lg'    => 12,
                'border_w'     => 1,
                'shadow'       => 0,
                'btn_style'    => 'round',
                'sidebar'      => 'dark',
                'heading'      => 'normal',
                'font_size'    => 15,
                'h_scale'      => 100,
                'h_weight'     => 700,
                'container'    => 1200,
                'btn_size'     => 'md',
                'btn_upper'    => 0,
                'link_ul'      => 0,
                'card_ratio'   => '1/1',
                'card_hover'   => 'border',
                'cols_t'       => 3,
                'cols_m'       => 2,
                'theme'        => 'light',
                'footer_text'  => '',
                'admin_theme'  => 'light',
            ], WIPIShop_Design::default_brand()),
            'shipping' => [
                'flat'      => 30000,
                'free_over' => 0,
            ],
            'payments' => [
                'wallet_on'        => 1,
                'bank_on'          => 0,
                'bank_title'       => wipishop_t('کارت به کارت'),
                'bank_info'        => '',
                'cod_on'           => 0,
                'cod_title'        => wipishop_t('پرداخت در محل'),
                'zarinpal_on'      => 0,
                'zarinpal_title'   => wipishop_t('پرداخت آنلاین'),
                'zarinpal_merchant' => '',
                'zarinpal_sandbox' => 0,
                'zibal_on'         => 0,
                'zibal_title'      => wipishop_t('پرداخت آنلاین'),
                'zibal_merchant'   => '',
                'idpay_on'         => 0,
                'idpay_title'      => wipishop_t('پرداخت آنلاین'),
                'idpay_key'        => '',
                'idpay_sandbox'    => 0,
                'payping_on'       => 0,
                'payping_title'    => wipishop_t('پرداخت آنلاین'),
                'payping_token'    => '',
                'nextpay_on'       => 0,
                'nextpay_title'    => wipishop_t('پرداخت آنلاین'),
                'nextpay_key'      => '',
                'payir_on'         => 0,
                'payir_title'      => wipishop_t('پرداخت آنلاین'),
                'payir_key'        => '',
                'vandar_on'        => 0,
                'vandar_title'     => wipishop_t('پرداخت آنلاین'),
                'vandar_key'       => '',
                'saman_on'         => 0,
                'saman_title'      => wipishop_t('پرداخت آنلاین'),
                'saman_terminal'   => '',
                'mellat_on'        => 0,
                'mellat_title'     => wipishop_t('پرداخت آنلاین'),
                'mellat_terminal'  => '',
                'mellat_user'      => '',
                'mellat_pass'      => '',
                'parsian_on'       => 0,
                'parsian_title'    => wipishop_t('پرداخت آنلاین'),
                'parsian_pin'      => '',
                'gw_unit'          => 'toman',
            ],
            'tax'      => [
                'on'       => 0,
                'rate'     => 9,
                'included' => 0,
                'shipping' => 1,
            ],
            'reviews'  => [
                'enabled'     => 1,
                'moderate'    => 1,
                'buyers_only' => 0,
            ],
            'sms'      => [
                'enabled'       => 0,
                'provider'      => 'kavenegar',
                'api_key'       => '',
                'username'      => '',
                'password'      => '',
                'sender'        => '',
                'otp_login'     => 1,
                'otp_length'       => 6,
                'otp_expiry'       => 5,
                'otp_resend_delay' => 60,
                'otp_max_requests' => 5,
                'otp_max_attempts' => 5,
                'order_statuses'   => [ 'processing', 'shipped', 'completed', 'cancelled' ],
                'on_welcome'       => 0,
                'welcome_text'     => wipishop_t('به {site} خوش آمدید! حساب شما ساخته شد.'),
                'on_wallet'        => 0,
                'wallet_text'      => wipishop_t('{site}: {amount} به کیف پول شما اضافه شد. موجودی: {balance}'),
                'on_ticket'        => 0,
                'ticket_text'      => wipishop_t('{site}: پاسخ جدید در تیکت {ticket} ثبت شد.'),
                'notify_orders' => 0,
                'otp_text'      => wipishop_t('کد ورود شما به {site}: {code}'),
                'order_text'    => wipishop_t('{site}: وضعیت سفارش {order} شما «{status}» شد.'),
            ],
            'notify'   => [
                'email_user'  => 1,
                'email_admin' => 1,
                'admin_email' => '',
                'from_name'   => '',
                'from_email'  => '',
                'reply_to'    => '',
                'send_welcome' => 0,
                'welcome_subject' => wipishop_t('به {site} خوش آمدید'),
                'welcome_body'    => wipishop_t("سلام {name} عزیز،\nحساب شما در {site} ساخته شد. از خرید و همراهی شما سپاسگزاریم."),
                'ticket_email_admin_new'   => 1,
                'ticket_email_admin_reply' => 1,
                'ticket_email_user_reply'  => 1,
                'wallet_notify_credit' => 1,
                'wallet_notify_debit'  => 0,
            ],
            'login'    => [
                'title'           => wipishop_t('به فروشگاه خوش آمدید'),
                'subtitle'        => wipishop_t('وارد شوید یا حساب تازه بسازید.'),
                'side_text'       => wipishop_t('خرید سریع، پیگیری ساده و پشتیبانی همیشه کنار شما.'),
                'image_url'       => '',
                'allow_register'  => 1,
                'phone_required'  => 0,
                'override_wp'     => 0,
                'google_enabled'  => 0,
                'google_client_id' => '',
                'google_client_secret' => '',
                'login_redirect'  => '',
                'register_redirect' => '',
            ],
            'tickets'  => [
                'max_files'      => 3,
                'max_size'       => 5,
                'allowed_exts'   => 'jpg,jpeg,png,gif,webp,pdf,zip,doc,docx,txt',
                'rate_limit'     => 8,
                'max_open'       => 0,
                'allow_close'    => 1,
                'allow_reopen'   => 0,
                'auto_close_days' => 0,
                'departments' => wipishop_t('پشتیبانی فنی') . "\n" . wipishop_t('مالی') . "\n" . wipishop_t('فروش'),
            ],
            'security' => [
                'login_max'    => 10,
                'login_window' => 15,
                'register_max' => 6,
                'otp_ip_max'   => 12,
                'lost_max'     => 5,
                'pw_min'       => 8,
                'pw_number'    => 0,
                'pw_upper'     => 0,
                'pw_symbol'    => 0,
            ],
            'wallet'   => [
                'topup_presets'  => '100000,200000,500000,1000000',
                'welcome_bonus'  => 0,
                'per_page'       => 20,
            ],
            'orders'   => [
                'cancellable' => [ 'pending', 'onhold' ],
            ],
            'texts'    => [
                'empty_orders'    => wipishop_t('هنوز سفارشی ثبت نکرده‌اید.'),
                'empty_downloads' => wipishop_t('هنوز محصول مجازی نخریده‌اید.'),
                'empty_wallet'    => wipishop_t('هنوز تراکنشی ندارید.'),
                'empty_tickets'   => wipishop_t('هنوز تیکتی نفرستاده‌اید.'),
                'empty_notifs'    => wipishop_t('اعلانی ندارید.'),
                'empty_wishlist'  => wipishop_t('فهرست علاقه‌مندی‌ها خالی است.'),
            ],
            'advanced' => [
                'remove_data' => 0,
                'custom_css'  => '',
            ],
        ];
    }

    public static function all(): array
    {
        if (null !== self::$cache) {
            return self::$cache;
        }
        $saved = get_option(self::OPT, []);
        $saved = is_array($saved) ? $saved : [];
        $out   = [];
        foreach (self::defaults() as $group => $vals) {
            $out[ $group ] = isset($saved[ $group ]) && is_array($saved[ $group ]) ? array_merge($vals, $saved[ $group ]) : $vals;
        }
        if (isset($out['brand']) && is_array($out['brand'])) {
            // Design system: a shop that never chose a theme and still has one of the older default looks
            // moves to the default theme as a whole (colours and shapes). A shop with its own colours keeps them.
            $chosen = isset($saved['brand']) && is_array($saved['brand']) && isset($saved['brand']['preset']);
            if (! $chosen) {
                $fresh     = self::defaults()['brand'];
                $old_looks = [ '#0b7a4f', '#4e5c44', '#0aa0c0', '#089fbf' ];
                if (in_array(strtolower((string) ($out['brand']['primary'] ?? '')), $old_looks, true)) {
                    foreach (WIPIShop_Design::KEYS as $k) {
                        if (isset($fresh[ $k ])) {
                            $out['brand'][ $k ] = $fresh[ $k ];
                        }
                    }
                    $out['brand']['preset'] = $fresh['preset'];
                }
            }
        }
        self::$cache = $out;
        return $out;
    }

    public static function get(string $group, string $key, $default = null)
    {
        $all = self::all();
        return $all[ $group ][ $key ] ?? $default;
    }

    /** Merge "group.key" => value pairs into the saved settings. */
    public static function update(array $pairs): void
    {
        $saved = get_option(self::OPT, []);
        $saved = is_array($saved) ? $saved : [];
        foreach ($pairs as $path => $val) {
            list($g, $k) = explode('.', (string) $path, 2);
            $saved[ $g ][ $k ] = $val;
        }
        update_option(self::OPT, $saved, false);
        self::flush();
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** Effective store mode: physical | digital | mixed */
    public static function mode(): string
    {
        $m = (string) self::get('general', 'store_mode', 'mixed');
        return in_array($m, ['physical', 'digital', 'mixed'], true) ? $m : 'mixed';
    }

    /**
     * Form schema. Each field: [ 'group.key', type, label, hint, options ].
     */
    public static function schema(): array
    {
        return (array) apply_filters('wipishop_schema', self::base_schema());
    }

    public static function base_schema(): array
    {
        $t  = 'wipishop_t';
        $po = [];
        foreach (WIPIShop_Design::presets() as $pk => $pv) {
            $po[ $pk ] = $pv['name'] . ' — ' . $pv['mood'];
        }
        return [
            'general'  => [
                'title'  => $t('عمومی'),
                'fields' => [
                    [ '@group', 'group', $t('نوع فروشگاه'), $t(''), [] ],
                    [ 'general.store_mode', 'select', $t('نوع فروشگاه'), $t('«ترکیبی» یعنی هر محصول فیزیکی یا مجازی باشد و تسویه‌حساب خودکار فیلدهای غیرضروری را برمی‌دارد.'), [ 'mixed' => $t('ترکیبی'), 'physical' => $t('فقط فیزیکی'), 'digital' => $t('فقط مجازی (دانلودی)') ] ],
                    [ '@group', 'group', $t('نمایش مبلغ و تاریخ'), $t(''), [] ],
                    [ 'general.currency', 'text', $t('واحد پول'), '', [] ],
                    [ 'general.currency_pos', 'select', $t('جای واحد پول'), '', [ 'after' => $t('بعد از عدد'), 'before' => $t('قبل از عدد') ] ],
                    [ 'general.thousand_sep', 'text', $t('جداکنندهٔ هزارگان'), '', [] ],
                    [ 'general.decimals', 'number', $t('تعداد رقم اعشار'), '', [] ],
                    [ 'general.persian_digits', 'toggle', $t('نمایش ارقام فارسی'), '', [] ],
                    [ 'general.calendar', 'select', $t('تقویم'), '', [ 'jalali' => $t('شمسی'), 'gregorian' => $t('میلادی') ] ],
                    [ '@group', 'group', $t('فروشگاه و سبد خرید'), $t(''), [] ],
                    [ 'general.per_page', 'number', $t('تعداد محصول در هر صفحه'), '', [] ],
                    [ 'general.columns', 'select', $t('تعداد ستون فروشگاه'), '', [ '2' => '2', '3' => '3', '4' => '4', '5' => '5' ] ],
                    [ 'general.floating_cart', 'toggle', $t('دکمهٔ شناور سبد خرید'), '', [] ],
                    [ 'general.account_layout', 'select', $t('نمایش پنل کاربری'), $t('«تمام‌صفحه» قالب سایت را کنار می‌زند؛ «داخل برگه» پنل را درون محتوای برگه نشان می‌دهد.'), [ 'app' => $t('تمام‌صفحه'), 'embedded' => $t('داخل برگه') ] ],
                    [ '@group', 'group', $t('دانلود و کیف پول'), $t(''), [] ],
                    [ 'general.auto_complete_digital', 'toggle', $t('تکمیل خودکار سفارش مجازی پس از پرداخت'), '', [] ],
                    [ 'general.download_limit', 'number', $t('سقف پیش‌فرض دانلود'), $t('۰ یعنی نامحدود. محصول می‌تواند سقف جدا داشته باشد.'), [] ],
                    [ 'general.topup_min', 'number', $t('حداقل مبلغ شارژ کیف پول'), '', [] ],
                    [ 'general.topup_max', 'number', $t('حداکثر مبلغ شارژ کیف پول'), $t('۰ یعنی بدون سقف.'), [] ],
                ],
            ],
            'brand'    => [
                'title'  => $t('ظاهر و رنگ'),
                'fields' => [
                    [ '@group', 'group', $t('تم طراحی'), $t('هویت بصری همهٔ بخش‌ها: ویترین، پنل کاربری، پیشخوان، سازنده، ایمیل و فاکتور. با انتخاب هر تم، رنگ‌ها و شکل‌ها پر می‌شوند و بعد هرکدام را می‌توانید جداگانه تغییر دهید.'), [] ],
                    [ 'brand.preset', 'select', $t('تم'), '', $po ],
                    [ '@group', 'group', $t('هویت برند'), $t('نام و لوگوی فروشگاه.'), [] ],
                    [ 'brand.name', 'text', $t('نام فروشگاه'), '', [] ],
                    [ 'brand.logo_url', 'image', $t('لوگو'), '', [] ],
                    [ '@group', 'group', $t('رنگ‌ها'), $t('همین رنگ‌ها را زنده در «سازندهٔ صفحه‌ها ← ظاهر و رنگ» هم می‌توانید تغییر دهید.'), [] ],
                    [ 'brand.primary', 'color', $t('رنگ اصلی'), '', [] ],
                    [ 'brand.primary_dark', 'color', $t('رنگ اصلی تیره'), '', [] ],
                    [ 'brand.primary_soft', 'color', $t('رنگ اصلی روشن'), '', [] ],
                    [ 'brand.accent', 'color', $t('رنگ تأکیدی'), $t('نشان‌ها، برجسته‌سازی‌ها و جزئیات تزئینی.'), [] ],
                    [ 'brand.bg', 'color', $t('پس‌زمینه'), '', [] ],
                    [ 'brand.surface', 'color', $t('سطح کارت‌ها'), '', [] ],
                    [ 'brand.text', 'color', $t('رنگ متن'), '', [] ],
                    [ 'brand.text_second', 'color', $t('متن ثانویه'), '', [] ],
                    [ 'brand.muted', 'color', $t('متن کم‌رنگ'), '', [] ],
                    [ 'brand.muted_2', 'color', $t('متن بسیار کم‌رنگ'), '', [] ],
                    [ 'brand.border', 'color', $t('خط جداکننده'), '', [] ],
                    [ 'brand.border_2', 'color', $t('خط ورودی‌ها'), '', [] ],
                    [ 'brand.success', 'color', $t('رنگ موفقیت'), '', [] ],
                    [ 'brand.warning', 'color', $t('رنگ هشدار'), '', [] ],
                    [ 'brand.danger', 'color', $t('رنگ خطا'), '', [] ],
                    [ '@group', 'group', $t('فونت و گوشه‌ها'), $t(''), [] ],
                    [ 'brand.font_family', 'text', $t('فونت دلخواه'), $t('خالی = وزیرمتن (همراه افزونه). نام فونتی که در قالب بارگذاری شده را بنویسید.'), [] ],
                    [ 'brand.radius_sm', 'number', $t('گردی گوشه کوچک (پیکسل)'), '', [] ],
                    [ 'brand.radius_md', 'number', $t('گردی گوشه متوسط (پیکسل)'), '', [] ],
                    [ 'brand.radius_lg', 'number', $t('گردی گوشه بزرگ (پیکسل)'), '', [] ],
                    [ 'brand.border_w', 'number', $t('ضخامت خط دور کارت‌ها و دکمه‌ها (پیکسل)'), $t('۰ تا ۴. «۰» یعنی بدون خط دور (حالت نرم).'), [] ],
                    [ 'brand.shadow', 'number', $t('اندازه‌ی سایه‌ی سخت (پیکسل)'), $t('۰ تا ۱۴. «۰» یعنی بدون سایه.'), [] ],
                    [ 'brand.btn_style', 'select', $t('شکل دکمه‌ها'), '', [ 'pill' => $t('کپسولی (کاملاً گرد)'), 'round' => $t('گوشه‌گرد (مطابق گردی متوسط)'), 'square' => $t('تقریباً تیز') ] ],
                    [ 'brand.sidebar', 'select', $t('رنگ سایدبار پنل کاربری'), '', [ 'dark' => $t('تیره'), 'light' => $t('روشن') ] ],
                    [ 'brand.heading', 'select', $t('وزن عنوان‌ها'), '', [ 'heavy' => $t('خیلی پررنگ'), 'normal' => $t('معمولی') ] ],
                    [ 'brand.theme', 'select', $t('حالت نمایش فروشگاه'), $t('هر تم نسخهٔ روشن و تیرهٔ مخصوص خودش را دارد.'), [ 'light' => $t('روشن'), 'dark' => $t('تیره'), 'auto' => $t('خودکار (مطابق دستگاه)') ] ],
                    [ 'brand.admin_theme', 'select', $t('حالت نمایش پیشخوان'), $t('ظاهر صفحه‌های مدیریت فروشگاه.'), [ 'light' => $t('روشن'), 'dark' => $t('تیره'), 'auto' => $t('خودکار (مطابق دستگاه)') ] ],
                    [ 'brand.footer_text', 'text', $t('متن پایین صفحه'), $t('خالی = «© سال + نام فروشگاه». کاربر می‌تواند آن را حذف یا ویرایش کند.'), [] ],
                ],
            ],
            'checkout' => [
                'title'  => $t('تسویه‌حساب و ارسال'),
                'fields' => [
                    [ 'shipping.flat', 'number', $t('هزینهٔ ارسال ثابت'), $t('فقط برای سبدهای دارای کالای فیزیکی.'), [] ],
                    [ 'shipping.free_over', 'number', $t('ارسال رایگان از مبلغ'), $t('۰ یعنی غیرفعال.'), [] ],
                    [ 'tax.on', 'toggle', $t('فعال‌سازی مالیات'), '', [] ],
                    [ 'tax.rate', 'number', $t('نرخ مالیات (درصد)'), '', [] ],
                    [ 'tax.included', 'toggle', $t('قیمت‌ها شامل مالیات هستند'), $t('روشن باشد مالیات به مبلغ اضافه نمی‌شود و فقط جدا نمایش داده می‌شود.'), [] ],
                    [ 'tax.shipping', 'toggle', $t('مالیات روی هزینهٔ ارسال هم اعمال شود'), '', [] ],
                ],
                'editor' => 'fields',
            ],
            'sms'      => [
                'title'  => $t('نظرات و پیامک'),
                'fields' => [
                    [ 'reviews.enabled', 'toggle', $t('فعال‌سازی نظرات و امتیاز'), '', [] ],
                    [ 'reviews.moderate', 'toggle', $t('نظرها پیش از انتشار تأیید شوند'), '', [] ],
                    [ 'reviews.buyers_only', 'toggle', $t('فقط خریداران نظر بدهند'), '', [] ],
                    [ 'sms.enabled', 'toggle', $t('فعال‌سازی پیامک'), '', [] ],
                    [ 'sms.provider', 'select', $t('سرویس پیامک'), '', [ 'kavenegar' => $t('کاوه‌نگار'), 'melipayamak' => $t('ملی‌پیامک'), 'smsir' => $t('اس‌ام‌اس‌آی‌آر') ] ],
                    [ 'sms.api_key', 'text', $t('کلید API'), $t('برای کاوه‌نگار و اس‌ام‌اس‌آی‌آر.'), [] ],
                    [ 'sms.username', 'text', $t('نام کاربری پنل'), $t('برای ملی‌پیامک.'), [] ],
                    [ 'sms.password', 'password', $t('رمز پنل'), $t('برای ملی‌پیامک.'), [] ],
                    [ 'sms.sender', 'text', $t('شمارهٔ خط ارسال'), '', [] ],
                    [ 'sms.otp_login', 'toggle', $t('ورود با کد پیامکی'), '', [] ],
                    [ 'sms.otp_text', 'text', $t('متن پیامک کد ورود'), $t('از {site} و {code} استفاده کنید.'), [] ],
                    [ 'sms.notify_orders', 'toggle', $t('پیامک تغییر وضعیت سفارش'), '', [] ],
                    [ 'sms.order_text', 'text', $t('متن پیامک سفارش'), $t('از {site}، {order} و {status} استفاده کنید.'), [] ],
                    [ 'sms.order_statuses', 'checks', $t('وضعیت‌هایی که پیامک می‌گیرند'), $t('پیامک سفارش فقط برای وضعیت‌های انتخاب‌شده ارسال می‌شود.'), self::sms_status_options() ],
                    [ 'sms.otp_length', 'number', $t('تعداد ارقام کد ورود'), $t('بین ۴ تا ۸.'), [] ],
                    [ 'sms.otp_expiry', 'number', $t('اعتبار کد ورود (دقیقه)'), $t('بین ۱ تا ۳۰.'), [] ],
                    [ 'sms.otp_resend_delay', 'number', $t('فاصلهٔ ارسال دوبارهٔ کد (ثانیه)'), $t('بین ۱۵ تا ۳۰۰.'), [] ],
                    [ 'sms.otp_max_requests', 'number', $t('حداکثر درخواست کد در ساعت برای هر شماره'), '', [] ],
                    [ 'sms.otp_max_attempts', 'number', $t('حداکثر تلاش برای واردکردن کد'), '', [] ],
                    [ 'sms.on_welcome', 'toggle', $t('پیامک خوش‌آمدگویی پس از ثبت‌نام'), '', [] ],
                    [ 'sms.welcome_text', 'text', $t('متن پیامک خوش‌آمدگویی'), $t('از {site} استفاده کنید.'), [] ],
                    [ 'sms.on_wallet', 'toggle', $t('پیامک شارژ کیف پول'), '', [] ],
                    [ 'sms.wallet_text', 'text', $t('متن پیامک کیف پول'), $t('از {site}، {amount} و {balance} استفاده کنید.'), [] ],
                    [ 'sms.on_ticket', 'toggle', $t('پیامک پاسخ پشتیبانی به تیکت'), '', [] ],
                    [ 'sms.ticket_text', 'text', $t('متن پیامک تیکت'), $t('از {site} و {ticket} استفاده کنید.'), [] ],
                ],
            ],
            'payments' => [
                'title'  => $t('پرداخت'),
                'fields' => [
                    [ 'payments.wallet_on', 'toggle', $t('پرداخت با کیف پول'), '', [] ],
                    [ 'payments.zarinpal_on', 'toggle', $t('درگاه آنلاین (زرین‌پال)'), '', [] ],
                    [ 'payments.zarinpal_title', 'text', $t('عنوان درگاه آنلاین'), '', [] ],
                    [ 'payments.zarinpal_merchant', 'text', $t('مرچنت‌کد زرین‌پال'), '', [] ],
                    [ 'payments.zarinpal_sandbox', 'toggle', $t('حالت آزمایشی (Sandbox)'), '', [] ],
                    [ 'payments.zibal_on', 'toggle', $t('درگاه زیبال'), '', [] ],
                    [ 'payments.zibal_title', 'text', $t('عنوان درگاه زیبال'), '', [] ],
                    [ 'payments.zibal_merchant', 'text', $t('مرچنت زیبال'), $t('برای تست مقدار zibal را بنویسید.'), [] ],
                    [ 'payments.idpay_on', 'toggle', $t('درگاه آیدی‌پی'), '', [] ],
                    [ 'payments.idpay_title', 'text', $t('عنوان درگاه آیدی‌پی'), '', [] ],
                    [ 'payments.idpay_key', 'text', $t('کلید API آیدی‌پی'), '', [] ],
                    [ 'payments.idpay_sandbox', 'toggle', $t('حالت آزمایشی آیدی‌پی'), '', [] ],
                    [ 'payments.payping_on', 'toggle', $t('درگاه پی‌پینگ'), '', [] ],
                    [ 'payments.payping_title', 'text', $t('عنوان درگاه پی‌پینگ'), '', [] ],
                    [ 'payments.payping_token', 'text', $t('توکن پی‌پینگ'), '', [] ],
                    [ 'payments.nextpay_on', 'toggle', $t('درگاه نکست‌پی'), '', [] ],
                    [ 'payments.nextpay_title', 'text', $t('عنوان درگاه نکست‌پی'), '', [] ],
                    [ 'payments.nextpay_key', 'text', $t('کلید API نکست‌پی'), '', [] ],
                    [ 'payments.payir_on', 'toggle', $t('درگاه پی‌دات‌آی‌آر (Pay.ir)'), '', [] ],
                    [ 'payments.payir_title', 'text', $t('عنوان درگاه Pay.ir'), '', [] ],
                    [ 'payments.payir_key', 'text', $t('کلید API پی‌دات‌آی‌آر'), $t('برای تست مقدار test را بنویسید.'), [] ],
                    [ 'payments.vandar_on', 'toggle', $t('درگاه وندار'), '', [] ],
                    [ 'payments.vandar_title', 'text', $t('عنوان درگاه وندار'), '', [] ],
                    [ 'payments.vandar_key', 'text', $t('کلید API وندار'), $t('آدرس بازگشت باید با دامنهٔ تأییدشده در وندار یکی باشد.'), [] ],
                    [ 'payments.saman_on', 'toggle', $t('درگاه مستقیم بانک سامان (SEP)'), $t('نیاز به قرارداد پذیرندگی و ثبت آی‌پی سرور نزد بانک.'), [] ],
                    [ 'payments.saman_title', 'text', $t('عنوان درگاه سامان'), '', [] ],
                    [ 'payments.saman_terminal', 'text', $t('شمارهٔ ترمینال سامان'), '', [] ],
                    [ 'payments.mellat_on', 'toggle', $t('درگاه مستقیم بانک ملت (به‌پرداخت)'), $t('نیاز به افزونهٔ PHP SOAP، قرارداد پذیرندگی و ثبت آی‌پی سرور نزد بانک.'), [] ],
                    [ 'payments.mellat_title', 'text', $t('عنوان درگاه ملت'), '', [] ],
                    [ 'payments.mellat_terminal', 'text', $t('شمارهٔ ترمینال ملت'), '', [] ],
                    [ 'payments.mellat_user', 'text', $t('نام کاربری ملت'), '', [] ],
                    [ 'payments.mellat_pass', 'text', $t('رمز عبور ملت'), '', [] ],
                    [ 'payments.parsian_on', 'toggle', $t('درگاه مستقیم بانک پارسیان'), $t('نیاز به افزونهٔ PHP SOAP، قرارداد پذیرندگی و ثبت آی‌پی سرور نزد بانک.'), [] ],
                    [ 'payments.parsian_title', 'text', $t('عنوان درگاه پارسیان'), '', [] ],
                    [ 'payments.parsian_pin', 'text', $t('پین‌کد پارسیان (LoginAccount)'), '', [] ],
                    [ 'payments.gw_unit', 'select', $t('واحد پول فروشگاه برای درگاه‌ها'), $t('اگر قیمت‌ها را به ریال وارد می‌کنید «ریال» را انتخاب کنید.'), [ 'toman' => $t('تومان'), 'rial' => $t('ریال') ] ],
                    [ 'payments.bank_on', 'toggle', $t('کارت به کارت'), '', [] ],
                    [ 'payments.bank_title', 'text', $t('عنوان کارت به کارت'), '', [] ],
                    [ 'payments.bank_info', 'textarea', $t('اطلاعات کارت'), $t('شمارهٔ کارت و نام صاحب حساب؛ بعد از ثبت سفارش به مشتری نشان داده می‌شود.'), [] ],
                    [ 'payments.cod_on', 'toggle', $t('پرداخت در محل (فقط کالای فیزیکی)'), '', [] ],
                    [ 'payments.cod_title', 'text', $t('عنوان پرداخت در محل'), '', [] ],
                ],
            ],
            'notify'   => [
                'title'  => $t('اعلان و ایمیل'),
                'fields' => [
                    [ 'notify.email_user', 'toggle', $t('ارسال ایمیل به مشتری'), '', [] ],
                    [ 'notify.email_admin', 'toggle', $t('ارسال ایمیل به مدیر'), '', [] ],
                    [ 'notify.admin_email', 'text', $t('ایمیل مدیر'), $t('خالی = ایمیل مدیریت وردپرس.'), [] ],
                    [ 'notify.from_name', 'text', $t('نام فرستنده'), '', [] ],
                    [ 'notify.from_email', 'text', $t('ایمیل فرستنده'), $t('خالی = پیش‌فرض وردپرس. بهتر است با دامنهٔ سایت یکی باشد.'), [] ],
                    [ 'notify.reply_to', 'text', $t('ایمیل پاسخ (Reply-To)'), '', [] ],
                    [ 'notify.send_welcome', 'toggle', $t('ایمیل خوش‌آمدگویی پس از ثبت‌نام'), '', [] ],
                    [ 'notify.welcome_subject', 'text', $t('موضوع ایمیل خوش‌آمدگویی'), $t('از {site} و {name} استفاده کنید.'), [] ],
                    [ 'notify.welcome_body', 'textarea', $t('متن ایمیل خوش‌آمدگویی'), $t('از {site}، {name} و {account_url} استفاده کنید.'), [] ],
                    [ 'notify.ticket_email_admin_new', 'toggle', $t('ایمیل به مدیر هنگام تیکت تازه'), '', [] ],
                    [ 'notify.ticket_email_admin_reply', 'toggle', $t('ایمیل به مدیر هنگام پاسخ مشتری'), '', [] ],
                    [ 'notify.ticket_email_user_reply', 'toggle', $t('ایمیل به مشتری هنگام پاسخ پشتیبانی'), '', [] ],
                    [ 'notify.wallet_notify_credit', 'toggle', $t('اعلان داخل پنل برای افزایش موجودی کیف پول'), '', [] ],
                    [ 'notify.wallet_notify_debit', 'toggle', $t('اعلان داخل پنل برای کسر از کیف پول'), '', [] ],
                ],
            ],
            'login'    => [
                'title'  => $t('ورود و ثبت‌نام'),
                'fields' => [
                    [ 'login.title', 'text', $t('عنوان صفحهٔ ورود'), '', [] ],
                    [ 'login.subtitle', 'text', $t('زیرعنوان صفحهٔ ورود'), '', [] ],
                    [ 'login.side_text', 'text', $t('متن کنار فرم'), '', [] ],
                    [ 'login.image_url', 'image', $t('تصویر پس‌زمینه‌ی کنار فرم ورود'), '', [] ],
                    [ 'login.allow_register', 'toggle', $t('اجازهٔ ثبت‌نام'), '', [] ],
                    [ 'login.phone_required', 'toggle', $t('شمارهٔ موبایل اجباری باشد'), '', [] ],
                    [ 'login.override_wp', 'toggle', $t('جایگزینی صفحهٔ ورود وردپرس برای مشتری‌ها'), '', [] ],
                    [ 'login.google_enabled', 'toggle', $t('ورود و ثبت‌نام با گوگل'), $t('در Google Cloud Console یک OAuth Client از نوع Web بسازید و این آدرس را در Authorized redirect URIs ثبت کنید:') . ' ' . site_url('wp-login.php?action=wipishop_oauth'), [] ],
                    [ 'login.google_client_id', 'text', $t('Google Client ID'), '', [] ],
                    [ 'login.google_client_secret', 'password', $t('Google Client Secret'), '', [] ],
                    [ 'login.login_redirect', 'text', $t('آدرس هدایت بعد از ورود'), $t('خالی = پنل کاربری. مثال: /shop/'), [] ],
                    [ 'login.register_redirect', 'text', $t('آدرس هدایت بعد از ثبت‌نام'), $t('خالی = مثل بعد از ورود.'), [] ],
                ],
            ],
            'security' => [
                'title'  => $t('امنیت و رمز عبور'),
                'fields' => [
                    [ 'security.login_max', 'number', $t('حداکثر تلاش ورود'), $t('تعداد تلاش مجاز از هر آی‌پی در بازهٔ زیر.'), [] ],
                    [ 'security.login_window', 'number', $t('بازهٔ محدودیت ورود (دقیقه)'), '', [] ],
                    [ 'security.register_max', 'number', $t('حداکثر ثبت‌نام در ساعت از هر آی‌پی'), '', [] ],
                    [ 'security.otp_ip_max', 'number', $t('حداکثر درخواست کد پیامکی در ساعت از هر آی‌پی'), '', [] ],
                    [ 'security.lost_max', 'number', $t('حداکثر درخواست بازیابی رمز در ساعت از هر آی‌پی'), '', [] ],
                    [ 'security.pw_min', 'number', $t('حداقل طول رمز عبور'), $t('بین ۶ تا ۶۴.'), [] ],
                    [ 'security.pw_number', 'toggle', $t('رمز عبور حتماً عدد داشته باشد'), '', [] ],
                    [ 'security.pw_upper', 'toggle', $t('رمز عبور حتماً حرف بزرگ انگلیسی داشته باشد'), '', [] ],
                    [ 'security.pw_symbol', 'toggle', $t('رمز عبور حتماً نماد داشته باشد'), '', [] ],
                ],
            ],
            'tickets'  => [
                'title'  => $t('تیکت‌ها'),
                'fields' => [
                    [ 'tickets.departments', 'list', $t('دپارتمان‌های تیکت'), $t('هر خط یک دپارتمان.'), [] ],
                    [ 'tickets.rate_limit', 'number', $t('حداکثر تیکت تازه در ساعت برای هر آی‌پی'), '', [] ],
                    [ 'tickets.max_open', 'number', $t('حداکثر تیکت باز برای هر کاربر'), $t('۰ یعنی نامحدود.'), [] ],
                    [ 'tickets.max_files', 'number', $t('حداکثر تعداد پیوست در هر پیام'), '', [] ],
                    [ 'tickets.max_size', 'number', $t('حداکثر حجم هر پیوست (مگابایت)'), '', [] ],
                    [ 'tickets.allowed_exts', 'text', $t('پسوندهای مجاز پیوست'), $t('با ویرگول جدا کنید؛ فقط پسوندهای امن شناخته‌شده پذیرفته می‌شوند.'), [] ],
                    [ 'tickets.allow_close', 'toggle', $t('مشتری بتواند تیکت را ببندد'), '', [] ],
                    [ 'tickets.allow_reopen', 'toggle', $t('مشتری بتواند تیکت بسته را دوباره باز کند'), '', [] ],
                    [ 'tickets.auto_close_days', 'number', $t('بستن خودکار تیکت پاسخ‌داده‌شده پس از (روز)'), $t('۰ یعنی غیرفعال.'), [] ],
                ],
            ],
            'wallet'   => [
                'title'  => $t('کیف پول و سفارش‌ها'),
                'fields' => [
                    [ 'wallet.topup_presets', 'text', $t('مبلغ‌های پیشنهادی شارژ'), $t('با ویرگول جدا کنید؛ خالی = بدون دکمهٔ پیشنهادی.'), [] ],
                    [ 'wallet.welcome_bonus', 'number', $t('هدیهٔ ثبت‌نام به کیف پول'), $t('۰ یعنی غیرفعال. فقط یک‌بار برای هر کاربر ثبت می‌شود.'), [] ],
                    [ 'wallet.per_page', 'number', $t('تعداد تراکنش در هر صفحه'), '', [] ],
                    [ 'orders.cancellable', 'checks', $t('وضعیت‌هایی که مشتری می‌تواند سفارش را لغو کند'), '', self::cancel_status_options() ],
                    [ 'texts.empty_orders', 'text', $t('متن «بدون سفارش»'), '', [] ],
                    [ 'texts.empty_downloads', 'text', $t('متن «بدون دانلود»'), '', [] ],
                    [ 'texts.empty_wallet', 'text', $t('متن «بدون تراکنش»'), '', [] ],
                    [ 'texts.empty_tickets', 'text', $t('متن «بدون تیکت»'), '', [] ],
                    [ 'texts.empty_notifs', 'text', $t('متن «بدون اعلان»'), '', [] ],
                    [ 'texts.empty_wishlist', 'text', $t('متن «علاقه‌مندی خالی»'), '', [] ],
                ],
            ],
            'advanced' => [
                'title'  => $t('پیشرفته'),
                'fields' => [
                    [ 'advanced.custom_css', 'textarea', $t('CSS سفارشی'), $t('روی تمام صفحه‌های فروشگاه و پنل اعمال می‌شود. برچسب‌های HTML حذف می‌شوند.'), [] ],
                    [ 'advanced.remove_data', 'toggle', $t('حذف تمام داده‌ها هنگام حذف افزونه'), $t('پیش‌فرض خاموش است.'), [] ],
                ],
            ],
        ];
    }

    /** Order statuses that can trigger an SMS. */
    public static function sms_status_options(): array
    {
        $all = WIPIShop_Orders::statuses();
        return array_intersect_key($all, array_flip([ 'processing', 'shipped', 'completed', 'cancelled', 'refunded' ]));
    }

    /** Order statuses a customer may cancel from. */
    public static function cancel_status_options(): array
    {
        $all = WIPIShop_Orders::statuses();
        return array_intersect_key($all, array_flip([ 'pending', 'onhold' ]));
    }

    /** Clamped numeric setting. */
    public static function num(string $group, string $key, float $default, float $min, float $max): float
    {
        $v = self::get($group, $key, $default);
        $v = is_numeric($v) ? (float) $v : $default;
        return max($min, min($max, $v));
    }

    /** Sanitise one value by field type. */
    public static function clean_value(string $type, $raw, array $options = [])
    {
        switch ($type) {
            case 'toggle':
                return empty($raw) ? 0 : 1;
            case 'number':
                return is_numeric($raw) ? 0 + $raw : 0;
            case 'color':
                $c = sanitize_hex_color((string) $raw);
                return $c ? $c : '';
            case 'checks':
                $keys = array_map('strval', array_keys($options));
                return array_values(array_intersect(array_map('strval', (array) $raw), $keys));
            case 'select':
                $raw = (string) $raw;
                return array_key_exists($raw, $options) ? $raw : (string) array_key_first($options);
            case 'textarea':
                return sanitize_textarea_field((string) $raw);
            case 'list':
                $rows = preg_split('/\r\n|\r|\n/', sanitize_textarea_field((string) $raw)) ?: [];
                return implode("\n", array_values(array_unique(array_filter(array_map('trim', $rows), 'strlen'))));
            case 'image':
                return esc_url_raw((string) $raw);
            case 'password':
                return trim(sanitize_text_field((string) $raw));
            default:
                return sanitize_text_field((string) $raw);
        }
    }

    /** Save the posted settings of one tab. */
    public static function save_tab(string $tab, array $post): void
    {
        $schema = self::schema();
        if (! isset($schema[ $tab ])) {
            return;
        }
        $saved = get_option(self::OPT, []);
        $saved = is_array($saved) ? $saved : [];
        $defs  = self::defaults();
        foreach ($schema[ $tab ]['fields'] as $f) {
            if ('group' === $f[1]) {
                continue;
            }
            list($path, $type, , , $opts) = $f;
            list($group, $key)            = explode('.', $path, 2);
            $raw                          = $post[ $group ][ $key ] ?? ('toggle' === $type ? 0 : ('checks' === $type ? [] : ($defs[ $group ][ $key ] ?? '')));
            $val                          = self::clean_value($type, $raw, $opts);
            if ('color' === $type && '' === $val) {
                $val = $defs[ $group ][ $key ];
            }
            $saved[ $group ][ $key ] = $val;
        }
        update_option(self::OPT, $saved, false);
        self::flush();
        if ('checkout' === $tab && isset($post['fields']) && is_array($post['fields'])) {
            self::save_fields($post['fields']);
        }
    }

    /* ---------------- Shipping zones ---------------- */

    public static function provinces(): array
    {
        return [ 'آذربایجان شرقی', 'آذربایجان غربی', 'اردبیل', 'اصفهان', 'البرز', 'ایلام', 'بوشهر', 'تهران', 'چهارمحال و بختیاری', 'خراسان جنوبی', 'خراسان رضوی', 'خراسان شمالی', 'خوزستان', 'زنجان', 'سمنان', 'سیستان و بلوچستان', 'فارس', 'قزوین', 'قم', 'کردستان', 'کرمان', 'کرمانشاه', 'کهگیلویه و بویراحمد', 'گلستان', 'گیلان', 'لرستان', 'مازندران', 'مرکزی', 'هرمزگان', 'همدان', 'یزد' ];
    }

    public static function zones(): array
    {
        $z = get_option('wipishop_zones', []);
        return is_array($z) ? array_values($z) : [];
    }

    public static function save_zones(array $rows): void
    {
        $out = [];
        foreach ($rows as $r) {
            if (! is_array($r) || ! empty($r['_delete'])) {
                continue;
            }
            $name = sanitize_text_field((string) ($r['name'] ?? ''));
            if ('' === $name) {
                continue;
            }
            $out[] = [
                'name'      => $name,
                'states'    => sanitize_textarea_field((string) ($r['states'] ?? '')),
                'cost'      => max(0, (float) ($r['cost'] ?? 0)),
                'free_over' => max(0, (float) ($r['free_over'] ?? 0)),
                'per_kg'    => max(0, (float) ($r['per_kg'] ?? 0)),
            ];
        }
        update_option('wipishop_zones', $out, false);
    }

    /** Normalise Persian/Arabic letter variants so "تهران" always matches. */
    public static function norm(string $s): string
    {
        $s = strtr(trim($s), [ 'ي' => 'ی', 'ك' => 'ک', 'ة' => 'ه', 'ۀ' => 'ه', '‌' => ' ' ]);
        return mb_strtolower(preg_replace('/\s+/u', ' ', $s));
    }

    /** First zone that lists the state; a zone containing "*" is the catch-all. */
    public static function zone_for(string $state): ?array
    {
        $state = self::norm($state);
        $catch = null;
        foreach (self::zones() as $z) {
            $list = array_filter(array_map([ __CLASS__, 'norm' ], preg_split('/\r\n|\r|\n|,|،/u', (string) $z['states']) ?: []));
            if (in_array('*', $list, true)) {
                $catch = $catch ?? $z;
            }
            if ('' !== $state && in_array($state, $list, true)) {
                return $z;
            }
        }
        return $catch;
    }

    /* ---------------- Checkout fields ---------------- */

    public static function default_fields(): array
    {
        $t = 'wipishop_t';
        return [
            [ 'key' => 'first_name', 'label' => $t('نام'), 'type' => 'text', 'required' => 1, 'enabled' => 1, 'scope' => 'all', 'width' => 'half', 'options' => '', 'core' => 1 ],
            [ 'key' => 'last_name', 'label' => $t('نام خانوادگی'), 'type' => 'text', 'required' => 1, 'enabled' => 1, 'scope' => 'all', 'width' => 'half', 'options' => '', 'core' => 1 ],
            [ 'key' => 'email', 'label' => $t('ایمیل'), 'type' => 'email', 'required' => 1, 'enabled' => 1, 'scope' => 'all', 'width' => 'half', 'options' => '', 'core' => 1 ],
            [ 'key' => 'phone', 'label' => $t('شمارهٔ موبایل'), 'type' => 'tel', 'required' => 1, 'enabled' => 1, 'scope' => 'all', 'width' => 'half', 'options' => '', 'core' => 1 ],
            [ 'key' => 'state', 'label' => $t('استان'), 'type' => 'select', 'required' => 1, 'enabled' => 1, 'scope' => 'physical', 'width' => 'half', 'options' => implode("\n", self::provinces()), 'core' => 1 ],
            [ 'key' => 'city', 'label' => $t('شهر'), 'type' => 'text', 'required' => 1, 'enabled' => 1, 'scope' => 'physical', 'width' => 'half', 'options' => '', 'core' => 1 ],
            [ 'key' => 'address', 'label' => $t('نشانی کامل'), 'type' => 'textarea', 'required' => 1, 'enabled' => 1, 'scope' => 'physical', 'width' => 'full', 'options' => '', 'core' => 1 ],
            [ 'key' => 'postcode', 'label' => $t('کدپستی'), 'type' => 'text', 'required' => 1, 'enabled' => 1, 'scope' => 'physical', 'width' => 'half', 'options' => '', 'core' => 1 ],
            [ 'key' => 'note', 'label' => $t('توضیحات سفارش'), 'type' => 'textarea', 'required' => 0, 'enabled' => 1, 'scope' => 'all', 'width' => 'full', 'options' => '', 'core' => 1 ],
        ];
    }

    public static function fields(): array
    {
        $f = get_option(self::OPT_FIELDS, null);
        if (! is_array($f) || ! $f) {
            return self::default_fields();
        }
        return array_values($f);
    }

    public static function save_fields(array $rows): void
    {
        $types  = [ 'text', 'email', 'tel', 'textarea', 'select', 'checkbox', 'number' ];
        $scopes = [ 'all', 'physical', 'digital' ];
        $out    = [];
        $used   = [];
        foreach ($rows as $r) {
            if (! is_array($r) || ! empty($r['_delete'])) {
                continue;
            }
            $label = sanitize_text_field((string) ($r['label'] ?? ''));
            $key   = sanitize_key((string) ($r['key'] ?? ''));
            if ('' === $label && '' === $key) {
                continue;
            }
            $core = ! empty($r['core']) ? 1 : 0;
            if ('' === $key) {
                $key = 'f_' . substr(md5($label . wp_rand()), 0, 8);
            }
            if (isset($used[ $key ])) {
                continue;
            }
            $used[ $key ] = 1;
            $type  = in_array($r['type'] ?? '', $types, true) ? $r['type'] : 'text';
            $scope = in_array($r['scope'] ?? '', $scopes, true) ? $r['scope'] : 'all';
            $en    = ! empty($r['enabled']) ? 1 : 0;
            $req   = ! empty($r['required']) ? 1 : 0;
            if ('email' === $key) { // e-mail is always needed to deliver receipts and downloads
                $en   = 1;
                $req  = 1;
                $type = 'email';
            }
            $out[] = [
                'key'      => $key,
                'label'    => '' !== $label ? $label : $key,
                'type'     => $type,
                'required' => $req,
                'enabled'  => $en,
                'scope'    => $scope,
                'width'    => 'full' === ($r['width'] ?? '') ? 'full' : 'half',
                'options'  => sanitize_textarea_field((string) ($r['options'] ?? '')),
                'core'     => $core,
                'order'    => isset($r['order']) ? (int) $r['order'] : count($out),
            ];
        }
        usort($out, static function ($a, $b) {
            return ($a['order'] ?? 0) <=> ($b['order'] ?? 0);
        });
        foreach ($out as $i => $row) {
            $out[ $i ]['order'] = $i;
        }
        if (! $out) {
            delete_option(self::OPT_FIELDS);
            return;
        }
        update_option(self::OPT_FIELDS, $out, false);
    }

    /**
     * Fields that apply to the given cart composition.
     * Physical-only fields disappear for purely digital carts and vice versa.
     */
    public static function active_fields(bool $has_physical, bool $has_digital): array
    {
        $mode = self::mode();
        if ('digital' === $mode) {
            $has_physical = false;
            $has_digital  = true;
        } elseif ('physical' === $mode) {
            $has_physical = true;
        }
        $out = [];
        foreach (self::fields() as $f) {
            if (empty($f['enabled'])) {
                continue;
            }
            if ('physical' === $f['scope'] && ! $has_physical) {
                continue;
            }
            if ('digital' === $f['scope'] && ! $has_digital) {
                continue;
            }
            $out[] = $f;
        }
        return $out;
    }
}
