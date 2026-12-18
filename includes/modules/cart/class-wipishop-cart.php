<?php
defined('ABSPATH') || exit;

/**
 * Cart: guests are keyed by a cookie (transient), logged-in users by user meta.
 */
final class WIPIShop_Cart
{
    const COOKIE = 'wipishop_cid';

    public static function init(): void
    {
        add_action('init', [ __CLASS__, 'ensure_cookie' ], 5);
        add_action('wp_login', [ __CLASS__, 'merge_on_login' ], 10, 2);
        add_action('wp_ajax_wipishop_cart', [ __CLASS__, 'ajax' ]);
        add_action('wp_ajax_nopriv_wipishop_cart', [ __CLASS__, 'ajax' ]);
    }

    public static function ensure_cookie(): void
    {
        if (is_admin() && ! wp_doing_ajax()) {
            return;
        }
        if (! empty($_COOKIE[ self::COOKIE ]) && preg_match('/^[a-z0-9]{32}$/', (string) $_COOKIE[ self::COOKIE ])) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            return;
        }
        if (headers_sent()) {
            return;
        }
        $id = wp_generate_password(32, false, false);
        $id = strtolower(preg_replace('/[^a-z0-9]/i', 'a', $id));
        setcookie(self::COOKIE, $id, time() + WIPIShop_Extras::cart_days() * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true);
        $_COOKIE[ self::COOKIE ] = $id;
    }

    private static function cid(): string
    {
        $c = isset($_COOKIE[ self::COOKIE ]) ? (string) $_COOKIE[ self::COOKIE ] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        return preg_match('/^[a-z0-9]{32}$/', $c) ? $c : '';
    }

    private static function load(): array
    {
        $uid = get_current_user_id();
        $raw = $uid ? get_user_meta($uid, 'wipishop_cart', true) : ( self::cid() ? get_transient('wipishop_cart_' . self::cid()) : [] );
        $raw = is_array($raw) ? $raw : [];
        return [
            'items'  => isset($raw['items']) && is_array($raw['items']) ? $raw['items'] : [],
            'coupon' => isset($raw['coupon']) ? (string) $raw['coupon'] : '',
        ];
    }

    private static function store(array $d): void
    {
        $uid = get_current_user_id();
        if ($uid) {
            update_user_meta($uid, 'wipishop_cart', $d);
        } elseif (self::cid()) {
            set_transient('wipishop_cart_' . self::cid(), $d, WIPIShop_Extras::cart_days() * DAY_IN_SECONDS);
        }
    }

    public static function merge_on_login($login, $user): void
    {
        $cid = self::cid();
        if (! $cid || ! $user) {
            return;
        }
        $guest = get_transient('wipishop_cart_' . $cid);
        if (! is_array($guest) || empty($guest['items'])) {
            return;
        }
        $mine = get_user_meta($user->ID, 'wipishop_cart', true);
        $mine = is_array($mine) ? $mine : [];
        $items = isset($mine['items']) && is_array($mine['items']) ? $mine['items'] : [];
        foreach ($guest['items'] as $pid => $q) {
            $items[ $pid ] = min(99, (int) ($items[ $pid ] ?? 0) + (int) $q);
        }
        $mine['items'] = $items;
        update_user_meta($user->ID, 'wipishop_cart', $mine);
        delete_transient('wipishop_cart_' . $cid);
    }

    public static function items(): array
    {
        return self::load()['items'];
    }

    /** Cart keys are "12" for simple products and "12-3" for variation 3 of product 12. */
    public static function parse_key(string $key): array
    {
        $parts = explode('-', $key);
        return [ (int) $parts[0], isset($parts[1]) ? (int) $parts[1] : 0 ];
    }

    public static function add(int $pid, int $vid = 0, int $qty = 1): string
    {
        $closed = WIPIShop_Extras::closed();
        if ('' !== $closed) {
            return $closed;
        }
        $p = WIPIShop_Products::get($pid, $vid);
        if ($p && $p['is_variable'] && ! $p['variation']) {
            return wipishop_t('گزینه‌های محصول را انتخاب کنید.');
        }
        if (! WIPIShop_Products::purchasable($p)) {
            return wipishop_t('این محصول در حال حاضر قابل خرید نیست.');
        }
        $d   = self::load();
        $key = $p['key'];
        $cap = (int) WIPIShop_Settings::get('cart', 'max_lines', 0);
        if ($cap > 0 && ! isset($d['items'][ $key ]) && count($d['items']) >= $cap) {
            return sprintf(wipishop_t('حداکثر %s نوع کالا در سبد مجاز است.'), WIPIShop_Util::digits((string) $cap));
        }
        $max = WIPIShop_Products::max_qty($p);
        $new = (int) ($d['items'][ $key ] ?? 0) + max(1, $qty);
        if ($new > $max) {
            $new = $max;
        }
        $d['items'][ $key ] = $new;
        self::store($d);
        return '';
    }

    public static function set(string $key, int $qty): void
    {
        $d = self::load();
        if ($qty <= 0 || ! isset($d['items'][ $key ])) {
            // Changing the quantity only applies to lines already in the cart; new lines go through add().
            unset($d['items'][ $key ]);
        } else {
            list($pid, $vid) = self::parse_key($key);
            $p = WIPIShop_Products::get($pid, $vid);
            $q = $p ? min($qty, max(1, WIPIShop_Products::max_qty($p))) : 0;
            if ($q > 0) {
                $d['items'][ $key ] = $q;
            } else {
                unset($d['items'][ $key ]);
            }
        }
        self::store($d);
    }

    public static function clear(): void
    {
        self::store([ 'items' => [], 'coupon' => '' ]);
    }

    public static function set_coupon(string $code): void
    {
        $d           = self::load();
        $d['coupon'] = $code;
        self::store($d);
    }

    /** Lines with live product data; invalid lines are dropped. */
    public static function lines(): array
    {
        $lines = [];
        $d     = self::load();
        $dirty = false;
        foreach ($d['items'] as $key => $qty) {
            list($pid, $vid) = self::parse_key((string) $key);
            $p = WIPIShop_Products::get($pid, $vid);
            if (! WIPIShop_Products::purchasable($p)) {
                unset($d['items'][ $key ]);
                $dirty = true;
                continue;
            }
            $max     = WIPIShop_Products::max_qty($p);
            $qty     = max(1, min((int) $qty, $max));
            $lines[] = [ 'key' => (string) $key, 'product' => $p, 'qty' => $qty, 'total' => $p['price'] * $qty ];
        }
        if ($dirty) {
            self::store($d);
        }
        return $lines;
    }

    public static function coupon_check(string $code, float $subtotal)
    {
        global $wpdb;
        if (! WIPIShop_Extras::coupons_on()) {
            return new WP_Error('off', wipishop_t('کد تخفیف در این فروشگاه غیرفعال است.'));
        }
        $code = strtoupper(trim($code));
        if ('' === $code) {
            return new WP_Error('empty', wipishop_t('کد تخفیف را وارد کنید.'));
        }
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . WIPIShop_Install::table('coupons') . ' WHERE code=%s', $code), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if (! $row || ! (int) $row['active']) {
            return new WP_Error('bad', wipishop_t('کد تخفیف معتبر نیست.'));
        }
        if ($row['expires'] && strtotime($row['expires'] . ' 23:59:59') < current_time('timestamp')) {
            return new WP_Error('exp', wipishop_t('مهلت این کد تخفیف تمام شده است.'));
        }
        if ((int) $row['usage_limit'] > 0 && (int) $row['used'] >= (int) $row['usage_limit']) {
            return new WP_Error('limit', wipishop_t('سقف استفاده از این کد تخفیف پر شده است.'));
        }
        if ((float) $row['min_total'] > $subtotal) {
            return new WP_Error('min', sprintf(wipishop_t('حداقل مبلغ سبد برای این کد %s است.'), WIPIShop_Util::price((float) $row['min_total'])));
        }
        return $row;
    }

    /**
     * Cart totals. $state (province) selects the shipping zone.
     */
    public static function totals(string $state = ''): array
    {
        $lines    = self::lines();
        $subtotal = 0.0;
        $taxable  = 0.0;
        $weight   = 0.0;
        $physical = false;
        $digital  = false;
        $count    = 0;
        foreach ($lines as $l) {
            $subtotal += $l['total'];
            $count    += $l['qty'];
            if (! empty($l['product']['taxable']) && ! ( 'digital' === $l['product']['type'] && WIPIShop_Settings::get('tax', 'exempt_digital', 0) )) {
                $taxable += $l['total'];
            }
            if ('digital' === $l['product']['type']) {
                $digital = true;
            } else {
                $physical = true;
                $weight  += (float) $l['product']['weight'] * $l['qty'];
            }
        }
        $discount = 0.0;
        $coupon   = '';
        $cd       = self::load();
        if ($cd['coupon'] && $subtotal > 0) {
            $row = self::coupon_check($cd['coupon'], $subtotal);
            if (is_wp_error($row)) {
                self::set_coupon('');
            } else {
                $coupon   = $row['code'];
                $discount = 'fixed' === $row['type'] ? (float) $row['amount'] : $subtotal * ((float) $row['amount'] / 100);
                $discount = min($subtotal, round($discount, 2));
            }
        }

        $shipping = 0.0;
        if ($physical) {
            $zone = WIPIShop_Settings::zone_for($state);
            if ($zone) {
                $cost = (float) $zone['cost'];
                $free = (float) $zone['free_over'];
                $perk = (float) $zone['per_kg'];
            } else {
                $cost = (float) WIPIShop_Settings::get('shipping', 'flat', 0);
                $free = (float) WIPIShop_Settings::get('shipping', 'free_over', 0);
                $perk = 0.0;
            }
            $shipping = ($free > 0 && ($subtotal - $discount) >= $free) ? 0.0 : $cost + ($perk > 0 ? $perk * ceil($weight / 1000) : 0.0);
        }
        $shipping = (float) apply_filters('wipishop_shipping_cost', $shipping, $lines, $state);

        $tax      = 0.0;
        $rate     = (float) WIPIShop_Settings::get('tax', 'rate', 0);
        $included = (bool) WIPIShop_Settings::get('tax', 'included', 0);
        if (WIPIShop_Settings::get('tax', 'on', 0) && $rate > 0) {
            $disc_t = $subtotal > 0 ? $discount * ($taxable / $subtotal) : 0.0;
            $base   = max(0.0, $taxable - $disc_t) + (WIPIShop_Settings::get('tax', 'shipping', 1) ? $shipping : 0.0);
            $tax    = $included ? $base - ($base / (1 + $rate / 100)) : $base * $rate / 100;
            $tax    = round($tax, 2);
        }
        return [
            'lines'        => $lines,
            'count'        => $count,
            'subtotal'     => $subtotal,
            'discount'     => $discount,
            'coupon'       => $coupon,
            'shipping'     => $shipping,
            'tax'          => $tax,
            'tax_rate'     => $rate,
            'tax_included' => $included,
            'total'        => max(0.0, $subtotal - $discount + $shipping + ($included ? 0.0 : $tax)),
            'physical'     => $physical,
            'digital'      => $digital,
            'state'        => $state,
        ];
    }

    /* ---------------- Ajax ---------------- */

    public static function ajax(): void
    {
        WIPIShop_Util::check_nonce();
        $op    = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';
        $pid   = isset($_POST['pid']) ? absint($_POST['pid']) : 0;
        $vid   = isset($_POST['vid']) ? absint($_POST['vid']) : 0;
        $key   = isset($_POST['key']) ? preg_replace('/[^0-9-]/', '', (string) wp_unslash($_POST['key'])) : '';
        $qty   = isset($_POST['qty']) ? (int) $_POST['qty'] : 1;
        $state = isset($_POST['state']) ? sanitize_text_field(wp_unslash($_POST['state'])) : '';
        $msg   = '';

        if ('add' === $op) {
            $err = self::add($pid, $vid, max(1, $qty));
            if ($err) {
                WIPIShop_Util::json_err($err);
            }
        } elseif ('set' === $op) {
            self::set((string) $key, $qty);
        } elseif ('remove' === $op) {
            self::set((string) $key, 0);
        } elseif ('clear' === $op) {
            self::clear();
        } elseif ('coupon' === $op) {
            $code = isset($_POST['code']) ? sanitize_text_field(wp_unslash($_POST['code'])) : '';
            if ('' === $code) {
                self::set_coupon('');
            } else {
                $t   = self::totals($state);
                $row = self::coupon_check($code, $t['subtotal']);
                if (is_wp_error($row)) {
                    WIPIShop_Util::json_err($row->get_error_message());
                }
                self::set_coupon($row['code']);
                $msg = wipishop_t('کد تخفیف اعمال شد.');
            }
        }
        $t = self::totals($state);
        WIPIShop_Util::json_ok([
            'redirect' => 'add' === $op ? WIPIShop_Extras::redirect_after_add() : '',
            'message' => $msg,
            'count'   => $t['count'],
            'mini'    => self::mini_html($t),
            'cart'    => WIPIShop_Frontend::cart_inner($t),
            'totals'  => WIPIShop_Frontend::totals_html($t),
        ]);
    }

    public static function mini_html(array $t): string
    {
        if (! $t['lines']) {
            return '<p class="ws-empty">' . esc_html(wipishop_t('سبد خرید شما خالی است.')) . '</p>';
        }
        $h = '<ul class="ws-mini">';
        foreach ($t['lines'] as $l) {
            $p  = $l['product'];
            $h .= '<li><a href="' . esc_url($p['url']) . '" class="ws-mini__img">' . WIPIShop_Products::image($p, 'thumbnail') . '</a><div><a href="' . esc_url($p['url']) . '">' . esc_html($p['title']) . '</a>' . ($p['variation'] ? '<small>' . esc_html($p['variation']['label']) . '</small>' : '') . '<small>' . esc_html(WIPIShop_Util::digits((string) $l['qty'])) . ' × ' . esc_html(WIPIShop_Util::price($p['price'])) . '</small></div><button type="button" class="ws-x" data-ws-remove="' . esc_attr($l['key']) . '" aria-label="' . esc_attr(wipishop_t('حذف')) . '">' . WIPIShop_Util::icon('x', 14) . '</button></li>';
        }
        $h .= '</ul><div class="ws-mini__total"><span>' . esc_html(wipishop_t('جمع')) . '</span><strong>' . esc_html(WIPIShop_Util::price($t['subtotal'])) . '</strong></div>';
        $h .= '<div class="ws-mini__act"><a class="ws-btn ws-btn--ghost" href="' . esc_url(WIPIShop_Util::page_url('cart')) . '">' . esc_html(wipishop_t('مشاهدهٔ سبد')) . '</a><a class="ws-btn" href="' . esc_url(WIPIShop_Util::page_url('checkout')) . '">' . esc_html(wipishop_t('تسویه‌حساب')) . '</a></div>';
        return $h;
    }
}
