<?php
/**
 * Neutral stand-ins for the classes that live in optional add-ons.
 *
 * The core calls a handful of add-on APIs (e.g. page-builder options, notifications, wallet balance).
 * When the matching add-on is not installed these stubs answer with the plain defaults, so the core
 * never fatals and renders exactly as it would with every option left at its default value.
 * Each stub is only declared when the real class is not loaded.
 */
defined('ABSPATH') || exit;

if (! class_exists('WIPIShop_Extras', false)) {
    final class WIPIShop_Extras
    {
        const CRON = 'wipishop_extras_hourly';
        public static function register(): void {}
        public static function init(): void {}
        public static function listui_css(): string { return ''; }
        public static function cart_days(): int { return 14; }
        public static function closed(): string { return ''; }
        public static function coupons_on(): bool { return true; }
        public static function redirect_after_add(): string { return ''; }
        public static function order_problem(array $t): string { return ''; }
        public static function notice_html(): string { return ''; }
        public static function terms_html(): string { return ''; }
        public static function checkout_problem(int $uid, string $state): string { return ''; }
        public static function card_badges(array $p): string { return ''; }
        public static function oos_meta_query(): array { return []; }
        public static function default_sort(): string { return 'date'; }
        public static function count_html(WP_Query $q): string { return ''; }
        public static function account_menu(array $menu): array { return $menu; }
        public static function account_quick(array $qa): array { return $qa; }
    }
}

if (! class_exists('WIPIShop_Notify', false)) {
    final class WIPIShop_Notify
    {
        public static function init(): void {}
        public static function order_status(int $id, string $status, string $note = ''): void {}
        public static function admin_new_order(int $id): void {}
        public static function unread(int $uid): int { return 0; }
        public static function list(int $uid, int $limit = 30, int $offset = 0): array { return []; }
        public static function mark_all(int $uid): void {}
    }
}

if (! class_exists('WIPIShop_Sms', false)) {
    final class WIPIShop_Sms
    {
        public static function init(): void {}
        public static function order_status(int $id, string $status): void {}
    }
}

if (! class_exists('WIPIShop_Wallet', false)) {
    final class WIPIShop_Wallet
    {
        public static function init(): void {}
        public static function credit(int $uid, float $amount, string $type = 'manual', string $note = '', ?string $ref = null)
        {
            return new WP_Error('wipishop_no_wallet', wipishop_t('افزودنی کیف پول نصب نیست.'));
        }
        public static function balance(int $uid): float { return 0.0; }
        public static function debit(int $uid, float $amount, string $type = 'order', string $note = '', ?string $ref = null, bool $allow_negative = false)
        {
            return new WP_Error('wipishop_no_wallet', wipishop_t('افزودنی کیف پول نصب نیست.'));
        }
        public static function ledger(int $uid, int $limit = 20, int $offset = 0): array { return []; }
        public static function type_label(string $type): string { return ''; }
        public static function count(int $uid): int { return 0; }
    }
}

if (! class_exists('WIPIShop_Tickets', false)) {
    final class WIPIShop_Tickets
    {
        const MAX_FILES = 3;
        const MAX_SIZE  = 2;
        public static function init(): void {}
        public static function open_count(int $uid): int { return 0; }
    }
}

if (! class_exists('WIPIShop_Reviews', false)) {
    final class WIPIShop_Reviews
    {
        public static function init(): void {}
        public static function enabled(): bool { return false; }
        public static function stars(float $avg, int $count): string { return ''; }
        public static function render(int $pid): string { return ''; }
        public static function admin_page(): void {}
    }
}

if (! class_exists('WIPIShop_Invoice', false)) {
    final class WIPIShop_Invoice
    {
        public static function init(): void {}
        public static function url(int $id): string { return ''; }
    }
}

if (! class_exists('WIPIShop_Insights', false)) {
    final class WIPIShop_Insights
    {
        public static function init(): void {}
        public static function page(): void {}
    }
}

if (! class_exists('WIPIShop_Blocks', false)) {
    final class WIPIShop_Blocks
    {
        public static function init(): void {}
    }
}

if (! class_exists('WIPIShop_Auth', false)) {
    /** Without the login add-on the shop uses the normal WordPress login screen. */
    final class WIPIShop_Auth
    {
        public static function init(): void {}
        public static function render($force = false): string
        {
            if (is_user_logged_in()) {
                return '';
            }
            return '<div class="wipishop ws-wrap"><div class="ws-card ws-emptybox"><a class="ws-btn" href="' . esc_url(wp_login_url((string) get_permalink())) . '">' . esc_html(wipishop_t('ورود به حساب')) . '</a></div></div>';
        }
    }
}

if (! class_exists('WIPIShop_Builder', false)) {
    /** Page-builder options: every call answers with the caller's own default. */
    final class WIPIShop_Builder
    {
        const SLUG = 'wipi-builder/wipi-builder.php';
        /** Default grid spans of the two grid-mode surfaces (the same values the builder ships with). */
        const SPANS = [ 'shop_product' => [ 'gallery' => 5, 'info' => 7 ] ];
        public static function init(): void {}
        public static function active(): bool { return false; }
        public static function opt(string $surface, string $section, string $key, $default = '') { return $default; }
        public static function flag(string $surface, string $section, string $key, int $default = 1): bool { return (bool) $default; }
        public static function txt(string $surface, string $section, string $key, string $default): string { return $default; }
        public static function style_attr(string $surface, string $extra = ''): string
        {
            return '' === $extra ? '' : ' style="' . esc_attr($extra) . '"';
        }
        public static function account_menu(array $menu): array { return $menu; }
        public static function account_vars(): string { return ''; }
        public static function compose(string $id, array $parts): string
        {
            $grid = in_array($id, [ 'shop_product', 'shop_page' ], true);
            $o    = '<div class="wb-s wb-s--' . esc_attr($id) . ' ' . ($grid ? 'wb-grid' : 'wb-stack') . '">';
            foreach ($parts as $k => $html) {
                if ('' === trim((string) $html)) {
                    continue;
                }
                $span = $grid ? (int) (self::SPANS[ $id ][ $k ] ?? 12) : 0;
                $o   .= '<div class="wb-sec wb-sec--' . esc_attr((string) $k) . '"' . ($grid ? ' style="grid-column:span ' . $span . '"' : '') . '>' . $html . '</div>';
            }
            return $o . '</div>';
        }
    }
}

if (! class_exists('WIPIShop_WB', false)) {
    final class WIPIShop_WB
    {
        public static function init(): void {}
        public static function maybe(string $key): string { return ''; }
        public static function is_rendering(string $key): bool { return false; }
        public static function account_menu(array $menu): array { return $menu; }
        public static function section(string $sec): string { return ''; }
        public static function custom_section(string $sec): string { return ''; }
    }
}

if (! class_exists('WIPIShop_WB_Icons', false)) {
    final class WIPIShop_WB_Icons
    {
        public static function inner(string $name): string { return ''; }
    }
}

if (! class_exists('WIPIShop_WB_Admin', false)) {
    final class WIPIShop_WB_Admin
    {
        const SLUG  = 'wipi-shop-builder';
        const NONCE = 'wipishop_wb';
        public static function init(): void {}
        public static function is_builder_screen(): bool { return false; }
    }
}

if (! class_exists('WIPIShop_WB_Store', false)) {
    final class WIPIShop_WB_Store
    {
        const OPTION = 'wipishop_wb_v1';
        public static function save(array $state): array { return []; }
        public static function reset(): void {}
    }
}
