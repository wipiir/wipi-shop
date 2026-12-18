<?php
defined('ABSPATH') || exit;

/** Admin activity log (who changed what). Kept for 90 days. */
final class WIPIShop_Activity
{
    public static function table(): string
    {
        return WIPIShop_Install::table('activity');
    }

    public static function create_table(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(40) NOT NULL DEFAULT '',
  description varchar(255) NOT NULL DEFAULT '',
  ip varchar(45) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY action (action),
  KEY created_at (created_at)
) " . $wpdb->get_charset_collate() . ';');
    }

    public static function init(): void
    {
        if (! wp_next_scheduled('wipishop_purge_activity')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'wipishop_purge_activity');
        }
        add_action('wipishop_purge_activity', [ __CLASS__, 'purge_old' ]);
        add_action('wipishop_order_status', static function ($id, $old, $new) {
            if (is_admin() && current_user_can(WIPIShop_Admin::cap())) {
                self::log('order', sprintf(wipishop_t('وضعیت سفارش %1$s: %2$s ← %3$s'), '#' . $id, WIPIShop_Orders::status_label((string) $old), WIPIShop_Orders::status_label((string) $new)));
            }
        }, 10, 3);
    }

    public static function log(string $action, string $description = ''): void
    {
        global $wpdb;
        $wpdb->insert(self::table(), [
            'user_id'     => get_current_user_id(),
            'action'      => sanitize_key($action),
            'description' => mb_substr(sanitize_text_field($description), 0, 250),
            'ip'          => WIPIShop_Util::ip(),
            'created_at'  => WIPIShop_Util::now(),
        ]);
    }

    public static function purge_old(): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::table() . ' WHERE created_at < %s', gmdate('Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS))); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }

    public static function page(): void
    {
        global $wpdb;
        $t      = self::table();
        $per    = 30;
        $paged  = max(1, (int) ($_GET['paged'] ?? 1)); // phpcs:ignore WordPress.Security.NonceVerification
        $filter = sanitize_key(wp_unslash($_GET['act'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification
        $where  = $filter ? $wpdb->prepare(' WHERE action=%s', $filter) : '';
        $total  = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t$where"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows   = $wpdb->get_results($wpdb->prepare("SELECT * FROM $t$where ORDER BY id DESC LIMIT %d OFFSET %d", $per, ($paged - 1) * $per), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $acts   = $wpdb->get_col("SELECT DISTINCT action FROM $t ORDER BY action"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

        WIPIShop_Admin::open(wipishop_t('لاگ فعالیت‌ها'));
        echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('آخرین فعالیت‌های مدیران')) . '<small>' . esc_html(wipishop_t('۹۰ روز اخیر نگه‌داری می‌شود')) . '</small></h2>';
        echo '<form method="get" class="wsa-toolbar"><input type="hidden" name="page" value="wipi-shop-activity"><select name="act" onchange="this.form.submit()"><option value="">' . esc_html(wipishop_t('همهٔ رویدادها')) . '</option>';
        foreach ($acts as $a) {
            echo '<option value="' . esc_attr($a) . '"' . selected($filter, $a, false) . '>' . esc_html($a) . '</option>';
        }
        echo '</select></form>';
        if (! $rows) {
            echo '<p class="wsa-empty">' . esc_html(wipishop_t('هنوز فعالیتی ثبت نشده است.')) . '</p></div>';
            WIPIShop_Admin::close();
            return;
        }
        echo '<div class="wsa-tablewrap"><table class="wsa-table"><thead><tr><th>' . esc_html(wipishop_t('زمان')) . '</th><th>' . esc_html(wipishop_t('کاربر')) . '</th><th>' . esc_html(wipishop_t('رویداد')) . '</th><th>' . esc_html(wipishop_t('شرح')) . '</th><th>IP</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $u = get_userdata((int) $r['user_id']);
            echo '<tr><td>' . esc_html(WIPIShop_Util::date($r['created_at'], true)) . '</td><td>' . esc_html($u ? $u->display_name : '—') . '</td><td><span class="wsa-pill">' . esc_html($r['action']) . '</span></td><td>' . esc_html($r['description']) . '</td><td dir="ltr">' . esc_html($r['ip']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
        $pages = (int) ceil($total / $per);
        if ($pages > 1) {
            echo '<div class="wsa-pager">' . wp_kses_post(paginate_links([ 'base' => add_query_arg('paged', '%#%'), 'format' => '', 'current' => $paged, 'total' => $pages, 'prev_text' => '‹', 'next_text' => '›' ])) . '</div>';
        }
        echo '</div>';
        WIPIShop_Admin::close();
    }
}
