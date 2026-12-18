<?php
/**
 * Plugin Name: WIPI Shop (Core)
 * Description: هستهٔ رایگان فروشگاه‌ساز WIPI Shop: محصول فیزیکی و مجازی، سبد خرید، تسویه‌حساب، سفارش‌ها، پنل کاربری ساده، یک تم و درگاه زرین‌پال و زیبال. سایر امکانات به‌صورت افزودنی جداگانه یا در نسخهٔ پرو.
 * Version:     1.2.0
 * Plugin URI: https://wipi.ir
 * Author:      WIPI
 * Author URI:  https://wipi.ir
 * Text Domain: wipi-shop
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.1
 */

defined('ABSPATH') || exit;

if (version_compare(PHP_VERSION, '8.1', '<') || ! extension_loaded('mbstring')) {
    add_action('admin_notices', static function () {
        $loc  = function_exists('determine_locale') ? (string) determine_locale() : (string) get_locale();
        $lang = 0 === strpos($loc, 'fa') ? 'fa' : (0 === strpos($loc, 'ar') ? 'ar' : 'en');
        $msgs = [
            'php' => [
                'fa' => 'WIPI Shop به PHP نسخهٔ 8.1 یا بالاتر نیاز دارد.',
                'ar' => 'يتطلب WIPI Shop إصدار PHP 8.1 أو أحدث.',
                'en' => 'WIPI Shop requires PHP 8.1 or higher.',
            ],
            'mb'  => [
                'fa' => 'WIPI Shop به افزونهٔ PHP mbstring نیاز دارد.',
                'ar' => 'يتطلب WIPI Shop إضافة PHP mbstring.',
                'en' => 'WIPI Shop requires the PHP mbstring extension.',
            ],
        ];
        $msg = $msgs[ version_compare(PHP_VERSION, '8.1', '<') ? 'php' : 'mb' ][ $lang ];
        echo '<div class="notice notice-error"><p>' . esc_html($msg) . '</p></div>';
    });
    return;
}

define('WIPISHOP_VER', '1.2.0');
define('WIPISHOP_EDITION', 'core'); // core (free) – optional features are separate add-on plugins
define('WIPISHOP_DB_REV', 3); // schema revision (independent from the plugin version)
define('WIPISHOP_FILE', __FILE__);
define('WIPISHOP_DIR', plugin_dir_path(__FILE__));
define('WIPISHOP_URL', plugin_dir_url(__FILE__));

if (! function_exists('wipishop_t')) {
    /**
     * Translate a Persian source string (the Persian text is the key).
     */
    function wipishop_t($text)
    {
        if (! is_string($text) || '' === $text || ! did_action('plugins_loaded')) {
            return $text;
        }
        // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
        return __($text, 'wipi-shop');
    }
}

add_filter('plugin_locale', static function ($locale, $domain) {
    if ('wipi-shop' !== $domain) {
        return $locale;
    }
    $locale = (string) $locale;
    if (0 === strpos($locale, 'fa')) {
        return $locale;
    }
    return 0 === strpos($locale, 'ar') ? 'ar' : 'en_US';
}, 10, 2);

add_action('plugins_loaded', static function () {
    load_plugin_textdomain('wipi-shop', false, dirname(plugin_basename(WIPISHOP_FILE)) . '/languages');
}, 1);

$wipishop_files = [
    'core/class-wipishop-settings.php',
    'core/class-wipishop-addons.php',
    'core/class-wipishop-design.php',
    'core/class-wipishop-util.php',
    'core/class-wipishop-install.php',
    'core/class-wipishop-assets.php',
    'core/class-wipishop-activity.php',
    'modules/products/class-wipishop-products.php',
    'modules/cart/class-wipishop-cart.php',
    'modules/orders/class-wipishop-orders.php',
    'modules/payments/class-wipishop-payments.php',
    'modules/checkout/class-wipishop-checkout.php',
    'frontend/class-wipishop-frontend.php',
    'frontend/class-wipishop-account.php',
    'admin/class-wipishop-admin.php',
    'admin/class-wipishop-admin-orders.php',
    'admin/class-wipishop-migrate.php',
    'admin/class-wipishop-status.php',
    'class-wipishop.php',
];
foreach ($wipishop_files as $wipishop_file) {
    require_once WIPISHOP_DIR . 'includes/' . $wipishop_file;
}
unset($wipishop_files, $wipishop_file);

register_activation_hook(WIPISHOP_FILE, ['WIPIShop_Install', 'activate']);
register_deactivation_hook(WIPISHOP_FILE, static function () {
    wp_clear_scheduled_hook('wipishop_tickets_autoclose');
    flush_rewrite_rules();
});

add_action('plugins_loaded', ['WIPIShop', 'boot'], 10);
