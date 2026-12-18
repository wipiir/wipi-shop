<?php
defined('ABSPATH') || exit;

/** System status + read-only self tests. */
final class WIPIShop_Status
{
    private static function row(string $label, string $state, string $detail = ''): array
    {
        return [ 'label' => $label, 'state' => $state, 'detail' => $detail ];
    }

    public static function checks(): array
    {
        global $wpdb;
        $out   = [];
        $out[] = self::row('PHP', version_compare(PHP_VERSION, '8.1', '>=') ? 'ok' : 'bad', PHP_VERSION);
        $out[] = self::row('mbstring', extension_loaded('mbstring') ? 'ok' : 'bad');
        $out[] = self::row(wipishop_t('نسخهٔ وردپرس'), version_compare(get_bloginfo('version'), '6.0', '>=') ? 'ok' : 'bad', get_bloginfo('version'));
        $mem   = wp_convert_hr_to_bytes((string) ini_get('memory_limit'));
        $out[] = self::row(wipishop_t('حافظهٔ PHP'), ($mem <= 0 || $mem >= 128 * MB_IN_BYTES) ? 'ok' : 'warn', (string) ini_get('memory_limit'));
        $out[] = self::row('HTTPS', is_ssl() ? 'ok' : 'warn', is_ssl() ? '' : wipishop_t('برای درگاه پرداخت توصیه می‌شود.'));
        $out[] = self::row(wipishop_t('پیوند یکتا'), get_option('permalink_structure') ? 'ok' : 'warn', get_option('permalink_structure') ? '' : wipishop_t('ساختار «ساده» فعال است.'));
        $miss  = [];
        foreach ([ 'orders', 'order_items', 'wallet', 'tickets', 'ticket_msgs', 'notifs', 'coupons', 'reviews', 'activity' ] as $t) {
            $name = WIPIShop_Install::table($t);
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name)) !== $name) {
                $miss[] = $t;
            }
        }
        $out[] = self::row(wipishop_t('جدول‌های دیتابیس'), $miss ? 'bad' : 'ok', $miss ? implode(', ', $miss) : '');
        $pages = (array) get_option('wipishop_pages', []);
        $bad   = [];
        foreach ([ 'shop', 'cart', 'checkout', 'account', 'login' ] as $k) {
            if (empty($pages[ $k ]) || 'publish' !== get_post_status((int) $pages[ $k ])) {
                $bad[] = $k;
            }
        }
        $out[] = self::row(wipishop_t('صفحه‌های فروشگاه'), $bad ? 'bad' : 'ok', $bad ? implode(', ', $bad) : '');
        $out[] = self::row(wipishop_t('روش پرداخت فعال'), WIPIShop_Payments::available(true, 'order') ? 'ok' : 'warn');
        $sms   = WIPIShop_Settings::all()['sms'];
        $out[] = self::row(wipishop_t('پیامک'), empty($sms['enabled']) ? 'warn' : (('' === (string) $sms['api_key'] && '' === (string) $sms['username']) ? 'bad' : 'ok'), empty($sms['enabled']) ? wipishop_t('غیرفعال') : (string) $sms['provider']);
        $up    = wp_upload_dir();
        $out[] = self::row(wipishop_t('پوشهٔ بارگذاری'), wp_is_writable($up['basedir']) ? 'ok' : 'bad');
        $out[] = self::row(wipishop_t('ارسال ایمیل'), function_exists('wp_mail') ? 'ok' : 'bad');
        $out[] = self::row('WP_DEBUG', (defined('WP_DEBUG') && WP_DEBUG && ! (defined('WP_DEBUG_DISPLAY') && ! WP_DEBUG_DISPLAY)) ? 'warn' : 'ok', (defined('WP_DEBUG') && WP_DEBUG) ? wipishop_t('فعال') : '');
        return $out;
    }

    public static function self_tests(): array
    {
        $out = [];
        $add = static function (string $name, callable $fn) use (&$out) {
            try {
                $r = $fn();
                $out[] = self::row($name, true === $r ? 'ok' : 'bad', true === $r ? '' : (string) $r);
            } catch (\Throwable $e) {
                $out[] = self::row($name, 'bad', $e->getMessage());
            }
        };
        $add(wipishop_t('تبدیل ارقام فارسی و انگلیسی'), static fn () => WIPIShop_Util::ascii_digits('۱۲۳') === '123' && WIPIShop_Util::digits('123') === '۱۲۳');
        $add(wipishop_t('اعتبارسنجی شمارهٔ موبایل'), static fn () => WIPIShop_Util::valid_phone(WIPIShop_Util::clean_phone('09123456789')) && ! WIPIShop_Util::valid_phone('123'));
        $add(wipishop_t('تنظیمات پیش‌فرض کامل‌اند'), static function () {
            foreach ([ 'general', 'brand', 'shipping', 'payments', 'tax', 'sms' ] as $g) {
                if (empty(WIPIShop_Settings::all()[ $g ])) {
                    return $g;
                }
            }
            return true;
        });
        $add(wipishop_t('وضعیت‌های سفارش تعریف شده‌اند'), static fn () => count(WIPIShop_Orders::statuses()) >= 5);
        $add(wipishop_t('آیکون‌ها SVG معتبر می‌سازند'), static fn () => 0 === strpos(WIPIShop_Util::icon('home'), '<svg'));
        $add(wipishop_t('قیمت قالب‌بندی می‌شود'), static fn () => '' !== WIPIShop_Util::price(12345));
        $add(wipishop_t('ایزوله‌سازی ورودی مخرب'), static fn () => false === strpos((string) WIPIShop_Settings::clean_value('text', '<script>alert(1)</script>x'), '<script'));
        return $out;
    }

    public static function page(): void
    {
        $ran = isset($_GET['wsa_test']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), 'wipishop_test'); // phpcs:ignore
        WIPIShop_Admin::open(wipishop_t('وضعیت سیستم'));
        $groups = [ [ wipishop_t('بررسی محیط'), self::checks() ] ];
        if ($ran) {
            $groups[] = [ wipishop_t('تست‌های خودکار'), self::self_tests() ];
        }
        $lbl = [ 'ok' => wipishop_t('سالم'), 'warn' => wipishop_t('هشدار'), 'bad' => wipishop_t('مشکل') ];
        foreach ($groups as $g) {
            $cnt = array_count_values(array_column($g[1], 'state'));
            echo '<div class="wsa-card"><h2>' . esc_html($g[0]) . '<small>' . esc_html(sprintf(wipishop_t('%1$s سالم · %2$s هشدار · %3$s مشکل'), WIPIShop_Util::digits((string) ($cnt['ok'] ?? 0)), WIPIShop_Util::digits((string) ($cnt['warn'] ?? 0)), WIPIShop_Util::digits((string) ($cnt['bad'] ?? 0)))) . '</small></h2><ul class="wsa-checks">';
            foreach ($g[1] as $r) {
                echo '<li class="is-' . esc_attr($r['state']) . '"><span class="wsa-dotst"></span><b>' . esc_html($r['label']) . '</b><em>' . esc_html($r['detail']) . '</em><span class="wsa-pill wsa-pill--' . esc_attr($r['state']) . '">' . esc_html($lbl[ $r['state'] ]) . '</span></li>';
            }
            echo '</ul></div>';
        }
        $url = wp_nonce_url(admin_url('admin.php?page=wipi-shop-status&wsa_test=1'), 'wipishop_test');
        echo '<p><a class="button button-primary" href="' . esc_url($url) . '">' . esc_html(wipishop_t('اجرای تست‌های خودکار')) . '</a> <small class="description">' . esc_html(wipishop_t('تست‌ها فقط‌خواندنی‌اند و داده‌ای نمی‌نویسند.')) . '</small></p>';
        WIPIShop_Admin::close();
    }
}
