<?php
defined('ABSPATH') || exit;

final class WIPIShop_Assets
{
    private static $front_done = false;

    public static function init(): void
    {
        add_action('admin_enqueue_scripts', [ __CLASS__, 'admin' ]);
    }

    public static function vars(): string
    {
        $b   = WIPIShop_Settings::all()['brand'];
        $map = [
            '--ws-primary'    => $b['primary'],
            '--ws-primary-dk' => $b['primary_dark'],
            '--ws-soft'       => $b['primary_soft'],
            '--ws-bg'         => $b['bg'],
            '--ws-surface'    => $b['surface'],
            '--ws-text'       => $b['text'],
            '--ws-text2'      => $b['text_second'],
            '--ws-muted'      => $b['muted'],
            '--ws-muted2'     => $b['muted_2'],
            '--ws-border'     => $b['border'],
            '--ws-border2'    => $b['border_2'],
            '--ws-ok'         => $b['success'],
            '--ws-warning'    => $b['warning'],
            '--ws-danger'     => $b['danger'],
        ];
        $css = '.wipishop{';
        foreach ($map as $k => $v) {
            if (sanitize_hex_color((string) $v)) {
                $css .= $k . ':' . $v . ';';
            }
        }
        $css .= '--ws-success:' . (sanitize_hex_color((string) $b['success']) ? $b['success'] : '#1F9D55') . ';';
        $css .= '--ws-r-sm:' . max(0, min(30, (int) $b['radius_sm'])) . 'px;--ws-r-md:' . max(0, min(30, (int) $b['radius_md'])) . 'px;--ws-r-lg:' . max(0, min(40, (int) $b['radius_lg'])) . 'px;';
        $bst  = (string) $b['btn_style'];
        $btnr = 'square' === $bst ? '4px' : ('round' === $bst ? max(0, min(30, (int) $b['radius_md'])) . 'px' : '999px');
        $css .= '--ws-bw:' . max(0, min(4, (float) $b['border_w'])) . 'px;--ws-shadow:' . max(0, min(14, (float) $b['shadow'])) . 'px;--ws-btn-r:' . $btnr . ';--ws-head-stroke:' . ('normal' === (string) $b['heading'] ? '0' : '.025em') . ';';
        $css .= self::layout_vars($b);
        $fam = trim(preg_replace('/[^A-Za-z0-9 _,\\-\'"\\x{0600}-\\x{06FF}]/u', '', (string) $b['font_family']));
        $css .= '--ws-font:' . ('' !== $fam ? $fam . ',"Vazirmatn"' : '"Vazirmatn"') . ',Tahoma,sans-serif;}';
        return $css . WIPIShop_Design::front_css($b);
    }

    /** Typography, container, button, card and grid tokens from Look and colours. Shared by the shop and the builder preview. */
    public static function layout_vars(array $b): string
    {
        $n   = static function ($k, $d, $min, $max) use ($b) {
            $v = isset($b[ $k ]) && is_numeric($b[ $k ]) ? (float) $b[ $k ] : $d;
            return max($min, min($max, $v));
        };
        $css = '--ws-fs:' . $n('font_size', 15, 12, 20) . 'px;--ws-hs:' . ( $n('h_scale', 100, 70, 150) / 100 ) . ';--ws-hw:' . (int) $n('h_weight', 700, 500, 800) . ';';
        $cw  = (int) $n('container', 1200, 0, 1800);
        if ($cw > 0) {
            $css .= '--ws-container:' . $cw . 'px;';
        }
        $bs  = isset($b['btn_size']) ? (string) $b['btn_size'] : 'md';
        $sz  = [ 'sm' => [ 36, 14, 13 ], 'md' => [ 42, 20, 14 ], 'lg' => [ 50, 28, 15 ] ];
        $sz  = isset($sz[ $bs ]) ? $sz[ $bs ] : $sz['md'];
        $css .= '--ws-btn-h:' . $sz[0] . 'px;--ws-btn-px:' . $sz[1] . 'px;--ws-btn-fs:' . $sz[2] . 'px;--ws-btn-tt:' . ( ! empty($b['btn_upper']) ? 'uppercase' : 'none' ) . ';--ws-link-ul:' . ( ! empty($b['link_ul']) ? 'underline' : 'none' ) . ';';
        $rt  = isset($b['card_ratio']) && in_array((string) $b['card_ratio'], [ '1/1', '4/5', '3/4', '4/3', '16/9' ], true) ? (string) $b['card_ratio'] : '1/1';
        $css .= '--ws-ratio:' . str_replace('/', ' / ', $rt) . ';';
        $hv  = isset($b['card_hover']) ? (string) $b['card_hover'] : 'border';
        $css .= '--ws-card-lift:' . ( 'lift' === $hv ? '6px' : '0px' ) . ';--ws-card-zoom:' . ( 'zoom' === $hv ? '1.06' : '1' ) . ';--ws-card-hbc:' . ( 'none' === $hv ? 'var(--ws-edge)' : 'var(--ws-primary)' ) . ';--ws-card-hsh:' . ( 'lift' === $hv ? '0 14px 28px -14px rgba(20,32,27,.35)' : 'none' ) . ';';
        $css .= '--ws-cols-t:' . (int) $n('cols_t', 3, 1, 4) . ';--ws-cols-m:' . (int) $n('cols_m', 2, 1, 3) . ';';
        return $css;
    }

    /** Admin design tokens: same brand settings as the storefront (colours, radii, border width, shadow, button shape). */
    public static function admin_vars(): string
    {
        $b   = WIPIShop_Settings::all()['brand'];
        $hex = static function ($v, string $d): string {
            $c = sanitize_hex_color((string) $v);
            return $c ? $c : $d;
        };
        $bst  = (string) $b['btn_style'];
        $md   = max(0, min(30, (int) $b['radius_md']));
        $btnr = 'square' === $bst ? '4px' : ('round' === $bst ? $md . 'px' : '999px');
        $css  = '.wsa-wrap,.wsa-box,.wsaz,body.wipishop-admin #wpbody-content .wrap{'
            . '--p:' . $hex($b['primary'], '#0B7A4F') . ';--p-dk:' . $hex($b['primary_dark'], '#08603D') . ';--p-soft:' . $hex($b['primary_soft'], '#E6F2EC') . ';'
            . '--ink:' . $hex($b['text'], '#14201B') . ';--text2:' . $hex($b['text_second'], '#3A4842') . ';--mut:' . $hex($b['muted'], '#5F6D66') . ';--mut2:' . $hex($b['muted_2'], '#94A09A') . ';'
            . '--bd:' . $hex($b['border'], '#E1E6E3') . ';--bd2:' . $hex($b['border_2'], '#C9D1CD') . ';--paper:' . $hex($b['bg'], '#F5F6F4') . ';--surface:' . $hex($b['surface'], '#FFFFFF') . ';'
            . '--ok:' . $hex($b['success'], '#1C9C6B') . ';--danger:' . $hex($b['danger'], '#C8473B') . ';--warn:' . $hex($b['warning'], '#B7791F') . ';'
            . '--r-sm:' . max(0, min(30, (int) $b['radius_sm'])) . 'px;--r-md:' . min(12, $md) . 'px;--r-lg:' . max(0, min(16, (int) $b['radius_lg'])) . 'px;--btn-r:' . $btnr . ';'
            . '--bw:' . max(0, min(4, (float) $b['border_w'])) . 'px;--sh:' . max(0, min(14, (float) $b['shadow'])) . 'px;}';
        return $css . WIPIShop_Design::admin_css($b);
    }

    /** Admin-supplied CSS (Settings → Advanced); tags are stripped, </style> can never be injected. */
    public static function custom_css(): string
    {
        $css = trim(wp_strip_all_tags((string) WIPIShop_Settings::get('advanced', 'custom_css', '')));
        return '' !== $css ? "\n" . $css : '';
    }

    public static function front(): void
    {
        if (self::$front_done) {
            return;
        }
        self::$front_done = true;

        wp_enqueue_style('wipishop', WIPISHOP_URL . 'assets/css/front.css', [], self::ver('assets/css/front.css'));
        wp_enqueue_style('wipishop-ds', WIPISHOP_URL . 'assets/css/ds-front.css', [ 'wipishop' ], self::ver('assets/css/ds-front.css'));
        wp_add_inline_style('wipishop-ds', self::vars() . self::custom_css());
        wp_enqueue_script('wipishop', WIPISHOP_URL . 'assets/js/front.js', [], self::ver('assets/js/front.js'), true);
        wp_localize_script('wipishop', 'WIPISHOP', [
            'ajax'     => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('wipishop'),
            'loggedIn' => is_user_logged_in() ? 1 : 0,
            'cartUrl'  => WIPIShop_Util::page_url('cart'),
            'checkout' => WIPIShop_Util::page_url('checkout'),
            'login'    => WIPIShop_Util::page_url('login'),
            'theme'    => (string) WIPIShop_Settings::get('brand', 'theme', 'light'),
            'i18n'     => [
                'added'     => wipishop_t('به سبد خرید اضافه شد'),
                'error'     => wipishop_t('خطایی رخ داد؛ دوباره تلاش کنید.'),
                'loginReq'  => wipishop_t('برای ادامه وارد حساب خود شوید.'),
                'working'   => wipishop_t('لطفاً صبر کنید…'),
                'empty'     => wipishop_t('سبد خرید شما خالی است.'),
                'coupon_ok' => wipishop_t('کد تخفیف اعمال شد.'),
                'pickOpts'  => wipishop_t('گزینه‌های محصول را انتخاب کنید.'),
                'noCombo'   => wipishop_t('این ترکیب در دسترس نیست.'),
                'otpSent'   => wipishop_t('کد برای شما پیامک شد.'),
                'showPass'  => wipishop_t('نمایش رمز عبور'),
                'hidePass'  => wipishop_t('پنهان کردن رمز عبور'),
            ],
        ]);
    }

    /** Cache-busting version: plugin version + file mtime, so edited CSS/JS is never served stale. */
    private static function ver(string $rel): string
    {
        $f = WIPISHOP_DIR . $rel;
        return WIPISHOP_VER . '.' . (is_readable($f) ? (string) filemtime($f) : '0');
    }

    public static function admin($hook): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $ours   = false !== strpos((string) $hook, 'wipi-shop') || ($screen && in_array($screen->post_type, [ 'wipishop_product' ], true));
        if (! $ours || WIPIShop_WB_Admin::is_builder_screen()) {
            return;
        }
        wp_enqueue_media();
        wp_enqueue_style('wipishop-admin', WIPISHOP_URL . 'assets/css/admin.css', [], self::ver('assets/css/admin.css'));
        wp_enqueue_style('wipishop-admin-ds', WIPISHOP_URL . 'assets/css/ds-admin.css', [ 'wipishop-admin' ], self::ver('assets/css/ds-admin.css'));
        wp_add_inline_style('wipishop-admin-ds', self::admin_vars() . WIPIShop_Extras::listui_css());
        wp_enqueue_script('wipishop-admin', WIPISHOP_URL . 'assets/js/admin.js', [ 'jquery' ], self::ver('assets/js/admin.js'), true);
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        if (false !== strpos((string) $hook, 'wipi-shop-settings') && 'brand' === $tab) {
            // The live preview on Settings > Look and colours reuses the real storefront components.
            wp_enqueue_style('wipishop', WIPISHOP_URL . 'assets/css/front.css', [], self::ver('assets/css/front.css'));
            wp_enqueue_style('wipishop-ds', WIPISHOP_URL . 'assets/css/ds-front.css', [ 'wipishop' ], self::ver('assets/css/ds-front.css'));
            wp_enqueue_script('wipishop-ds-admin', WIPISHOP_URL . 'assets/js/ds-admin.js', [ 'wipishop-admin' ], self::ver('assets/js/ds-admin.js'), true);
        }
        wp_localize_script('wipishop-admin', 'WIPISHOP_ADMIN', [
            'chooseImage' => wipishop_t('انتخاب تصویر'),
            'chooseFile'  => wipishop_t('انتخاب فایل'),
            'use'         => wipishop_t('استفاده'),
            'confirm'     => wipishop_t('مطمئن هستید؟'),
            'name'        => wipishop_t('ویژگی'),
            'value'       => wipishop_t('مقدار'),
            'attrName'    => wipishop_t('نام ویژگی'),
            'colors'      => (object) WIPIShop_Products::color_map(),
            'typeAuto'    => wipishop_t('نمایش: خودکار'),
            'typeSelect'  => wipishop_t('نمایش: لیست کشویی'),
            'typeColor'   => wipishop_t('نمایش: دایره‌های رنگ'),
            'swatchHint'  => wipishop_t('رنگ هر گزینه را انتخاب کنید (نام‌های رایج خودکار تشخیص داده می‌شوند).'),
            'attrOptions' => wipishop_t('گزینه‌ها؛ با ویرگول یا خط جدید جدا کنید'),
            'del'         => wipishop_t('حذف'),
            'ds'          => WIPIShop_Design::client(),
            'rv'          => [
                'nopay' => wipishop_t('هیچ روش پرداختی فعال نیست؛ مشتری نمی‌تواند خرید را کامل کند.'),
                'zp' => wipishop_t('زرین‌پال فعال شده ولی مرچنت‌کد خالی است؛ با ذخیره، درگاه غیرفعال می‌ماند.'),
                'bank' => wipishop_t('کارت‌به‌کارت فعال است ولی اطلاعات کارت خالی است.'),
                'reg' => wipishop_t('ثبت‌نام مشتری تازه بسته است؛ فقط کاربران موجود می‌توانند وارد شوند.'),
                'phone' => wipishop_t('موبایل اجباری است ولی پیامک فعال نیست؛ شماره تأیید نمی‌شود.'),
                'otp' => wipishop_t('ورود با کد پیامکی روشن است ولی پیامک فعال نیست.'),
                'smskey' => wipishop_t('پیامک فعال است ولی کلید API خالی است.'),
                'smsuser' => wipishop_t('برای ملی‌پیامک نام کاربری پنل را وارد کنید.'),
                'pwmin' => wipishop_t('حداقل طول رمز کمتر از ۸ نویسه است.'),
                'mail' => wipishop_t('ایمیل مدیر خالی است؛ از ایمیل مدیر وردپرس استفاده می‌شود.'),
                'attn' => wipishop_t('نیازمند توجه'),
                'ready' => wipishop_t('همه‌چیز آماده است'),
                'none' => wipishop_t('موردی پیدا نشد. می‌توانید ذخیره کنید.'),
                'opt' => wipishop_t('گزینه'),
                'on' => wipishop_t('روشن'),
                'off' => wipishop_t('خاموش'),
            ],
        ]);
    }
}
