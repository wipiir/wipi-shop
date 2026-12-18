<?php
defined('ABSPATH') || exit;

/**
 * Add-on registry of WIPI Shop Core.
 *
 * Every optional feature lives in its own plugin ("add-on"). An add-on announces itself by defining the
 * constant WIPISHOP_ADDON_<SLUG> when its main file loads. The core only ever asks WIPIShop_Addons::has().
 * This class also draws the "Add-ons" screen and the small upgrade hints shown where a feature is missing.
 */
final class WIPIShop_Addons
{
    const PRO_URL = 'https://wipi.ir/pro/';
    const ALL_URL = 'https://wipi.ir/addons/';

    /** Field-key prefix (group.key) => add-on that owns the setting. */
    const OWNERS = [
        'reviews' => 'reviews', 'sms' => 'sms', 'login' => 'login', 'tickets' => 'tickets', 'wallet' => 'wallet',
        'notify' => 'email',
    ];

    /** tab => [ add-on slug => fields that are hidden because the add-on is missing ]. */
    private static $locked = [];

    public static function init(): void
    {
        add_action('admin_menu', [ __CLASS__, 'locked_menu' ], 26);
        add_action('admin_head', [ __CLASS__, 'lock_css' ]);
        add_filter('wipishop_schema', [ __CLASS__, 'filter_schema' ], 97);
        add_action('admin_menu', [ __CLASS__, 'menu' ], 40);
        add_action('wipishop_settings_after_fields', [ __CLASS__, 'settings_hint' ]);
        add_filter('plugin_row_meta', [ __CLASS__, 'row_meta' ], 10, 2);
    }

    public static function define_stubs(): void
    {
        require_once WIPISHOP_DIR . 'includes/compat/class-wipishop-stubs.php';
    }

    /** slug => [ name, description ] (translated on call). */
    public static function catalog(): array
    {
        $t = 'wipishop_t';
        return [
            'gateways' => [ $t('درگاه‌های پرداخت بیشتر'), $t('آیدی‌پی، پی‌پینگ، نکست‌پی، Pay.ir، وندار و درگاه مستقیم بانک‌های سامان، ملت و پارسیان.') ],
            'themes'   => [ $t('تم‌های طراحی'), $t('سه تم آمادهٔ دیگر (مرکب، بلوک، پاپ) برای ویترین، پنل کاربری، ایمیل و فاکتور.') ],
            'builder'  => [ $t('سازندهٔ صفحه‌ها'), $t('ویپی بیلدر: چیدمان قابل‌کشیدن ویترین، محصول، سبد، تسویه‌حساب و پنل کاربری، منوساز و بلوک‌های گوتنبرگ.') ],
            'wallet'   => [ $t('کیف پول'), $t('موجودی کاربر، شارژ آنلاین، پرداخت سفارش از کیف پول، هدیهٔ ثبت‌نام و دفتر تراکنش‌ها.') ],
            'tickets'  => [ $t('تیکت‌ها (پشتیبانی)'), $t('سامانهٔ پشتیبانی با دپارتمان، اولویت، پیوست فایل، بستن خودکار و اعلان پاسخ.') ],
            'wishlist' => [ $t('علاقه‌مندی‌ها'), $t('دکمهٔ قلب روی کارت محصول و بخش «علاقه‌مندی‌ها» در پنل کاربری.') ],
            'reviews'  => [ $t('نظرات و امتیاز'), $t('نظر و ستارهٔ محصول، تأیید پیش از انتشار و محدودیت به خریداران.') ],
            'email'    => [ $t('ایمیل و اعلان‌ها'), $t('ایمیل‌های سفارش، خوش‌آمدگویی و تیکت، به‌علاوهٔ اعلان‌های داخل پنل کاربری.') ],
            'sms'      => [ $t('پیامک'), $t('کاوه‌نگار، ملی‌پیامک و اس‌ام‌اس‌آی‌آر: کد ورود، تغییر وضعیت سفارش و پیام‌های خودکار.') ],
            'login'    => [ $t('ورود و ثبت‌نام اختصاصی'), $t('صفحهٔ ورود و ثبت‌نام برندشده، ورود با کد پیامکی و گوگل، محدودیت تلاش و سیاست رمز عبور.') ],
            'invoice'  => [ $t('فاکتور'), $t('فاکتور چاپی و PDF-ready برای هر سفارش با ظاهر قابل‌تنظیم.') ],
            'extras'   => [ $t('کنترل‌های فروشگاه'), $t('بستن موقت فروشگاه، هزینهٔ ارسال پیشرفته، قوانین سبد و سفارش، سئو و پشتیبان‌گیری از تنظیمات.') ],
            'insights' => [ $t('آمار و گزارش‌ها'), $t('نمودار فروش، پرفروش‌ها و گزارش درآمد در پیشخوان.') ],
        ];
    }

    public static function has(string $slug): bool
    {
        return (bool) apply_filters('wipishop_addon_active', defined('WIPISHOP_ADDON_' . strtoupper($slug)), $slug);
    }

    public static function pro_url(): string
    {
        return (string) apply_filters('wipishop_pro_url', self::PRO_URL);
    }

    /** The page that lists every add-on and the free core download. */
    public static function all_url(): string
    {
        return (string) apply_filters('wipishop_addons_url', self::ALL_URL);
    }

    public static function addon_url(string $slug): string
    {
        return (string) apply_filters('wipishop_addon_url', self::ALL_URL . rawurlencode($slug) . '/', $slug);
    }

    /** Small "get it / upgrade" box. $slugs: one or more add-ons that unlock the feature. */
    public static function upsell(array $slugs, string $text = ''): string
    {
        $cat = self::catalog();
        $out = '';
        $names = [];
        foreach ($slugs as $s) {
            if (isset($cat[ $s ]) && ! self::has($s)) {
                $names[] = '<a href="' . esc_url(self::addon_url($s)) . '" target="_blank" rel="noopener">' . esc_html($cat[ $s ][0]) . '</a>';
            }
        }
        if (! $names) {
            return '';
        }
        if ('' === $text) {
            $text = wipishop_t('امکانات بیشتری می‌خواهید؟');
        }
        $out  = '<div class="wsa-upsell"><span class="wsa-upsell__t">' . esc_html($text) . '</span> ';
        $out .= esc_html(wipishop_t('افزودنی')) . ': ' . implode('، ', $names) . ' ';
        $out .= esc_html(wipishop_t('را بگیرید')) . ' ' . esc_html(wipishop_t('یا')) . ' <a class="wsa-upsell__pro" href="' . esc_url(self::pro_url()) . '" target="_blank" rel="noopener"><b>' . esc_html(wipishop_t('به نسخهٔ پرو ارتقا دهید')) . '</b></a>.</div>';
        return $out;
    }

    public static function settings_hint($tab): void
    {
        self::locked_block((string) $tab);
        $map = [
            'payments' => [ [ 'gateways', 'wallet' ], wipishop_t('درگاه‌های بیشتر می‌خواهید؟') ],
            'brand'    => [ [ 'themes', 'builder' ], wipishop_t('تم‌ها و چیدمان بیشتر می‌خواهید؟') ],
            'general'  => [ [ 'extras', 'login' ], wipishop_t('کنترل‌های پیشرفته‌تر فروشگاه می‌خواهید؟') ],
            'checkout' => [ [ 'extras' ], wipishop_t('هزینهٔ ارسال پیشرفته و قوانین سفارش می‌خواهید؟') ],
            'wallet'   => [ [ 'wallet', 'tickets', 'wishlist', 'email' ], wipishop_t('امکانات بیشتری برای پنل کاربری می‌خواهید؟') ],
            'advanced' => [ [ 'extras', 'insights' ], wipishop_t('آمار و کنترل‌های بیشتر می‌خواهید؟') ],
        ];
        if (isset($map[ $tab ])) {
            echo self::upsell($map[ $tab ][0], $map[ $tab ][1]); // phpcs:ignore WordPress.Security.EscapeOutput
        }
    }


    /* ---------------- locked (Pro) previews ---------------- */

    public static function lock_css(): void
    {
        $s = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $s || false === strpos((string) $s->id, 'wipi-shop')) {
            return;
        }
        echo '<style id="wsa-lock-css">.wsa-lockwrap{min-height:250px;position:relative;margin:0 0 20px;border-radius:14px;overflow:hidden;border:1px solid #dcdcde;background:#fff}.wsa-lockwrap .wsa-lock__bg{filter:blur(5px);opacity:.8;pointer-events:none;user-select:none;max-height:430px;overflow:hidden;padding:16px 20px}.wsa-lockwrap .wsa-lock__bg *{pointer-events:none}.wsa-lock__ov{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:linear-gradient(180deg,rgba(255,255,255,.15),rgba(255,255,255,.7));padding:16px}.wsa-lock__box{background:#fff;border:2px solid #06222c;border-radius:14px;padding:20px 26px;max-width:440px;text-align:center;box-shadow:6px 6px 0 #089fbf}.wsa-lock__box h3{margin:6px 0 4px;font-size:17px}.wsa-lock__box p{margin:0 0 12px;color:#50575e}.wsa-lock__ic{display:inline-grid;place-items:center;width:42px;height:42px;border-radius:50%;background:#089fbf;color:#fff;font-size:20px}.wsa-lock__box .button{margin:0 3px}.wsa-lock__t{margin:0 0 8px;font-size:15px;font-weight:600}em.wsa-pro{font-style:normal;font-size:10px;font-weight:700;background:#089fbf;color:#fff;border-radius:99px;padding:1px 7px;margin-inline-start:6px;vertical-align:middle}.wsa-mock{display:grid;gap:12px}.wsa-mock__st{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px}.wsa-mock__st div{border:1px solid #dcdcde;border-radius:10px;padding:12px}.wsa-mock__st b{display:block;font-size:22px}.wsa-mock table{width:100%;border-collapse:collapse}.wsa-mock th,.wsa-mock td{padding:9px 10px;border-bottom:1px solid #eee;text-align:start}.wsa-mock__bars{display:flex;align-items:flex-end;gap:8px;height:120px}.wsa-mock__bars i{flex:1;background:#089fbf;border-radius:6px 6px 0 0}.wsa-mock__th{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.wsa-mock__th div{border:2px solid #06222c;border-radius:12px;padding:30px 10px;text-align:center;font-weight:700}</style>';
    }

    /** The "get the add-on / go Pro" box drawn over a blurred preview. */
    private static function lock_box(string $slug): string
    {
        $cat  = self::catalog();
        $name = isset($cat[ $slug ]) ? $cat[ $slug ][0] : $slug;
        $h  = '<div class="wsa-lock__ov"><div class="wsa-lock__box"><span class="wsa-lock__ic" aria-hidden="true">&#128274;</span>';
        $h .= '<h3>' . esc_html(sprintf(wipishop_t('این بخش در افزودنی «%s» است'), $name)) . '</h3>';
        $h .= '<p>' . esc_html(wipishop_t('برای دسترسی، افزودنی را بگیرید یا به نسخهٔ پرو ارتقا دهید.')) . '</p>';
        $h .= '<a class="button button-primary" href="' . esc_url(self::addon_url($slug)) . '" target="_blank" rel="noopener">' . esc_html(wipishop_t('دریافت افزودنی')) . '</a>';
        $h .= '<a class="button" href="' . esc_url(self::pro_url()) . '" target="_blank" rel="noopener">' . esc_html(wipishop_t('ارتقا به نسخهٔ پرو')) . '</a></div></div>';
        return $h;
    }

    private static function lock_wrap(string $slug, string $inner, string $title = ''): string
    {
        return '<div class="wsa-lockwrap">' . ('' !== $title ? '<div style="padding:14px 20px 0"><p class="wsa-lock__t">' . esc_html($title) . '</p></div>' : '') . '<div class="wsa-lock__bg" aria-hidden="true">' . $inner . '</div>' . self::lock_box($slug) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
    }

    /** A static, non-working copy of a real settings field (no name attribute, nothing is saved). */
    private static function fake_field(array $f): string
    {
        list($path, $type, $label, $hint, $opts) = array_pad($f, 5, '');
        $c = '';
        switch ($type) {
            case 'toggle':
                $c = '<label class="wsa-switch"><input type="checkbox" disabled><span></span></label>';
                break;
            case 'select':
                $first = is_array($opts) && $opts ? (string) reset($opts) : '';
                $c = '<select disabled><option>' . esc_html($first) . '</option></select>';
                break;
            case 'checks':
                $c = '<div class="wsa-checks">';
                foreach (array_slice((array) $opts, 0, 4, true) as $ol) {
                    $c .= '<label class="wsa-check"><input type="checkbox" disabled> ' . esc_html((string) $ol) . '</label>';
                }
                $c .= '</div>';
                break;
            case 'list':
            case 'textarea':
                $c = '<textarea rows="3" class="large-text" disabled></textarea>';
                break;
            case 'color':
                $c = '<input type="color" value="#089fbf" disabled>';
                break;
            case 'number':
                $c = '<input type="number" class="small-text" value="10" disabled>';
                break;
            case 'password':
                $c = '<input type="password" class="regular-text" value="xxxxxxxx" disabled>';
                break;
            default:
                $c = '<input type="text" class="regular-text" disabled>';
        }
        return '<div class="wsa-field"><label>' . esc_html((string) $label) . ($hint ? '<small class="description">' . esc_html((string) $hint) . '</small>' : '') . '</label><div>' . $c . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
    }

    private static function mock_table(array $cols, array $rows): string
    {
        $h = '<table><thead><tr>';
        foreach ($cols as $c) {
            $h .= '<th>' . esc_html($c) . '</th>';
        }
        $h .= '</tr></thead><tbody>';
        foreach ($rows as $r) {
            $h .= '<tr>';
            foreach ($r as $v) {
                $h .= '<td>' . esc_html($v) . '</td>';
            }
            $h .= '</tr>';
        }
        return $h . '</tbody></table>';
    }

    private static function mock_stats(array $st): string
    {
        $h = '<div class="wsa-mock__st">';
        foreach ($st as $s) {
            $h .= '<div><small>' . esc_html($s[0]) . '</small><b>' . esc_html($s[1]) . '</b></div>';
        }
        return $h . '</div>';
    }

    /** Fixed placeholder screens for add-ons that own a whole admin page. Nothing here is real data. */
    private static function mock(string $slug): string
    {
        $bars = '<div class="wsa-mock__bars">';
        foreach ([ 40, 65, 50, 80, 60, 95, 75, 100, 70, 85 ] as $b) {
            $bars .= '<i style="height:' . (int) $b . '%"></i>';
        }
        $bars .= '</div>';
        switch ($slug) {
            case 'wallet':
                $in = self::mock_stats([ [ 'موجودی کل کیف‌پول‌ها', '۱۲٬۴۸۰٬۰۰۰' ], [ 'شارژ امروز', '۱٬۲۰۰٬۰۰۰' ], [ 'تراکنش‌ها', '۳۴۲' ] ]) . self::mock_table([ 'کاربر', 'نوع', 'مبلغ', 'مانده', 'تاریخ' ], [ [ 'علی ر.', 'شارژ', '۵۰۰٬۰۰۰', '۸۲۰٬۰۰۰', '۱۴۰۵/۰۹/۲۱' ], [ 'مریم ک.', 'پرداخت سفارش', '۲۱۰٬۰۰۰', '۴۰۰٬۰۰۰', '۱۴۰۵/۰۹/۲۰' ], [ 'رضا ن.', 'هدیه ثبت‌نام', '۵۰٬۰۰۰', '۵۰٬۰۰۰', '۱۴۰۵/۰۹/۲۰' ], [ 'سارا م.', 'شارژ', '۱٬۰۰۰٬۰۰۰', '۱٬۱۰۰٬۰۰۰', '۱۴۰۵/۰۹/۱۹' ] ]);
                break;
            case 'tickets':
                $in = self::mock_table([ 'موضوع', 'دپارتمان', 'اولویت', 'وضعیت', 'آخرین پاسخ' ], [ [ 'مشکل در دانلود فایل', 'فنی', 'بالا', 'باز', 'امروز' ], [ 'سؤال دربارهٔ فاکتور', 'مالی', 'عادی', 'پاسخ داده‌شده', 'دیروز' ], [ 'درخواست بازگشت وجه', 'مالی', 'بالا', 'باز', 'دیروز' ], [ 'راهنمای نصب', 'فنی', 'کم', 'بسته', '۳ روز پیش' ], [ 'تغییر ایمیل حساب', 'عمومی', 'عادی', 'باز', '۴ روز پیش' ] ]);
                break;
            case 'reviews':
                $in = self::mock_table([ 'محصول', 'نظر', 'امتیاز', 'وضعیت', 'تاریخ' ], [ [ 'محصول نمونه ۱', 'عالی بود و سریع تحویل شد', '★★★★★', 'منتشرشده', 'امروز' ], [ 'محصول نمونه ۲', 'خوب بود اما توضیحات کم بود', '★★★★☆', 'در انتظار تأیید', 'دیروز' ], [ 'محصول نمونه ۳', 'پشتیبانی عالی', '★★★★★', 'منتشرشده', '۳ روز پیش' ], [ 'محصول نمونه ۱', 'مطابق انتظار', '★★★☆☆', 'در انتظار تأیید', '۴ روز پیش' ] ]);
                break;
            case 'insights':
                $in = self::mock_stats([ [ 'فروش ۳۰ روز', '۴۲٬۸۰۰٬۰۰۰' ], [ 'سفارش‌های پرداخت‌شده', '۱۲۶' ], [ 'میانگین سبد', '۳۳۹٬۰۰۰' ], [ 'کاربران جدید', '۸۴' ] ]) . $bars . self::mock_table([ 'پرفروش‌ترین محصولات', 'تعداد', 'درآمد' ], [ [ 'محصول نمونه ۱', '۴۲', '۱۲٬۶۰۰٬۰۰۰' ], [ 'محصول نمونه ۲', '۳۱', '۹٬۳۰۰٬۰۰۰' ], [ 'محصول نمونه ۳', '۱۸', '۵٬۴۰۰٬۰۰۰' ] ]);
                break;
            case 'themes':
                $in = '<div class="wsa-mock__th"><div>مرکب</div><div>بلوک</div><div>پاپ</div></div>';
                break;
            default:
                $in = self::mock_table([ '—', '—', '—' ], [ [ '…', '…', '…' ], [ '…', '…', '…' ], [ '…', '…', '…' ] ]);
        }
        return '<div class="wsa-mock">' . $in . '</div>';
    }

    /** Called at the end of every settings tab: blurred copies of the fields that live in missing add-ons. */
    public static function locked_block(string $tab): void
    {
        $cat = self::catalog();
        if ('brand' === $tab && ! self::has('themes')) {
            echo self::lock_wrap('themes', self::mock('themes'), $cat['themes'][0]); // phpcs:ignore WordPress.Security.EscapeOutput
        }
        if (empty(self::$locked[ $tab ])) {
            return;
        }
        foreach (self::$locked[ $tab ] as $slug => $fields) {
            $inner = '<div class="wsa-form">';
            foreach (array_slice($fields, 0, 7) as $f) {
                $inner .= self::fake_field($f);
            }
            echo self::lock_wrap((string) $slug, $inner . '</div>', isset($cat[ $slug ]) ? $cat[ $slug ][0] : ''); // phpcs:ignore WordPress.Security.EscapeOutput
        }
    }

    public static function locked_menu(): void
    {
        $pages = [ 'wallet' => 'کیف پول', 'tickets' => 'تیکت‌ها', 'reviews' => 'نظرات', 'insights' => 'آمار' ];
        foreach ($pages as $slug => $title) {
            if (self::has($slug)) {
                continue;
            }
            add_submenu_page('wipi-shop', wipishop_t($title), wipishop_t($title) . '<em class="wsa-pro">PRO</em>', WIPIShop_Admin::cap(), 'wipi-shop-locked-' . $slug, static function () use ($slug, $title): void {
                WIPIShop_Admin::open(wipishop_t($title));
                echo self::lock_wrap($slug, self::mock($slug)); // phpcs:ignore WordPress.Security.EscapeOutput
                WIPIShop_Admin::close();
            });
        }
    }

    /** Which add-on owns a settings field key such as "wallet.topup_presets" (null = core). */
    public static function owner(string $key): ?string
    {
        $special = [
            'texts.empty_wallet' => 'wallet', 'texts.empty_tickets' => 'tickets', 'texts.empty_notifs' => 'email', 'texts.empty_wishlist' => 'wishlist',
            'general.topup_min' => 'wallet', 'general.topup_max' => 'wallet', 'security.otp_ip_max' => 'sms',
            'notify.ticket_email_admin_new' => 'tickets', 'notify.ticket_email_admin_reply' => 'tickets', 'notify.ticket_email_user_reply' => 'tickets',
            'notify.wallet_notify_credit' => 'wallet', 'notify.wallet_notify_debit' => 'wallet',
            'sms.on_wallet' => 'wallet', 'sms.wallet_text' => 'wallet', 'sms.on_ticket' => 'tickets', 'sms.ticket_text' => 'tickets',
            'security.login_max' => 'login', 'security.login_window' => 'login', 'security.register_max' => 'login', 'security.lost_max' => 'login',
            'security.pw_min' => 'login', 'security.pw_number' => 'login', 'security.pw_upper' => 'login', 'security.pw_symbol' => 'login',
        ];
        if (isset($special[ $key ])) {
            return $special[ $key ];
        }
        $g = explode('.', $key, 2)[0];
        if ('payments' === $g) {
            $k = explode('.', $key, 2)[1] ?? '';
            foreach ([ 'idpay', 'payping', 'nextpay', 'payir', 'vandar', 'saman', 'mellat', 'parsian' ] as $gw) {
                if (0 === strpos($k, $gw . '_') || 0 === strpos($k, $gw)) {
                    return 'gateways';
                }
            }
            if ('wallet_on' === $k) {
                return 'wallet';
            }
            return null;
        }
        return self::OWNERS[ $g ] ?? null;
    }

    /** Hide the settings of add-ons that are not installed and drop tabs that end up empty. */
    public static function filter_schema(array $schema): array
    {
        self::$locked = [];
        foreach ($schema as $tab => $def) {
            if (empty($def['fields']) || ! is_array($def['fields'])) {
                continue;
            }
            $keep = [];
            foreach ($def['fields'] as $f) {
                if (isset($f[0]) && '@group' !== $f[0]) {
                    $o = self::owner((string) $f[0]);
                    if (null !== $o && ! self::has($o)) {
                        self::$locked[ $tab ][ $o ][] = $f;
                        continue;
                    }
                }
                $keep[] = $f;
            }
            // drop group headings that no longer have a field under them
            $clean = [];
            $n     = count($keep);
            foreach ($keep as $i => $f) {
                if (isset($f[0]) && '@group' === $f[0]) {
                    $next = $keep[ $i + 1 ] ?? null;
                    if (null === $next || '@group' === $next[0]) {
                        continue;
                    }
                }
                $clean[] = $f;
            }
            $real = array_filter($clean, static function ($f) { return isset($f[0]) && '@group' !== $f[0]; });
            if (! $real && empty($def['editor'])) {
                if (! empty(self::$locked[ $tab ])) {
                    $schema[ $tab ] = [ 'title' => $def['title'], 'fields' => [], 'locked' => true ];
                } else {
                    unset($schema[ $tab ]);
                }
                continue;
            }
            $schema[ $tab ]['fields'] = $clean;
        }
        if (isset($schema['wallet']) && ! self::has('wallet')) {
            $schema['wallet']['title'] = wipishop_t('سفارش‌ها و متن‌ها');
        }
        return $schema;
    }

    public static function menu(): void
    {
        add_submenu_page('wipi-shop', wipishop_t('افزودنی‌ها'), wipishop_t('افزودنی‌ها'), WIPIShop_Admin::cap(), 'wipi-shop-addons', [ __CLASS__, 'page' ]);
    }

    public static function row_meta($links, $file)
    {
        if (plugin_basename(WIPISHOP_FILE) === $file) {
            $links[] = '<a href="' . esc_url(admin_url('admin.php?page=wipi-shop-addons')) . '">' . esc_html(wipishop_t('افزودنی‌ها')) . '</a>';
            $links[] = '<a href="' . esc_url(self::pro_url()) . '" target="_blank" rel="noopener"><b>' . esc_html(wipishop_t('ارتقا به پرو')) . '</b></a>';
        }
        return $links;
    }

    public static function page(): void
    {
        WIPIShop_Admin::open(wipishop_t('افزودنی‌ها'));
        $cat = self::catalog();
        $on  = 0;
        foreach ($cat as $s => $m) {
            $on += self::has($s) ? 1 : 0;
        }
        echo '<div class="wsa-card wsa-pro"><h2>' . esc_html(wipishop_t('نسخهٔ هسته (رایگان)')) . '<small>' . esc_html(sprintf(wipishop_t('%1$s افزودنی از %2$s فعال است.'), WIPIShop_Util::digits((string) $on), WIPIShop_Util::digits((string) count($cat)))) . '</small></h2>';
        echo '<p>' . esc_html(wipishop_t('هسته شامل محصولات، سبد خرید، تسویه‌حساب، سفارش‌ها، پنل کاربری ساده، یک تم و درگاه‌های زرین‌پال و زیبال است. هر امکان دیگر را می‌توانید جداگانه به‌صورت افزودنی نصب کنید، یا با نسخهٔ پرو همهٔ آن‌ها را یک‌جا داشته باشید.')) . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url(self::pro_url()) . '" target="_blank" rel="noopener">' . esc_html(wipishop_t('ارتقا به نسخهٔ پرو')) . '</a> <a class="button" href="' . esc_url(self::all_url()) . '" target="_blank" rel="noopener">' . esc_html(wipishop_t('دیدن همهٔ افزودنی‌ها')) . '</a></p></div>';
        echo '<div class="wsa-addons">';
        foreach ($cat as $slug => $m) {
            $has = self::has($slug);
            echo '<div class="wsa-card wsa-addon' . ($has ? ' is-on' : '') . '"><h2>' . esc_html($m[0]) . '<small>' . esc_html($has ? wipishop_t('فعال') : wipishop_t('نصب نشده')) . '</small></h2><p>' . esc_html($m[1]) . '</p>';
            if (! $has) {
                echo '<p><a class="button" href="' . esc_url(self::addon_url($slug)) . '" target="_blank" rel="noopener">' . esc_html(wipishop_t('دریافت افزودنی')) . '</a></p>';
            }
            echo '</div>';
        }
        echo '</div>';
        WIPIShop_Admin::close();
    }
}
