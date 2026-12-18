<?php
defined('ABSPATH') || exit;

final class WIPIShop
{
    public static function boot(): void
    {
        // Add-ons load their files on plugins_loaded:5. Whatever is still missing gets a neutral stand-in.
        WIPIShop_Addons::define_stubs();
        WIPIShop_Addons::init();
        WIPIShop_Install::maybe_upgrade();
        WIPIShop_Design::init();
        WIPIShop_Assets::init();
        WIPIShop_Activity::init();
        WIPIShop_Products::init();
        WIPIShop_Cart::init();
        WIPIShop_Orders::init();
        WIPIShop_Wallet::init();
        WIPIShop_Notify::init();
        WIPIShop_Payments::init();
        WIPIShop_Checkout::init();
        WIPIShop_Tickets::init();
        WIPIShop_Reviews::init();
        WIPIShop_Sms::init();
        WIPIShop_Blocks::init();
        WIPIShop_Auth::init();
        WIPIShop_Frontend::init();
        WIPIShop_Account::init();
        WIPIShop_Builder::init();
        WIPIShop_WB::init();
        WIPIShop_Invoice::init();
        WIPIShop_Extras::init();
        if (is_admin()) {
            WIPIShop_Admin::init();
            WIPIShop_Admin_Orders::init();
            WIPIShop_Migrate::init();
            WIPIShop_Insights::init();
            WIPIShop_WB_Admin::init();
        }
        do_action('wipishop_booted');
    }
}
