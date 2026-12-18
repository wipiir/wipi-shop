<?php
defined('ABSPATH') || exit;

final class WIPIShop_Admin
{
    public static function cap(): string
    {
        return (string) apply_filters('wipishop_cap', 'manage_options');
    }

    public static function init(): void
    {
        add_action('admin_menu', [ __CLASS__, 'menu_top' ], 5);
        add_action('admin_menu', [ __CLASS__, 'menu_rest' ], 20);
        add_action('admin_menu', [ __CLASS__, 'menu_last' ], 30);
        add_action('admin_init', [ __CLASS__, 'maybe_setup_redirect' ]);
        add_filter('admin_body_class', [ __CLASS__, 'body_class' ]);
        add_action('admin_post_wipishop_setup', [ __CLASS__, 'save_setup' ]);
        add_action('admin_post_wipishop_setup_pages', [ __CLASS__, 'fix_pages' ]);
        add_action('admin_post_wipishop_save_settings', [ __CLASS__, 'save_settings' ]);
        add_action('admin_post_wipishop_tools', [ __CLASS__, 'handle_tools' ]);
        add_filter('wipishop_schema', [ __CLASS__, 'add_tools_tab' ], 99);
        add_action('admin_post_wipishop_coupon_save', [ __CLASS__, 'coupon_save' ]);
        add_action('admin_post_wipishop_coupon_action', [ __CLASS__, 'coupon_action' ]);
        add_filter('plugin_action_links_' . plugin_basename(WIPISHOP_FILE), static function ($l) {
            array_unshift($l, '<a href="' . esc_url(admin_url('admin.php?page=wipi-shop-settings')) . '">' . esc_html(wipishop_t('تنظیمات')) . '</a>');
            return $l;
        });
    }

    public static function body_class($classes)
    {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        $scr  = function_exists('get_current_screen') ? get_current_screen() : null;
        if (0 === strpos($page, 'wipi-shop') || ($scr && 'wipishop_product' === $scr->post_type)) {
            $classes .= ' wipishop-admin' . ('wipi-shop-setup' === $page ? ' wipishop-setup' : '');
            $classes  = WIPIShop_Design::admin_body_class((string) $classes);
        }
        return $classes;
    }

    public static function menu_top(): void
    {
        add_menu_page(wipishop_t('فروشگاه'), wipishop_t('فروشگاه'), self::cap(), 'wipi-shop', [ __CLASS__, 'page_dashboard' ], 'dashicons-store', 56);
        add_submenu_page('wipi-shop', wipishop_t('داشبورد'), wipishop_t('داشبورد'), self::cap(), 'wipi-shop', [ __CLASS__, 'page_dashboard' ]);
    }

    public static function menu_rest(): void
    {
        $c = self::cap();
        add_submenu_page('wipi-shop', wipishop_t('سفارش‌ها'), wipishop_t('سفارش‌ها'), $c, 'wipi-shop-orders', [ 'WIPIShop_Admin_Orders', 'page' ]);
        add_submenu_page('wipi-shop', wipishop_t('راه‌اندازی'), wipishop_t('راه‌اندازی'), $c, 'wipi-shop-setup', [ __CLASS__, 'page_setup' ]);
        add_submenu_page('wipi-shop', wipishop_t('کدهای تخفیف'), wipishop_t('کدهای تخفیف'), $c, 'wipi-shop-coupons', [ __CLASS__, 'page_coupons' ]);
    }

    /** Settings, activity and status come last; add-ons register their own screens in between (priority 25). */
    public static function menu_last(): void
    {
        $c = self::cap();
        add_submenu_page('wipi-shop', wipishop_t('تنظیمات'), wipishop_t('تنظیمات'), $c, 'wipi-shop-settings', [ __CLASS__, 'page_settings' ]);
        add_submenu_page('wipi-shop', wipishop_t('لاگ فعالیت‌ها'), wipishop_t('فعالیت‌ها'), $c, 'wipi-shop-activity', [ 'WIPIShop_Activity', 'page' ]);
        add_submenu_page('wipi-shop', wipishop_t('وضعیت سیستم'), wipishop_t('وضعیت سیستم'), $c, 'wipi-shop-status', [ 'WIPIShop_Status', 'page' ]);
    }

    /* ---------------- helpers ---------------- */

    public static function open(string $title): void
    {
        echo '<div class="wrap wsa-wrap"><div class="wsa-head"><div class="wsa-head__t"><span class="wsa-logo">' . WIPIShop_Util::icon('bag', 18) . '</span><h1>' . esc_html($title) . '</h1><span class="wsa-ver">' . esc_html(sprintf(wipishop_t('نسخه %s'), WIPIShop_Util::digits(WIPISHOP_VER))) . '</span></div></div><hr class="wp-header-end">'; // phpcs:ignore WordPress.Security.EscapeOutput
        if (isset($_GET['ws_msg'])) { // phpcs:ignore WordPress.Security.NonceVerification
            $ok = empty($_GET['ws_err']); // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice ' . ($ok ? 'notice-success' : 'notice-error') . ' is-dismissible"><p>' . esc_html(sanitize_text_field(rawurldecode(wp_unslash($_GET['ws_msg'])))) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
        }
    }

    public static function close(): void
    {
        echo '</div>';
    }

    public static function guard(string $action): void
    {
        if (! current_user_can(self::cap())) {
            wp_die(esc_html(wipishop_t('دسترسی ندارید.')), '', [ 'response' => 403 ]);
        }
        check_admin_referer($action);
    }

    public static function go(string $page, string $msg, bool $err = false, array $extra = []): void
    {
        $args = array_merge([ 'page' => $page, 'ws_msg' => rawurlencode($msg) ], $extra);
        if ($err) {
            $args['ws_err'] = 1;
        }
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    /* ---------------- dashboard ---------------- */

    public static function page_dashboard(): void
    {
        global $wpdb;
        $o    = WIPIShop_Install::table('orders');
        $paid = "'processing','shipped','completed'";
        $rev  = (float) $wpdb->get_var("SELECT COALESCE(SUM(total),0) FROM $o WHERE kind='order' AND status IN ($paid)"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $today = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(total),0) FROM $o WHERE kind='order' AND status IN ($paid) AND paid_at >= %s", current_time('Y-m-d') . ' 00:00:00')); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $work  = (int) $wpdb->get_var("SELECT COUNT(*) FROM $o WHERE kind='order' AND status IN ('processing','onhold')"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $tk    = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . WIPIShop_Install::table('tickets') . " WHERE status='open'"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $liab  = (float) $wpdb->get_var('SELECT COALESCE(SUM(amount),0) FROM ' . WIPIShop_Install::table('wallet')); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $prods = (int) wp_count_posts(WIPIShop_Products::CPT)->publish;

        self::open(wipishop_t('داشبورد فروشگاه'));
        $cards = [
            [ wipishop_t('فروش امروز'), WIPIShop_Util::price($today) ],
            [ wipishop_t('کل فروش'), WIPIShop_Util::price($rev) ],
            [ wipishop_t('سفارش‌های نیازمند اقدام'), WIPIShop_Util::digits((string) $work) ],
            [ wipishop_t('تیکت‌های باز'), WIPIShop_Util::digits((string) $tk) ],
            [ wipishop_t('اعتبار کیف پول مشتری‌ها'), WIPIShop_Util::price($liab) ],
            [ wipishop_t('محصولات منتشرشده'), WIPIShop_Util::digits((string) $prods) ],
        ];
        echo '<div class="wsa-stats">';
        foreach ($cards as $c) {
            echo '<div class="wsa-stat"><small>' . esc_html($c[0]) . '</small><b>' . esc_html($c[1]) . '</b></div>';
        }
        echo '</div>';

        echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('آخرین سفارش‌ها')) . '</h2>';
        WIPIShop_Admin_Orders::table(WIPIShop_Admin_Orders::query('', 0, 8, 0)['rows']);
        echo '</div>';

        $steps = [
            [ wipishop_t('راه‌انداز سریع را کامل کنید'), (bool) get_option('wipishop_setup_done'), admin_url('admin.php?page=wipi-shop-setup') ],
            [ wipishop_t('دست‌کم یک محصول منتشر کنید'), $prods > 0, admin_url('post-new.php?post_type=' . WIPIShop_Products::CPT) ],
            [ wipishop_t('یک روش پرداخت فعال کنید'), (bool) WIPIShop_Payments::available(true, 'order'), admin_url('admin.php?page=wipi-shop-settings&tab=payments') ],
            [ wipishop_t('صفحهٔ ورود و پنل کاربری را بررسی کنید'), self::pages_ok([ 'account', 'login' ]), admin_url('admin.php?page=wipi-shop-setup') ],
            [ wipishop_t('ثبت‌نام یا ورود با پیامک را مشخص کنید'), (bool) ( WIPIShop_Settings::get('login', 'allow_register', 1) || WIPIShop_Settings::get('sms', 'otp_login', 0) ), admin_url('admin.php?page=wipi-shop-settings&tab=login') ],
            [ wipishop_t('رنگ و لوگوی فروشگاه را تنظیم کنید'), '' !== (string) WIPIShop_Settings::get('brand', 'logo_url', ''), admin_url('admin.php?page=wipi-shop-settings&tab=brand') ],
        ];
        echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('راه‌اندازی')) . '</h2><ul class="wsa-steps">';
        foreach ($steps as $s) {
            echo '<li class="' . ($s[1] ? 'is-done' : '') . '"><a href="' . esc_url($s[2]) . '">' . esc_html($s[0]) . '</a></li>';
        }
        echo '</ul></div>';
        echo WIPIShop_Addons::upsell([ 'insights', 'wallet', 'tickets', 'email' ], wipishop_t('آمار و امکانات بیشتر می‌خواهید؟')); // phpcs:ignore WordPress.Security.EscapeOutput
        self::close();
    }

    /* ---------------- settings ---------------- */

    public static function page_settings(): void
    {
        $schema = WIPIShop_Settings::schema();
        $tab    = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification
        if (! isset($schema[ $tab ])) {
            $tab = 'general';
        }
        $icons = [ 'general' => 'home', 'brand' => 'tag', 'checkout' => 'truck', 'payments' => 'wallet', 'notify' => 'bell', 'sms' => 'ticket', 'login' => 'user', 'security' => 'user', 'tickets' => 'ticket', 'store' => 'home', 'catalog' => 'tag', 'cart' => 'cart', 'shipping_adv' => 'truck', 'reviews' => 'heart', 'account' => 'user', 'seo' => 'search', 'listui' => 'tag', 'tools' => 'box' ];
        self::open(wipishop_t('تنظیمات فروشگاه'));
        echo '<div class="wsa-layout"><nav class="wsa-snav" aria-label="' . esc_attr(wipishop_t('تنظیمات')) . '">';
        foreach ($schema as $k => $s) {
            echo '<a class="' . ($k === $tab ? 'is-on' : '') . '" href="' . esc_url(admin_url('admin.php?page=wipi-shop-settings&tab=' . $k)) . '">' . WIPIShop_Util::icon($icons[ $k ] ?? 'box', 17) . '<span>' . esc_html($s['title']) . '</span>' . (! empty($s['locked']) ? '<em class="wsa-pro">PRO</em>' : '') . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</nav><div class="wsa-smain"><div class="wsa-search">' . WIPIShop_Util::icon('search', 16) . '<input type="search" id="wsa-search" placeholder="' . esc_attr(wipishop_t('جستجو در تنظیمات…')) . '"></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="wsa-sform">';
        wp_nonce_field('wipishop_save_settings');
        echo '<input type="hidden" name="action" value="wipishop_save_settings"><input type="hidden" name="tab" value="' . esc_attr($tab) . '">';
        if (! empty($schema[ $tab ]['locked'])) {
            WIPIShop_Addons::locked_block($tab);
            echo '</form></div></div>';
            self::close();
            return;
        }
        if ('tools' === $tab) {
            self::tools_panel();
            self::close();
            return;
        }
        $has_groups = false;
        foreach ($schema[ $tab ]['fields'] as $gf) {
            if ('group' === $gf[1]) {
                $has_groups = true;
                break;
            }
        }
        if ('brand' === $tab) {
            echo WIPIShop_Design::picker_html(); // phpcs:ignore WordPress.Security.EscapeOutput
            if (WIPIShop_Addons::has('builder')) {
                echo '<div class="wsa-card wsa-bcta"><h2>' . esc_html(wipishop_t('طراحی با ویجت')) . '</h2><p class="description">' . esc_html(wipishop_t('همهٔ صفحه‌ها (صفحهٔ اصلی، فروشگاه، محصول، سبد، تسویه، ورود و پنل کاربری) را با ویجت و کشیدن‌ورها‌کردن بچینید.')) . '</p><p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=wipi-shop-builder')) . '">' . esc_html(wipishop_t('باز کردن سازندهٔ صفحه‌ها')) . '</a></p></div>';
            } else {
                echo '<div class="wsa-card wsa-bcta"><h2>' . esc_html(wipishop_t('طراحی با ویجت')) . '</h2><p class="description">' . esc_html(wipishop_t('همهٔ صفحه‌ها (صفحهٔ اصلی، فروشگاه، محصول، سبد، تسویه، ورود و پنل کاربری) را با ویجت و کشیدن‌ورها‌کردن بچینید.')) . '</p><p><a class="button button-primary" href="' . esc_url(WIPIShop_Addons::addon_url('builder')) . '" target="_blank" rel="noopener">' . esc_html(wipishop_t('دریافت سازندهٔ صفحه‌ها')) . '</a></p></div>';
            }
        }
        $open_card = static function (string $title, string $hint = '') {
            return '<div class="wsa-card wsa-form"><h2>' . esc_html($title) . ('' !== $hint ? '<small>' . esc_html($hint) . '</small>' : '') . '</h2>';
        };
        echo $has_groups ? '' : $open_card($schema[ $tab ]['title']); // phpcs:ignore WordPress.Security.EscapeOutput
        $card_open = ! $has_groups;
        $all = WIPIShop_Settings::all();
        foreach ($schema[ $tab ]['fields'] as $f) {
            if ('group' === $f[1]) {
                if ($card_open) {
                    echo '</div>';
                }
                echo $open_card((string) $f[2], (string) $f[3]); // phpcs:ignore WordPress.Security.EscapeOutput
                $card_open = true;
                continue;
            }
            list($path, $type, $label, $hint, $opts) = $f;
            list($g, $k)                             = explode('.', $path, 2);
            $val  = $all[ $g ][ $k ] ?? '';
            $name = 'wipishop[' . $g . '][' . $k . ']';
            echo '<div class="wsa-field" data-search="' . esc_attr(mb_strtolower($label . ' ' . $hint)) . '"><label>' . esc_html($label) . ($hint ? '<small class="description">' . esc_html($hint) . '</small>' : '') . '</label><div>';
            switch ($type) {
                case 'toggle':
                    echo '<label class="wsa-switch"><input type="checkbox" name="' . esc_attr($name) . '" value="1" ' . checked((int) $val, 1, false) . '><span></span></label>';
                    break;
                case 'select':
                    echo '<select name="' . esc_attr($name) . '">';
                    foreach ($opts as $ok => $ol) {
                        echo '<option value="' . esc_attr((string) $ok) . '" ' . selected((string) $val, (string) $ok, false) . '>' . esc_html($ol) . '</option>';
                    }
                    echo '</select>';
                    break;
                case 'checks':
                    $on = array_map('strval', (array) $val);
                    echo '<div class="wsa-checks">';
                    foreach ($opts as $ok => $ol) {
                        echo '<label class="wsa-check"><input type="checkbox" name="' . esc_attr($name) . '[]" value="' . esc_attr((string) $ok) . '" ' . checked(in_array((string) $ok, $on, true), true, false) . '> ' . esc_html($ol) . '</label> ';
                    }
                    echo '</div>';
                    break;
                case 'list':
                    $sg = ! empty($opts['suggest']) ? wp_json_encode(array_values((array) $opts['suggest']), JSON_UNESCAPED_UNICODE) : '';
                    echo '<textarea name="' . esc_attr($name) . '" rows="3" class="large-text" data-wsa-list="' . esc_attr(isset($opts['mode']) && 'any' === $opts['mode'] ? 'any' : 'line') . '"' . ($sg ? ' data-sugg="' . esc_attr((string) $sg) . '"' : '') . '>' . esc_textarea((string) $val) . '</textarea>';
                    break;
                case 'textarea':
                    echo '<textarea name="' . esc_attr($name) . '" rows="4" class="large-text">' . esc_textarea((string) $val) . '</textarea>';
                    break;
                case 'color':
                    echo '<span class="wsa-colorbox"><input type="color" name="' . esc_attr($name) . '" value="' . esc_attr((string) $val) . '" class="wsa-color"><code dir="ltr">' . esc_html((string) $val) . '</code></span>';
                    break;
                case 'image':
                    echo '<input type="url" name="' . esc_attr($name) . '" value="' . esc_attr((string) $val) . '" class="regular-text wsa-img-url" dir="ltr"> <button type="button" class="button wsa-pick">' . esc_html(wipishop_t('انتخاب تصویر')) . '</button>';
                    break;
                case 'password':
                    echo '<input type="password" name="' . esc_attr($name) . '" value="' . esc_attr((string) $val) . '" class="regular-text" autocomplete="new-password" dir="ltr">';
                    break;
                case 'number':
                    echo '<input type="number" step="any" name="' . esc_attr($name) . '" value="' . esc_attr((string) $val) . '" class="small-text">';
                    break;
                default:
                    echo '<input type="text" name="' . esc_attr($name) . '" value="' . esc_attr((string) $val) . '" class="regular-text">';
            }
            echo '</div></div>';
        }
        if ($card_open) {
            echo '</div>';
        }
        do_action('wipishop_settings_after_fields', $tab);
        if (! empty($schema[ $tab ]['editor'])) {
            self::zones_editor();
            self::fields_editor();
        }
        echo '<div class="wsa-savebar"><span class="wsa-dirty" id="wsa-dirty" hidden>' . esc_html(wipishop_t('تغییرات ذخیره‌نشده دارید.')) . '</span><button class="button button-primary" type="submit">' . esc_html(wipishop_t('ذخیرهٔ تنظیمات')) . '</button></div></form></div></div>';
        self::close();
    }

    public static function field_row(string $i, array $f): string
    {
        $types  = [ 'text' => wipishop_t('متن'), 'textarea' => wipishop_t('متن بلند'), 'email' => wipishop_t('ایمیل'), 'tel' => wipishop_t('تلفن'), 'number' => wipishop_t('عدد'), 'select' => wipishop_t('لیست انتخابی'), 'checkbox' => wipishop_t('چک‌باکس') ];
        $scopes = [ 'all' => wipishop_t('همیشه'), 'physical' => wipishop_t('فقط کالای فیزیکی'), 'digital' => wipishop_t('فقط کالای مجازی') ];
        $n      = 'fields[' . $i . ']';
        $h      = '<tr class="wsa-frow"><td><input type="number" class="tiny-text" name="' . $n . '[order]" value="' . (int) ($f['order'] ?? $i) . '"></td>';
        $h     .= '<td><input type="text" name="' . $n . '[label]" value="' . esc_attr($f['label']) . '"><input type="hidden" name="' . $n . '[key]" value="' . esc_attr($f['key']) . '"><input type="hidden" name="' . $n . '[core]" value="' . (int) $f['core'] . '"><code dir="ltr">' . esc_html($f['key']) . '</code></td>';
        $h     .= '<td><select name="' . $n . '[type]">';
        foreach ($types as $k => $v) {
            $h .= '<option value="' . esc_attr($k) . '"' . selected($f['type'], $k, false) . '>' . esc_html($v) . '</option>';
        }
        $h .= '</select><textarea data-wsa-list="line" name="' . $n . '[options]" rows="2" placeholder="' . esc_attr(wipishop_t('گزینه‌ها؛ هر خط یکی')) . '">' . esc_textarea((string) $f['options']) . '</textarea></td><td><select name="' . $n . '[scope]">';
        foreach ($scopes as $k => $v) {
            $h .= '<option value="' . esc_attr($k) . '"' . selected($f['scope'], $k, false) . '>' . esc_html($v) . '</option>';
        }
        $h .= '</select></td><td><select name="' . $n . '[width]"><option value="half"' . selected($f['width'], 'half', false) . '>' . esc_html(wipishop_t('نیم‌عرض')) . '</option><option value="full"' . selected($f['width'], 'full', false) . '>' . esc_html(wipishop_t('تمام‌عرض')) . '</option></select></td>';
        $h .= '<td><label><input type="checkbox" name="' . $n . '[enabled]" value="1"' . checked((int) $f['enabled'], 1, false) . '></label></td><td><label><input type="checkbox" name="' . $n . '[required]" value="1"' . checked((int) $f['required'], 1, false) . '></label></td>';
        $h .= '<td>' . ('email' === $f['key'] ? '' : '<label><input type="checkbox" name="' . $n . '[_delete]" value="1"> ' . esc_html(wipishop_t('حذف')) . '</label>') . '</td></tr>';
        return $h;
    }

    public static function fields_editor(): void
    {
        echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('فیلدهای صفحهٔ تسویه‌حساب')) . '</h2><p class="description">' . esc_html(wipishop_t('فیلدهای «فقط کالای فیزیکی» برای سبدهای مجازی خودکار حذف می‌شوند. ترتیب با عدد ستون اول تعیین می‌شود.')) . '</p>';
        echo '<div class="wsa-tablewrap"><table class="widefat wsa-ftable"><thead><tr><th>' . esc_html(wipishop_t('ترتیب')) . '</th><th>' . esc_html(wipishop_t('عنوان')) . '</th><th>' . esc_html(wipishop_t('نوع')) . '</th><th>' . esc_html(wipishop_t('نمایش')) . '</th><th>' . esc_html(wipishop_t('عرض')) . '</th><th>' . esc_html(wipishop_t('فعال')) . '</th><th>' . esc_html(wipishop_t('الزامی')) . '</th><th></th></tr></thead><tbody id="wsa-fbody">';
        foreach (WIPIShop_Settings::fields() as $i => $f) {
            echo self::field_row((string) $i, $f); // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</tbody></table></div>';
        $tpl = self::field_row('__i__', [ 'key' => '', 'label' => '', 'type' => 'text', 'required' => 0, 'enabled' => 1, 'scope' => 'all', 'width' => 'half', 'options' => '', 'core' => 0, 'order' => 99 ]);
        echo '<template id="wsa-ftpl">' . $tpl . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<p><button type="button" class="button" id="wsa-add-field">' . esc_html(wipishop_t('افزودن فیلد')) . '</button></p></div>';
    }

    public static function save_settings(): void
    {
        self::guard('wipishop_save_settings');
        WIPIShop_Activity::log('save_settings', wipishop_t('تنظیمات ذخیره شد'));
        $tab  = isset($_POST['tab']) ? sanitize_key(wp_unslash($_POST['tab'])) : 'general';
        $post = isset($_POST['wipishop']) && is_array($_POST['wipishop']) ? wp_unslash($_POST['wipishop']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        if ('checkout' === $tab && isset($_POST['fields']) && is_array($_POST['fields'])) {
            $post['fields'] = wp_unslash($_POST['fields']); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        }
        WIPIShop_Settings::save_tab($tab, $post);
        do_action('wipishop_tab_saved', $tab, $post);
        if ('checkout' === $tab) {
            WIPIShop_Settings::save_zones(isset($_POST['zones']) && is_array($_POST['zones']) ? wp_unslash($_POST['zones']) : []); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        }
        self::go('wipi-shop-settings', wipishop_t('تنظیمات ذخیره شد.'), false, [ 'tab' => $tab ]);
    }



    /* ---------------- tools: export / import / reset ---------------- */

    public static function add_tools_tab($schema)
    {
        if (is_array($schema)) {
            $schema['tools'] = [ 'title' => wipishop_t('ابزارها'), 'fields' => [] ];
        }
        return $schema;
    }

    public static function tools_panel(): void
    {
        $action = esc_url(admin_url('admin-post.php'));
        $card   = static function (string $title, string $hint, string $inner) use ($action): void {
            echo '<div class="wsa-card"><h2>' . esc_html($title) . '</h2>' . ('' !== $hint ? '<p class="description">' . esc_html($hint) . '</p>' : '') . '<form method="post" action="' . $action . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
            wp_nonce_field('wipishop_tools');
            echo '<input type="hidden" name="action" value="wipishop_tools">' . $inner . '</form></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        };
        $card(wipishop_t('برون‌ریزی'), wipishop_t('کلیدهای API و رمزها در فایل خروجی قرار نمی‌گیرند.'), '<button class="button" name="op" value="export">' . esc_html(wipishop_t('دانلود تنظیمات (JSON)')) . '</button> <button class="button" name="op" value="export_layout">' . esc_html(wipishop_t('دانلود چیدمان صفحه‌ها (JSON)')) . '</button>');
        $card(wipishop_t('درون‌ریزی'), wipishop_t('محتوای فایل JSON را اینجا بچسبانید.'), '<textarea name="json" class="large-text code" rows="7" dir="ltr" placeholder="{ ... }"></textarea><p><button class="button button-primary" name="op" value="import">' . esc_html(wipishop_t('درون‌ریزی تنظیمات')) . '</button> <button class="button" name="op" value="import_layout">' . esc_html(wipishop_t('درون‌ریزی چیدمان صفحه‌ها')) . '</button></p>');
        $card(wipishop_t('بازنشانی'), wipishop_t('بازنشانی چیدمان، صفحه‌ها را به ظاهر پیش‌فرض برمی‌گرداند و به تنظیمات فروشگاه دست نمی‌زند.'), '<button class="button" name="op" value="reset_layout" onclick="return confirm(\'' . esc_js(wipishop_t('مطمئن هستید؟')) . '\')">' . esc_html(wipishop_t('بازنشانی چیدمان صفحه‌ها')) . '</button>');
    }

    public static function secret_paths(): array
    {
        return [ 'sms.api_key', 'sms.password', 'login.google_client_secret', 'payments.zarinpal_merchant', 'payments.zibal_merchant', 'payments.idpay_key', 'payments.payping_token', 'payments.nextpay_key', 'payments.payir_key', 'payments.vandar_key', 'payments.mellat_user', 'payments.mellat_pass', 'payments.parsian_pin' ];
    }

    public static function handle_tools(): void
    {
        self::guard('wipishop_tools');
        $op = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        if ('export' === $op || 'export_layout' === $op) {
            if ('export' === $op) {
                $data = get_option(WIPIShop_Settings::OPT, []);
                $data = is_array($data) ? $data : [];
                foreach (self::secret_paths() as $p) {
                    list($g, $k) = explode('.', $p, 2);
                    unset($data[ $g ][ $k ]);
                }
                $name = 'wipi-shop-settings.json';
            } else {
                $data = [ 'wb' => get_option(WIPIShop_WB_Store::OPTION, []) ];
                $name = 'wipi-shop-layout.json';
            }
            nocache_headers();
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename=' . $name);
            echo wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); // phpcs:ignore WordPress.Security.EscapeOutput
            exit;
        }
        if ('import' === $op || 'import_layout' === $op) {
            $raw = isset($_POST['json']) ? json_decode(wp_unslash($_POST['json']), true) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification
            if (! is_array($raw)) {
                self::go('wipi-shop-settings', wipishop_t('فایل معتبر نبود.'), true, [ 'tab' => 'tools' ]);
            }
            if ('import_layout' === $op) {
                if (! isset($raw['wb']) || ! is_array($raw['wb'])) {
                    self::go('wipi-shop-settings', wipishop_t('فایل معتبر نبود.'), true, [ 'tab' => 'tools' ]);
                }
                WIPIShop_WB_Store::save($raw['wb']);
            } else {
                $defs  = WIPIShop_Settings::defaults();
                $saved = get_option(WIPIShop_Settings::OPT, []);
                $saved = is_array($saved) ? $saved : [];
                foreach ($raw as $g => $vals) {
                    if (! isset($defs[ $g ]) || ! is_array($vals)) {
                        continue;
                    }
                    foreach ($vals as $k => $v) {
                        if (array_key_exists($k, $defs[ $g ]) && ! in_array($g . '.' . $k, self::secret_paths(), true) && (is_scalar($v) || is_array($v))) {
                            $saved[ $g ][ $k ] = is_array($v) ? array_map('sanitize_text_field', array_map('strval', $v)) : (is_string($v) ? sanitize_textarea_field($v) : $v);
                        }
                    }
                }
                update_option(WIPIShop_Settings::OPT, $saved, false);
                WIPIShop_Settings::flush();
            }
            self::go('wipi-shop-settings', wipishop_t('درون‌ریزی انجام شد.'), false, [ 'tab' => 'tools' ]);
        }
        if ('reset_layout' === $op) {
            WIPIShop_WB_Store::reset();
            self::go('wipi-shop-settings', wipishop_t('چیدمان صفحه‌ها بازنشانی شد.'), false, [ 'tab' => 'tools' ]);
        }
        self::go('wipi-shop-settings', wipishop_t('عملیات نامعتبر.'), true, [ 'tab' => 'tools' ]);
    }

    /* ---------------- shipping zones ---------------- */

    public static function zone_row(string $i, array $z): string
    {
        $n = 'zones[' . $i . ']';
        return '<tr class="wsa-zrow"><td><input type="text" name="' . $n . '[name]" value="' . esc_attr((string) $z['name']) . '"></td>'
            . '<td><textarea data-wsa-list="any" data-sugg="' . esc_attr((string) wp_json_encode(WIPIShop_Settings::provinces(), JSON_UNESCAPED_UNICODE)) . '" name="' . $n . '[states]" rows="3">' . esc_textarea((string) $z['states']) . '</textarea></td>'
            . '<td><input type="number" step="any" min="0" name="' . $n . '[cost]" value="' . esc_attr((string) $z['cost']) . '"></td>'
            . '<td><input type="number" step="any" min="0" name="' . $n . '[free_over]" value="' . esc_attr((string) $z['free_over']) . '"></td>'
            . '<td><input type="number" step="any" min="0" name="' . $n . '[per_kg]" value="' . esc_attr((string) $z['per_kg']) . '"></td>'
            . '<td><label><input type="checkbox" name="' . $n . '[_delete]" value="1"> ' . esc_html(wipishop_t('حذف')) . '</label></td></tr>';
    }

    public static function zones_editor(): void
    {
        echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('مناطق ارسال')) . '</h2><p class="description">' . esc_html(wipishop_t('برای هر منطقه نام استان‌ها را با ویرگول یا خط جدید بنویسید. ستاره (*) یعنی «سایر مناطق». اگر استان مشتری در هیچ منطقه‌ای نبود، هزینهٔ ارسال ثابت بالا اعمال می‌شود.')) . '</p>';
        echo '<div class="wsa-tablewrap"><table class="widefat wsa-ztable"><thead><tr><th>' . esc_html(wipishop_t('نام منطقه')) . '</th><th>' . esc_html(wipishop_t('استان‌ها')) . '</th><th>' . esc_html(wipishop_t('هزینهٔ ارسال')) . '</th><th>' . esc_html(wipishop_t('ارسال رایگان از')) . '</th><th>' . esc_html(wipishop_t('هزینه به‌ازای هر کیلوگرم')) . '</th><th></th></tr></thead><tbody id="wsa-zbody">';
        foreach (WIPIShop_Settings::zones() as $i => $z) {
            echo self::zone_row((string) $i, $z); // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</tbody></table></div>';
        echo '<template id="wsa-ztpl">' . self::zone_row('__i__', [ 'name' => '', 'states' => '', 'cost' => 0, 'free_over' => 0, 'per_kg' => 0 ]) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<p><button type="button" class="button" id="wsa-add-zone">' . esc_html(wipishop_t('افزودن منطقه')) . '</button></p></div>';
    }

    /* ---------------- setup wizard ---------------- */

    public static function maybe_setup_redirect(): void
    {
        if (! get_transient('wipishop_redirect_setup')) {
            return;
        }
        delete_transient('wipishop_redirect_setup');
        if (wp_doing_ajax() || is_network_admin() || isset($_GET['activate-multi']) || ! current_user_can(self::cap())) { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }
        wp_safe_redirect(admin_url('admin.php?page=wipi-shop-setup'));
        exit;
    }

    public static function page_setup(): void
    {
        $s     = WIPIShop_Settings::all();
        $steps = [
            [ wipishop_t('نوع فروشگاه'), wipishop_t('چه چیزی می‌فروشید؟') ],
            [ wipishop_t('ظاهر'), wipishop_t('نام، لوگو و رنگ اصلی') ],
            [ wipishop_t('حساب کاربری'), wipishop_t('ثبت‌نام، ورود و رمز عبور') ],
            [ wipishop_t('پیامک و اعلان‌ها'), wipishop_t('کد ورود و ایمیل‌ها') ],
            [ wipishop_t('پرداخت'), wipishop_t('روش‌های دریافت پول') ],
            [ wipishop_t('ارسال و مالیات'), wipishop_t('هزینه‌ها و نرخ مالیات') ],
            [ wipishop_t('مرور نهایی'), wipishop_t('بررسی همهٔ تنظیمات') ],
        ];
        echo '<div class="wsaz"><header class="wsaz-top"><div class="wsaz-logo"><span class="wsaz-logo__mark">' . WIPIShop_Util::icon('bag', 18) . '</span><b>WIPI Shop</b><small>' . esc_html(wipishop_t('راه‌اندازی سریع')) . '</small></div><a class="wsaz-skip" href="' . esc_url(admin_url('admin.php?page=wipi-shop')) . '">' . esc_html(wipishop_t('بعداً انجام می‌دهم')) . '</a></header>'; // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<div class="wsaz-body"><aside class="wsaz-rail"><ol class="wsaz-steps" id="wsaz-steps"><li class="wsaz-steps__fill" id="wsaz-fill" aria-hidden="true"></li>';
        foreach ($steps as $i => $st) {
            echo '<li class="wsaz-step' . (0 === $i ? ' is-now' : '') . '" data-wsa-go="' . ($i + 1) . '"><button type="button"><span class="wsaz-dot">' . esc_html(WIPIShop_Util::digits((string) ($i + 1))) . '</span><span><span class="wsaz-step__t">' . esc_html($st[0]) . '</span><span class="wsaz-step__s">' . esc_html($st[1]) . '</span></span></button></li>';
        }
        echo '</ol><div class="wsaz-ver">' . esc_html(sprintf(wipishop_t('نسخه %s'), WIPIShop_Util::digits(WIPISHOP_VER))) . '</div></aside><main class="wsaz-stage"><div class="wsaz-single">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="wsa-wizard">';
        wp_nonce_field('wipishop_setup');
        echo '<input type="hidden" name="action" value="wipishop_setup">';
        $sw = static function ($name, $label, $on) {
            return '<div class="wsa-field"><label>' . esc_html($label) . '</label><div><label class="wsa-switch"><input type="checkbox" name="setup[' . esc_attr($name) . ']" value="1" ' . checked((int) $on, 1, false) . '><span></span></label></div></div>';
        };

        echo '<section data-wsa-step="1" class="is-on"><h2 class="wsaz-h">' . esc_html(wipishop_t('چه چیزی می‌فروشید؟')) . '</h2><p class="wsaz-lead">' . esc_html(wipishop_t('این انتخاب تعیین می‌کند صفحهٔ تسویه‌حساب چه فیلدهایی نشان بدهد. بعداً هم می‌توانید آن را عوض کنید.')) . '</p><div class="wsa-choices">';
        foreach ([ 'mixed' => [ wipishop_t('ترکیبی'), wipishop_t('هم کالای فیزیکی هم محصول دانلودی'), 'box' ], 'physical' => [ wipishop_t('فقط فیزیکی'), wipishop_t('کالا با ارسال به نشانی مشتری'), 'truck' ], 'digital' => [ wipishop_t('فقط مجازی'), wipishop_t('فایل، آموزش و محصول دانلودی'), 'download' ] ] as $k => $v) {
            echo '<label class="wsa-choice"><input type="radio" name="setup[mode]" value="' . esc_attr($k) . '" ' . checked($s['general']['store_mode'], $k, false) . '><span class="wsa-choice__i">' . WIPIShop_Util::icon($v[2], 20) . '</span><span><b>' . esc_html($v[0]) . '</b><small>' . esc_html($v[1]) . '</small></span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</div></section>';

        echo '<section data-wsa-step="2"><h2 class="wsaz-h">' . esc_html(wipishop_t('نام و رنگ فروشگاه')) . '</h2><p class="wsaz-lead">' . esc_html(wipishop_t('تم طراحی فروشگاه را انتخاب کنید؛ بعداً از تنظیمات یا سازندهٔ صفحه‌ها هر بخشش قابل‌تغییر است.')) . '</p><div class="wsa-card">';
        echo '<div class="wsa-field"><label>' . esc_html(wipishop_t('نام فروشگاه')) . '</label><input type="text" name="setup[name]" value="' . esc_attr((string) $s['brand']['name']) . '" class="regular-text"></div>';
        echo '<div class="wsa-field"><label>' . esc_html(wipishop_t('لوگو')) . '</label><div><input type="url" name="setup[logo]" value="' . esc_attr((string) $s['brand']['logo_url']) . '" class="regular-text wsa-img-url" dir="ltr"> <button type="button" class="button wsa-pick">' . esc_html(wipishop_t('انتخاب تصویر')) . '</button></div></div>';
        echo '<div class="wsa-field"><label>' . esc_html(wipishop_t('تم طراحی')) . '</label><div>' . WIPIShop_Design::wizard_cards() . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<div class="wsa-field"><label>' . esc_html(wipishop_t('رنگ اصلی دلخواه')) . '<small>' . esc_html(wipishop_t('اختیاری؛ به‌جای رنگ اصلی تم استفاده می‌شود.')) . '</small></label><div><label class="wsa-check"><input type="checkbox" name="setup[own_color]" value="1"> ' . esc_html(wipishop_t('رنگ دلخواه من')) . '</label> <input type="color" name="setup[primary]" value="' . esc_attr((string) $s['brand']['primary']) . '" class="wsa-color"></div></div></div></section>';

        $fld = static function ($label, $input, $hint = '') {
            return '<div class="wsa-field"><label>' . esc_html($label) . ( '' !== $hint ? '<small>' . esc_html($hint) . '</small>' : '' ) . '</label><div>' . $input . '</div></div>';
        };
        $lg = $s['login'];
        $sc = $s['security'];
        $nt = $s['notify'];
        $sm = $s['sms'];

        echo '<section data-wsa-step="3"><h2 class="wsaz-h">' . esc_html(wipishop_t('حساب کاربری مشتری‌ها')) . '</h2><p class="wsaz-lead">' . esc_html(wipishop_t('چگونه مشتری‌ها ثبت‌نام کنند، وارد شوند و حسابشان چه شکلی باشد.')) . '</p><div class="wsa-card">';
        echo $sw('allow_register', wipishop_t('اجازهٔ ثبت‌نام مشتری تازه'), $lg['allow_register']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $sw('phone_required', wipishop_t('شمارهٔ موبایل در ثبت‌نام اجباری باشد'), $lg['phone_required']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $sw('override_wp', wipishop_t('جایگزینی صفحهٔ ورود وردپرس برای مشتری‌ها'), $lg['override_wp']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $sw('send_welcome', wipishop_t('ایمیل خوش‌آمد بعد از ثبت‌نام'), $nt['send_welcome']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $fld(wipishop_t('اعتبار هدیهٔ ثبت‌نام (کیف پول)'), '<input type="number" step="any" min="0" name="setup[welcome_bonus]" value="' . esc_attr((string) $s['wallet']['welcome_bonus']) . '" class="small-text">', wipishop_t('۰ یعنی بدون هدیه.')); // phpcs:ignore WordPress.Security.EscapeOutput
        echo '</div><div class="wsa-card"><h2>' . esc_html(wipishop_t('نمایش پنل کاربری')) . '</h2><div class="wsa-choices" data-rv="' . esc_attr(wipishop_t('نمایش پنل')) . '">';
        foreach ([ 'app' => [ wipishop_t('تمام‌صفحه'), wipishop_t('قالب سایت را کنار می‌زند (پیشنهادی)'), 'home' ], 'embedded' => [ wipishop_t('داخل برگه'), wipishop_t('پنل داخل محتوای برگه و قالب سایت نشان داده می‌شود'), 'box' ] ] as $k => $v) {
            echo '<label class="wsa-choice"><input type="radio" name="setup[account_layout]" value="' . esc_attr($k) . '" ' . checked($s['general']['account_layout'], $k, false) . '><span class="wsa-choice__i">' . WIPIShop_Util::icon($v[2], 20) . '</span><span><b>' . esc_html($v[0]) . '</b><small>' . esc_html($v[1]) . '</small></span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</div></div><div class="wsa-card"><h2>' . esc_html(wipishop_t('متن صفحهٔ ورود')) . '</h2>';
        echo $fld(wipishop_t('عنوان'), '<input type="text" name="setup[login_title]" value="' . esc_attr((string) $lg['title']) . '" class="regular-text">'); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $fld(wipishop_t('زیرعنوان'), '<input type="text" name="setup[login_subtitle]" value="' . esc_attr((string) $lg['subtitle']) . '" class="regular-text">'); // phpcs:ignore WordPress.Security.EscapeOutput
        echo '</div><div class="wsa-card"><h2>' . esc_html(wipishop_t('رمز عبور')) . '</h2>';
        echo $fld(wipishop_t('حداقل طول رمز'), '<input type="number" min="4" max="64" name="setup[pw_min]" value="' . esc_attr((string) $sc['pw_min']) . '" class="small-text">'); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $sw('pw_number', wipishop_t('رمز باید عدد داشته باشد'), $sc['pw_number']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $sw('pw_upper', wipishop_t('رمز باید حرف بزرگ داشته باشد'), $sc['pw_upper']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $sw('pw_symbol', wipishop_t('رمز باید نماد داشته باشد'), $sc['pw_symbol']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo '</div></section>';

        echo '<section data-wsa-step="4"><h2 class="wsaz-h">' . esc_html(wipishop_t('پیامک و اعلان‌ها')) . '</h2><p class="wsaz-lead">' . esc_html(wipishop_t('با پیامک، مشتری می‌تواند با کد یک‌بارمصرف وارد شود و از وضعیت سفارش باخبر شود. رمز پنل ملی‌پیامک را در تنظیمات ← پیامک وارد کنید.')) . '</p><div class="wsa-card">';
        echo $sw('sms_on', wipishop_t('فعال‌سازی پیامک'), $sm['enabled']); // phpcs:ignore WordPress.Security.EscapeOutput
        $opts = '';
        foreach ([ 'kavenegar' => wipishop_t('کاوه‌نگار'), 'melipayamak' => wipishop_t('ملی‌پیامک'), 'smsir' => wipishop_t('اس‌ام‌اس‌آی‌آر') ] as $k => $v) {
            $opts .= '<option value="' . esc_attr($k) . '" ' . selected($sm['provider'], $k, false) . '>' . esc_html($v) . '</option>';
        }
        echo $fld(wipishop_t('سرویس پیامک'), '<select name="setup[sms_provider]">' . $opts . '</select>'); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $fld(wipishop_t('کلید API'), '<input type="text" name="setup[sms_key]" value="' . esc_attr((string) $sm['api_key']) . '" class="regular-text" dir="ltr">'); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $fld(wipishop_t('نام کاربری پنل'), '<input type="text" name="setup[sms_user]" value="' . esc_attr((string) $sm['username']) . '" class="regular-text" dir="ltr">', wipishop_t('فقط برای ملی‌پیامک.')); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $fld(wipishop_t('شمارهٔ فرستنده'), '<input type="text" name="setup[sms_sender]" value="' . esc_attr((string) $sm['sender']) . '" class="regular-text" dir="ltr">'); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $sw('otp_login', wipishop_t('ورود با کد پیامکی'), $sm['otp_login']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo '</div><div class="wsa-card"><h2>' . esc_html(wipishop_t('ایمیل')) . '</h2>';
        echo $sw('email_admin', wipishop_t('ایمیل به مدیر برای سفارش و تیکت تازه'), $nt['email_admin']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $fld(wipishop_t('ایمیل مدیر'), '<input type="email" name="setup[admin_email]" value="' . esc_attr((string) $nt['admin_email']) . '" class="regular-text" dir="ltr">', wipishop_t('خالی = ایمیل مدیر وردپرس.')); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $fld(wipishop_t('نام فرستنده'), '<input type="text" name="setup[from_name]" value="' . esc_attr((string) $nt['from_name']) . '" class="regular-text">'); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $fld(wipishop_t('ایمیل فرستنده'), '<input type="email" name="setup[from_email]" value="' . esc_attr((string) $nt['from_email']) . '" class="regular-text" dir="ltr">'); // phpcs:ignore WordPress.Security.EscapeOutput
        echo '</div></section>';

        echo '<section data-wsa-step="5"><h2 class="wsaz-h">' . esc_html(wipishop_t('روش‌های پرداخت')) . '</h2><p class="wsaz-lead">' . esc_html(wipishop_t('درگاه‌های دیگر را بعداً در تنظیمات ← پرداخت فعال کنید.')) . '</p><div class="wsa-card">';
        echo $sw('wallet', wipishop_t('کیف پول'), $s['payments']['wallet_on']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo $sw('zarinpal', wipishop_t('درگاه آنلاین (زرین‌پال)'), $s['payments']['zarinpal_on']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<div class="wsa-field"><label>' . esc_html(wipishop_t('مرچنت‌کد زرین‌پال')) . '</label><input type="text" name="setup[merchant]" value="' . esc_attr((string) $s['payments']['zarinpal_merchant']) . '" class="regular-text" dir="ltr"></div>';
        echo $sw('bank', wipishop_t('کارت به کارت'), $s['payments']['bank_on']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<div class="wsa-field"><label>' . esc_html(wipishop_t('اطلاعات کارت')) . '</label><textarea name="setup[bank_info]" rows="3" class="large-text">' . esc_textarea((string) $s['payments']['bank_info']) . '</textarea></div>';
        echo $sw('cod', wipishop_t('پرداخت در محل'), $s['payments']['cod_on']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo '</div></section>';

        echo '<section data-wsa-step="6"><h2 class="wsaz-h">' . esc_html(wipishop_t('ارسال و مالیات')) . '</h2><p class="wsaz-lead">' . esc_html(wipishop_t('مناطق ارسال بر اساس استان را بعداً در تنظیمات تعریف کنید.')) . '</p><div class="wsa-card">';
        echo '<div class="wsa-field"><label>' . esc_html(wipishop_t('هزینهٔ ارسال ثابت')) . '</label><input type="number" step="any" min="0" name="setup[flat]" value="' . esc_attr((string) $s['shipping']['flat']) . '" class="small-text"></div>';
        echo '<div class="wsa-field"><label>' . esc_html(wipishop_t('ارسال رایگان از مبلغ')) . '</label><input type="number" step="any" min="0" name="setup[free_over]" value="' . esc_attr((string) $s['shipping']['free_over']) . '" class="small-text"></div>';
        echo $sw('tax', wipishop_t('فعال‌سازی مالیات'), $s['tax']['on']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<div class="wsa-field"><label>' . esc_html(wipishop_t('نرخ مالیات (درصد)')) . '</label><input type="number" step="any" min="0" name="setup[tax_rate]" value="' . esc_attr((string) $s['tax']['rate']) . '" class="small-text"></div></div></section>';

        echo '<section data-wsa-step="7"><h2 class="wsaz-h">' . esc_html(wipishop_t('مرور نهایی')) . '</h2><p class="wsaz-lead">' . esc_html(wipishop_t('خلاصهٔ آنچه وارد کرده‌اید و موارد نیازمند توجه. با «پایان و ذخیره» همه‌چیز اعمال می‌شود.')) . '</p>';
        echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('صفحه‌های فروشگاه')) . '</h2><ul class="wsa-steps">';
        $pg_all = (array) get_option('wipishop_pages', []);
        $bad    = 0;
        foreach ([ 'shop' => [ 'فروشگاه', 'wipishop_shop' ], 'cart' => [ 'سبد خرید', 'wipishop_cart' ], 'checkout' => [ 'تسویه‌حساب', 'wipishop_checkout' ], 'account' => [ 'حساب من (پنل کاربری)', 'wipishop_account' ], 'login' => [ 'ورود و ثبت‌نام', 'wipishop_login' ] ] as $k => $d) {
            $pid = isset($pg_all[ $k ]) ? (int) $pg_all[ $k ] : 0;
            $ok  = $pid && 'publish' === get_post_status($pid) && ( has_shortcode((string) get_post_field('post_content', $pid), $d[1]) || has_shortcode((string) get_post_field('post_content', $pid), 'wipishop_page') );
            $bad += $ok ? 0 : 1;
            echo '<li class="' . ( $ok ? 'is-done' : '' ) . '">' . ( $pid ? '<a href="' . esc_url((string) get_edit_post_link($pid, 'raw')) . '" target="_blank" rel="noopener">' : '<span>' ) . esc_html(wipishop_t($d[0])) . ( $pid ? '</a>' : '</span>' ) . '</li>';
        }
        echo '</ul>';
        if ($bad) {
            echo '<p><a class="wsaz-btn" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=wipishop_setup_pages'), 'wipishop_setup_pages')) . '">' . esc_html(wipishop_t('ساخت یا تعمیر صفحه‌های ناقص')) . '</a></p>';
        }
        if (! get_option('permalink_structure')) {
            echo '<p class="description">' . esc_html(wipishop_t('پیوند یکتای وردپرس روی «ساده» است؛ برای آدرس‌های تمیز از تنظیمات ← پیوندهای یکتا یک ساختار دیگر انتخاب کنید.')) . '</p>';
        }
        echo '</div><div id="wsaz-review"></div></section>';

        echo '<div class="wsaz-nav"><button type="button" class="wsaz-btn" data-wsa-prev>' . esc_html(wipishop_t('قبلی')) . '</button><span class="wsaz-nav__r"><button type="button" class="wsaz-btn wsaz-btn--p" data-wsa-next>' . esc_html(wipishop_t('بعدی')) . '</button><button type="submit" class="wsaz-btn wsaz-btn--p" data-wsa-finish hidden>' . esc_html(wipishop_t('پایان و ذخیره')) . '</button></span></div>';
        echo '</form></div></main></div></div>';
    }

    /** True when every given shop page exists and is published. */
    public static function pages_ok(array $keys): bool
    {
        $pg = (array) get_option('wipishop_pages', []);
        foreach ($keys as $k) {
            $id = isset($pg[ $k ]) ? (int) $pg[ $k ] : 0;
            if (! $id || 'publish' !== get_post_status($id)) {
                return false;
            }
        }
        return true;
    }

    public static function fix_pages(): void
    {
        self::guard('wipishop_setup_pages');
        WIPIShop_Install::create_pages();
        self::go('wipi-shop-setup', wipishop_t('صفحه‌های ناقص ساخته شدند.'));
    }

    public static function save_setup(): void
    {
        self::guard('wipishop_setup');
        WIPIShop_Activity::log('setup', wipishop_t('راه‌انداز سریع ذخیره شد'));
        $in      = isset($_POST['setup']) && is_array($_POST['setup']) ? wp_unslash($_POST['setup']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $mode    = in_array($in['mode'] ?? '', [ 'physical', 'digital', 'mixed' ], true) ? $in['mode'] : 'mixed';
        $merch   = sanitize_text_field((string) ($in['merchant'] ?? ''));
        // Design system: the chosen theme fills colours, shapes and type; an own primary colour is optional.
        $theme   = WIPIShop_Design::clean_key((string) ($in['theme'] ?? ''));
        $tv      = WIPIShop_Design::brand_values($theme);
        $design  = [];
        foreach ($tv as $dk => $dv) {
            $design[ 'brand.' . $dk ] = $dv;
        }
        $own = ! empty($in['own_color']) ? sanitize_hex_color((string) ($in['primary'] ?? '')) : '';
        if ($own) {
            $design['brand.primary']      = $own;
            $design['brand.primary_dark'] = WIPIShop_Util::mix($own, '#000000', 0.28);
            $design['brand.primary_soft'] = WIPIShop_Util::mix($own, '#FFFFFF', 0.92);
        }
        WIPIShop_Settings::update($design + [
            'general.store_mode'     => $mode,
            'brand.name'             => sanitize_text_field((string) ($in['name'] ?? '')),
            'brand.logo_url'         => esc_url_raw((string) ($in['logo'] ?? '')),
            'payments.wallet_on'     => ! empty($in['wallet']) ? 1 : 0,
            'payments.zarinpal_on'   => ! empty($in['zarinpal']) && '' !== $merch ? 1 : 0,
            'payments.zarinpal_merchant' => $merch,
            'payments.bank_on'       => ! empty($in['bank']) ? 1 : 0,
            'payments.bank_info'     => sanitize_textarea_field((string) ($in['bank_info'] ?? '')),
            'payments.cod_on'        => ! empty($in['cod']) ? 1 : 0,
            'shipping.flat'          => max(0, (float) ($in['flat'] ?? 0)),
            'shipping.free_over'     => max(0, (float) ($in['free_over'] ?? 0)),
            'tax.on'                 => ! empty($in['tax']) ? 1 : 0,
            'tax.rate'               => max(0, (float) ($in['tax_rate'] ?? 0)),
            'login.allow_register'   => ! empty($in['allow_register']) ? 1 : 0,
            'login.phone_required'   => ! empty($in['phone_required']) ? 1 : 0,
            'login.override_wp'      => ! empty($in['override_wp']) ? 1 : 0,
            'login.title'            => sanitize_text_field((string) ($in['login_title'] ?? '')),
            'login.subtitle'         => sanitize_text_field((string) ($in['login_subtitle'] ?? '')),
            'general.account_layout' => 'embedded' === ($in['account_layout'] ?? '') ? 'embedded' : 'app',
            'notify.send_welcome'    => ! empty($in['send_welcome']) ? 1 : 0,
            'wallet.welcome_bonus'   => max(0, (float) ($in['welcome_bonus'] ?? 0)),
            'security.pw_min'        => max(4, min(64, (int) ($in['pw_min'] ?? 8))),
            'security.pw_number'     => ! empty($in['pw_number']) ? 1 : 0,
            'security.pw_upper'      => ! empty($in['pw_upper']) ? 1 : 0,
            'security.pw_symbol'     => ! empty($in['pw_symbol']) ? 1 : 0,
            'sms.enabled'            => ! empty($in['sms_on']) ? 1 : 0,
            'sms.provider'           => in_array($in['sms_provider'] ?? '', [ 'kavenegar', 'melipayamak', 'smsir' ], true) ? $in['sms_provider'] : 'kavenegar',
            'sms.api_key'            => sanitize_text_field((string) ($in['sms_key'] ?? '')),
            'sms.username'           => sanitize_text_field((string) ($in['sms_user'] ?? '')),
            'sms.sender'             => sanitize_text_field((string) ($in['sms_sender'] ?? '')),
            'sms.otp_login'          => ! empty($in['otp_login']) ? 1 : 0,
            'notify.email_admin'     => ! empty($in['email_admin']) ? 1 : 0,
            'notify.admin_email'     => sanitize_email((string) ($in['admin_email'] ?? '')),
            'notify.from_name'       => sanitize_text_field((string) ($in['from_name'] ?? '')),
            'notify.from_email'      => sanitize_email((string) ($in['from_email'] ?? '')),
        ]);
        update_option('wipishop_setup_done', 1, false);
        self::go('wipi-shop', wipishop_t('تنظیمات اولیه ذخیره شد.'));
    }

    /* ---------------- coupons ---------------- */

    public static function page_coupons(): void
    {
        global $wpdb;
        $tbl  = WIPIShop_Install::table('coupons');
        $rows = (array) $wpdb->get_results("SELECT * FROM $tbl ORDER BY id DESC LIMIT 200", ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        self::open(wipishop_t('کدهای تخفیف'));
        echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('کد تازه')) . '</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="wsa-inline">';
        wp_nonce_field('wipishop_coupon_save');
        echo '<input type="hidden" name="action" value="wipishop_coupon_save">';
        echo '<label>' . esc_html(wipishop_t('کد')) . '<input type="text" name="code" required dir="ltr"></label>';
        echo '<label>' . esc_html(wipishop_t('نوع')) . '<select name="type"><option value="percent">' . esc_html(wipishop_t('درصدی')) . '</option><option value="fixed">' . esc_html(wipishop_t('مبلغ ثابت')) . '</option></select></label>';
        echo '<label>' . esc_html(wipishop_t('مقدار')) . '<input type="number" step="any" min="0" name="amount" required></label>';
        echo '<label>' . esc_html(wipishop_t('حداقل سبد')) . '<input type="number" step="any" min="0" name="min_total" value="0"></label>';
        echo '<label>' . esc_html(wipishop_t('سقف استفاده (۰ = نامحدود)')) . '<input type="number" min="0" name="usage_limit" value="0"></label>';
        echo '<label>' . esc_html(wipishop_t('تاریخ انقضا (میلادی)')) . '<input type="date" name="expires"></label>';
        echo '<button class="button button-primary" type="submit">' . esc_html(wipishop_t('افزودن')) . '</button></form></div>';

        echo '<div class="wsa-card"><div class="wsa-tablewrap"><table class="widefat striped"><thead><tr><th>' . esc_html(wipishop_t('کد')) . '</th><th>' . esc_html(wipishop_t('تخفیف')) . '</th><th>' . esc_html(wipishop_t('استفاده')) . '</th><th>' . esc_html(wipishop_t('انقضا')) . '</th><th>' . esc_html(wipishop_t('وضعیت')) . '</th><th></th></tr></thead><tbody>';
        if (! $rows) {
            echo '<tr><td colspan="6">' . esc_html(wipishop_t('هنوز کدی نساخته‌اید.')) . '</td></tr>';
        }
        foreach ($rows as $r) {
            $disc = 'percent' === $r['type'] ? WIPIShop_Util::digits((string) (0 + $r['amount'])) . '٪' : WIPIShop_Util::price((float) $r['amount']);
            echo '<tr><td><code dir="ltr">' . esc_html($r['code']) . '</code></td><td>' . esc_html($disc) . '</td><td>' . esc_html(WIPIShop_Util::digits($r['used'] . ((int) $r['usage_limit'] ? ' / ' . $r['usage_limit'] : ''))) . '</td><td>' . esc_html($r['expires'] ? WIPIShop_Util::date($r['expires'] . ' 00:00:00') : '—') . '</td><td>' . esc_html((int) $r['active'] ? wipishop_t('فعال') : wipishop_t('غیرفعال')) . '</td><td>';
            foreach ([ 'toggle' => wipishop_t('تغییر وضعیت'), 'delete' => wipishop_t('حذف') ] as $act => $lab) {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline">';
                wp_nonce_field('wipishop_coupon_action');
                echo '<input type="hidden" name="action" value="wipishop_coupon_action"><input type="hidden" name="op" value="' . esc_attr($act) . '"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="button button-small" type="submit">' . esc_html($lab) . '</button></form> ';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div></div>';
        self::close();
    }

    public static function coupon_save(): void
    {
        self::guard('wipishop_coupon_save');
        WIPIShop_Activity::log('coupon_save', wipishop_t('کد تخفیف ذخیره شد'));
        global $wpdb;
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', isset($_POST['code']) ? (string) wp_unslash($_POST['code']) : '')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $type = isset($_POST['type']) && 'fixed' === $_POST['type'] ? 'fixed' : 'percent';
        $amt  = isset($_POST['amount']) ? max(0, (float) $_POST['amount']) : 0;
        if ('percent' === $type) {
            $amt = min(100, $amt);
        }
        $exp = isset($_POST['expires']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_POST['expires']) ? sanitize_text_field(wp_unslash($_POST['expires'])) : null;
        if ('' === $code || $amt <= 0) {
            self::go('wipi-shop-coupons', wipishop_t('کد و مقدار تخفیف را درست وارد کنید.'), true);
        }
        $ok = $wpdb->insert(WIPIShop_Install::table('coupons'), [
            'code' => $code, 'type' => $type, 'amount' => $amt,
            'min_total' => isset($_POST['min_total']) ? max(0, (float) $_POST['min_total']) : 0,
            'usage_limit' => isset($_POST['usage_limit']) ? max(0, (int) $_POST['usage_limit']) : 0,
            'expires' => $exp, 'active' => 1,
        ]);
        self::go('wipi-shop-coupons', $ok ? wipishop_t('کد تخفیف ساخته شد.') : wipishop_t('این کد از قبل وجود دارد.'), ! $ok);
    }

    public static function coupon_action(): void
    {
        self::guard('wipishop_coupon_action');
        WIPIShop_Activity::log('coupon_action', wipishop_t('عملیات روی کد تخفیف'));
        global $wpdb;
        $id  = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $op  = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';
        $tbl = WIPIShop_Install::table('coupons');
        if ('delete' === $op) {
            $wpdb->delete($tbl, [ 'id' => $id ]);
        } elseif ('toggle' === $op) {
            $wpdb->query($wpdb->prepare("UPDATE $tbl SET active = 1 - active WHERE id=%d", $id)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        }
        self::go('wipi-shop-coupons', wipishop_t('انجام شد.'));
    }

    /* ---------------- wallet ---------------- */

    /* ---------------- tickets ---------------- */
}
