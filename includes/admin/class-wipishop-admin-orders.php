<?php
defined('ABSPATH') || exit;

final class WIPIShop_Admin_Orders
{
    public static function init(): void
    {
        add_action('admin_post_wipishop_order_update', [ __CLASS__, 'update' ]);
        add_action('admin_post_wipishop_order_refund', [ __CLASS__, 'refund' ]);
    }

    /** @return array{rows:array,total:int} */
    public static function query(string $status, int $search_id, int $limit, int $offset): array
    {
        global $wpdb;
        $tbl   = WIPIShop_Install::table('orders');
        $where = '1=1';
        $args  = [];
        if ($status && isset(WIPIShop_Orders::statuses()[ $status ])) {
            $where .= ' AND status=%s';
            $args[] = $status;
        }
        if ($search_id) {
            $where .= ' AND id=%d';
            $args[] = $search_id;
        }
        $sql_t = "SELECT COUNT(*) FROM $tbl WHERE $where";
        $sql_r = "SELECT * FROM $tbl WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d";
        $total = (int) ($args ? $wpdb->get_var($wpdb->prepare($sql_t, $args)) : $wpdb->get_var($sql_t)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows  = (array) $wpdb->get_results($wpdb->prepare($sql_r, array_merge($args, [ $limit, $offset ])), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        return [ 'rows' => $rows, 'total' => $total ];
    }

    public static function table(array $rows): void
    {
        echo '<div class="wsa-tablewrap"><table class="widefat striped"><thead><tr><th>' . esc_html(wipishop_t('سفارش')) . '</th><th>' . esc_html(wipishop_t('مشتری')) . '</th><th>' . esc_html(wipishop_t('نوع')) . '</th><th>' . esc_html(wipishop_t('وضعیت')) . '</th><th>' . esc_html(wipishop_t('مبلغ')) . '</th><th>' . esc_html(wipishop_t('تاریخ')) . '</th></tr></thead><tbody>';
        if (! $rows) {
            echo '<tr><td colspan="6">' . esc_html(wipishop_t('سفارشی وجود ندارد.')) . '</td></tr>';
        }
        foreach ($rows as $r) {
            $u    = get_userdata((int) $r['user_id']);
            $kind = 'topup' === $r['kind'] ? wipishop_t('شارژ کیف پول') : ( $r['has_physical'] ? wipishop_t('فیزیکی') : wipishop_t('مجازی') );
            echo '<tr><td><a href="' . esc_url(admin_url('admin.php?page=wipi-shop-orders&order=' . (int) $r['id'])) . '"><b>' . esc_html(WIPIShop_Util::digits('#' . $r['id'])) . '</b></a></td><td>' . esc_html($u ? $u->display_name : '—') . '</td><td>' . esc_html($kind) . '</td><td><span class="wsa-st wsa-st--' . esc_attr($r['status']) . '">' . esc_html(WIPIShop_Orders::status_label($r['status'])) . '</span></td><td>' . esc_html(WIPIShop_Util::price((float) $r['total'])) . '</td><td>' . esc_html(WIPIShop_Util::date($r['created_at'], true)) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function page(): void
    {
        $oid = isset($_GET['order']) ? absint($_GET['order']) : 0; // phpcs:ignore WordPress.Security.NonceVerification
        WIPIShop_Admin::open(wipishop_t('سفارش‌ها'));
        if ($oid) {
            self::detail($oid);
            WIPIShop_Admin::close();
            return;
        }
        global $wpdb;
        $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        $sid    = isset($_GET['s']) ? absint(preg_replace('/\D/', '', WIPIShop_Util::ascii_digits(sanitize_text_field(wp_unslash($_GET['s']))))) : 0; // phpcs:ignore WordPress.Security.NonceVerification
        $pg     = isset($_GET['pg']) ? max(1, absint($_GET['pg'])) : 1; // phpcs:ignore WordPress.Security.NonceVerification
        $per    = 25;
        $res    = self::query($status, $sid, $per, ($pg - 1) * $per);

        $counts = [];
        foreach ((array) $wpdb->get_results('SELECT status, COUNT(*) c FROM ' . WIPIShop_Install::table('orders') . ' GROUP BY status', ARRAY_A) as $c) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $counts[ $c['status'] ] = (int) $c['c'];
        }
        echo '<nav class="wsa-tabs"><a class="' . ('' === $status ? 'is-on' : '') . '" href="' . esc_url(admin_url('admin.php?page=wipi-shop-orders')) . '">' . esc_html(wipishop_t('همه')) . '</a>';
        foreach (WIPIShop_Orders::statuses() as $k => $v) {
            echo '<a class="' . ($status === $k ? 'is-on' : '') . '" href="' . esc_url(admin_url('admin.php?page=wipi-shop-orders&status=' . $k)) . '">' . esc_html($v) . ' <i>' . esc_html(WIPIShop_Util::digits((string) ($counts[ $k ] ?? 0))) . '</i></a>';
        }
        echo '</nav><div class="wsa-card"><form method="get" class="wsa-inline"><input type="hidden" name="page" value="wipi-shop-orders"><label>' . esc_html(wipishop_t('شمارهٔ سفارش')) . '<input type="text" name="s" value="' . ($sid ? esc_attr((string) $sid) : '') . '" dir="ltr"></label><button class="button" type="submit">' . esc_html(wipishop_t('جستجو')) . '</button></form>';
        self::table($res['rows']);
        $pages = (int) ceil($res['total'] / $per);
        if ($pages > 1) {
            echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post((string) paginate_links([ 'base' => add_query_arg('pg', '%#%'), 'format' => '', 'total' => $pages, 'current' => $pg ])) . '</div></div>';
        }
        echo '</div>';
        echo WIPIShop_Addons::upsell([ 'invoice', 'email', 'sms' ], wipishop_t('فاکتور، ایمیل و پیامک سفارش‌ها می‌خواهید؟')); // phpcs:ignore WordPress.Security.EscapeOutput
        WIPIShop_Admin::close();
    }

    private static function detail(int $id): void
    {
        $o = WIPIShop_Orders::get($id);
        if (! $o) {
            echo '<div class="notice notice-error"><p>' . esc_html(wipishop_t('سفارش پیدا نشد.')) . '</p></div>';
            return;
        }
        $u = get_userdata($o['user_id']);
        echo '<p><a href="' . esc_url(admin_url('admin.php?page=wipi-shop-orders')) . '">‹ ' . esc_html(wipishop_t('بازگشت به فهرست')) . '</a></p>';
        echo '<div class="wsa-cols"><div>';
        echo '<div class="wsa-card"><h2>' . esc_html(sprintf(wipishop_t('سفارش %s'), WIPIShop_Util::digits('#' . $id))) . ' <span class="wsa-st wsa-st--' . esc_attr($o['status']) . '">' . esc_html(WIPIShop_Orders::status_label($o['status'])) . '</span></h2>';
        echo '<p>' . esc_html(WIPIShop_Util::date($o['created_at'], true)) . ' · ' . esc_html($u ? $u->display_name . ' (' . $u->user_email . ')' : '—') . '</p>';
        if ('topup' === $o['kind']) {
            echo '<p><b>' . esc_html(wipishop_t('شارژ کیف پول')) . ':</b> ' . esc_html(WIPIShop_Util::price((float) $o['total'])) . '</p>';
        } else {
            echo '<div class="wsa-tablewrap"><table class="widefat striped"><thead><tr><th>' . esc_html(wipishop_t('محصول')) . '</th><th>' . esc_html(wipishop_t('تعداد')) . '</th><th>' . esc_html(wipishop_t('قیمت')) . '</th></tr></thead><tbody>';
            foreach ($o['items'] as $it) {
                echo '<tr><td>' . esc_html(WIPIShop_Orders::item_name($it)) . ' <small>(' . esc_html('digital' === $it['type'] ? wipishop_t('مجازی') : wipishop_t('فیزیکی')) . ')</small></td><td>' . esc_html(WIPIShop_Util::digits((string) $it['qty'])) . '</td><td>' . esc_html(WIPIShop_Util::price((float) $it['price'] * (int) $it['qty'])) . '</td></tr>';
            }
            echo '</tbody></table></div>';
            echo '<dl class="wsa-dl"><div><dt>' . esc_html(wipishop_t('جمع کالاها')) . '</dt><dd>' . esc_html(WIPIShop_Util::price((float) $o['subtotal'])) . '</dd></div>';
            if ((float) $o['discount'] > 0) {
                echo '<div><dt>' . esc_html(wipishop_t('تخفیف')) . ' ' . esc_html($o['coupon']) . '</dt><dd>− ' . esc_html(WIPIShop_Util::price((float) $o['discount'])) . '</dd></div>';
            }
            if ((float) $o['tax'] > 0) {
                echo '<div><dt>' . esc_html(wipishop_t('مالیات')) . '</dt><dd>' . esc_html(WIPIShop_Util::price((float) $o['tax'])) . '</dd></div>';
            }
            echo '<div><dt>' . esc_html(wipishop_t('هزینهٔ ارسال')) . '</dt><dd>' . esc_html(WIPIShop_Util::price((float) $o['shipping'])) . '</dd></div><div class="is-total"><dt>' . esc_html(wipishop_t('مبلغ کل')) . '</dt><dd>' . esc_html(WIPIShop_Util::price((float) $o['total'])) . '</dd></div></dl>';
        }
        echo '<p><b>' . esc_html(wipishop_t('روش پرداخت')) . ':</b> ' . esc_html($o['gateway'] ? $o['gateway'] : '—') . ' · <b>' . esc_html(wipishop_t('کد پیگیری')) . ':</b> <span dir="ltr">' . esc_html($o['gateway_ref'] ? $o['gateway_ref'] : '—') . '</span></p></div>';

        $labels = [];
        foreach (WIPIShop_Settings::fields() as $f) {
            $labels[ $f['key'] ] = $f['label'];
        }
        if ($o['fields']) {
            echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('اطلاعات مشتری')) . '</h2><dl class="wsa-dl">';
            foreach ($o['fields'] as $k => $v) {
                if ('' !== $v) {
                    echo '<div><dt>' . esc_html($labels[ $k ] ?? $k) . '</dt><dd>' . esc_html($v) . '</dd></div>';
                }
            }
            echo '</dl></div>';
        }
        echo '</div><div>';

        echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('مدیریت سفارش')) . '</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('wipishop_order_update');
        echo '<input type="hidden" name="action" value="wipishop_order_update"><input type="hidden" name="order" value="' . (int) $id . '">';
        echo '<p><label>' . esc_html(wipishop_t('وضعیت')) . '<br><select name="status" class="widefat">';
        foreach (WIPIShop_Orders::statuses() as $k => $v) {
            echo '<option value="' . esc_attr($k) . '"' . selected($o['status'], $k, false) . '>' . esc_html($v) . '</option>';
        }
        echo '</select></label></p>';
        if ($o['has_physical']) {
            echo '<p><label>' . esc_html(wipishop_t('کد رهگیری مرسوله')) . '<br><input type="text" name="tracking" class="widefat" dir="ltr" value="' . esc_attr($o['tracking']) . '"></label></p>';
        }
        echo '<p><label>' . esc_html(wipishop_t('پیام برای مشتری (اختیاری)')) . '<br><textarea name="note" rows="3" class="widefat"></textarea></label></p>';
        echo '<p><label>' . esc_html(wipishop_t('یادداشت داخلی')) . '<br><textarea name="admin_note" rows="3" class="widefat">' . esc_textarea((string) $o['admin_note']) . '</textarea></label></p>';
        echo '<p><button class="button button-primary" type="submit">' . esc_html(wipishop_t('بروزرسانی سفارش')) . '</button></p></form>';
        if ('order' === $o['kind'] && WIPIShop_Addons::has('invoice')) {
            echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url(WIPIShop_Invoice::url((int) $id)) . '">' . esc_html(wipishop_t('مشاهده و چاپ فاکتور')) . '</a></p>';
        }

        if ('order' === $o['kind'] && WIPIShop_Addons::has('wallet') && in_array($o['status'], WIPIShop_Orders::paid_statuses(), true)) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(' . esc_attr(wp_json_encode(wipishop_t('مبلغ سفارش به کیف پول مشتری برگردانده شود؟'))) . ')">';
            wp_nonce_field('wipishop_order_refund');
            echo '<input type="hidden" name="action" value="wipishop_order_refund"><input type="hidden" name="order" value="' . (int) $id . '"><button class="button" type="submit">' . esc_html(wipishop_t('بازگشت وجه به کیف پول')) . '</button></form>';
        }
        echo '</div></div></div>';
    }

    public static function update(): void
    {
        WIPIShop_Admin::guard('wipishop_order_update');
        global $wpdb;
        $id = isset($_POST['order']) ? absint($_POST['order']) : 0;
        $o  = WIPIShop_Orders::get($id);
        if (! $o) {
            WIPIShop_Admin::go('wipi-shop-orders', wipishop_t('سفارش پیدا نشد.'), true);
        }
        $note = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
        if (isset($_POST['tracking'])) {
            WIPIShop_Orders::tracking($id, sanitize_text_field(wp_unslash($_POST['tracking'])));
        }
        $wpdb->update(WIPIShop_Install::table('orders'), [ 'admin_note' => isset($_POST['admin_note']) ? sanitize_textarea_field(wp_unslash($_POST['admin_note'])) : '' ], [ 'id' => $id ]);
        $new = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : $o['status'];
        WIPIShop_Orders::update_status($id, $new, $note);
        WIPIShop_Admin::go('wipi-shop-orders', wipishop_t('سفارش بروزرسانی شد.'), false, [ 'order' => $id ]);
    }

    public static function refund(): void
    {
        WIPIShop_Admin::guard('wipishop_order_refund');
        if (! WIPIShop_Addons::has('wallet')) {
            WIPIShop_Admin::go('wipi-shop-orders', wipishop_t('بازگشت وجه به کیف پول نیاز به افزودنی کیف پول دارد.'), true);
        }
        WIPIShop_Activity::log('order_refund', wipishop_t('بازپرداخت سفارش'));
        $id = isset($_POST['order']) ? absint($_POST['order']) : 0;
        $o  = WIPIShop_Orders::get($id);
        if (! $o || 'order' !== $o['kind'] || ! in_array($o['status'], WIPIShop_Orders::paid_statuses(), true)) {
            WIPIShop_Admin::go('wipi-shop-orders', wipishop_t('این سفارش قابل بازگشت وجه نیست.'), true, [ 'order' => $id ]);
        }
        $r = WIPIShop_Wallet::credit((int) $o['user_id'], (float) $o['total'], 'refund', sprintf(wipishop_t('بازگشت وجه سفارش %s'), '#' . $id), 'refund:' . $id);
        if (is_wp_error($r)) {
            WIPIShop_Admin::go('wipi-shop-orders', $r->get_error_message(), true, [ 'order' => $id ]);
        }
        WIPIShop_Orders::update_status($id, 'refunded', wipishop_t('مبلغ سفارش به کیف پول شما برگشت داده شد.'));
        WIPIShop_Admin::go('wipi-shop-orders', wipishop_t('مبلغ به کیف پول مشتری برگشت.'), false, [ 'order' => $id ]);
    }
}
