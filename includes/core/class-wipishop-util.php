<?php
defined('ABSPATH') || exit;

final class WIPIShop_Util
{
    public static function digits(string $s): string
    {
        if (! WIPIShop_Settings::get('general', 'persian_digits', 1)) {
            return $s;
        }
        return strtr($s, [ '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ]);
    }

    /** Convert Persian/Arabic digits typed by users into ASCII digits. */
    public static function ascii_digits(string $s): string
    {
        return strtr($s, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    public static function number($n): string
    {
        $dec = max(0, (int) WIPIShop_Settings::get('general', 'decimals', 0));
        $sep = (string) WIPIShop_Settings::get('general', 'thousand_sep', ',');
        return self::digits(number_format((float) $n, $dec, '.', $sep));
    }

    public static function price($n): string
    {
        $cur = (string) WIPIShop_Settings::get('general', 'currency', '');
        $num = self::number($n);
        $txt = 'before' === WIPIShop_Settings::get('general', 'currency_pos', 'after') ? $cur . ' ' . $num : $num . ' ' . $cur;
        return trim($txt);
    }

    public static function price_html($n): string
    {
        return '<span class="ws-price">' . esc_html(self::price($n)) . '</span>';
    }

    private static function g2j(int $gy, int $gm, int $gd): array
    {
        $g_d_m = [ 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 ];
        $gy2   = $gm > 2 ? $gy + 1 : $gy;
        $days  = 355666 + (365 * $gy) + (int) (($gy2 + 3) / 4) - (int) (($gy2 + 99) / 100) + (int) (($gy2 + 399) / 400) + $gd + $g_d_m[ $gm - 1 ];
        $jy    = -1595 + (33 * (int) ($days / 12053));
        $days %= 12053;
        $jy   += 4 * (int) ($days / 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy  += (int) (($days - 1) / 365);
            $days = ($days - 1) % 365;
        }
        if ($days < 186) {
            $jm = 1 + (int) ($days / 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + (int) (($days - 186) / 30);
            $jd = 1 + (($days - 186) % 30);
        }
        return [ $jy, $jm, $jd ];
    }

    /** Format a MySQL datetime (site timezone) using the configured calendar. */
    public static function date($mysql, bool $time = false): string
    {
        if (! $mysql || '0000-00-00 00:00:00' === $mysql) {
            return '—';
        }
        $ts = strtotime((string) $mysql);
        if (! $ts) {
            return '—';
        }
        if ('jalali' === WIPIShop_Settings::get('general', 'calendar', 'jalali')) {
            list($jy, $jm, $jd) = self::g2j((int) gmdate('Y', $ts), (int) gmdate('n', $ts), (int) gmdate('j', $ts));
            $out = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
        } else {
            $out = gmdate('Y/m/d', $ts);
        }
        if ($time) {
            $out .= ' ' . gmdate('H:i', $ts);
        }
        return self::digits($out);
    }

    public static function now(): string
    {
        return current_time('mysql');
    }

    public static function json_ok(array $data = []): void
    {
        wp_send_json(array_merge([ 'ok' => true ], $data));
    }

    public static function json_err(string $msg, array $data = []): void
    {
        wp_send_json(array_merge([ 'ok' => false, 'message' => $msg ], $data));
    }

    public static function check_nonce(string $action = 'wipishop'): void
    {
        if (! check_ajax_referer($action, 'nonce', false)) {
            self::json_err(wipishop_t('نشست شما منقضی شده است؛ صفحه را دوباره بارگذاری کنید.'), [ 'expired' => 1 ]);
        }
    }

    public static function ip(): string
    {
        $ip   = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $mode = (string) WIPIShop_Settings::get('security', 'proxy_mode', 'none');
        $fwd  = '';
        if ('cloudflare' === $mode && ! empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $fwd = (string) wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']);
        } elseif ('xff' === $mode && ! empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', (string) wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
            $fwd   = trim((string) $parts[0]);
        }
        if ('' !== $fwd && filter_var($fwd, FILTER_VALIDATE_IP)) {
            $ip = $fwd;
        }
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    /** Returns false when the limit is exceeded. */
    /** Password policy from Settings → Security. Returns an error message or null when valid. */
    public static function password_error(string $pw): ?string
    {
        $min = (int) WIPIShop_Settings::num('security', 'pw_min', 8, 6, 64);
        if (mb_strlen($pw) < $min) {
            return sprintf(wipishop_t('رمز عبور باید دست‌کم %s نویسه باشد.'), self::digits((string) $min));
        }
        if (WIPIShop_Settings::get('security', 'pw_number', 0) && ! preg_match('/[0-9۰-۹]/u', $pw)) {
            return wipishop_t('رمز عبور باید دست‌کم یک عدد داشته باشد.');
        }
        if (WIPIShop_Settings::get('security', 'pw_upper', 0) && ! preg_match('/[A-Z]/', $pw)) {
            return wipishop_t('رمز عبور باید دست‌کم یک حرف بزرگ انگلیسی داشته باشد.');
        }
        if (WIPIShop_Settings::get('security', 'pw_symbol', 0) && ! preg_match('/[^\p{L}\p{N}\s]/u', $pw)) {
            return wipishop_t('رمز عبور باید دست‌کم یک نماد (مثل ! یا @) داشته باشد.');
        }
        return null;
    }

    public static function rate(string $bucket, int $max, int $window): bool
    {
        $key = 'wipishop_rl_' . md5($bucket . '|' . self::ip());
        $n   = (int) get_transient($key);
        if ($n >= $max) {
            return false;
        }
        set_transient($key, $n + 1, $window);
        return true;
    }

    public static function clean_phone(string $p): string
    {
        $p = self::ascii_digits($p);
        $p = preg_replace('/[^0-9+]/', '', $p);
        $p = (string) $p;
        if (0 === strpos($p, '+98')) {
            $p = '0' . substr($p, 3);
        } elseif (0 === strpos($p, '0098')) {
            $p = '0' . substr($p, 4);
        } elseif (10 === strlen($p) && '9' === $p[0]) {
            $p = '0' . $p;
        }
        return $p;
    }

    public static function valid_phone(string $p): bool
    {
        return (bool) preg_match('/^09[0-9]{9}$/', self::clean_phone($p));
    }

    /** Mix two #rrggbb colours; ratio is the share of $with (0..1). */
    public static function mix(string $hex, string $with, float $ratio): string
    {
        $a = sanitize_hex_color($hex);
        $b = sanitize_hex_color($with);
        if (! $a || ! $b) {
            return $hex;
        }
        $ex = static function ($h) {
            $h = ltrim($h, '#');
            if (3 === strlen($h)) {
                $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
            }
            return [ hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2)) ];
        };
        list($r1, $g1, $b1) = $ex($a);
        list($r2, $g2, $b2) = $ex($b);
        $m = static function ($x, $y) use ($ratio) {
            return (int) round($x + ($y - $x) * $ratio);
        };
        return sprintf('#%02X%02X%02X', $m($r1, $r2), $m($g1, $g2), $m($b1, $b2));
    }

    public static function page_url(string $which): string
    {
        $pages = get_option('wipishop_pages', []);
        $id    = is_array($pages) && isset($pages[ $which ]) ? (int) $pages[ $which ] : 0;
        $url   = $id ? get_permalink($id) : '';
        return $url ? (string) $url : home_url('/');
    }

    public static function account_url(string $section = '', array $args = []): string
    {
        $url = self::page_url('account');
        if ($section && 'dashboard' !== $section) {
            $args['ws'] = $section;
        }
        if ($args) {
            $enc = [];
            foreach ($args as $k => $v) {
                $enc[ rawurlencode((string) $k) ] = is_scalar($v) ? rawurlencode((string) $v) : '';
            }
            return esc_url_raw(add_query_arg($enc, $url));
        }
        return $url;
    }

    public static function brand_name(): string
    {
        return (string) WIPIShop_Settings::get('brand', 'name', get_bloginfo('name'));
    }

    public static function icon_paths(): array
    {
        return [
            'home'    => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
            'bag'     => '<path d="M6 7h12l1 13H5L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/>',
            'cart'    => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l3 12h11l2-8H6"/>',
            'wallet'  => '<path d="M3 7h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z"/><path d="M3 7l13-4v4"/><circle cx="16.5" cy="13.5" r="1"/>',
            'ticket'  => '<path d="M21 12a2 2 0 0 0 0-4V6H3v2a2 2 0 0 1 0 4v2a2 2 0 0 1 0 4v2h18v-2a2 2 0 0 0 0-4z"/>',
            'bell'    => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 20a2 2 0 0 0 4 0"/>',
            'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'heart'   => '<path d="M12 21s-8-5.2-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 5.8-8 11-8 11z"/>',
            'download' => '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 20h16"/>',
            'box'     => '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>',
            'logout'  => '<path d="M9 4H5v16h4"/><path d="M16 8l4 4-4 4"/><path d="M20 12H9"/>',
            'x'       => '<path d="M6 6l12 12M18 6L6 18"/>',
            'plus'    => '<path d="M12 5v14M5 12h14"/>',
            'minus'   => '<path d="M5 12h14"/>',
            'check'   => '<path d="M5 12l5 5 9-10"/>',
            'moon'    => '<path d="M20 14A8 8 0 0 1 10 4a8 8 0 1 0 10 10z"/>',
            'search'  => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-5-5"/>',
            'tag'     => '<path d="M3 12V3h9l9 9-9 9-9-9z"/><circle cx="7.5" cy="7.5" r="1.2"/>',
            'menu'    => '<path d="M4 6h16M4 12h16M4 18h16"/>',
            'sun'     => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
            'shield'  => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
            'chart'   => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-8"/><path d="M22 20H2"/>',
            'history' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
            'truck'   => '<path d="M2 6h11v10H2z"/><path d="M13 9h5l3 3v4h-8"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        ];
    }

    public static function icon(string $name, int $size = 18): string
    {
        $paths = self::icon_paths();
        $p = $paths[ $name ] ?? WIPIShop_WB_Icons::inner($name);
        if ('' === $p) {
            $p = $paths['box'];
        }
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
    }
}
