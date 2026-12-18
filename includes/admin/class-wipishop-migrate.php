<?php
defined('ABSPATH') || exit;

/**
 * WooCommerce -> WIPI Shop migration.
 *
 * Two sources, one screen (فروشگاه > انتقال از ووکامرس):
 *  1. Live data: reads the WooCommerce tables of this very site (WooCommerce itself does not have to be active)
 *     and imports categories, products (simple + variable + downloads), coupons, reviews and orders in small
 *     AJAX batches. Re-running is safe: everything already imported is skipped.
 *  2. Blueprint file: a WooCommerce Blueprint holds store SETTINGS only (currency, tax, shipping, gateways),
 *     never products or orders, so this source maps those settings onto WIPI Shop after a review screen.
 *
 * This file is byte-identical in the free core and in the Pro edition.
 */
final class WIPIShop_Migrate
{
    const PAGE = 'wipi-shop-migrate';
    const MAP  = 'wipishop_migrate_map';
    const LAST = 'wipishop_migrate_last';

    public static function init(): void
    {
        add_action('admin_menu', [ __CLASS__, 'menu' ], 21);
        add_action('wp_ajax_wipishop_migrate', [ __CLASS__, 'ajax' ]);
        add_action('admin_post_wipishop_migrate_bp', [ __CLASS__, 'bp_upload' ]);
        add_action('admin_post_wipishop_migrate_bp_apply', [ __CLASS__, 'bp_apply' ]);
    }

    public static function menu(): void
    {
        add_submenu_page('wipi-shop', wipishop_t('انتقال از ووکامرس'), wipishop_t('انتقال از ووکامرس'), WIPIShop_Admin::cap(), self::PAGE, [ __CLASS__, 'page' ]);
    }

    /* =====================================================================
     * Pure helpers (no database access; unit-testable)
     * ===================================================================== */

    /** WooCommerce Iranian state codes => province names used by WIPI Shop. */
    public static function ir_states(): array
    {
        return [
            'KHZ' => 'خوزستان', 'THR' => 'تهران', 'ILM' => 'ایلام', 'BHR' => 'بوشهر', 'ADL' => 'اردبیل', 'ESF' => 'اصفهان',
            'YZD' => 'یزد', 'KRH' => 'کرمانشاه', 'KRN' => 'کرمان', 'HDN' => 'همدان', 'GZN' => 'قزوین', 'ZJN' => 'زنجان',
            'LRS' => 'لرستان', 'ABZ' => 'البرز', 'EAZ' => 'آذربایجان شرقی', 'WAZ' => 'آذربایجان غربی',
            'CHB' => 'چهارمحال و بختیاری', 'SKH' => 'خراسان جنوبی', 'RKH' => 'خراسان رضوی', 'KHR' => 'خراسان رضوی',
            'NKH' => 'خراسان شمالی', 'SMN' => 'سمنان', 'FRS' => 'فارس', 'QHM' => 'قم', 'KRD' => 'کردستان',
            'KBD' => 'کهگیلویه و بویراحمد', 'GLS' => 'گلستان', 'GIL' => 'گیلان', 'MZN' => 'مازندران', 'MKZ' => 'مرکزی',
            'HRZ' => 'هرمزگان', 'SBN' => 'سیستان و بلوچستان',
        ];
    }

    public static function state_name(string $v): string
    {
        $v = trim($v);
        $c = strtoupper(preg_replace('/^IR[:\-]/i', '', $v));
        $m = self::ir_states();
        if (isset($m[ $c ])) {
            return $m[ $c ];
        }
        foreach (WIPIShop_Settings::provinces() as $p) {
            if (WIPIShop_Settings::norm($p) === WIPIShop_Settings::norm($v)) {
                return $p;
            }
        }
        return $v;
    }

    /** Factor that converts one unit of the given currency to rial. 0 = unknown currency (no conversion). */
    public static function rial_factor(string $code): float
    {
        $f = [ 'IRR' => 1.0, 'IRT' => 10.0, 'IRHR' => 1000.0, 'IRHT' => 10000.0 ];
        return $f[ strtoupper($code) ] ?? 0.0;
    }

    /** Price multiplier from the WooCommerce currency to the unit this shop works in (toman|rial). */
    public static function auto_scale(string $wc_currency, string $shop_unit): float
    {
        $wc = self::rial_factor($wc_currency);
        if ($wc <= 0) {
            return 1.0;
        }
        $shop = 'rial' === $shop_unit ? 1.0 : 10.0;
        return $wc / $shop;
    }

    public static function weight_to_grams(float $w, string $unit): float
    {
        $f = [ 'kg' => 1000.0, 'g' => 1.0, 'lbs' => 453.592, 'oz' => 28.3495 ];
        return round($w * ($f[ $unit ] ?? 1000.0));
    }

    /** Scaled money value as a clean numeric string ("12000", "12.5"). */
    public static function money($v, float $scale): string
    {
        if ('' === $v || null === $v || ! is_numeric($v)) {
            return '';
        }
        $n = round((float) $v * $scale, 2);
        return $n < 0 ? '0' : (string) (0 + $n);
    }

    /** Cartesian product of option lists, capped. @param array<string,array<int,string>> $sets */
    public static function product(array $sets, int $cap = 300): array
    {
        $out = [ [] ];
        foreach ($sets as $k => $vals) {
            $next = [];
            foreach ($out as $acc) {
                foreach ($vals as $v) {
                    $next[] = $acc + [ $k => $v ];
                    if (count($next) >= $cap) {
                        break 2;
                    }
                }
            }
            $out = $next;
        }
        return $out;
    }

    public static function map_status(string $s): array
    {
        $s = preg_replace('/^wc-/', '', strtolower($s));
        $map = [
            'pending' => 'pending', 'on-hold' => 'onhold', 'processing' => 'processing', 'completed' => 'completed',
            'cancelled' => 'cancelled', 'refunded' => 'refunded', 'failed' => 'failed', 'shipped' => 'shipped',
        ];
        if (isset($map[ $s ])) {
            return [ $map[ $s ], false ];
        }
        if (false !== strpos($s, 'ship') || false !== strpos($s, 'sent')) {
            return [ 'shipped', true ];
        }
        if (false !== strpos($s, 'complete') || false !== strpos($s, 'deliver')) {
            return [ 'completed', true ];
        }
        if (false !== strpos($s, 'cancel')) {
            return [ 'cancelled', true ];
        }
        if (false !== strpos($s, 'refund')) {
            return [ 'refunded', true ];
        }
        if (false !== strpos($s, 'fail')) {
            return [ 'failed', true ];
        }
        return [ 'onhold', true ];
    }

    /** WooCommerce payment method id => WIPI Shop gateway key ('' when unknown). */
    public static function map_gateway(string $id): string
    {
        $id = strtolower($id);
        if ('' === $id) {
            return '';
        }
        if ('bacs' === $id || 'cheque' === $id) {
            return 'bank';
        }
        if ('cod' === $id) {
            return 'cod';
        }
        foreach ([ 'zarinpal' => 'zarinpal', 'zpal' => 'zarinpal', 'zibal' => 'zibal', 'idpay' => 'idpay', 'payping' => 'payping', 'nextpay' => 'nextpay', 'payir' => 'payir', 'pay.ir' => 'payir', 'vandar' => 'vandar', 'saman' => 'saman', 'mellat' => 'mellat', 'parsian' => 'parsian' ] as $needle => $gw) {
            if (false !== strpos($id, $needle)) {
                return $gw;
            }
        }
        if (false !== strpos($id, 'wallet')) {
            return 'wallet';
        }
        return '';
    }

    /* =====================================================================
     * Blueprint parsing (pure) — settings plan
     * ===================================================================== */

    /**
     * Turn a decoded Blueprint into a reviewable plan.
     *
     * @return array{items:array<int,array>,info:array<int,string>,stats:array}
     */
    public static function plan_from_blueprint(array $bp, array $current = []): array
    {
        $opts = $gateways = $zones = $locs = $methods = $rates = [];
        $plugins = $themes = $other = [];
        foreach ((array) ($bp['steps'] ?? []) as $s) {
            if (! is_array($s)) {
                continue;
            }
            $name = (string) ($s['step'] ?? '');
            switch ($name) {
                case 'setSiteOptions':
                    foreach ((array) ($s['options'] ?? []) as $k => $v) {
                        $opts[ (string) $k ] = $v;
                    }
                    break;
                case 'setWCPaymentGateways':
                    foreach ((array) ($s['payment_gateways'] ?? []) as $gid => $g) {
                        if (is_array($g)) {
                            $gateways[ (string) $gid ] = $g;
                        }
                    }
                    break;
                case 'setWCShipping':
                    $v       = (array) ($s['values'] ?? []);
                    $zones   = array_merge($zones, array_values((array) ($v['shipping_zones'] ?? [])));
                    $locs    = array_merge($locs, array_values((array) ($v['shipping_locations'] ?? [])));
                    $methods = array_merge($methods, array_values((array) ($v['shipping_methods'] ?? [])));
                    break;
                case 'setWCTaxRates':
                    $rates = array_merge($rates, array_values((array) ($s['values']['rates'] ?? [])));
                    break;
                case 'installPlugin':
                    $plugins[] = self::step_slug($s, 'pluginData', 'pluginZipFile');
                    break;
                case 'installTheme':
                    $themes[] = self::step_slug($s, 'themeData', 'themeZipFile');
                    break;
                case '':
                    break;
                default:
                    $other[ $name ] = ($other[ $name ] ?? 0) + 1;
            }
        }

        $items = [];
        $gen   = [];
        $info  = [];

        // Currency, position, separators.
        $cur = strtoupper(trim((string) ($opts['woocommerce_currency'] ?? '')));
        if ('' !== $cur) {
            if (in_array($cur, [ 'IRT', 'IRHT' ], true)) {
                $gen['general.currency'] = 'تومان';
                $gen['payments.gw_unit'] = 'toman';
            } elseif (in_array($cur, [ 'IRR', 'IRHR' ], true)) {
                $gen['general.currency'] = 'ریال';
                $gen['payments.gw_unit'] = 'rial';
            } else {
                $gen['general.currency'] = $cur;
            }
            if (in_array($cur, [ 'IRHT', 'IRHR' ], true)) {
                $info[] = 'واحد پول «هزار تومان/هزار ریال» در ویپی شاپ وجود ندارد؛ قیمت‌ها هنگام انتقال محصولات به واحد اصلی تبدیل می‌شوند.';
            }
        }
        if (isset($opts['woocommerce_currency_pos'])) {
            $gen['general.currency_pos'] = 0 === strpos((string) $opts['woocommerce_currency_pos'], 'left') ? 'before' : 'after';
        }
        if (isset($opts['woocommerce_price_thousand_sep']) && '' !== (string) $opts['woocommerce_price_thousand_sep']) {
            $gen['general.thousand_sep'] = (string) $opts['woocommerce_price_thousand_sep'];
        }
        if (isset($opts['woocommerce_price_num_decimals']) && is_numeric($opts['woocommerce_price_num_decimals'])) {
            $gen['general.decimals'] = max(0, min(3, (int) $opts['woocommerce_price_num_decimals']));
        }
        if ($gen) {
            $items[] = self::item('general', 'واحد پول و قالب نمایش قیمت', $gen, $current);
        }

        // Tax.
        $tax = [];
        if (isset($opts['woocommerce_calc_taxes'])) {
            $tax['tax.on'] = 'yes' === $opts['woocommerce_calc_taxes'] ? 1 : 0;
        }
        if (isset($opts['woocommerce_prices_include_tax'])) {
            $tax['tax.included'] = 'yes' === $opts['woocommerce_prices_include_tax'] ? 1 : 0;
        }
        if ($rates) {
            $r = null;
            foreach ($rates as $cand) {
                $c = strtoupper((string) ($cand['tax_rate_country'] ?? ''));
                if ('' === $c || 'IR' === $c) {
                    $r = $cand;
                    break;
                }
            }
            $r = $r ?? $rates[0];
            if (is_numeric($r['tax_rate'] ?? null)) {
                $tax['tax.rate']     = (float) $r['tax_rate'];
                $tax['tax.shipping'] = ! empty($r['tax_rate_shipping']) && '0' !== (string) $r['tax_rate_shipping'] ? 1 : 0;
            }
            if (count($rates) > 1) {
                $info[] = 'فایل بیش از یک نرخ مالیات دارد؛ ویپی شاپ یک نرخ واحد دارد و نرخ اول مناسب (ایران یا بدون کشور) انتخاب شد.';
            }
        }
        if ($tax) {
            $items[] = self::item('tax', 'مالیات', $tax, $current);
        }

        // Reviews.
        $rev = [];
        if (isset($opts['woocommerce_enable_reviews'])) {
            $rev['reviews.enabled'] = 'yes' === $opts['woocommerce_enable_reviews'] ? 1 : 0;
        }
        if (isset($opts['woocommerce_review_rating_verification_required'])) {
            $rev['reviews.buyers_only'] = 'yes' === $opts['woocommerce_review_rating_verification_required'] ? 1 : 0;
        }
        if ($rev) {
            $items[] = self::item('reviews', 'نظرات محصول', $rev, $current);
        }

        // Payment gateways (switches and titles only; merchant keys are never in a Blueprint).
        $pay   = [];
        $names = [];
        foreach ($gateways as $gid => $g) {
            $key = self::map_gateway((string) $gid);
            if ('' === $key || 'wallet' === $key) {
                $names[] = (string) ($g['title'] ?? $gid);
                continue;
            }
            $on               = 'yes' === ($g['enabled'] ?? 'no') ? 1 : 0;
            $pay[ 'payments.' . $key . '_on' ] = $on;
            if ('' !== trim((string) ($g['title'] ?? ''))) {
                $pay[ 'payments.' . $key . '_title' ] = sanitize_text_field((string) $g['title']);
            }
            if ('bank' === $key && '' !== trim((string) ($g['description'] ?? ''))) {
                $pay['payments.bank_info'] = sanitize_textarea_field((string) $g['description']);
            }
        }
        if ($pay) {
            $items[] = self::item('payments', 'روش‌های پرداخت (فقط روشن/خاموش و عنوان)', $pay, $current);
            $info[] = 'شناسهٔ پذیرنده/کلید درگاه‌ها در بلوپرینت نیست؛ بعد از انتقال در تنظیمات > پرداخت وارد کنید.';
        }
        if ($names) {
            $info[] = sprintf(wipishop_t('درگاه‌هایی که معادل مستقیم در ویپی شاپ ندارند منتقل نشدند: %s'), implode(wipishop_t('، '), $names));
        }

        // Shipping zones.
        $zrows = self::plan_zones($zones, $locs, $methods, $opts);
        if ($zrows['rows']) {
            $items[] = [
                'id'      => 'zones',
                'label'   => 'مناطق و هزینهٔ ارسال',
                'changes' => $zrows['rows'],
                'kind'    => 'zones',
                'checked' => $zrows['all_costs'] ? 1 : 0,
                'note'    => wipishop_t('مناطق ارسال فعلی فروشگاه با این فهرست جایگزین می‌شوند.') . ($zrows['all_costs'] ? '' : wipishop_t(' هزینهٔ برخی روش‌ها در فایل نبود (۰ ثبت می‌شود)؛ پس از اعمال، در تنظیمات > ارسال بررسی کنید.')),
            ];
        }

        if ($plugins || $themes) {
            $info[] = sprintf(wipishop_t('افزونه‌ها/پوسته‌های فهرست‌شده در فایل منتقل نمی‌شوند: %s'), implode(wipishop_t('، '), array_filter(array_merge($plugins, $themes))));
        }
        if ($other) {
            $info[] = sprintf(wipishop_t('گام‌های بلوپرینت که معادلی در ویپی شاپ ندارند و نادیده گرفته شدند: %s'), implode(wipishop_t('، '), array_keys($other)));
        }

        return [
            'items' => $items,
            'info'  => $info,
            'stats' => [ 'steps' => count((array) ($bp['steps'] ?? [])), 'options' => count($opts) ],
        ];
    }

    private static function step_slug(array $s, string $dataKey, string $zipKey): string
    {
        $d = $s[ $dataKey ] ?? ($s[ $zipKey ] ?? []);
        if (is_array($d)) {
            return (string) ($d['slug'] ?? $d['url'] ?? $d['resource'] ?? '');
        }
        return is_string($d) ? $d : '';
    }

    /** One settings item: [id,label,changes=>[path=>[current,new]],kind=>settings,checked]. */
    private static function item(string $id, string $label, array $pairs, array $current): array
    {
        $ch = [];
        foreach ($pairs as $path => $new) {
            $ch[ $path ] = [ $current[ $path ] ?? null, $new ];
        }
        return [ 'id' => $id, 'label' => $label, 'changes' => $ch, 'kind' => 'settings', 'checked' => 1, 'note' => '' ];
    }

    /** Build WIPI Shop zone rows from Blueprint shipping data. */
    private static function plan_zones(array $zones, array $locs, array $methods, array $opts): array
    {
        $byz_loc = [];
        foreach ($locs as $l) {
            $zid = (string) ($l['zone_id'] ?? '');
            $typ = (string) ($l['location_type'] ?? '');
            $cod = (string) ($l['location_code'] ?? '');
            if ('' === $cod) {
                continue;
            }
            if ('state' === $typ) {
                $byz_loc[ $zid ][] = self::state_name(false !== strpos($cod, ':') ? substr($cod, strpos($cod, ':') + 1) : $cod);
            } elseif (in_array($typ, [ 'country', 'continent' ], true)) {
                $byz_loc[ $zid ][] = '*';
            }
        }
        $byz_m = [];
        foreach ($methods as $m) {
            $byz_m[ (string) ($m['zone_id'] ?? '') ][] = $m;
        }
        $names = [];
        foreach ($zones as $z) {
            $names[ (string) ($z['zone_id'] ?? '') ] = (string) ($z['zone_name'] ?? '');
        }
        $ids = array_unique(array_merge(array_keys($names), array_keys($byz_m)));
        $rows = [];
        $all  = true;
        foreach ($ids as $zid) {
            $cost = null;
            $free = 0.0;
            foreach ($byz_m[ $zid ] ?? [] as $m) {
                if (isset($m['is_enabled']) && '0' === (string) $m['is_enabled']) {
                    continue;
                }
                $mid  = (string) ($m['method_id'] ?? '');
                $inst = (string) ($m['instance_id'] ?? '');
                $set  = $opts[ 'woocommerce_' . $mid . '_' . $inst . '_settings' ] ?? null;
                if ('flat_rate' === $mid && is_array($set) && isset($set['cost']) && is_numeric($set['cost']) && null === $cost) {
                    $cost = (float) $set['cost'];
                } elseif ('free_shipping' === $mid && is_array($set) && is_numeric($set['min_amount'] ?? null)) {
                    $free = (float) $set['min_amount'];
                } elseif ('free_shipping' === $mid && $free <= 0 && null === $cost) {
                    $cost = 0.0;
                }
            }
            if (null === $cost) {
                $all  = false;
                $cost = 0.0;
            }
            $st = array_values(array_unique($byz_loc[ $zid ] ?? [ '*' ]));
            $rows[] = [
                'name'      => '' !== ($names[ $zid ] ?? '') ? $names[ $zid ] : sprintf(wipishop_t('منطقه %s'), $zid),
                'states'    => implode("\n", $st),
                'cost'      => $cost,
                'free_over' => $free,
                'per_kg'    => 0,
            ];
        }
        return [ 'rows' => $rows, 'all_costs' => $all ];
    }

    /* =====================================================================
     * Database helpers
     * ===================================================================== */

    private static function has_table(string $name): bool
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($name))) === $name;
    }

    private static function orders_hpos(): bool
    {
        $c = get_transient('wipishop_migrate_hpos');
        if (in_array($c, [ 'yes', 'no' ], true)) {
            return 'yes' === $c;
        }
        $r = self::orders_hpos_probe();
        set_transient('wipishop_migrate_hpos', $r ? 'yes' : 'no', 10 * MINUTE_IN_SECONDS);
        return $r;
    }

    private static function orders_hpos_probe(): bool
    {
        global $wpdb;
        $t = $wpdb->prefix . 'wc_orders';
        if (! self::has_table($t)) {
            return false;
        }
        if ('yes' === get_option('woocommerce_custom_orders_table_enabled')) {
            return true;
        }
        $posts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='shop_order'"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if ($posts > 0) {
            return false;
        }
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE type='shop_order'") > 0; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }

    /** Counts of what could be imported from this site's WooCommerce data. */
    public static function detect(): array
    {
        global $wpdb;
        $p = $wpdb->posts;
        $d = [
            'wc_active'   => class_exists('WooCommerce') || defined('WC_VERSION'),
            'currency'    => (string) get_option('woocommerce_currency', ''),
            'weight_unit' => (string) get_option('woocommerce_weight_unit', 'kg'),
        ];
        $d['cats']     = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy='product_cat'"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $d['products'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM $p WHERE post_type='product' AND post_status IN ('publish','draft','pending','private')"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $d['coupons']  = (int) $wpdb->get_var("SELECT COUNT(*) FROM $p WHERE post_type='shop_coupon' AND post_status IN ('publish','draft','pending')"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $d['reviews']  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} c JOIN $p p ON p.ID=c.comment_post_ID WHERE p.post_type='product' AND c.comment_type IN ('review','') AND c.comment_parent=0 AND c.comment_approved IN ('0','1')"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $d['hpos']     = self::orders_hpos();
        if ($d['hpos']) {
            $d['orders'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE type='shop_order' AND status NOT IN ('trash','auto-draft','draft','wc-checkout-draft')"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        } else {
            $d['orders'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM $p WHERE post_type='shop_order' AND post_status NOT IN ('trash','auto-draft','draft','wc-checkout-draft')"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        }
        return $d;
    }

    private static function map(): array
    {
        $m = get_option(self::MAP, []);
        $m = is_array($m) ? $m : [];
        return $m + [ 'cat' => [], 'ord' => [] ];
    }

    private static function save_map(array $m): void
    {
        update_option(self::MAP, $m, false);
    }

    private static function pm(int $id, string $key)
    {
        return get_post_meta($id, $key, true);
    }

    /** Terms of a post in a (possibly unregistered) taxonomy, straight from SQL. */
    private static function terms_of(int $post_id, string $taxonomy): array
    {
        global $wpdb;
        return (array) $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT t.term_id, t.name, t.slug FROM {$wpdb->term_relationships} r
             JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id=r.term_taxonomy_id
             JOIN {$wpdb->terms} t ON t.term_id=x.term_id
             WHERE r.object_id=%d AND x.taxonomy=%s ORDER BY r.term_order, t.name",
            $post_id,
            $taxonomy
        ));
    }

    private static function attr_label(string $taxonomy): string
    {
        global $wpdb;
        $slug = preg_replace('/^pa_/', '', $taxonomy);
        $tbl  = $wpdb->prefix . 'woocommerce_attribute_taxonomies';
        if (self::has_table($tbl)) {
            $l = $wpdb->get_var($wpdb->prepare("SELECT attribute_label FROM $tbl WHERE attribute_name=%s", $slug)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            if ($l) {
                return sanitize_text_field((string) $l);
            }
        }
        return sanitize_text_field(ucfirst(str_replace([ '-', '_' ], ' ', $slug)));
    }

    /** New WIPI Shop product id for a WooCommerce product id (0 = not imported). */
    private static function new_product_id(int $wc): int
    {
        global $wpdb;
        $id = (int) $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_ws_wc_id' AND meta_value=%s LIMIT 1", (string) $wc)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if ($id && WIPIShop_Products::CPT === get_post_type($id) && 'trash' !== get_post_status($id)) {
            return $id;
        }
        return 0;
    }

    /** @param int[] $wc_ids @return array<int,int> wc id => new id */
    private static function new_product_ids(array $wc_ids): array
    {
        global $wpdb;
        $wc_ids = array_values(array_unique(array_filter(array_map('intval', $wc_ids))));
        if (! $wc_ids) {
            return [];
        }
        $in   = implode(',', array_fill(0, count($wc_ids), '%s'));
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT meta_value wc, post_id id FROM {$wpdb->postmeta} WHERE meta_key='_ws_wc_id' AND meta_value IN ($in)", array_map('strval', $wc_ids)), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders
        $out  = [];
        foreach ($rows as $r) {
            if (WIPIShop_Products::CPT === get_post_type((int) $r['id'])) {
                $out[ (int) $r['wc'] ] = (int) $r['id'];
            }
        }
        return $out;
    }

    /* =====================================================================
     * AJAX batch runner
     * ===================================================================== */

    public static function ajax(): void
    {
        if (! current_user_can(WIPIShop_Admin::cap())) {
            wp_send_json_error([ 'message' => wipishop_t('دسترسی ندارید.') ], 403);
        }
        check_ajax_referer('wipishop_migrate', 'nonce');
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput
        @set_time_limit(90);
        $step  = sanitize_key(wp_unslash($_POST['step'] ?? ''));
        $after = max(0, (int) ($_POST['after'] ?? 0));
        $scale = (string) ($_POST['scale'] ?? 'auto');
        $o     = [
            'dry'      => ! empty($_POST['dry']),
            'keep_ids' => ! empty($_POST['keep_ids']),
            'scale'    => 'auto' === $scale ? self::auto_scale((string) get_option('woocommerce_currency', ''), (string) WIPIShop_Settings::get('payments', 'gw_unit', 'toman')) : max(0.0001, (float) $scale),
            'wunit'    => (string) get_option('woocommerce_weight_unit', 'kg'),
        ];
        // phpcs:enable
        $res = [ 'done' => true, 'after' => $after, 'seen' => 0, 'created' => 0, 'skipped' => 0, 'failed' => 0, 'warn' => [] ];
        try {
            switch ($step) {
                case 'cats':
                    self::run_cats($o, $res);
                    break;
                case 'products':
                    self::run_products($after, $o, $res);
                    break;
                case 'coupons':
                    self::run_coupons($after, $o, $res);
                    break;
                case 'reviews':
                    self::run_reviews($after, $o, $res);
                    break;
                case 'orders':
                    self::run_orders($after, $o, $res, self::orders_hpos());
                    break;
                case 'finish':
                    if (empty($o['dry'])) {
                        $tot = [];
                        foreach ([ 'cats', 'products', 'coupons', 'reviews', 'orders' ] as $k) {
                            $tot[ $k ] = max(0, (int) ($_POST['tot'][ $k ] ?? 0)); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
                        }
                        update_option(self::LAST, [ 'at' => WIPIShop_Util::now(), 'totals' => $tot ], false);
                        WIPIShop_Activity::log('migrate_wc', wipishop_t('انتقال از ووکامرس انجام شد'));
                    }
                    break;
                default:
                    wp_send_json_error([ 'message' => 'bad step' ], 400);
            }
        } catch (\Throwable $e) {
            wp_send_json_error([ 'message' => $e->getMessage() ], 500);
        }
        $res['warn'] = array_slice($res['warn'], 0, 40);
        wp_send_json_success($res);
    }

    private static function budget(): float
    {
        return microtime(true) + 18.0;
    }

    /* ---------------- categories ---------------- */

    private static function run_cats(array $o, array &$res): void
    {
        global $wpdb;
        $rows = (array) $wpdb->get_results("SELECT t.term_id, t.name, t.slug, x.parent, x.description FROM {$wpdb->term_taxonomy} x JOIN {$wpdb->terms} t ON t.term_id=x.term_id WHERE x.taxonomy='product_cat' ORDER BY x.parent, t.name"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $map  = self::map();
        $pending = $rows;
        for ($pass = 0; $pass < 6 && $pending; $pass++) {
            $left = [];
            foreach ($pending as $r) {
                $wc  = (int) $r->term_id;
                $par = (int) $r->parent;
                if ('uncategorized' === $r->slug) {
                    $res['skipped']++;
                    $res['seen']++;
                    continue;
                }
                if ($par && ! isset($map['cat'][ $par ]) && $pass < 5 && ! self::term_in($rows, $par, 'uncategorized')) {
                    $left[] = $r;
                    continue;
                }
                $res['seen']++;
                if (! empty($map['cat'][ $wc ]) && term_exists((int) $map['cat'][ $wc ], WIPIShop_Products::TAX)) {
                    $res['skipped']++;
                    continue;
                }
                $ex = get_term_by('slug', (string) $r->slug, WIPIShop_Products::TAX);
                if ($ex) {
                    $map['cat'][ $wc ] = (int) $ex->term_id;
                    $res['skipped']++;
                    continue;
                }
                if (! empty($o['dry'])) {
                    $res['created']++;
                    continue;
                }
                $new = wp_insert_term((string) $r->name, WIPIShop_Products::TAX, [
                    'slug'        => (string) $r->slug,
                    'description' => (string) $r->description,
                    'parent'      => $par && isset($map['cat'][ $par ]) ? (int) $map['cat'][ $par ] : 0,
                ]);
                if (is_wp_error($new)) {
                    $res['failed']++;
                    $res['warn'][] = sprintf(wipishop_t('دسته «%1$s»: %2$s'), $r->name, $new->get_error_message());
                    continue;
                }
                $map['cat'][ $wc ] = (int) $new['term_id'];
                $res['created']++;
            }
            $pending = $left;
        }
        if (empty($o['dry'])) {
            self::save_map($map);
        }
    }

    private static function term_in(array $rows, int $id, string $slug): bool
    {
        foreach ($rows as $r) {
            if ((int) $r->term_id === $id && $slug === $r->slug) {
                return true;
            }
        }
        return false;
    }

    /* ---------------- products ---------------- */

    private static function run_products(int $after, array $o, array &$res): void
    {
        global $wpdb;
        $limit = 12;
        $rows  = (array) $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT * FROM {$wpdb->posts} WHERE post_type='product' AND post_status IN ('publish','draft','pending','private') AND ID>%d ORDER BY ID ASC LIMIT %d",
            $after,
            $limit
        ));
        $stop = self::budget();
        $last = $after;
        foreach ($rows as $row) {
            if (microtime(true) > $stop) {
                $res['done']  = false;
                $res['after'] = $last;
                return;
            }
            $res['seen']++;
            try {
                self::import_product($row, $o, $res);
            } catch (\Throwable $e) {
                $res['failed']++;
                $res['warn'][] = sprintf(wipishop_t('محصول «%1$s»: %2$s'), $row->post_title, $e->getMessage());
            }
            $last = (int) $row->ID;
        }
        $res['after'] = $last;
        $res['done']  = count($rows) < $limit;
    }

    private static function import_product(object $row, array $o, array &$res): void
    {
        $wc = (int) $row->ID;
        if (self::new_product_id($wc)) {
            $res['skipped']++;
            return;
        }
        $title = (string) $row->post_title;
        $types = self::terms_of($wc, 'product_type');
        $kind  = $types ? (string) $types[0]->slug : 'simple';
        $scale = (float) $o['scale'];
        $now   = time();
        $warn  = [];

        $pattrs = self::pm($wc, '_product_attributes');
        $pattrs = is_array($pattrs) ? $pattrs : [];

        $meta = [];
        $varmap = [];
        $ptype = 'simple';
        if ('variable' === $kind) {
            $b = self::build_variations($wc, $pattrs, $scale, $warn);
            if ($b['vars']) {
                $ptype  = 'variable';
                $varmap = $b['map'];
                $meta['_ws_vattrs'] = $b['vattrs'];
                $meta['_ws_vars']   = $b['vars'];
                $meta['_ws_vnext']  = count($b['vars']) + 1;
                $meta['_ws_wc_varmap'] = $varmap;
            } else {
                $warn[] = wipishop_t('محصول متغیر بدون ترکیب معتبر بود؛ به‌صورت ساده منتقل شد.');
            }
        } elseif ('grouped' === $kind || 'external' === $kind) {
            $warn[] = 'grouped' === $kind ? wipishop_t('محصول گروهی است و قیمت ندارد؛ پیش‌نویس منتقل شد.') : wipishop_t('محصول بیرونی است؛ به‌صورت ساده (بدون پیوند خرید) منتقل شد.');
        }

        // Prices.
        $reg  = self::money(self::pm($wc, '_regular_price'), $scale);
        if ('' === $reg) {
            $reg = self::money(self::pm($wc, '_price'), $scale);
        }
        $sale = self::money(self::pm($wc, '_sale_price'), $scale);
        $from = (int) self::pm($wc, '_sale_price_dates_from');
        $to   = (int) self::pm($wc, '_sale_price_dates_to');
        if (($to && $to < $now) || ($from && $from > $now)) {
            $sale = '';
        }
        if ('' !== $sale && '' !== $reg && (float) $sale >= (float) $reg) {
            $sale = '';
        }
        if ('variable' === $ptype) {
            $prices = [];
            foreach ($meta['_ws_vars'] as $v) {
                if ('' !== $v['price']) {
                    $prices[] = (float) $v['price'];
                }
            }
            $reg  = $prices ? (string) (0 + min($prices)) : $reg;
            $sale = '';
        }

        // Status.
        $st = in_array($row->post_status, [ 'publish', 'private', 'pending' ], true) ? (string) $row->post_status : 'draft';
        if (('' === $reg || (float) $reg <= 0) && 'publish' === $st) {
            $st     = 'draft';
            $warn[] = wipishop_t('قیمت نداشت؛ به‌صورت پیش‌نویس منتقل شد.');
        }

        // Stock.
        $manage = 'yes' === self::pm($wc, '_manage_stock') ? 1 : 0;
        $stock  = max(0, (int) self::pm($wc, '_stock'));
        if (! $manage && 'outofstock' === self::pm($wc, '_stock_status') && 'variable' !== $ptype) {
            $manage = 1;
            $stock  = 0;
        }

        // Type / downloads.
        $virtual = 'yes' === self::pm($wc, '_virtual') || 'yes' === self::pm($wc, '_downloadable');
        $files   = self::pm($wc, '_downloadable_files');
        $files   = is_array($files) ? array_values($files) : [];

        $weight = self::pm($wc, '_weight');
        $dl     = (int) self::pm($wc, '_download_limit');

        $nonvar = [];
        foreach ($pattrs as $a) {
            if (! is_array($a) || empty($a['is_visible']) || ('variable' === $ptype && ! empty($a['is_variation']))) {
                continue;
            }
            $name = (string) ($a['name'] ?? '');
            if (! empty($a['is_taxonomy'])) {
                $vals  = array_map(static fn ($t) => (string) $t->name, self::terms_of($wc, $name));
                $label = self::attr_label($name);
            } else {
                $vals  = array_filter(array_map('trim', explode('|', (string) ($a['value'] ?? ''))));
                $label = $name;
            }
            if ($vals && '' !== $label) {
                $nonvar[] = [ 'name' => sanitize_text_field($label), 'value' => sanitize_text_field(implode(', ', $vals)) ];
            }
        }

        $gal = implode(',', array_filter(array_map('intval', explode(',', (string) self::pm($wc, '_product_image_gallery')))));

        $meta += [
            '_ws_type'    => $virtual ? 'digital' : 'physical',
            '_ws_ptype'   => $ptype,
            '_ws_price'   => $reg,
            '_ws_sale'    => $sale,
            '_ws_sku'     => sanitize_text_field((string) self::pm($wc, '_sku')),
            '_ws_weight'  => '' !== (string) $weight && is_numeric($weight) ? (string) (0 + self::weight_to_grams((float) $weight, (string) $o['wunit'])) : '',
            '_ws_manage'  => $manage,
            '_ws_stock'   => $stock,
            '_ws_single'  => 'yes' === self::pm($wc, '_sold_individually') ? 1 : 0,
            '_ws_notax'   => 'taxable' === (string) (self::pm($wc, '_tax_status') ?: 'taxable') ? 0 : 1,
            '_ws_dl_limit' => $dl > 0 ? $dl : 0,
            '_ws_attrs'   => $nonvar,
            '_ws_gallery' => $gal,
            '_ws_wc_id'   => (string) $wc,
        ];

        // Download file (WIPI Shop supports one file per product).
        $file_note = '';
        if ($virtual && $files) {
            if (count($files) > 1) {
                $warn[] = sprintf(wipishop_t('%s فایل دانلودی داشت؛ فقط اولی منتقل شد.'), WIPIShop_Util::digits((string) count($files)));
            }
            $url = (string) ($files[0]['file'] ?? '');
            if ('' !== $url) {
                $local = self::local_path($url);
                if ($local && is_readable($local)) {
                    $file_note = $local;
                } else {
                    $meta['_ws_file_url'] = esc_url_raw($url);
                }
            }
        }

        if (! empty($o['dry'])) {
            $res['created']++;
            foreach ($warn as $w) {
                $res['warn'][] = $title . ': ' . $w;
            }
            return;
        }

        $id = wp_insert_post(wp_slash([
            'post_type'     => WIPIShop_Products::CPT,
            'post_status'   => $st,
            'post_title'    => $title,
            'post_content'  => (string) $row->post_content,
            'post_excerpt'  => (string) $row->post_excerpt,
            'post_name'     => (string) $row->post_name,
            'post_date'     => (string) $row->post_date,
            'post_date_gmt' => (string) $row->post_date_gmt,
            'menu_order'    => (int) $row->menu_order,
            'post_author'   => (int) $row->post_author ? (int) $row->post_author : get_current_user_id(),
        ]), true);
        if (is_wp_error($id) || ! $id) {
            $res['failed']++;
            $res['warn'][] = $title . ': ' . (is_wp_error($id) ? $id->get_error_message() : 'insert');
            return;
        }
        foreach ($meta as $k => $v) {
            update_post_meta($id, $k, $v);
        }
        $thumb = (int) self::pm($wc, '_thumbnail_id');
        if ($thumb && 'attachment' === get_post_type($thumb)) {
            update_post_meta($id, '_thumbnail_id', $thumb);
        }
        // Categories.
        $map = self::map();
        $ids = [];
        foreach (self::terms_of($wc, 'product_cat') as $t) {
            if (! empty($map['cat'][ (int) $t->term_id ])) {
                $ids[] = (int) $map['cat'][ (int) $t->term_id ];
            }
        }
        if ($ids) {
            wp_set_object_terms($id, $ids, WIPIShop_Products::TAX);
        }
        if ($file_note) {
            self::copy_download($id, $file_note);
        }
        $res['created']++;
        foreach ($warn as $w) {
            $res['warn'][] = $title . ': ' . $w;
        }
    }

    /** Absolute path of a file that lives in this site's uploads folder (or ''). */
    private static function local_path(string $url): string
    {
        $up = wp_upload_dir();
        $url = preg_replace('/^https?:/i', '', $url);
        $base = preg_replace('/^https?:/i', '', (string) $up['baseurl']);
        if (0 === strpos($url, $base . '/')) {
            $p = wp_normalize_path($up['basedir'] . substr($url, strlen($base)));
            if (0 === strpos($p, wp_normalize_path($up['basedir']) . '/') && false === strpos($p, '..')) {
                return $p;
            }
        }
        return '';
    }

    private static function copy_download(int $id, string $src): void
    {
        $up = wp_upload_dir();
        WIPIShop_Products::protect_dir();
        $name = wp_generate_password(14, false) . '-' . sanitize_file_name(basename($src));
        $dest = trailingslashit($up['basedir']) . WIPIShop_Products::DIR . '/' . $name;
        if (@copy($src, $dest)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
            update_post_meta($id, '_ws_file_path', WIPIShop_Products::DIR . '/' . $name);
            update_post_meta($id, '_ws_file_name', sanitize_file_name(basename($src)));
        }
    }

    /**
     * Variable product => WIPI Shop variation attributes and combinations.
     *
     * @return array{vattrs:array,vars:array,map:array}
     */
    private static function build_variations(int $wc, array $pattrs, float $scale, array &$warn): array
    {
        global $wpdb;
        $defs   = [];
        $vattrs = [];
        foreach ($pattrs as $key => $a) {
            if (! is_array($a) || empty($a['is_variation'])) {
                continue;
            }
            $raw = (string) ($a['name'] ?? $key);
            if (! empty($a['is_taxonomy'])) {
                $terms = self::terms_of($wc, $raw);
                $label = self::attr_label($raw);
                $opts  = [];
                $slugs = [];
                foreach ($terms as $t) {
                    $opts[]                 = (string) $t->name;
                    $slugs[ (string) $t->slug ] = (string) $t->name;
                }
                $mk = 'attribute_' . $raw;
            } else {
                $label = $raw;
                $opts  = array_values(array_filter(array_map('trim', explode('|', (string) ($a['value'] ?? '')))));
                $slugs = [];
                foreach ($opts as $op) {
                    $slugs[ sanitize_title($op) ] = $op;
                }
                $mk = 'attribute_' . sanitize_title($raw);
            }
            $label = sanitize_text_field($label);
            if ('' === $label || ! $opts || isset($defs[ $label ])) {
                continue;
            }
            $defs[ $label ] = [ 'mk' => $mk, 'opts' => $opts, 'slugs' => $slugs ];
        }
        $vposts = (array) $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT ID FROM {$wpdb->posts} WHERE post_parent=%d AND post_type='product_variation' AND post_status='publish' ORDER BY menu_order ASC, ID ASC",
            $wc
        ));
        $vars  = [];
        $map   = [];
        $seen  = [];
        $next  = 1;
        $capped = false;
        foreach ($vposts as $vp) {
            $vid  = (int) $vp->ID;
            $sets = [];
            foreach ($defs as $label => $d) {
                $val = (string) get_post_meta($vid, $d['mk'], true);
                if ('' === $val) {
                    $sets[ $label ] = $d['opts'];
                    continue;
                }
                $name = $d['slugs'][ $val ] ?? ($d['slugs'][ sanitize_title($val) ] ?? $val);
                if (! in_array($name, $defs[ $label ]['opts'], true)) {
                    $defs[ $label ]['opts'][] = $name;
                }
                $sets[ $label ] = [ $name ];
            }
            if (! $sets) {
                continue;
            }
            $price = self::money(get_post_meta($vid, '_regular_price', true), $scale);
            if ('' === $price) {
                $price = self::money(get_post_meta($vid, '_price', true), $scale);
            }
            $sale = self::money(get_post_meta($vid, '_sale_price', true), $scale);
            $to   = (int) get_post_meta($vid, '_sale_price_dates_to', true);
            if (($to && $to < time()) || ('' !== $sale && '' !== $price && (float) $sale >= (float) $price)) {
                $sale = '';
            }
            $mng   = get_post_meta($vid, '_manage_stock', true);
            $own   = 'yes' === $mng ? 1 : 0;
            $stock = max(0, (int) get_post_meta($vid, '_stock', true));
            if (! $own && 'outofstock' === get_post_meta($vid, '_stock_status', true)) {
                $own   = 1;
                $stock = 0;
            }
            $combos = self::product($sets);
            if (count($combos) >= 300) {
                $capped = true;
            }
            foreach ($combos as $attrs) {
                $k = wp_json_encode($attrs, JSON_UNESCAPED_UNICODE);
                if (isset($seen[ $k ])) {
                    continue;
                }
                $seen[ $k ] = 1;
                $vars[] = [
                    'id'     => $next,
                    'attrs'  => $attrs,
                    'price'  => $price,
                    'sale'   => $sale,
                    'sku'    => sanitize_text_field((string) get_post_meta($vid, '_sku', true)),
                    'manage' => $own,
                    'stock'  => $stock,
                ];
                if (! isset($map[ $vid ])) {
                    $map[ $vid ] = $next;
                }
                $next++;
            }
        }
        if ($capped) {
            $warn[] = wipishop_t('تعداد ترکیب‌های یکی از متغیرها زیاد بود و بخشی نادیده گرفته شد.');
        }
        foreach ($defs as $label => $d) {
            $vattrs[] = [ 'name' => $label, 'options' => array_values($d['opts']) ];
        }
        return [ 'vattrs' => $vattrs, 'vars' => $vars, 'map' => $map ];
    }

    /* ---------------- coupons ---------------- */

    private static function run_coupons(int $after, array $o, array &$res): void
    {
        global $wpdb;
        $limit = 50;
        $rows  = (array) $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT ID, post_title, post_status FROM {$wpdb->posts} WHERE post_type='shop_coupon' AND post_status IN ('publish','draft','pending') AND ID>%d ORDER BY ID ASC LIMIT %d",
            $after,
            $limit
        ));
        $tbl  = WIPIShop_Install::table('coupons');
        $last = $after;
        $restricted = 0;
        $fixed_prod = 0;
        foreach ($rows as $r) {
            $res['seen']++;
            $last = (int) $r->ID;
            $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $r->post_title));
            if ('' === $code) {
                $res['failed']++;
                $res['warn'][] = sprintf(wipishop_t('کد «%s» نویسه‌های مجاز (حروف و عدد انگلیسی) ندارد.'), $r->post_title);
                continue;
            }
            if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $tbl WHERE code=%s", $code))) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $res['skipped']++;
                continue;
            }
            $dt     = (string) self::pm((int) $r->ID, 'discount_type');
            $type   = 'percent' === $dt || 'percent_product' === $dt ? 'percent' : 'fixed';
            $amount = (float) self::pm((int) $r->ID, 'coupon_amount');
            if ('fixed' === $type) {
                $amount = (float) self::money($amount, (float) $o['scale']);
            } else {
                $amount = min(100, $amount);
            }
            if ($amount <= 0) {
                $res['skipped']++;
                $res['warn'][] = sprintf(wipishop_t('کد %s مبلغ تخفیف ندارد (مثلاً فقط ارسال رایگان) و منتقل نشد.'), $code);
                continue;
            }
            if ('fixed_product' === $dt || 'percent_product' === $dt) {
                $fixed_prod++;
            }
            foreach ([ 'product_ids', 'exclude_product_ids', 'product_categories', 'exclude_product_categories', 'individual_use', 'usage_limit_per_user' ] as $k) {
                $v = self::pm((int) $r->ID, $k);
                if ('' !== $v && 'no' !== $v && '0' !== (string) $v && [] !== $v) {
                    $restricted++;
                    break;
                }
            }
            $exp = (int) self::pm((int) $r->ID, 'date_expires');
            if (! empty($o['dry'])) {
                $res['created']++;
                continue;
            }
            $ok = $wpdb->insert($tbl, [
                'code'        => $code,
                'type'        => $type,
                'amount'      => $amount,
                'min_total'   => (float) self::money(self::pm((int) $r->ID, 'minimum_amount'), (float) $o['scale']),
                'usage_limit' => max(0, (int) self::pm((int) $r->ID, 'usage_limit')),
                'used'        => max(0, (int) self::pm((int) $r->ID, 'usage_count')),
                'expires'     => $exp ? wp_date('Y-m-d', $exp) : null,
                'active'      => 'publish' === $r->post_status ? 1 : 0,
            ]);
            $ok ? $res['created']++ : $res['failed']++;
        }
        if ($fixed_prod) {
            $res['warn'][] = sprintf(wipishop_t('%s کد از نوع «تخفیف روی هر محصول» بود؛ به‌صورت تخفیف روی کل سبد منتقل شد.'), WIPIShop_Util::digits((string) $fixed_prod));
        }
        if ($restricted) {
            $res['warn'][] = sprintf(wipishop_t('%s کد محدودیت محصول/دسته/یک‌بار-مصرف داشت که در ویپی شاپ وجود ندارد؛ بدون محدودیت منتقل شد.'), WIPIShop_Util::digits((string) $restricted));
        }
        $res['after'] = $last;
        $res['done']  = count($rows) < $limit;
    }

    /* ---------------- reviews ---------------- */

    private static function run_reviews(int $after, array $o, array &$res): void
    {
        global $wpdb;
        $tbl = WIPIShop_Install::table('reviews');
        if (! self::has_table($tbl)) {
            $res['warn'][] = wipishop_t('جدول نظرات وجود ندارد.');
            return;
        }
        $limit = 60;
        $rows  = (array) $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            "SELECT c.* FROM {$wpdb->comments} c JOIN {$wpdb->posts} p ON p.ID=c.comment_post_ID
             WHERE p.post_type='product' AND c.comment_type IN ('review','') AND c.comment_parent=0 AND c.comment_approved IN ('0','1') AND c.comment_ID>%d
             ORDER BY c.comment_ID ASC LIMIT %d",
            $after,
            $limit
        ));
        $pm   = self::new_product_ids(array_map(static fn ($r) => (int) $r->comment_post_ID, $rows));
        $touched = [];
        $last = $after;
        $wpdb->suppress_errors(true);
        foreach ($rows as $r) {
            $res['seen']++;
            $last   = (int) $r->comment_ID;
            $rating = (int) get_comment_meta((int) $r->comment_ID, 'rating', true);
            $np     = $pm[ (int) $r->comment_post_ID ] ?? 0;
            if ($rating < 1 || ! $np) {
                $res['skipped']++;
                continue;
            }
            $uid = (int) $r->user_id;
            if (! $uid && is_email((string) $r->comment_author_email)) {
                $u   = get_user_by('email', (string) $r->comment_author_email);
                $uid = $u ? (int) $u->ID : 0;
            }
            if (! empty($o['dry'])) {
                $res['created']++;
                continue;
            }
            $ok = $wpdb->insert($tbl, [
                'product_id' => $np,
                'user_id'    => $uid,
                'rating'     => min(5, $rating),
                'content'    => (string) $r->comment_content,
                'status'     => '1' === (string) $r->comment_approved ? 'approved' : 'pending',
                'verified'   => (int) get_comment_meta((int) $r->comment_ID, 'verified', true) ? 1 : 0,
                'created_at' => (string) $r->comment_date,
            ]);
            if ($ok) {
                $res['created']++;
                $touched[ $np ] = 1;
            } else {
                $res['skipped']++; // same user already reviewed that product (or a second guest review)
            }
        }
        $wpdb->suppress_errors(false);
        foreach (array_keys($touched) as $pid) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT AVG(rating) a, COUNT(*) c FROM $tbl WHERE product_id=%d AND status='approved'", $pid), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            update_post_meta($pid, '_ws_rating_avg', $row ? round((float) $row['a'], 2) : 0);
            update_post_meta($pid, '_ws_rating_count', $row ? (int) $row['c'] : 0);
        }
        $res['after'] = $last;
        $res['done']  = count($rows) < $limit;
    }

    /* ---------------- orders ---------------- */

    private static function run_orders(int $after, array $o, array &$res, bool $hpos): void
    {
        $limit  = 20;
        $orders = self::fetch_orders($after, $limit, $hpos);
        $stop   = self::budget();
        $last   = $after;
        $map    = self::map();
        $items  = self::fetch_items(array_keys($orders));
        $pids   = [];
        foreach ($items as $list) {
            foreach ($list as $it) {
                $pids[] = (int) ($it['meta']['_product_id'] ?? 0);
            }
        }
        $pmap = self::new_product_ids($pids);
        $unknown_status = [];
        $count = 0;
        foreach ($orders as $oid => $ord) {
            if (microtime(true) > $stop) {
                $res['done']  = false;
                $res['after'] = $last;
                break;
            }
            $count++;
            $res['seen']++;
            $last = (int) $oid;
            try {
                self::import_order($ord, $items[ $oid ] ?? [], $pmap, $o, $map, $res, $unknown_status);
            } catch (\Throwable $e) {
                $res['failed']++;
                $res['warn'][] = sprintf(wipishop_t('سفارش %1$s: %2$s'), WIPIShop_Util::digits((string) $oid), $e->getMessage());
            }
        }
        if ($unknown_status) {
            $res['warn'][] = sprintf(wipishop_t('وضعیت‌های سفارشی به نزدیک‌ترین وضعیت ویپی شاپ نگاشت شدند: %s'), implode(wipishop_t('، '), array_keys($unknown_status)));
        }
        if (empty($o['dry'])) {
            self::save_map($map);
        }
        if (! empty($res['done'])) {
            $res['after'] = $last;
            $res['done']  = $count < $limit;
        }
    }

    /** @return array<int,array> id => normalised order */
    private static function fetch_orders(int $after, int $limit, bool $hpos): array
    {
        global $wpdb;
        $out = [];
        $bad = "'trash','auto-draft','draft','wc-checkout-draft'";
        if ($hpos) {
            $p    = $wpdb->prefix;
            $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$p}wc_orders WHERE type='shop_order' AND status NOT IN ($bad) AND id>%d ORDER BY id ASC LIMIT %d", $after, $limit), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            if (! $rows) {
                return [];
            }
            $ids   = array_map(static fn ($r) => (int) $r['id'], $rows);
            $in    = implode(',', $ids);
            $addr  = [];
            foreach ((array) $wpdb->get_results("SELECT * FROM {$p}wc_order_addresses WHERE order_id IN ($in) AND address_type='billing'", ARRAY_A) as $a) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $addr[ (int) $a['order_id'] ] = $a;
            }
            $op = [];
            if (self::has_table($p . 'wc_order_operational_data')) {
                foreach ((array) $wpdb->get_results("SELECT * FROM {$p}wc_order_operational_data WHERE order_id IN ($in)", ARRAY_A) as $a) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                    $op[ (int) $a['order_id'] ] = $a;
                }
            }
            foreach ($rows as $r) {
                $id = (int) $r['id'];
                $b  = $addr[ $id ] ?? [];
                $x  = $op[ $id ] ?? [];
                $out[ $id ] = [
                    'id'       => $id,
                    'status'   => (string) $r['status'],
                    'created'  => self::local((string) ($r['date_created_gmt'] ?? '')),
                    'updated'  => self::local((string) ($r['date_updated_gmt'] ?? '')),
                    'total'    => (float) ($r['total_amount'] ?? 0),
                    'tax'      => (float) ($r['tax_amount'] ?? 0),
                    'shipping' => (float) ($x['shipping_total_amount'] ?? 0),
                    'discount' => (float) ($x['discount_total_amount'] ?? 0),
                    'customer' => (int) ($r['customer_id'] ?? 0),
                    'note'     => (string) ($r['customer_note'] ?? ''),
                    'pay_id'   => (string) ($r['payment_method'] ?? ''),
                    'pay'      => (string) ($r['payment_method_title'] ?? ''),
                    'txn'      => (string) ($r['transaction_id'] ?? ''),
                    'paid'     => self::local((string) ($x['date_paid_gmt'] ?? '')),
                    'reduced'  => ! empty($x['order_stock_reduced']),
                    'b'        => [
                        'first_name' => (string) ($b['first_name'] ?? ''),
                        'last_name'  => (string) ($b['last_name'] ?? ''),
                        'email'      => (string) ($b['email'] ?? ($r['billing_email'] ?? '')),
                        'phone'      => (string) ($b['phone'] ?? ''),
                        'state'      => (string) ($b['state'] ?? ''),
                        'city'       => (string) ($b['city'] ?? ''),
                        'address'    => trim((string) ($b['address_1'] ?? '') . ' ' . (string) ($b['address_2'] ?? '')),
                        'postcode'   => (string) ($b['postcode'] ?? ''),
                    ],
                ];
            }
            return $out;
        }
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT ID, post_status, post_date, post_modified, post_excerpt FROM {$wpdb->posts} WHERE post_type='shop_order' AND post_status NOT IN ($bad) AND ID>%d ORDER BY ID ASC LIMIT %d", $after, $limit), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if (! $rows) {
            return [];
        }
        $ids  = array_map(static fn ($r) => (int) $r['ID'], $rows);
        $in   = implode(',', $ids);
        $keys = [ '_billing_first_name', '_billing_last_name', '_billing_email', '_billing_phone', '_billing_state', '_billing_city', '_billing_address_1', '_billing_address_2', '_billing_postcode', '_order_total', '_order_tax', '_order_shipping', '_cart_discount', '_customer_user', '_payment_method', '_payment_method_title', '_transaction_id', '_date_paid', '_paid_date', '_order_stock_reduced' ];
        $kin  = "'" . implode("','", $keys) . "'";
        $m    = [];
        foreach ((array) $wpdb->get_results("SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ($in) AND meta_key IN ($kin)", ARRAY_A) as $r) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $m[ (int) $r['post_id'] ][ $r['meta_key'] ] = $r['meta_value'];
        }
        foreach ($rows as $r) {
            $id = (int) $r['ID'];
            $x  = $m[ $id ] ?? [];
            $paid = '';
            if (! empty($x['_date_paid']) && is_numeric($x['_date_paid'])) {
                $paid = wp_date('Y-m-d H:i:s', (int) $x['_date_paid']);
            } elseif (! empty($x['_paid_date'])) {
                $paid = (string) $x['_paid_date'];
            }
            $out[ $id ] = [
                'id'       => $id,
                'status'   => (string) $r['post_status'],
                'created'  => (string) $r['post_date'],
                'updated'  => (string) $r['post_modified'],
                'total'    => (float) ($x['_order_total'] ?? 0),
                'tax'      => (float) ($x['_order_tax'] ?? 0),
                'shipping' => (float) ($x['_order_shipping'] ?? 0),
                'discount' => (float) ($x['_cart_discount'] ?? 0),
                'customer' => (int) ($x['_customer_user'] ?? 0),
                'note'     => (string) $r['post_excerpt'],
                'pay_id'   => (string) ($x['_payment_method'] ?? ''),
                'pay'      => (string) ($x['_payment_method_title'] ?? ''),
                'txn'      => (string) ($x['_transaction_id'] ?? ''),
                'paid'     => $paid,
                'reduced'  => 'yes' === ($x['_order_stock_reduced'] ?? ''),
                'b'        => [
                    'first_name' => (string) ($x['_billing_first_name'] ?? ''),
                    'last_name'  => (string) ($x['_billing_last_name'] ?? ''),
                    'email'      => (string) ($x['_billing_email'] ?? ''),
                    'phone'      => (string) ($x['_billing_phone'] ?? ''),
                    'state'      => (string) ($x['_billing_state'] ?? ''),
                    'city'       => (string) ($x['_billing_city'] ?? ''),
                    'address'    => trim((string) ($x['_billing_address_1'] ?? '') . ' ' . (string) ($x['_billing_address_2'] ?? '')),
                    'postcode'   => (string) ($x['_billing_postcode'] ?? ''),
                ],
            ];
        }
        return $out;
    }

    private static function local(string $gmt): string
    {
        if ('' === $gmt || 0 === strpos($gmt, '0000')) {
            return '';
        }
        return get_date_from_gmt($gmt);
    }

    /** @param int[] $order_ids @return array<int,array<int,array>> order id => items */
    private static function fetch_items(array $order_ids): array
    {
        global $wpdb;
        if (! $order_ids) {
            return [];
        }
        $p   = $wpdb->prefix;
        $in  = implode(',', array_map('intval', $order_ids));
        $out = [];
        $byi = [];
        foreach ((array) $wpdb->get_results("SELECT order_item_id, order_id, order_item_name, order_item_type FROM {$p}woocommerce_order_items WHERE order_id IN ($in) ORDER BY order_item_id ASC", ARRAY_A) as $r) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $out[ (int) $r['order_id'] ][ (int) $r['order_item_id'] ] = [ 'type' => $r['order_item_type'], 'name' => $r['order_item_name'], 'meta' => [] ];
            $byi[ (int) $r['order_item_id'] ] = (int) $r['order_id'];
        }
        if ($byi) {
            $iin = implode(',', array_keys($byi));
            foreach ((array) $wpdb->get_results("SELECT order_item_id, meta_key, meta_value FROM {$p}woocommerce_order_itemmeta WHERE order_item_id IN ($iin)", ARRAY_A) as $r) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $out[ $byi[ (int) $r['order_item_id'] ] ][ (int) $r['order_item_id'] ]['meta'][ $r['meta_key'] ] = $r['meta_value'];
            }
        }
        return $out;
    }

    private static function import_order(array $ord, array $items, array $pmap, array $o, array &$map, array &$res, array &$unknown): void
    {
        global $wpdb;
        $wc  = (int) $ord['id'];
        $tbl = WIPIShop_Install::table('orders');
        if (! empty($map['ord'][ $wc ]) && $wpdb->get_var($wpdb->prepare("SELECT id FROM $tbl WHERE id=%d", (int) $map['ord'][ $wc ]))) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $res['skipped']++;
            return;
        }
        $scale = (float) $o['scale'];
        list($status, $guess) = self::map_status((string) $ord['status']);
        if ($guess) {
            $unknown[ (string) $ord['status'] ] = 1;
        }

        // Customer.
        $uid = (int) $ord['customer'];
        if ($uid && ! get_userdata($uid)) {
            $uid = 0;
        }
        if (! $uid && is_email($ord['b']['email'])) {
            $u   = get_user_by('email', $ord['b']['email']);
            $uid = $u ? (int) $u->ID : 0;
        }

        // Lines.
        $lines    = [];
        $subtotal = 0.0;
        $physical = 0;
        $coupon   = '';
        foreach ($items as $it) {
            if ('coupon' === $it['type'] && '' === $coupon) {
                $coupon = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $it['name']));
                continue;
            }
            if ('line_item' !== $it['type']) {
                continue;
            }
            $qty  = max(1, (int) ($it['meta']['_qty'] ?? 1));
            $pid  = (int) ($it['meta']['_product_id'] ?? 0);
            $vid  = (int) ($it['meta']['_variation_id'] ?? 0);
            $np   = $pmap[ $pid ] ?? 0;
            $line = (float) ($it['meta']['_line_subtotal'] ?? ($it['meta']['_line_total'] ?? 0));
            $unit = round($line * $scale / $qty, 2);
            $subtotal += $unit * $qty;
            $type = 'physical';
            $nvid = 0;
            $vlab = '';
            if ($np) {
                $type = 'digital' === get_post_meta($np, '_ws_type', true) ? 'digital' : 'physical';
                if ($vid) {
                    $vm = get_post_meta($np, '_ws_wc_varmap', true);
                    $nvid = is_array($vm) && isset($vm[ $vid ]) ? (int) $vm[ $vid ] : 0;
                    if ($nvid) {
                        foreach ((array) get_post_meta($np, '_ws_vars', true) as $vr) {
                            if ((int) ($vr['id'] ?? 0) === $nvid) {
                                $vlab = implode(' / ', array_filter(array_values((array) $vr['attrs']), 'strlen'));
                            }
                        }
                    }
                }
            } elseif ($pid) {
                $type = 'yes' === get_post_meta($vid ?: $pid, '_virtual', true) ? 'digital' : 'physical';
            }
            if ('' === $vlab && $vid) {
                $parts = [];
                foreach ($it['meta'] as $k => $v) {
                    if ('' !== (string) $v && '_' !== substr((string) $k, 0, 1)) {
                        $parts[] = (string) $v;
                    }
                }
                $vlab = implode(' / ', $parts);
            }
            if ('physical' === $type) {
                $physical = 1;
            }
            $lines[] = [ 'product_id' => $np, 'name' => (string) $it['name'], 'type' => $type, 'variation_id' => $nvid, 'variation' => $vlab, 'qty' => $qty, 'price' => $unit ];
        }
        if (! $lines) {
            $res['warn'][] = sprintf(wipishop_t('سفارش %s آیتمی نداشت؛ فقط مبلغ و اطلاعات مشتری منتقل شد.'), WIPIShop_Util::digits((string) $wc));
        }

        $b      = $ord['b'];
        $fields = [
            'first_name' => $b['first_name'],
            'last_name'  => $b['last_name'],
            'email'      => $b['email'],
            'phone'      => WIPIShop_Util::clean_phone((string) $b['phone']) ?: (string) $b['phone'],
            'state'      => self::state_name((string) $b['state']),
            'city'       => $b['city'],
            'address'    => $b['address'],
            'postcode'   => $b['postcode'],
            'note'       => (string) $ord['note'],
        ];
        $fields = array_map('sanitize_text_field', array_filter($fields, 'strlen'));
        if (isset($fields['note'])) {
            $fields['note'] = sanitize_textarea_field((string) $ord['note']);
        }

        $paid_status = in_array($status, WIPIShop_Orders::paid_statuses(), true);
        $created     = '' !== $ord['created'] ? $ord['created'] : WIPIShop_Util::now();
        $paid        = '' !== $ord['paid'] ? $ord['paid'] : ($paid_status ? $created : '');
        $note        = sprintf(wipishop_t('منتقل‌شده از ووکامرس · سفارش شمارهٔ %s'), WIPIShop_Util::digits((string) $wc));
        if ('' !== (string) $ord['pay']) {
            $note .= ' · ' . wipishop_t('روش پرداخت') . ': ' . sanitize_text_field((string) $ord['pay']);
        }
        if ('' !== (string) $ord['txn']) {
            $note .= ' · ' . wipishop_t('شناسهٔ تراکنش') . ': ' . sanitize_text_field((string) $ord['txn']);
        }

        $total    = round((float) $ord['total'] * $scale, 2);
        $shipping = round((float) $ord['shipping'] * $scale, 2);
        $discount = round((float) $ord['discount'] * $scale, 2);
        $tax      = round((float) $ord['tax'] * $scale, 2);
        if (! $lines) {
            $subtotal = max(0, $total - $shipping + $discount - $tax);
        }

        $data = [
            'kind'          => 'order',
            'user_id'       => $uid,
            'status'        => $status,
            'subtotal'      => round($subtotal, 2),
            'shipping'      => $shipping,
            'discount'      => $discount,
            'total'         => $total,
            'coupon'        => substr($coupon, 0, 60),
            'has_physical'  => $physical,
            'gateway'       => self::map_gateway((string) $ord['pay_id']),
            'fields'        => wp_json_encode($fields, JSON_UNESCAPED_UNICODE),
            'stock_reduced' => ! empty($ord['reduced']) ? 1 : 0,
            'tax'           => $tax,
            'admin_note'    => $note,
            'created_at'    => $created,
            'updated_at'    => '' !== $ord['updated'] ? $ord['updated'] : $created,
        ];
        if ('' !== $paid) {
            $data['paid_at'] = $paid;
        }
        if (! empty($o['dry'])) {
            $res['created']++;
            return;
        }
        if (! empty($o['keep_ids']) && ! $wpdb->get_var($wpdb->prepare("SELECT id FROM $tbl WHERE id=%d", $wc))) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $data['id'] = $wc;
        }
        if (! $wpdb->insert($tbl, $data)) {
            $res['failed']++;
            $res['warn'][] = sprintf(wipishop_t('سفارش %s ذخیره نشد.'), WIPIShop_Util::digits((string) $wc));
            return;
        }
        $new = (int) $wpdb->insert_id;
        foreach ($lines as $l) {
            $wpdb->insert(WIPIShop_Install::table('order_items'), $l + [ 'order_id' => $new ]);
        }
        $map['ord'][ $wc ] = $new;
        $res['created']++;
    }

    /* =====================================================================
     * Blueprint upload / apply
     * ===================================================================== */

    public static function bp_upload(): void
    {
        WIPIShop_Admin::guard('wipishop_migrate_bp');
        $back = static function (string $msg, bool $err = true): void {
            WIPIShop_Admin::go(self::PAGE, $msg, $err, [ 'tab' => 'blueprint' ]);
        };
        if (empty($_FILES['bp']['tmp_name']) || ! is_uploaded_file($_FILES['bp']['tmp_name'])) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            $back(wipishop_t('فایلی انتخاب نشد.'));
        }
        $name = isset($_FILES['bp']['name']) ? sanitize_file_name(wp_unslash($_FILES['bp']['name'])) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        if ('json' !== strtolower(pathinfo($name, PATHINFO_EXTENSION)) || (int) $_FILES['bp']['size'] > 5 * MB_IN_BYTES) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            $back(wipishop_t('فایل باید JSON و کمتر از ۵ مگابایت باشد.'));
        }
        $raw = file_get_contents($_FILES['bp']['tmp_name']); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.Security.ValidatedSanitizedInput
        $raw = is_string($raw) ? preg_replace('/^\xEF\xBB\xBF/', '', $raw) : '';
        $bp  = json_decode((string) $raw, true, 64);
        if (! is_array($bp) || empty($bp['steps']) || ! is_array($bp['steps'])) {
            $back(wipishop_t('این فایل بلوپرینت معتبر ووکامرس نیست (کلید steps پیدا نشد).'));
        }
        $plan = self::plan_from_blueprint($bp, self::current_values());
        $plan['file'] = $name;
        set_transient('wipishop_migrate_bp_' . get_current_user_id(), $plan, HOUR_IN_SECONDS);
        WIPIShop_Admin::go(self::PAGE, wipishop_t('فایل خوانده شد؛ موارد را بررسی و اعمال کنید.'), false, [ 'tab' => 'blueprint' ]);
    }

    /** Current value of every setting a plan may touch (for the side-by-side review). */
    private static function current_values(): array
    {
        $out = [];
        foreach (WIPIShop_Settings::all() as $g => $vals) {
            foreach ((array) $vals as $k => $v) {
                if (is_scalar($v)) {
                    $out[ $g . '.' . $k ] = $v;
                }
            }
        }
        return $out;
    }

    public static function bp_apply(): void
    {
        WIPIShop_Admin::guard('wipishop_migrate_bp_apply');
        $plan = get_transient('wipishop_migrate_bp_' . get_current_user_id());
        if (! is_array($plan)) {
            WIPIShop_Admin::go(self::PAGE, wipishop_t('مهلت بررسی تمام شد؛ فایل را دوباره بارگذاری کنید.'), true, [ 'tab' => 'blueprint' ]);
        }
        $pick = isset($_POST['apply']) && is_array($_POST['apply']) ? array_map('sanitize_key', wp_unslash($_POST['apply'])) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $n    = 0;
        $pairs = [];
        foreach ($plan['items'] as $it) {
            if (! in_array($it['id'], $pick, true)) {
                continue;
            }
            if ('zones' === $it['kind']) {
                WIPIShop_Settings::save_zones((array) $it['changes']);
                $n++;
                continue;
            }
            foreach ($it['changes'] as $path => $c) {
                $pairs[ $path ] = $c[1];
            }
            $n++;
        }
        if ($pairs) {
            WIPIShop_Settings::update($pairs);
        }
        delete_transient('wipishop_migrate_bp_' . get_current_user_id());
        WIPIShop_Activity::log('migrate_bp', wipishop_t('تنظیمات بلوپرینت ووکامرس اعمال شد'));
        WIPIShop_Admin::go(self::PAGE, sprintf(wipishop_t('%s گروه تنظیمات اعمال شد.'), WIPIShop_Util::digits((string) $n)), false, [ 'tab' => 'blueprint' ]);
    }

    /* =====================================================================
     * Admin page
     * ===================================================================== */

    public static function page(): void
    {
        $tab = isset($_GET['tab']) && 'blueprint' === $_GET['tab'] ? 'blueprint' : 'live'; // phpcs:ignore WordPress.Security.NonceVerification
        WIPIShop_Admin::open(wipishop_t('انتقال از ووکامرس'));
        $url = static fn (string $t): string => admin_url('admin.php?page=' . self::PAGE . '&tab=' . $t);
        echo '<style>.wsm-tabs{display:flex;gap:8px;margin:0 0 16px}.wsm-tabs a{padding:8px 16px;border:1px solid #c3c4c7;border-radius:999px;text-decoration:none;background:#fff;color:inherit}.wsm-tabs a.is-on{background:#1d2327;color:#fff;border-color:#1d2327}.wsm-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:12px 0}.wsm-n{border:1px solid #dcdcde;border-radius:10px;padding:12px;background:#fff}.wsm-n b{display:block;font-size:22px}.wsm-opts label{display:block;margin:6px 0}.wsm-bar{height:8px;border-radius:99px;background:#e5e5e5;overflow:hidden;margin:4px 0}.wsm-bar i{display:block;height:100%;width:0;background:#2271b1;transition:width .2s}.wsm-row{margin:12px 0}.wsm-warn{max-height:220px;overflow:auto;background:#fff8e5;border:1px solid #f0c36d;border-radius:8px;padding:8px 14px;margin-top:10px}.wsm-warn li{margin:3px 0}</style>';
        echo '<nav class="wsm-tabs"><a class="' . ('live' === $tab ? 'is-on' : '') . '" href="' . esc_url($url('live')) . '">' . esc_html(wipishop_t('از ووکامرس فعلی سایت')) . '</a><a class="' . ('blueprint' === $tab ? 'is-on' : '') . '" href="' . esc_url($url('blueprint')) . '">' . esc_html(wipishop_t('از فایل بلوپرینت')) . '</a></nav>';
        if ('blueprint' === $tab) {
            self::tab_blueprint();
        } else {
            self::tab_live();
        }
        WIPIShop_Admin::close();
    }

    private static function tab_live(): void
    {
        $d    = self::detect();
        $unit = (string) WIPIShop_Settings::get('payments', 'gw_unit', 'toman');
        $auto = self::auto_scale($d['currency'], $unit);
        $last = get_option(self::LAST, []);
        $n    = static fn ($v): string => WIPIShop_Util::digits((string) (int) $v);

        echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('داده‌های ووکامرس این سایت')) . '</h2>';
        if (! $d['products'] && ! $d['orders'] && ! $d['coupons'] && ! $d['cats']) {
            echo '<p>' . esc_html(wipishop_t('اطلاعاتی از ووکامرس روی این سایت پیدا نشد. اگر ووکامرس را حذف کرده‌اید ولی جدول‌ها مانده باشند، اینجا نمایش داده می‌شوند؛ در غیر این صورت از تب «فایل بلوپرینت» تنظیمات فروشگاه را منتقل کنید.')) . '</p></div>';
            return;
        }
        echo '<p>' . esc_html($d['wc_active'] ? wipishop_t('ووکامرس روی سایت فعال است. اطلاعات مستقیم از دیتابیس خوانده می‌شود و چیزی در ووکامرس تغییر نمی‌کند.') : wipishop_t('ووکامرس فعال نیست، اما داده‌های آن در دیتابیس هست و خوانده می‌شود.')) . '</p>';
        echo '<div class="wsm-grid">';
        foreach ([ 'cats' => 'دسته‌ها', 'products' => 'محصولات', 'coupons' => 'کدهای تخفیف', 'reviews' => 'نظرات', 'orders' => 'سفارش‌ها' ] as $k => $lab) {
            echo '<div class="wsm-n"><b>' . esc_html($n($d[ $k ])) . '</b>' . esc_html(wipishop_t($lab)) . '</div>';
        }
        echo '</div>';
        if (is_array($last) && ! empty($last['at'])) {
            echo '<p class="description">' . esc_html(sprintf(wipishop_t('آخرین انتقال: %s'), WIPIShop_Util::date((string) $last['at'], true))) . '</p>';
        }
        echo '</div>';

        echo '<div class="wsa-card wsm-opts"><h2>' . esc_html(wipishop_t('چه چیزهایی منتقل شود؟')) . '</h2>';
        foreach ([ 'cats' => 'دسته‌بندی‌ها', 'products' => 'محصولات (ساده، متغیر، دانلودی، تصاویر و موجودی)', 'coupons' => 'کدهای تخفیف', 'reviews' => 'نظرات محصولات', 'orders' => 'سفارش‌ها (با مشتری، آیتم‌ها و وضعیت)' ] as $k => $lab) {
            echo '<label><input type="checkbox" class="wsm-step" value="' . esc_attr($k) . '" checked ' . ($d[ $k ] ? '' : 'disabled') . '> ' . esc_html(wipishop_t($lab)) . ' <small>(' . esc_html($n($d[ $k ])) . ')</small></label>';
        }
        echo '<hr><label>' . esc_html(wipishop_t('تبدیل واحد قیمت')) . ' <select id="wsm-scale"><option value="auto">' . esc_html(sprintf(wipishop_t('خودکار (ضریب %s)'), WIPIShop_Util::digits((string) (0 + $auto)))) . '</option><option value="1">' . esc_html(wipishop_t('بدون تبدیل')) . '</option><option value="0.1">' . esc_html(wipishop_t('ریال به تومان (÷۱۰)')) . '</option><option value="10">' . esc_html(wipishop_t('تومان به ریال (×۱۰)')) . '</option></select></label>';
        echo '<p class="description">' . esc_html(sprintf(wipishop_t('واحد ووکامرس: %1$s · واحد این فروشگاه: %2$s'), '' !== $d['currency'] ? $d['currency'] : '—', 'rial' === $unit ? wipishop_t('ریال') : wipishop_t('تومان'))) . '</p>';
        echo '<label><input type="checkbox" id="wsm-keep" checked> ' . esc_html(wipishop_t('شمارهٔ سفارش‌ها همان شمارهٔ ووکامرس بماند (در صورت آزاد بودن)')) . '</label>';
        echo '</div>';

        echo '<div class="wsa-card"><p><button type="button" class="button" id="wsm-dry">' . esc_html(wipishop_t('پیش‌نمایش (بدون ذخیره)')) . '</button> <button type="button" class="button button-primary" id="wsm-go">' . esc_html(wipishop_t('شروع انتقال')) . '</button></p>';
        echo '<p class="description">' . esc_html(wipishop_t('پیش‌نمایش همه چیز را می‌خواند و می‌شمارد ولی چیزی نمی‌نویسد. اجرای دوباره امن است؛ مواردی که قبلاً منتقل شده‌اند رد می‌شوند. تا پایان کار این صفحه را نبندید.')) . '</p>';
        echo '<div id="wsm-out"></div></div>';

        $L = [
            'cats' => wipishop_t('دسته‌بندی‌ها'), 'products' => wipishop_t('محصولات'), 'coupons' => wipishop_t('کدهای تخفیف'), 'reviews' => wipishop_t('نظرات'), 'orders' => wipishop_t('سفارش‌ها'),
            'created' => wipishop_t('منتقل شد'), 'skipped' => wipishop_t('ردشده'), 'failed' => wipishop_t('ناموفق'), 'dry' => wipishop_t('پیش‌نمایش'),
            'confirm' => wipishop_t('انتقال شروع شود؟ مواردی که قبلاً منتقل شده‌اند دوباره ساخته نمی‌شوند.'), 'done' => wipishop_t('کار تمام شد.'),
            'dryDone' => wipishop_t('پیش‌نمایش تمام شد؛ چیزی ذخیره نشد.'), 'err' => wipishop_t('خطا'), 'warns' => wipishop_t('نکته‌ها و هشدارها'),
        ];
        ?>
<script>
(function(){
  var L=<?php echo wp_json_encode($L, JSON_UNESCAPED_UNICODE); ?>, N=<?php echo wp_json_encode(wp_create_nonce('wipishop_migrate')); ?>, A=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
  var TOT=<?php echo wp_json_encode([ 'cats' => (int) $d['cats'], 'products' => (int) $d['products'], 'coupons' => (int) $d['coupons'], 'reviews' => (int) $d['reviews'], 'orders' => (int) $d['orders'] ]); ?>;
  var ORDER=['cats','products','coupons','reviews','orders'], busy=false;
  function fa(n){return String(n).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d]})}
  function post(data){var f=new FormData();f.append('action','wipishop_migrate');f.append('nonce',N);for(var k in data){if(data[k]!==null&&typeof data[k]==='object'){for(var j in data[k])f.append(k+'['+j+']',data[k][j])}else f.append(k,data[k])}return fetch(A,{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json()})}
  function run(dry){
    if(busy)return; var steps=[].slice.call(document.querySelectorAll('.wsm-step:checked')).map(function(e){return e.value}).sort(function(a,b){return ORDER.indexOf(a)-ORDER.indexOf(b)});
    if(!steps.length)return; if(!dry&&!confirm(L.confirm))return; busy=true;
    var out=document.getElementById('wsm-out'); out.innerHTML=''; var warns=[], totals={};
    var scale=document.getElementById('wsm-scale').value, keep=document.getElementById('wsm-keep').checked?1:0;
    var rows={}; steps.forEach(function(s){var d=document.createElement('div');d.className='wsm-row';d.innerHTML='<b>'+L[s]+'</b> <span class="wsm-c"></span><div class="wsm-bar"><i></i></div>';out.appendChild(d);rows[s]=d});
    function show(s,a){var d=rows[s];d.querySelector('.wsm-c').textContent=fa(a.seen)+' / '+fa(TOT[s])+' · '+L.created+': '+fa(a.created)+' · '+L.skipped+': '+fa(a.skipped)+(a.failed?' · '+L.failed+': '+fa(a.failed):'');d.querySelector('i').style.width=Math.min(100,TOT[s]?Math.round(a.seen*100/TOT[s]):100)+'%'}
    function step(i){
      if(i>=steps.length){return finish()}
      var s=steps[i], acc={seen:0,created:0,skipped:0,failed:0};
      (function loop(after){
        post({step:s,after:after,dry:dry?1:0,scale:scale,keep_ids:keep}).then(function(r){
          if(!r.success){warns.push(L.err+': '+(r.data&&r.data.message||''));return step(i+1)}
          var d=r.data; acc.seen+=d.seen;acc.created+=d.created;acc.skipped+=d.skipped;acc.failed+=d.failed; (d.warn||[]).forEach(function(w){if(warns.length<300)warns.push(w)}); show(s,acc);
          if(!d.done)return loop(d.after);
          totals[s]=acc.created; rows[s].querySelector('i').style.width='100%'; step(i+1);
        }).catch(function(e){warns.push(L.err+': '+e);busy=false});
      })(0);
    }
    function finish(){
      var p=dry?Promise.resolve():post({step:'finish',dry:0,tot:totals});
      p.then(function(){var m=document.createElement('p');m.innerHTML='<b>'+(dry?L.dryDone:L.done)+'</b>';out.appendChild(m);
        if(warns.length){var w=document.createElement('div');w.className='wsm-warn';var u=document.createElement('ul');warns.forEach(function(x){var li=document.createElement('li');li.textContent=x;u.appendChild(li)});w.innerHTML='<b>'+L.warns+'</b>';w.appendChild(u);out.appendChild(w)}
        busy=false});
    }
    step(0);
  }
  document.getElementById('wsm-dry').onclick=function(){run(true)};
  document.getElementById('wsm-go').onclick=function(){run(false)};
})();
</script>
        <?php
    }

    private static function fmt(string $path, $v): string
    {
        if (null === $v) {
            return '—';
        }
        $toggle = (bool) preg_match('/(^|[._])(on|included|shipping|enabled|buyers_only)$|_on$/', $path);
        if ($toggle && in_array((string) $v, [ '0', '1' ], true)) {
            return '1' === (string) $v ? wipishop_t('روشن') : wipishop_t('خاموش');
        }
        return WIPIShop_Util::digits((string) $v);
    }

    private static function tab_blueprint(): void
    {
        echo '<div class="wsa-card"><h2>' . esc_html(wipishop_t('فایل بلوپرینت ووکامرس')) . '</h2>';
        echo '<p>' . esc_html(wipishop_t('بلوپرینت ووکامرس فقط «تنظیمات فروشگاه» را حمل می‌کند (واحد پول، مالیات، ارسال، روش‌های پرداخت)؛ محصول، سفارش و مشتری در آن نیست. برای آن‌ها از تب «ووکامرس فعلی سایت» استفاده کنید.')) . '</p>';
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('wipishop_migrate_bp');
        echo '<input type="hidden" name="action" value="wipishop_migrate_bp"><input type="file" name="bp" accept=".json,application/json" required> <button class="button button-primary" type="submit">' . esc_html(wipishop_t('خواندن فایل')) . '</button></form>';
        echo '<p class="description">' . esc_html(wipishop_t('خروجی را از ووکامرس > تنظیمات > پیشرفته > Blueprint بگیرید. فایل ذخیره نمی‌شود؛ فقط خوانده و پس از بازبینی شما اعمال می‌شود.')) . '</p></div>';

        $plan = get_transient('wipishop_migrate_bp_' . get_current_user_id());
        if (! is_array($plan)) {
            return;
        }
        echo '<div class="wsa-card"><h2>' . esc_html(sprintf(wipishop_t('بازبینی: %s'), (string) ($plan['file'] ?? ''))) . '</h2>';
        if (! $plan['items']) {
            echo '<p>' . esc_html(wipishop_t('در این فایل تنظیمی که معادل ویپی شاپ داشته باشد پیدا نشد.')) . '</p>';
        } else {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('wipishop_migrate_bp_apply');
            echo '<input type="hidden" name="action" value="wipishop_migrate_bp_apply">';
            foreach ($plan['items'] as $it) {
                echo '<div class="wsm-opts" style="margin-bottom:14px"><label><input type="checkbox" name="apply[]" value="' . esc_attr($it['id']) . '"' . checked((int) $it['checked'], 1, false) . '> <b>' . esc_html(wipishop_t($it['label'])) . '</b></label>';
                echo '<div class="wsa-tablewrap"><table class="widefat striped"><thead><tr>';
                if ('zones' === $it['kind']) {
                    echo '<th>' . esc_html(wipishop_t('منطقه')) . '</th><th>' . esc_html(wipishop_t('استان‌ها')) . '</th><th>' . esc_html(wipishop_t('هزینه')) . '</th><th>' . esc_html(wipishop_t('ارسال رایگان از')) . '</th></tr></thead><tbody>';
                    foreach ($it['changes'] as $z) {
                        echo '<tr><td>' . esc_html($z['name']) . '</td><td>' . esc_html(str_replace("\n", wipishop_t('، '), $z['states'])) . '</td><td>' . esc_html(WIPIShop_Util::digits((string) $z['cost'])) . '</td><td>' . esc_html(WIPIShop_Util::digits((string) $z['free_over'])) . '</td></tr>';
                    }
                } else {
                    echo '<th>' . esc_html(wipishop_t('تنظیم')) . '</th><th>' . esc_html(wipishop_t('الان')) . '</th><th>' . esc_html(wipishop_t('پس از اعمال')) . '</th></tr></thead><tbody>';
                    foreach ($it['changes'] as $path => $c) {
                        echo '<tr><td><code dir="ltr">' . esc_html($path) . '</code></td><td>' . esc_html(self::fmt((string) $path, $c[0])) . '</td><td><b>' . esc_html(self::fmt((string) $path, $c[1])) . '</b></td></tr>';
                    }
                }
                echo '</tbody></table></div>';
                if ('' !== $it['note']) {
                    echo '<p class="description">' . esc_html(wipishop_t($it['note'])) . '</p>';
                }
                echo '</div>';
            }
            echo '<button class="button button-primary" type="submit">' . esc_html(wipishop_t('اعمال موارد انتخاب‌شده')) . '</button></form>';
        }
        if ($plan['info']) {
            echo '<div class="wsm-warn"><b>' . esc_html(wipishop_t('نکته‌ها')) . '</b><ul>';
            foreach ($plan['info'] as $i) {
                echo '<li>' . esc_html(wipishop_t($i)) . '</li>';
            }
            echo '</ul></div>';
        }
        echo '</div>';
    }
}
