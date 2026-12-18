<?php
defined('ABSPATH') || exit;

final class WIPIShop_Orders
{
    public static function init(): void
    {
        add_action('template_redirect', [ __CLASS__, 'maybe_download' ]);
    }

    public static function statuses(): array
    {
        $t = 'wipishop_t';
        return [
            'pending'    => $t('در انتظار پرداخت'),
            'onhold'     => $t('در انتظار تأیید'),
            'processing' => $t('در حال پردازش'),
            'shipped'    => $t('ارسال شده'),
            'completed'  => $t('تکمیل شده'),
            'cancelled'  => $t('لغو شده'),
            'refunded'   => $t('بازگشت وجه'),
            'failed'     => $t('ناموفق'),
        ];
    }

    public static function status_label(string $s): string
    {
        $all = self::statuses();
        return $all[ $s ] ?? $s;
    }

    public static function paid_statuses(): array
    {
        return [ 'processing', 'shipped', 'completed' ];
    }

    /** Item name with its variation label, e.g. "Shirt — Red / M". */
    public static function item_name(array $it): string
    {
        return $it['name'] . (! empty($it['variation']) ? ' — ' . $it['variation'] : '');
    }

    public static function key(int $id): string
    {
        return substr(hash_hmac('sha256', 'wipishop|' . $id, wp_salt('auth')), 0, 20);
    }

    public static function items(int $order_id): array
    {
        global $wpdb;
        return (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . WIPIShop_Install::table('order_items') . ' WHERE order_id=%d ORDER BY id ASC', $order_id), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }

    public static function get(int $id): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . WIPIShop_Install::table('orders') . ' WHERE id=%d', $id), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if (! $row) {
            return null;
        }
        $f            = json_decode((string) $row['fields'], true);
        $row['fields'] = is_array($f) ? $f : [];
        $row['items']  = self::items($id);
        $row['id']     = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        return $row;
    }

    public static function for_user(int $uid, int $limit = 10, int $offset = 0): array
    {
        global $wpdb;
        return (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . WIPIShop_Install::table('orders') . " WHERE user_id=%d AND kind='order' ORDER BY id DESC LIMIT %d OFFSET %d", $uid, $limit, $offset), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }

    public static function count_for_user(int $uid, string $status = ''): int
    {
        global $wpdb;
        $sql = 'SELECT COUNT(*) FROM ' . WIPIShop_Install::table('orders') . " WHERE user_id=%d AND kind='order'";
        if ($status) {
            return (int) $wpdb->get_var($wpdb->prepare($sql . ' AND status=%s', $uid, $status)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        }
        return (int) $wpdb->get_var($wpdb->prepare($sql, $uid)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }

    /**
     * Create an order (kind=order) from cart totals, or a wallet top-up (kind=topup).
     *
     * @return int|WP_Error
     */
    public static function create(array $a)
    {
        global $wpdb;
        $kind = 'topup' === ($a['kind'] ?? '') ? 'topup' : 'order';
        $now  = WIPIShop_Util::now();
        $t    = $a['totals'];
        $claimed = false;
        if ('order' === $kind && ! empty($t['coupon'])) {
            // Atomic claim: two simultaneous checkouts cannot both take the last use.
            $claimed = (bool) $wpdb->query($wpdb->prepare('UPDATE ' . WIPIShop_Install::table('coupons') . ' SET used=used+1 WHERE code=%s AND (usage_limit<=0 OR used<usage_limit)', $t['coupon'])); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            if (! $claimed) {
                return new WP_Error('coupon', wipishop_t('سقف استفادهٔ این کد تخفیف تمام شده است.'));
            }
        }
        $ok   = $wpdb->insert(WIPIShop_Install::table('orders'), [
            'kind'         => $kind,
            'user_id'      => (int) $a['user_id'],
            'status'       => 'pending',
            'subtotal'     => (float) $t['subtotal'],
            'shipping'     => (float) $t['shipping'],
            'discount'     => (float) $t['discount'],
            'tax'          => (float) ($t['tax'] ?? 0),
            'total'        => (float) $t['total'],
            'coupon'       => (string) ($t['coupon'] ?? ''),
            'has_physical' => ! empty($t['physical']) ? 1 : 0,
            'gateway'      => (string) ($a['gateway'] ?? ''),
            'fields'       => wp_json_encode($a['fields'] ?? []),
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);
        if (! $ok) {
            if ($claimed) {
                $wpdb->query($wpdb->prepare('UPDATE ' . WIPIShop_Install::table('coupons') . ' SET used=GREATEST(0,used-1) WHERE code=%s', $t['coupon'])); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            }
            return new WP_Error('db', wipishop_t('ثبت سفارش انجام نشد؛ دوباره تلاش کنید.'));
        }
        $id = (int) $wpdb->insert_id;
        if ('order' === $kind) {
            foreach ($t['lines'] as $l) {
                $p = $l['product'];
                $wpdb->insert(WIPIShop_Install::table('order_items'), [
                    'order_id'   => $id,
                    'product_id' => (int) $p['id'],
                    'name'       => (string) $p['title'],
                    'type'       => (string) $p['type'],
                    'variation_id' => $p['variation'] ? (int) $p['variation']['id'] : 0,
                    'variation'  => $p['variation'] ? (string) $p['variation']['label'] : '',
                    'qty'        => (int) $l['qty'],
                    'price'      => (float) $p['price'],
                    'dl_limit'   => 'digital' === $p['type'] ? ($p['dl_limit'] > 0 ? (int) $p['dl_limit'] : (int) WIPIShop_Settings::get('general', 'download_limit', 0)) : 0,
                ]);
            }
        }
        do_action('wipishop_order_created', $id);
        return $id;
    }

    public static function set_gateway(int $id, string $gateway): void
    {
        global $wpdb;
        $wpdb->update(WIPIShop_Install::table('orders'), [ 'gateway' => $gateway ], [ 'id' => $id ]);
    }

    public static function update_status(int $id, string $new, string $note = ''): bool
    {
        global $wpdb;
        $o = self::get($id);
        if (! $o || ! isset(self::statuses()[ $new ]) || $o['status'] === $new) {
            return false;
        }
        $old = $o['status'];
        $wpdb->update(WIPIShop_Install::table('orders'), [ 'status' => $new, 'updated_at' => WIPIShop_Util::now() ], [ 'id' => $id ]);

        if ('order' === $o['kind'] && in_array($new, self::paid_statuses(), true)) {
            self::reduce_stock($o);
            if (empty($o['paid_at'])) {
                $wpdb->query($wpdb->prepare('UPDATE ' . WIPIShop_Install::table('orders') . ' SET paid_at=%s WHERE id=%d AND paid_at IS NULL', WIPIShop_Util::now(), $id)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            }
        }
        if (in_array($new, [ 'cancelled', 'failed', 'refunded' ], true)) {
            self::restore_stock($o);
            if (! empty($o['coupon']) && in_array($old, [ 'pending', 'onhold' ], true)) {
                $wpdb->query($wpdb->prepare('UPDATE ' . WIPIShop_Install::table('coupons') . ' SET used=GREATEST(0,used-1) WHERE code=%s', $o['coupon'])); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            }
        }
        do_action('wipishop_order_status', $id, $old, $new, $note);
        if ('order' === $o['kind']) {
            WIPIShop_Notify::order_status($id, $new, $note);
            WIPIShop_Sms::order_status($id, $new);
        }
        return true;
    }

    private static function reduce_stock(array $o): void
    {
        global $wpdb;
        if (! empty($o['stock_reduced'])) {
            return;
        }
        foreach ($o['items'] as $it) {
            WIPIShop_Products::adjust_stock((int) $it['product_id'], (int) $it['variation_id'], -(int) $it['qty']);
        }
        $wpdb->update(WIPIShop_Install::table('orders'), [ 'stock_reduced' => 1 ], [ 'id' => (int) $o['id'] ]);
    }

    private static function restore_stock(array $o): void
    {
        global $wpdb;
        if (empty($o['stock_reduced'])) {
            return;
        }
        foreach ($o['items'] as $it) {
            WIPIShop_Products::adjust_stock((int) $it['product_id'], (int) $it['variation_id'], (int) $it['qty']);
        }
        $wpdb->update(WIPIShop_Install::table('orders'), [ 'stock_reduced' => 0 ], [ 'id' => (int) $o['id'] ]);
    }

    /** Idempotent: safe to call from a gateway callback more than once. */
    public static function payment_complete(int $id, string $ref = '', string $gateway = ''): bool
    {
        global $wpdb;
        $tbl  = WIPIShop_Install::table('orders');
        $rows = $wpdb->query($wpdb->prepare("UPDATE $tbl SET paid_at=%s, gateway_ref=%s WHERE id=%d AND paid_at IS NULL", WIPIShop_Util::now(), $ref, $id)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if (1 !== (int) $rows) {
            return false;
        }
        if ('' !== $gateway) {
            self::set_gateway($id, $gateway);
        }
        $o = self::get($id);
        if (! $o) {
            return false;
        }
        if ('topup' === $o['kind']) {
            WIPIShop_Wallet::credit((int) $o['user_id'], (float) $o['total'], 'topup', wipishop_t('شارژ کیف پول'), 'topup:' . $id);
            self::update_status($id, 'completed');
            return true;
        }
        $auto = ! $o['has_physical'] && WIPIShop_Settings::get('general', 'auto_complete_digital', 1);
        self::update_status($id, $auto ? 'completed' : 'processing');
        do_action('wipishop_payment_complete', $id);
        return true;
    }

    public static function tracking(int $id, string $code): void
    {
        global $wpdb;
        $wpdb->update(WIPIShop_Install::table('orders'), [ 'tracking' => $code ], [ 'id' => $id ]);
    }

    /* ---------------- Downloads ---------------- */

    public static function download_url(int $item_id): string
    {
        return add_query_arg([ 'wipishop_dl' => $item_id, '_wpnonce' => wp_create_nonce('wipishop_dl_' . $item_id) ], home_url('/'));
    }

    public static function maybe_download(): void
    {
        if (empty($_GET['wipishop_dl'])) {
            return;
        }
        global $wpdb;
        $item_id = absint($_GET['wipishop_dl']);
        $nonce   = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if (! wp_verify_nonce($nonce, 'wipishop_dl_' . $item_id)) {
            wp_die(esc_html(wipishop_t('پیوند دانلود منقضی شده است؛ از پنل کاربری دوباره دانلود کنید.')), '', [ 'response' => 403 ]);
        }
        if (! is_user_logged_in()) {
            wp_safe_redirect(add_query_arg('redirect_to', rawurlencode(WIPIShop_Util::account_url('downloads')), WIPIShop_Util::page_url('login')));
            exit;
        }
        $it = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . WIPIShop_Install::table('order_items') . ' WHERE id=%d', $item_id), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $o  = $it ? self::get((int) $it['order_id']) : null;
        if (! $it || ! $o || (int) $o['user_id'] !== get_current_user_id() || 'digital' !== $it['type'] || ! in_array($o['status'], self::paid_statuses(), true)) {
            wp_die(esc_html(wipishop_t('دسترسی به این فایل مجاز نیست.')), '', [ 'response' => 403 ]);
        }
        if ((int) $it['dl_limit'] > 0 && (int) $it['dl_count'] >= (int) $it['dl_limit']) {
            wp_die(esc_html(wipishop_t('سقف دانلود این فایل تمام شده است؛ با پشتیبانی تماس بگیرید.')), '', [ 'response' => 403 ]);
        }
        $pid = (int) $it['product_id'];
        $rel = (string) get_post_meta($pid, '_ws_file_path', true);
        $url = (string) get_post_meta($pid, '_ws_file_url', true);

        if ($rel) {
            $up   = wp_upload_dir();
            $base = realpath(trailingslashit($up['basedir']) . WIPIShop_Products::DIR);
            $real = realpath(trailingslashit($up['basedir']) . $rel);
            if (! $base || ! $real || 0 !== strpos($real, $base . DIRECTORY_SEPARATOR) || ! is_file($real)) {
                wp_die(esc_html(wipishop_t('فایل پیدا نشد؛ با پشتیبانی تماس بگیرید.')), '', [ 'response' => 404 ]);
            }
            $wpdb->query($wpdb->prepare('UPDATE ' . WIPIShop_Install::table('order_items') . ' SET dl_count=dl_count+1 WHERE id=%d', $item_id)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $name = (string) get_post_meta($pid, '_ws_file_name', true);
            $name = $name ? $name : basename($real);
            nocache_headers();
            while (ob_get_level()) {
                ob_end_clean();
            }
            header('Content-Type: application/octet-stream');
            header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name));
            header('Content-Length: ' . filesize($real));
            header('X-Content-Type-Options: nosniff');
            readfile($real); // phpcs:ignore WordPress.WP.AlternativeFunctions
            exit;
        }
        if ($url) {
            $wpdb->query($wpdb->prepare('UPDATE ' . WIPIShop_Install::table('order_items') . ' SET dl_count=dl_count+1 WHERE id=%d', $item_id)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            wp_redirect(esc_url_raw($url)); // phpcs:ignore WordPress.Security.SafeRedirect
            exit;
        }
        wp_die(esc_html(wipishop_t('برای این محصول فایلی ثبت نشده است.')), '', [ 'response' => 404 ]);
    }
}
