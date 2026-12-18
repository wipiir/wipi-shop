<?php
defined('ABSPATH') || exit;

final class WIPIShop_Account
{
    public static function init(): void
    {
        add_action('template_redirect', [ __CLASS__, 'gate' ], 5);
        add_action('template_redirect', [ __CLASS__, 'handle' ], 8);
    }

    public static function is_account_page(): bool
    {
        $pages = get_option('wipishop_pages', []);
        return is_page() && is_array($pages) && ! empty($pages['account']) && (int) $pages['account'] === get_queried_object_id();
    }

    public static function gate(): void
    {
        if (self::is_account_page() && ! is_user_logged_in()) {
            wp_safe_redirect(add_query_arg('redirect_to', rawurlencode(WIPIShop_Util::account_url()), WIPIShop_Util::page_url('login')));
            exit;
        }
    }

    public static function flash(string $type, string $msg): void
    {
        set_transient('wipishop_flash_' . get_current_user_id(), [ $type, $msg ], 120);
    }

    public static function back(string $section, array $args = []): void
    {
        wp_safe_redirect(WIPIShop_Util::account_url($section, $args));
        exit;
    }

    /* ---------------- POST handlers ---------------- */

    public static function handle(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || empty($_POST['ws_action']) || ! is_user_logged_in()) {
            return;
        }
        $nonce = isset($_POST['_wsnonce']) ? sanitize_text_field(wp_unslash($_POST['_wsnonce'])) : '';
        if (! wp_verify_nonce($nonce, 'wipishop_form')) {
            self::flash('error', wipishop_t('نشست شما منقضی شده است؛ دوباره تلاش کنید.'));
            self::back('dashboard');
        }
        $uid    = get_current_user_id();
        $action = sanitize_key(wp_unslash($_POST['ws_action']));
        $txt    = static function ($k) {
            return isset($_POST[ $k ]) ? sanitize_text_field(wp_unslash($_POST[ $k ])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        };
        $area   = static function ($k) {
            return isset($_POST[ $k ]) ? sanitize_textarea_field(wp_unslash($_POST[ $k ])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        };

        // Actions of add-ons (wallet top-up, tickets …).
        do_action('wipishop_account_action', $action, $uid, $txt, $area);

        if ('order_cancel' === $action) {
            $oid = absint($txt('order'));
            $o   = WIPIShop_Orders::get($oid);
            if ($o && (int) $o['user_id'] === $uid && in_array($o['status'], (array) WIPIShop_Settings::get('orders', 'cancellable', [ 'pending', 'onhold' ]), true) && 'order' === $o['kind']) {
                WIPIShop_Orders::update_status($oid, 'cancelled');
                self::flash('success', wipishop_t('سفارش لغو شد.'));
            }
            self::back('orders', [ 'id' => $oid ]);
        }

        if ('profile' === $action) {
            $email = sanitize_email($txt('email'));
            $phone = $txt('phone') ? WIPIShop_Util::clean_phone($txt('phone')) : '';
            if (! is_email($email) || ( email_exists($email) && (int) email_exists($email) !== $uid )) {
                self::flash('error', wipishop_t('ایمیل معتبر و تکراری‌نبودن آن را بررسی کنید.'));
                self::back('profile');
            }
            if ('' !== $phone && ! WIPIShop_Util::valid_phone($phone)) {
                self::flash('error', wipishop_t('شمارهٔ موبایل معتبر نیست.'));
                self::back('profile');
            }
            wp_update_user([ 'ID' => $uid, 'user_email' => $email, 'first_name' => $txt('first_name'), 'last_name' => $txt('last_name'), 'display_name' => trim($txt('first_name') . ' ' . $txt('last_name')) ?: wp_get_current_user()->display_name ]);
            update_user_meta($uid, 'wipishop_phone', $phone);
            $new = isset($_POST['new_password']) ? (string) wp_unslash($_POST['new_password']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            if ('' !== $new) {
                $cur = isset($_POST['cur_password']) ? (string) wp_unslash($_POST['cur_password']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
                $u   = get_userdata($uid);
                $pw_err = WIPIShop_Util::password_error($new);
                if (! wp_check_password($cur, $u->user_pass, $uid) || null !== $pw_err) {
                    self::flash('error', null !== $pw_err ? $pw_err : wipishop_t('رمز فعلی درست نیست.'));
                    self::back('profile');
                }
                wp_set_password($new, $uid);
                wp_set_current_user($uid);
                wp_set_auth_cookie($uid, true);
            }
            self::flash('success', wipishop_t('اطلاعات ذخیره شد.'));
            self::back('profile');
        }
    }

    /* ---------------- Rendering ---------------- */

    public static function form_open(string $action, string $extra = ''): string
    {
        return '<form method="post" enctype="multipart/form-data" class="ws-form is-on" action="' . esc_url(WIPIShop_Util::account_url()) . '">' . wp_nonce_field('wipishop_form', '_wsnonce', true, false) . '<input type="hidden" name="ws_action" value="' . esc_attr($action) . '">' . $extra;
    }

    public static function badge(string $status): string
    {
        return '<span class="ws-st ws-st--' . esc_attr($status) . '">' . esc_html(WIPIShop_Orders::status_label($status)) . '</span>';
    }

    public static function pager(int $total, int $per): string
    {
        $pages = (int) ceil($total / max(1, $per));
        if ($pages < 2) {
            return '';
        }
        $cur = isset($_GET['pg']) ? max(1, absint($_GET['pg'])) : 1; // phpcs:ignore WordPress.Security.NonceVerification
        return '<nav class="ws-pager">' . paginate_links([ 'base' => add_query_arg('pg', '%#%'), 'format' => '', 'total' => $pages, 'current' => $cur, 'type' => 'list', 'prev_text' => '‹', 'next_text' => '›' ]) . '</nav>';
    }

    public static function empty_box(string $icon, string $msg): string
    {
        return '<div class="ws-emptybox">' . WIPIShop_Util::icon($icon, 36) . '<p>' . esc_html($msg) . '</p></div>';
    }

    public static function core_menu(): array
    {
        $menu = [
            'dashboard' => [ wipishop_t('داشبورد'), 'home' ],
            'orders'    => [ wipishop_t('سفارش‌ها'), 'bag' ],
            'downloads' => [ wipishop_t('دانلودها'), 'download' ],
            'profile'   => [ wipishop_t('حساب من'), 'user' ],
        ];
        $menu  = (array) apply_filters('wipishop_account_core_menu', $menu);
        $order = [ 'dashboard', 'orders', 'downloads', 'wallet', 'tickets', 'notifications', 'wishlist', 'profile' ];
        $out   = [];
        foreach ($order as $k) {
            if (isset($menu[ $k ])) {
                $out[ $k ] = $menu[ $k ];
            }
        }
        foreach ($menu as $k => $v) {
            if (! isset($out[ $k ])) {
                $out[ $k ] = $v;
            }
        }
        return $out;
    }

    /** Content of one account section as HTML (used by the page builder widgets). */
    public static function section_html(string $sec, int $uid): string
    {
        $method = 'sec_' . $sec;
        if (! method_exists(__CLASS__, $method)) {
            return (string) apply_filters('wipishop_account_section', '', $sec, $uid);
        }
        return (string) self::$method($uid);
    }

    public static function render(): string
    {
        WIPIShop_Assets::front();
        if (! is_user_logged_in()) {
            return '<div class="wipishop ws-wrap"><div class="ws-card ws-emptybox"><a class="ws-btn" href="' . esc_url(WIPIShop_Util::page_url('login')) . '">' . esc_html(wipishop_t('ورود یا ثبت‌نام')) . '</a></div></div>';
        }
        $uid  = get_current_user_id();
        $u    = wp_get_current_user();
        $sec  = isset($_GET['ws']) ? sanitize_key(wp_unslash($_GET['ws'])) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification
        $menu = WIPIShop_WB::account_menu(WIPIShop_Extras::account_menu(WIPIShop_Builder::account_menu(self::core_menu())));
        if (! isset($menu[ $sec ])) {
            $sec = 'dashboard';
        }
        $unread = WIPIShop_Notify::unread($uid);
        $open   = WIPIShop_Tickets::open_count($uid);
        $b      = WIPIShop_Settings::all()['brand'];
        $wide   = 'embedded' === WIPIShop_Settings::get('general', 'account_layout', 'app');
        $name   = trim((string) $u->display_name) !== '' ? $u->display_name : $u->user_login;
        $logo   = $b['logo_url'] ? '<img src="' . esc_url($b['logo_url']) . '" alt="">' : esc_html(mb_substr((string) $b['name'], 0, 1));

        $h  = '<div' . WIPIShop_Builder::style_attr('shop_account', WIPIShop_Builder::account_vars()) . ' class="wipishop ws-app' . ($wide ? ' is-wide' : '') . (WIPIShop_Builder::flag('shop_account', 'sidebar', 'user', 1) ? '' : ' no-user') . '" data-theme="' . esc_attr($b['theme']) . '" data-sidebar="' . esc_attr('light' === WIPIShop_Settings::get('brand', 'sidebar', 'dark') ? 'light' : 'dark') . '">';
        $h .= '<aside class="ws-side" id="ws-side"><div class="ws-side__brand"><a class="ws-brand" href="' . esc_url(WIPIShop_Util::page_url('shop')) . '"><span class="ws-brand__logo">' . $logo . '</span><span><span class="ws-brand__name">' . esc_html($b['name']) . '</span><span class="ws-brand__sub">' . esc_html(WIPIShop_Builder::txt('shop_account', 'sidebar', 'title', wipishop_t('حساب کاربری'))) . '</span></span></a><button type="button" class="ws-side__close" data-ws-side aria-label="' . esc_attr(wipishop_t('بستن')) . '">' . WIPIShop_Util::icon('x', 16) . '</button></div>';
        $h .= '<div class="ws-me"><span class="ws-me__av">' . esc_html(mb_substr($name, 0, 1)) . '</span><span class="ws-me__who"><b class="ws-me__name">' . esc_html($name) . '</b><small class="ws-me__mail">' . esc_html($u->user_email) . '</small></span></div><nav class="ws-menu">';
        foreach ($menu as $k => $m) {
            $badge = '';
            if ('notifications' === $k && $unread) {
                $badge = '<i class="ws-badge">' . esc_html(WIPIShop_Util::digits((string) $unread)) . '</i>';
            } elseif ('tickets' === $k && $open) {
                $badge = '<i class="ws-badge">' . esc_html(WIPIShop_Util::digits((string) $open)) . '</i>';
            }
            $h .= '<a class="ws-nav__link' . ($sec === $k ? ' is-active' : '') . '" href="' . esc_url(! empty($m[2]) ? (string) $m[2] : WIPIShop_Util::account_url($k)) . '"' . ($sec === $k ? ' aria-current="page"' : '') . '><span class="ws-nav__ico">' . WIPIShop_Util::icon($m[1], 18) . '</span><span class="ws-nav__label">' . esc_html($m[0]) . '</span>' . $badge . '</a>';
        }
        $h .= '</nav><div class="ws-side__foot">';
        if (WIPIShop_Builder::flag('shop_account', 'sidebar', 'back', 1)) {
            $h .= '<a class="ws-nav__link" href="' . esc_url(WIPIShop_Util::page_url('shop')) . '"><span class="ws-nav__ico">' . WIPIShop_Util::icon('bag', 18) . '</span><span class="ws-nav__label">' . esc_html(wipishop_t('بازگشت به فروشگاه')) . '</span></a>';
        }
        $h .= '<a class="ws-nav__link is-logout" href="' . esc_url(wp_logout_url(home_url('/'))) . '"><span class="ws-nav__ico">' . WIPIShop_Util::icon('logout', 18) . '</span><span class="ws-nav__label">' . esc_html(wipishop_t('خروج')) . '</span></a></div></aside>';
        $h .= '<div class="ws-scrim" data-ws-side></div><div class="ws-main">';

        $h .= '<header class="ws-top"><button type="button" class="ws-burger" data-ws-side aria-label="' . esc_attr(wipishop_t('منو')) . '">' . WIPIShop_Util::icon('menu', 20) . '</button><div class="ws-top__title"><span class="ws-top__h">' . esc_html($menu[ $sec ][0]) . '</span>' . (WIPIShop_Builder::flag('shop_account', 'topbar', 'sub', 1) ? '<span class="ws-top__sub">' . esc_html($b['name']) . '</span>' : '') . '</div><div class="ws-top__actions">';
        if (WIPIShop_Addons::has('wallet') && WIPIShop_Builder::flag('shop_account', 'topbar', 'wallet', 1)) {
            $h .= '<a class="ws-walletchip" href="' . esc_url(WIPIShop_Util::account_url('wallet')) . '">' . WIPIShop_Util::icon('wallet', 18) . '<span>' . esc_html(WIPIShop_Util::price(WIPIShop_Wallet::balance($uid))) . '</span></a>';
        }
        if (WIPIShop_Addons::has('email') && WIPIShop_Builder::flag('shop_account', 'topbar', 'bell', 1)) {
            $h .= '<a class="ws-iconbtn" href="' . esc_url(WIPIShop_Util::account_url('notifications')) . '" aria-label="' . esc_attr(wipishop_t('اعلان‌ها')) . '">' . WIPIShop_Util::icon('bell', 19) . ($unread ? '<i class="ws-dot">' . esc_html(WIPIShop_Util::digits((string) $unread)) . '</i>' : '') . '</a>';
        }
        if (WIPIShop_Builder::flag('shop_account', 'topbar', 'cart', 1)) {
            $h .= '<a class="ws-iconbtn" href="' . esc_url(WIPIShop_Util::page_url('cart')) . '" aria-label="' . esc_attr(wipishop_t('سبد خرید')) . '">' . WIPIShop_Util::icon('cart', 19) . '</a>';
        }
        if (WIPIShop_Builder::flag('shop_account', 'topbar', 'theme', 1)) {
            $h .= '<button type="button" class="ws-iconbtn ws-theme-toggle" data-ws-theme-toggle aria-label="' . esc_attr(wipishop_t('حالت تیره/روشن')) . '"><span class="ws-i-moon">' . WIPIShop_Util::icon('moon', 19) . '</span><span class="ws-i-sun">' . WIPIShop_Util::icon('sun', 19) . '</span></button>';
        }
        $h .= '</div></header><div class="ws-scroll"><div class="ws-content">';

        $flash = get_transient('wipishop_flash_' . $uid);
        if (is_array($flash)) {
            delete_transient('wipishop_flash_' . $uid);
            $h .= '<div class="ws-alert ws-alert--' . esc_attr($flash[0]) . '">' . esc_html($flash[1]) . '</div>';
        }
        $n = isset($_GET['ws_notice']) ? sanitize_key(wp_unslash($_GET['ws_notice'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        if ('pay_failed' === $n) {
            $h .= '<div class="ws-alert ws-alert--error">' . esc_html(wipishop_t('پرداخت ناموفق بود یا لغو شد. اگر مبلغی کسر شده، تا ۷۲ ساعت به حساب شما برمی‌گردد.')) . '</div>';
        }

        $wb = WIPIShop_WB::section($sec);
        if ('' === $wb) {
            $wb = WIPIShop_WB::custom_section($sec);
        }
        if ('' !== $wb) {
            $h .= $wb;
        } elseif (method_exists(__CLASS__, 'sec_' . $sec)) {
            $method = 'sec_' . $sec;
            $h     .= self::$method($uid);
        } else {
            $h .= (string) apply_filters('wipishop_account_section', '', $sec, $uid);
        }
        return $h . WIPIShop_Frontend::footer_html() . '</div></div></div></div>';
    }

    public static function card(string $title, string $body, string $more_url = ''): string
    {
        $more = '' !== $more_url ? '<a class="ws-card__more" href="' . esc_url($more_url) . '">' . esc_html(wipishop_t('همه')) . '</a>' : '';
        return '<div class="ws-card">' . ('' !== $title ? '<h3 class="ws-card__title"><span>' . esc_html($title) . '</span>' . $more . '</h3>' : '') . $body . '</div>';
    }

    public static function sec_dashboard(int $uid): string
    {
        $blk = self::dashboard_blocks($uid);
        $sid = 'shop_account';
        $order = [ 'welcome', 'stats', 'quick', 'recent' ];
        if (WIPIShop_Builder::active() && WIPIB::has($sid)) {
            $l     = WIPIB::layout($sid);
            $order = [];
            foreach ($l['order'] as $k) {
                if (isset($blk[ $k ]) && ! empty($l['sections'][ $k ]['on'])) {
                    $order[] = $k;
                }
            }
        }
        $h = '';
        foreach ($order as $k) {
            if (isset($blk[ $k ])) {
                $h .= $blk[ $k ];
            }
        }
        return $h;
    }

    /** Dashboard parts keyed welcome / stats / quick / recent. */
    public static function dashboard_blocks(int $uid): array
    {
        $sid  = 'shop_account';
        $u    = wp_get_current_user();
        $name = trim((string) $u->display_name) !== '' ? $u->display_name : $u->user_login;
        $bal  = WIPIShop_Addons::has('wallet') ? WIPIShop_Wallet::balance($uid) : 0.0;
        $u_w  = WIPIShop_Util::account_url('wallet');
        $blk  = [];

        $title = str_replace('{name}', (string) $name, WIPIShop_Builder::txt($sid, 'welcome', 'title', wipishop_t('سلام، {name}')));
        $sub   = WIPIShop_Builder::txt($sid, 'welcome', 'sub', wipishop_t('سفارش‌ها، دانلودها، کیف پول و پشتیبانی شما یک‌جا کنار هم است.'));
        $w     = '<section class="ws-welcome"><div class="ws-welcome__main">';
        if (WIPIShop_Builder::flag($sid, 'welcome', 'date', 1)) {
            $w .= '<span class="ws-welcome__date">' . esc_html(WIPIShop_Util::date(WIPIShop_Util::now())) . '</span>';
        }
        $w .= '<h2 class="ws-welcome__title"><span aria-hidden="true">&#128075;</span> ' . esc_html($title) . '</h2>';
        $w .= '<p class="ws-welcome__sub">' . esc_html($sub) . '</p>';
        $w .= '<div class="ws-welcome__act"><a class="ws-btn" href="' . esc_url(WIPIShop_Util::page_url('shop')) . '">' . WIPIShop_Util::icon('bag', 16) . '<span>' . esc_html(WIPIShop_Builder::txt($sid, 'welcome', 'btn1_text', wipishop_t('فروشگاه'))) . '</span></a>';
        if (WIPIShop_Addons::has('tickets') && WIPIShop_Builder::flag($sid, 'welcome', 'btn2', 1)) {
            $w .= '<a class="ws-btn ws-btn--ghost" href="' . esc_url(WIPIShop_Util::account_url('tickets', [ 'new' => 1 ])) . '">' . WIPIShop_Util::icon('ticket', 16) . '<span>' . esc_html(WIPIShop_Builder::txt($sid, 'welcome', 'btn2_text', wipishop_t('تیکت تازه'))) . '</span></a>';
        }
        $w .= '</div></div>';
        if (WIPIShop_Addons::has('wallet') && WIPIShop_Builder::flag($sid, 'welcome', 'wallet', 1)) {
            $w .= '<div class="ws-welcome__wallet"><span class="ws-welcome__wl">' . WIPIShop_Util::icon('wallet', 18) . '<span>' . esc_html(wipishop_t('موجودی کیف پول')) . '</span></span><b>' . esc_html(WIPIShop_Util::price($bal)) . '</b><a href="' . esc_url($u_w) . '">' . esc_html(wipishop_t('شارژ کیف پول')) . '</a></div>';
        }
        $blk['welcome'] = $w . '</section>';

        $cards = [];
        if (WIPIShop_Builder::flag($sid, 'stats', 'orders', 1)) {
            $cards[] = [ wipishop_t('سفارش‌ها'), WIPIShop_Util::digits((string) WIPIShop_Orders::count_for_user($uid)), 'bag', 'orders' ];
        }
        if (WIPIShop_Addons::has('tickets') && WIPIShop_Builder::flag($sid, 'stats', 'tickets', 1)) {
            $cards[] = [ wipishop_t('تیکت‌های باز'), WIPIShop_Util::digits((string) WIPIShop_Tickets::open_count($uid)), 'ticket', 'tickets' ];
        }
        if (WIPIShop_Addons::has('email') && WIPIShop_Builder::flag($sid, 'stats', 'notifs', 1)) {
            $cards[] = [ wipishop_t('اعلان‌های نخوانده'), WIPIShop_Util::digits((string) WIPIShop_Notify::unread($uid)), 'bell', 'notifications' ];
        }
        if (WIPIShop_Addons::has('wallet') && WIPIShop_Builder::flag($sid, 'stats', 'wallet', 1)) {
            $cards[] = [ wipishop_t('موجودی کیف پول'), WIPIShop_Util::price($bal), 'wallet', 'wallet' ];
        }
        if ($cards) {
            $cols = (string) WIPIShop_Builder::opt($sid, 'stats', 'cols', '');
            $st   = '<div class="ws-stats' . ( in_array($cols, [ '2', '3', '4' ], true) ? ' cols-' . $cols : '' ) . '">';
            foreach ($cards as $c) {
                $st .= '<a class="ws-stat" href="' . esc_url(WIPIShop_Util::account_url($c[3])) . '"><span class="ws-stat__ico">' . WIPIShop_Util::icon($c[2], 18) . '</span><span class="ws-stat__body"><small>' . esc_html($c[0]) . '</small><b>' . esc_html($c[1]) . '</b></span></a>';
            }
            $blk['stats'] = $st . '</div>';
        }

        $qa = [
            [ wipishop_t('سفارش‌ها'), wipishop_t('پیگیری و پرداخت'), 'bag', 'orders' ],
            [ wipishop_t('دانلودها'), wipishop_t('فایل‌های خریداری‌شده'), 'download', 'downloads' ],
            [ wipishop_t('کیف پول'), wipishop_t('شارژ و تراکنش‌ها'), 'wallet', 'wallet' ],
            [ wipishop_t('تیکت‌ها'), wipishop_t('ارتباط با پشتیبانی'), 'ticket', 'tickets' ],
            [ wipishop_t('حساب من'), wipishop_t('نام، ایمیل و رمز'), 'user', 'profile' ],
            [ wipishop_t('اعلان‌ها'), wipishop_t('اعلان‌ها و رویدادها'), 'bell', 'notifications' ],
        ];
        $gone  = [ 'wallet' => 'wallet', 'tickets' => 'tickets', 'notifications' => 'email' ];
        $qa    = array_values(array_filter($qa, static function ($x) use ($gone) {
            return ! isset($gone[ $x[3] ]) || WIPIShop_Addons::has($gone[ $x[3] ]);
        }));
        $qa    = WIPIShop_Extras::account_quick($qa);
        $qcols = (string) WIPIShop_Builder::opt($sid, 'quick', 'cols', '');
        $qdesc = WIPIShop_Builder::flag($sid, 'quick', 'desc', 1);
        $q     = '<div class="ws-qa' . ( in_array($qcols, [ '2', '3', '4' ], true) ? ' cols-' . $qcols : '' ) . '">';
        foreach ($qa as $x) {
            $q .= '<a class="ws-qa__i" href="' . esc_url(WIPIShop_Util::account_url($x[3])) . '"><span class="ws-qa__ico">' . WIPIShop_Util::icon($x[2], 20) . '</span><span class="ws-qa__l">' . esc_html($x[0]) . '</span>' . ( $qdesc ? '<small>' . esc_html($x[1]) . '</small>' : '' ) . '</a>';
        }
        $blk['quick'] = $q . '</div>';

        $cnt = (int) WIPIShop_Builder::opt($sid, 'recent', 'count', 5);
        $cnt = max(1, min(20, $cnt));
        $blk['recent'] = self::card(WIPIShop_Builder::txt($sid, 'recent', 'title', wipishop_t('آخرین سفارش‌ها')), self::orders_table(WIPIShop_Orders::for_user($uid, $cnt)), WIPIShop_Util::account_url('orders'));

        return $blk;
    }

    public static function orders_table(array $rows): string
    {
        if (! $rows) {
            return self::empty_box('bag', self::txt('empty_orders', wipishop_t('هنوز سفارشی ثبت نکرده‌اید.')));
        }
        $h = '<div class="ws-tablewrap"><table class="ws-table"><thead><tr><th>' . esc_html(wipishop_t('شمارهٔ سفارش')) . '</th><th>' . esc_html(wipishop_t('تاریخ')) . '</th><th>' . esc_html(wipishop_t('وضعیت')) . '</th><th>' . esc_html(wipishop_t('مبلغ')) . '</th><th></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $h .= '<tr><td>' . esc_html(WIPIShop_Util::digits('#' . $r['id'])) . '</td><td>' . esc_html(WIPIShop_Util::date($r['created_at'])) . '</td><td>' . self::badge($r['status']) . '</td><td>' . esc_html(WIPIShop_Util::price((float) $r['total'])) . '</td><td><a class="ws-link" href="' . esc_url(WIPIShop_Util::account_url('orders', [ 'id' => (int) $r['id'] ])) . '">' . esc_html(wipishop_t('جزئیات')) . '</a></td></tr>';
        }
        return $h . '</tbody></table></div>';
    }

    public static function sec_orders(int $uid): string
    {
        $id = isset($_GET['id']) ? absint($_GET['id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification
        if ($id) {
            return self::order_view($uid, $id);
        }
        $per = 15;
        $pg  = isset($_GET['pg']) ? max(1, absint($_GET['pg'])) : 1; // phpcs:ignore WordPress.Security.NonceVerification
        return '<div class="ws-card">' . self::orders_table(WIPIShop_Orders::for_user($uid, $per, ($pg - 1) * $per)) . '</div>' . self::pager(WIPIShop_Orders::count_for_user($uid), $per);
    }

    public static function order_view(int $uid, int $id): string
    {
        $o = WIPIShop_Orders::get($id);
        if (! $o || (int) $o['user_id'] !== $uid || 'order' !== $o['kind']) {
            return '<div class="ws-card">' . self::empty_box('box', wipishop_t('سفارش پیدا نشد.')) . '</div>';
        }
        $h = '';
        if (! empty($_GET['new'])) { // phpcs:ignore WordPress.Security.NonceVerification
            $h .= '<div class="ws-alert ws-alert--success">' . esc_html(wipishop_t('سفارش شما ثبت شد. سپاس از خرید شما!')) . '</div>';
        }
        $paid = in_array($o['status'], WIPIShop_Orders::paid_statuses(), true);
        $h   .= '<div class="ws-card"><div class="ws-ohead"><div><h3>' . esc_html(sprintf(wipishop_t('سفارش %s'), WIPIShop_Util::digits('#' . $id))) . '</h3><small>' . esc_html(WIPIShop_Util::date($o['created_at'], true)) . '</small></div>' . self::badge($o['status']) . '</div>';
        if ('bank' === $o['gateway'] && 'onhold' === $o['status']) {
            $h .= '<div class="ws-note"><b>' . esc_html(wipishop_t('اطلاعات پرداخت')) . '</b><br>' . nl2br(esc_html((string) WIPIShop_Settings::get('payments', 'bank_info', ''))) . '<br><small>' . esc_html(wipishop_t('پس از واریز، سفارش شما بررسی و تأیید می‌شود. برای تسریع می‌توانید تیکت بفرستید.')) . '</small></div>';
        }
        if (! empty($o['tracking'])) {
            $h .= '<div class="ws-note">' . WIPIShop_Util::icon('truck', 16) . ' ' . esc_html(sprintf(wipishop_t('کد رهگیری: %s'), $o['tracking'])) . '</div>';
        }
        $h .= '<div class="ws-tablewrap"><table class="ws-table"><thead><tr><th>' . esc_html(wipishop_t('محصول')) . '</th><th>' . esc_html(wipishop_t('تعداد')) . '</th><th>' . esc_html(wipishop_t('قیمت')) . '</th><th></th></tr></thead><tbody>';
        foreach ($o['items'] as $it) {
            $act = '';
            if ('digital' === $it['type'] && $paid) {
                $left = (int) $it['dl_limit'] > 0 ? max(0, (int) $it['dl_limit'] - (int) $it['dl_count']) : -1;
                $act  = $left === 0 ? '<small>' . esc_html(wipishop_t('سقف دانلود تمام شده')) . '</small>' : '<a class="ws-btn ws-btn--sm" href="' . esc_url(WIPIShop_Orders::download_url((int) $it['id'])) . '">' . WIPIShop_Util::icon('download', 14) . ' ' . esc_html(wipishop_t('دانلود')) . '</a>';
            }
            $h .= '<tr><td>' . esc_html(WIPIShop_Orders::item_name($it)) . '</td><td>' . esc_html(WIPIShop_Util::digits((string) $it['qty'])) . '</td><td>' . esc_html(WIPIShop_Util::price((float) $it['price'] * (int) $it['qty'])) . '</td><td>' . $act . '</td></tr>';
        }
        $h .= '</tbody></table></div>';
        $h .= WIPIShop_Frontend::totals_html([ 'subtotal' => (float) $o['subtotal'], 'discount' => (float) $o['discount'], 'coupon' => $o['coupon'], 'physical' => (bool) $o['has_physical'], 'shipping' => (float) $o['shipping'], 'tax' => (float) $o['tax'], 'tax_included' => (bool) WIPIShop_Settings::get('tax', 'included', 0), 'tax_rate' => (float) WIPIShop_Settings::get('tax', 'rate', 0), 'total' => (float) $o['total'] ]);
        if (WIPIShop_Addons::has('invoice')) {
            $h .= '<p><a class="ws-btn ws-btn--ghost ws-btn--sm" target="_blank" rel="noopener" href="' . esc_url(WIPIShop_Invoice::url($id)) . '">' . esc_html(wipishop_t('مشاهده و چاپ فاکتور')) . '</a></p>';
        }
        $h .= '</div>';

        $labels = [];
        foreach (WIPIShop_Settings::fields() as $f) {
            $labels[ $f['key'] ] = $f['label'];
        }
        if ($o['fields']) {
            $h .= '<div class="ws-card"><h3 class="ws-card__title">' . esc_html(wipishop_t('اطلاعات سفارش')) . '</h3><dl class="ws-dl">';
            foreach ($o['fields'] as $k => $v) {
                if ('' === $v) {
                    continue;
                }
                $h .= '<div><dt>' . esc_html($labels[ $k ] ?? $k) . '</dt><dd>' . esc_html('1' === $v && isset($labels[ $k ]) ? wipishop_t('بله') : $v) . '</dd></div>';
            }
            $h .= '</dl></div>';
        }
        if (in_array($o['status'], (array) WIPIShop_Settings::get('orders', 'cancellable', [ 'pending', 'onhold' ]), true)) {
            $h .= self::form_open('order_cancel', '<input type="hidden" name="order" value="' . (int) $id . '">') . '<button class="ws-btn ws-btn--danger" type="submit" data-ws-confirm="' . esc_attr(wipishop_t('سفارش لغو شود؟')) . '">' . esc_html(wipishop_t('لغو سفارش')) . '</button></form>';
        }
        return $h;
    }

    public static function sec_downloads(int $uid): string
    {
        global $wpdb;
        $it = WIPIShop_Install::table('order_items');
        $or = WIPIShop_Install::table('orders');
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT i.*, o.created_at FROM $it i JOIN $or o ON o.id=i.order_id WHERE o.user_id=%d AND i.type='digital' AND o.status IN ('processing','shipped','completed') ORDER BY i.id DESC LIMIT 100", $uid), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if (! $rows) {
            return '<div class="ws-card">' . self::empty_box('download', self::txt('empty_downloads', wipishop_t('هنوز محصول مجازی نخریده‌اید.'))) . '</div>';
        }
        $h = '<div class="ws-card"><div class="ws-tablewrap"><table class="ws-table"><thead><tr><th>' . esc_html(wipishop_t('محصول')) . '</th><th>' . esc_html(wipishop_t('تاریخ خرید')) . '</th><th>' . esc_html(wipishop_t('دانلود')) . '</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $left = (int) $r['dl_limit'] > 0 ? max(0, (int) $r['dl_limit'] - (int) $r['dl_count']) : -1;
            $btn  = 0 === $left ? esc_html(wipishop_t('سقف دانلود تمام شده')) : '<a class="ws-btn ws-btn--sm" href="' . esc_url(WIPIShop_Orders::download_url((int) $r['id'])) . '">' . WIPIShop_Util::icon('download', 14) . ' ' . esc_html(wipishop_t('دانلود')) . '</a>';
            $h   .= '<tr><td>' . esc_html(WIPIShop_Orders::item_name($r)) . '</td><td>' . esc_html(WIPIShop_Util::date($r['created_at'])) . '</td><td>' . $btn . '</td></tr>';
        }
        return $h . '</tbody></table></div></div>';
    }

    /** Setting text with a fallback when the admin left it blank. */
    public static function txt(string $key, string $default): string
    {
        $v = trim((string) WIPIShop_Settings::get('texts', $key, ''));
        return '' !== $v ? $v : $default;
    }

    /** Quick top-up amount buttons from Settings → Wallet. */
    public static function presets(): string
    {
        $raw = (string) WIPIShop_Settings::get('wallet', 'topup_presets', '');
        $min = (float) WIPIShop_Settings::get('general', 'topup_min', 0);
        $max = (float) WIPIShop_Settings::get('general', 'topup_max', 0);
        $h   = '';
        foreach (array_slice(array_unique(array_filter(array_map('floatval', preg_split('/[,،\s]+/u', WIPIShop_Util::ascii_digits($raw)) ?: []))), 0, 8) as $v) {
            if ($v < $min || ($max > 0 && $v > $max)) {
                continue;
            }
            $h .= '<button type="button" class="ws-preset" data-ws-amount="' . esc_attr((string) (int) $v) . '">' . esc_html(WIPIShop_Util::price($v)) . '</button>';
        }
        return '' !== $h ? '<div class="ws-presets">' . $h . '</div>' : '';
    }

    public static function sec_profile(int $uid): string
    {
        $u = wp_get_current_user();
        $h = '<div class="ws-card">' . self::form_open('profile') . '<div class="ws-fields">';
        $rows = [
            [ 'first_name', wipishop_t('نام'), (string) get_user_meta($uid, 'first_name', true), 'text', 'half' ],
            [ 'last_name', wipishop_t('نام خانوادگی'), (string) get_user_meta($uid, 'last_name', true), 'text', 'half' ],
            [ 'email', wipishop_t('ایمیل'), (string) $u->user_email, 'email', 'half' ],
            [ 'phone', wipishop_t('شمارهٔ موبایل'), (string) get_user_meta($uid, 'wipishop_phone', true), 'tel', 'half' ],
        ];
        foreach ($rows as $r) {
            $h .= '<div class="ws-field ws-w-' . $r[4] . '"><label>' . esc_html($r[1]) . '</label><input type="' . $r[3] . '" name="' . esc_attr($r[0]) . '" value="' . esc_attr($r[2]) . '"' . ('text' === $r[3] ? '' : ' dir="ltr"') . '></div>';
        }
        $h .= '<div class="ws-field ws-w-half"><label>' . esc_html(wipishop_t('رمز فعلی')) . '</label><input type="password" name="cur_password" autocomplete="current-password"></div><div class="ws-field ws-w-half"><label>' . esc_html(wipishop_t('رمز تازه (اختیاری)')) . '</label><input type="password" name="new_password" autocomplete="new-password" minlength="8"></div>';
        return $h . '</div><button class="ws-btn" type="submit">' . esc_html(wipishop_t('ذخیره')) . '</button></form></div>';
    }
}
