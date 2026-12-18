<?php
defined('ABSPATH') || exit;

final class WIPIShop_Install
{
    public static function table(string $name): string
    {
        global $wpdb;
        return $wpdb->prefix . 'wipishop_' . $name;
    }

    public static function activate(): void
    {
        self::create_tables();
        self::create_pages();
        WIPIShop_Products::register();
        flush_rewrite_rules();
        update_option('wipishop_db_rev', WIPISHOP_DB_REV, false);
        if (! get_option('wipishop_setup_done')) {
            set_transient('wipishop_redirect_setup', 1, 120);
        }
    }

    public static function maybe_upgrade(): void
    {
        if ((int) get_option('wipishop_db_rev') !== WIPISHOP_DB_REV) {
            self::create_tables();
            update_option('wipishop_db_rev', WIPISHOP_DB_REV, false);
        }
    }

    public static function create_tables(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();

        $sql   = [];
        $sql[] = 'CREATE TABLE ' . self::table('orders') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(10) NOT NULL DEFAULT 'order',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'pending',
  subtotal decimal(18,2) NOT NULL DEFAULT 0,
  shipping decimal(18,2) NOT NULL DEFAULT 0,
  discount decimal(18,2) NOT NULL DEFAULT 0,
  total decimal(18,2) NOT NULL DEFAULT 0,
  coupon varchar(60) NOT NULL DEFAULT '',
  has_physical tinyint(1) NOT NULL DEFAULT 0,
  gateway varchar(30) NOT NULL DEFAULT '',
  gateway_ref varchar(100) NOT NULL DEFAULT '',
  fields longtext NULL,
  stock_reduced tinyint(1) NOT NULL DEFAULT 0,
  tax decimal(18,2) NOT NULL DEFAULT 0,
  tracking varchar(120) NOT NULL DEFAULT '',
  admin_note text NULL,
  created_at datetime NOT NULL,
  paid_at datetime NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id),
  KEY status (status)
) $c;";

        $sql[] = 'CREATE TABLE ' . self::table('order_items') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(255) NOT NULL DEFAULT '',
  type varchar(10) NOT NULL DEFAULT 'physical',
  variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  variation varchar(255) NOT NULL DEFAULT '',
  qty int(11) NOT NULL DEFAULT 1,
  price decimal(18,2) NOT NULL DEFAULT 0,
  dl_count int(11) NOT NULL DEFAULT 0,
  dl_limit int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY order_id (order_id)
) $c;";

        $sql[] = 'CREATE TABLE ' . self::table('wallet') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  amount decimal(18,2) NOT NULL,
  balance decimal(18,2) NOT NULL DEFAULT 0,
  type varchar(20) NOT NULL DEFAULT 'manual',
  ref varchar(100) NULL,
  note varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uniq_ref (user_id,type,ref),
  KEY user_id (user_id)
) $c;";

        $sql[] = 'CREATE TABLE ' . self::table('tickets') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  subject varchar(200) NOT NULL DEFAULT '',
  dept varchar(80) NOT NULL DEFAULT '',
  priority varchar(10) NOT NULL DEFAULT 'normal',
  status varchar(12) NOT NULL DEFAULT 'open',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id),
  KEY status (status)
) $c;";

        $sql[] = 'CREATE TABLE ' . self::table('ticket_msgs') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  ticket_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  is_staff tinyint(1) NOT NULL DEFAULT 0,
  message longtext NOT NULL,
  attachments longtext NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY ticket_id (ticket_id)
) $c;";

        $sql[] = 'CREATE TABLE ' . self::table('notifs') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  title varchar(200) NOT NULL DEFAULT '',
  body text NULL,
  url varchar(255) NOT NULL DEFAULT '',
  is_read tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY user_read (user_id,is_read)
) $c;";

        $sql[] = 'CREATE TABLE ' . self::table('coupons') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  code varchar(60) NOT NULL,
  type varchar(10) NOT NULL DEFAULT 'percent',
  amount decimal(18,2) NOT NULL DEFAULT 0,
  min_total decimal(18,2) NOT NULL DEFAULT 0,
  usage_limit int(11) NOT NULL DEFAULT 0,
  used int(11) NOT NULL DEFAULT 0,
  expires date NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY code (code)
) $c;";

        $sql[] = 'CREATE TABLE ' . self::table('reviews') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  product_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  rating tinyint(1) NOT NULL DEFAULT 5,
  content text NULL,
  status varchar(10) NOT NULL DEFAULT 'pending',
  verified tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uniq_user_product (user_id,product_id),
  KEY product_status (product_id,status)
) $c;";

        foreach ($sql as $q) {
            dbDelta($q);
        }
        WIPIShop_Activity::create_table();
    }

    public static function create_pages(): void
    {
        $pages = get_option('wipishop_pages', []);
        $pages = is_array($pages) ? $pages : [];
        $defs  = [
            'shop'     => [ wipishop_t('فروشگاه'), '[wipishop_shop]' ],
            'cart'     => [ wipishop_t('سبد خرید'), '[wipishop_cart]' ],
            'checkout' => [ wipishop_t('تسویه‌حساب'), '[wipishop_checkout]' ],
            'account'  => [ wipishop_t('حساب من'), '[wipishop_account]' ],
            'login'    => [ wipishop_t('ورود و ثبت‌نام'), '[wipishop_login]' ],
        ];
        foreach ($defs as $key => $d) {
            $id = isset($pages[ $key ]) ? (int) $pages[ $key ] : 0;
            if ($id && 'publish' === get_post_status($id)) {
                continue;
            }
            $new = wp_insert_post([
                'post_title'   => $d[0],
                'post_content' => $d[1],
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ]);
            if ($new && ! is_wp_error($new)) {
                $pages[ $key ] = (int) $new;
            }
        }
        update_option('wipishop_pages', $pages, false);
    }

    /** Full cleanup used by uninstall.php when the admin enabled "remove data". */
    public static function purge(): void
    {
        global $wpdb;
        foreach ([ 'orders', 'order_items', 'wallet', 'tickets', 'ticket_msgs', 'notifs', 'coupons', 'reviews', 'activity' ] as $t) {
            $wpdb->query('DROP TABLE IF EXISTS ' . self::table($t)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        }
        $ids = get_posts([ 'post_type' => 'wipishop_product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ]);
        foreach ($ids as $id) {
            wp_delete_post((int) $id, true);
        }
        $pages = get_option('wipishop_pages', []);
        if (is_array($pages)) {
            foreach ($pages as $id) {
                wp_delete_post((int) $id, true);
            }
        }
        foreach ([ 'wipishop_settings', 'wipishop_fields', 'wipishop_zones', 'wipishop_pages', 'wipishop_db_rev', 'wipishop_setup_done', 'wipishop_wb_v1', 'wipishop_wb_rev', 'wipib_layouts', 'wipishop_migrate_map', 'wipishop_migrate_last' ] as $o) {
            delete_option($o);
        }
        // Guest carts, rate-limit counters and other short-lived data.
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_wipishop\\_%' OR option_name LIKE '\\_transient\\_timeout\\_wipishop\\_%'"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'wipishop\\_%'"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }
}
