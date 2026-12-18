<?php
defined('ABSPATH') || exit;

final class WIPIShop_Checkout
{
    public static function init(): void
    {
        add_action('wp_ajax_wipishop_checkout', [ __CLASS__, 'ajax' ]);
        add_action('wp_ajax_nopriv_wipishop_checkout', [ __CLASS__, 'ajax' ]);
    }

    /** Saved values used to prefill the form. */
    private static function prefill(): array
    {
        $uid = get_current_user_id();
        $u   = wp_get_current_user();
        $v   = get_user_meta($uid, 'wipishop_fields', true);
        $v   = is_array($v) ? $v : [];
        $v   = array_merge([
            'first_name' => (string) get_user_meta($uid, 'first_name', true),
            'last_name'  => (string) get_user_meta($uid, 'last_name', true),
            'email'      => (string) $u->user_email,
            'phone'      => (string) get_user_meta($uid, 'wipishop_phone', true),
        ], array_filter($v, 'strlen'));
        return $v;
    }

    public static function field_html(array $f, string $val = ''): string
    {
        $key  = $f['key'];
        $id   = 'wsf-' . $key;
        $req  = ! empty($f['required']);
        $cls  = 'ws-field ws-w-' . ('full' === $f['width'] ? 'full' : 'half');
        $lbl  = esc_html($f['label']) . ($req ? ' <i class="ws-req">*</i>' : '');
        $name = 'f[' . esc_attr($key) . ']';
        $attr = ' id="' . esc_attr($id) . '" name="' . $name . '"' . ($req ? ' required' : '');
        $h    = '<div class="' . $cls . '" data-scope="' . esc_attr($f['scope']) . '">';
        if ('checkbox' === $f['type']) {
            $h .= '<label class="ws-check"><input type="checkbox"' . $attr . ' value="1"' . checked($val, '1', false) . '> <span>' . $lbl . '</span></label></div>';
            return $h;
        }
        $h .= '<label for="' . esc_attr($id) . '">' . $lbl . '</label>';
        if ('textarea' === $f['type']) {
            $h .= '<textarea rows="3"' . $attr . '>' . esc_textarea($val) . '</textarea>';
        } elseif ('select' === $f['type']) {
            $h .= '<select' . $attr . '><option value="">—</option>';
            foreach (self::options($f) as $o) {
                $h .= '<option value="' . esc_attr($o) . '"' . selected($val, $o, false) . '>' . esc_html($o) . '</option>';
            }
            $h .= '</select>';
        } else {
            $type = in_array($f['type'], [ 'email', 'tel', 'number' ], true) ? $f['type'] : 'text';
            $mode = 'tel' === $type ? ' inputmode="tel" dir="ltr"' : ('email' === $type ? ' dir="ltr"' : '');
            $h   .= '<input type="' . $type . '"' . $attr . $mode . ' value="' . esc_attr($val) . '">';
        }
        return $h . '</div>';
    }

    private static function options(array $f): array
    {
        $o = preg_split('/\r\n|\r|\n/', (string) ($f['options'] ?? ''));
        return array_values(array_filter(array_map('trim', (array) $o), 'strlen'));
    }

    public static function render(): string
    {
        WIPIShop_Assets::front();
        $wb = WIPIShop_WB::maybe('checkout');
        if ('' !== $wb) {
            return $wb;
        }
        $t = WIPIShop_Cart::totals();
        if (! $t['lines']) {
            return '<div class="wipishop ws-wrap"><div class="ws-card ws-emptybox">' . WIPIShop_Util::icon('cart', 40) . '<h3>' . esc_html(WIPIShop_Builder::txt('shop_cart', 'empty', 'title', wipishop_t('سبد خرید شما خالی است.'))) . '</h3><a class="ws-btn" href="' . esc_url(WIPIShop_Util::page_url('shop')) . '">' . esc_html(WIPIShop_Builder::txt('shop_cart', 'empty', 'btn_text', wipishop_t('بازگشت به فروشگاه'))) . '</a></div></div>';
        }
        if (! is_user_logged_in()) {
            $url = add_query_arg('redirect_to', rawurlencode(WIPIShop_Util::page_url('checkout')), WIPIShop_Util::page_url('login'));
            return '<div class="wipishop ws-wrap"><div class="ws-card ws-emptybox">' . WIPIShop_Util::icon('user', 40) . '<h3>' . esc_html(wipishop_t('برای ادامهٔ خرید وارد حساب خود شوید.')) . '</h3><a class="ws-btn" href="' . esc_url($url) . '">' . esc_html(wipishop_t('ورود یا ثبت‌نام')) . '</a></div></div>';
        }
        $fields = WIPIShop_Settings::active_fields($t['physical'], $t['digital']);
        $vals   = self::prefill();
        $t      = WIPIShop_Cart::totals((string) ($vals['state'] ?? ''));
        $gws    = WIPIShop_Payments::available($t['physical'], 'order');
        $free   = $t['total'] <= 0;
        $prob   = WIPIShop_Extras::order_problem($t);

        $h  = '<div class="wipishop ws-wrap"' . WIPIShop_Builder::style_attr('shop_checkout') . ' data-theme="' . esc_attr(WIPIShop_Settings::get('brand', 'theme', 'light')) . '">' . WIPIShop_Extras::notice_html();
        $h .= '<form id="ws-checkout" class="ws-checkout" novalidate>';
        $h .= '<div class="ws-checkout__main"><div class="ws-card wb-sec wb-sec--info"><h3 class="ws-card__title">' . esc_html(WIPIShop_Builder::txt('shop_checkout', 'info', 'title', wipishop_t('اطلاعات سفارش'))) . '</h3>';
        if ($t['digital'] && ! $t['physical'] && WIPIShop_Builder::flag('shop_checkout', 'info', 'digital_note', 1)) {
            $h .= '<p class="ws-note">' . WIPIShop_Util::icon('download', 16) . ' ' . esc_html(wipishop_t('سفارش شما مجازی است؛ نشانی و ارسال لازم نیست و فایل پس از پرداخت در پنل شما فعال می‌شود.')) . '</p>';
        }
        $h .= '<div class="ws-fields">';
        foreach ($fields as $f) {
            $h .= self::field_html($f, (string) ($vals[ $f['key'] ] ?? ''));
        }
        $h .= '</div></div>';

        if (! $free) {
            $h .= '<div class="ws-card wb-sec wb-sec--payment"><h3 class="ws-card__title">' . esc_html(WIPIShop_Builder::txt('shop_checkout', 'payment', 'title', wipishop_t('روش پرداخت'))) . '</h3>';
            if (! $gws) {
                $h .= '<p class="ws-note ws-note--warn">' . esc_html(wipishop_t('هنوز روش پرداختی فعال نشده است.')) . '</p>';
            }
            $first = true;
            foreach ($gws as $id => $title) {
                $h    .= '<label class="ws-gw"><input type="radio" name="gateway" value="' . esc_attr($id) . '"' . ($first ? ' checked' : '') . '><span>' . esc_html($title) . '</span></label>';
                $first = false;
            }
            $h .= '</div>';
        }
        $h .= '</div>';

        $h .= '<aside class="ws-checkout__side' . ( WIPIShop_Builder::flag('shop_checkout', 'summary', 'sticky', 1) ? '' : ' no-sticky' ) . '"><div class="ws-card ws-sticky wb-sec wb-sec--summary"><h3 class="ws-card__title">' . esc_html(WIPIShop_Builder::txt('shop_checkout', 'summary', 'title', wipishop_t('خلاصهٔ سفارش'))) . '</h3>';
        if (WIPIShop_Builder::flag('shop_checkout', 'summary', 'items', 1)) {
            $h .= '<ul class="ws-sum">';
            foreach ($t['lines'] as $l) {
                $h .= '<li><span>' . esc_html($l['product']['title']) . ' <small>× ' . esc_html(WIPIShop_Util::digits((string) $l['qty'])) . '</small></span><b>' . esc_html(WIPIShop_Util::price($l['total'])) . '</b></li>';
            }
            $h .= '</ul>';
        }
        $h .= '<div data-ws-totals>' . WIPIShop_Frontend::totals_html($t) . '</div>';
        if (WIPIShop_Builder::flag('shop_checkout', 'summary', 'coupon', 1) && WIPIShop_Extras::coupons_on()) {
            $h .= '<div class="ws-coupon"><input type="text" id="ws-coupon" placeholder="' . esc_attr(wipishop_t('کد تخفیف')) . '" value="' . esc_attr($t['coupon']) . '"><button type="button" class="ws-btn ws-btn--ghost" data-ws-coupon>' . esc_html(wipishop_t('اعمال')) . '</button></div>';
        }
        $h .= '<div class="ws-msg" id="ws-msg" role="alert" hidden></div>';
        if ('' !== $prob) {
            $h .= '<p class="ws-note ws-note--warn">' . esc_html($prob) . '</p>';
        }
        $h .= WIPIShop_Extras::terms_html();
        $h .= '<button type="submit" class="ws-btn ws-btn--lg ws-btn--block"' . ((! $gws && ! $free) || '' !== $prob ? ' disabled' : '') . '>' . esc_html($free ? wipishop_t('ثبت سفارش') : WIPIShop_Builder::txt('shop_checkout', 'summary', 'btn_text', wipishop_t('پرداخت و ثبت سفارش'))) . '</button>';
        $cn = trim((string) WIPIShop_Builder::opt('shop_checkout', 'summary', 'note', ''));
        if ('' !== $cn) {
            $h .= '<p class="ws-sumnote">' . esc_html($cn) . '</p>';
        }
        $h .= '</div></aside></form></div>';
        return $h;
    }

    /** Validate posted fields against the active field list. */
    private static function validate(array $fields, array $in)
    {
        $out = [];
        foreach ($fields as $f) {
            $k   = $f['key'];
            $raw = isset($in[ $k ]) && is_scalar($in[ $k ]) ? (string) $in[ $k ] : '';
            if ('textarea' === $f['type']) {
                $v = sanitize_textarea_field($raw);
            } elseif ('email' === $f['type']) {
                $v = sanitize_email($raw);
            } elseif ('checkbox' === $f['type']) {
                $v = $raw ? '1' : '';
            } else {
                $v = sanitize_text_field($raw);
            }
            if ('tel' === $f['type'] || 'number' === $f['type']) {
                $v = WIPIShop_Util::ascii_digits($v);
            }
            if (! empty($f['required']) && '' === $v) {
                return new WP_Error('req', sprintf(wipishop_t('فیلد «%s» الزامی است.'), $f['label']), $k);
            }
            if ('' === $v) {
                $out[ $k ] = '';
                continue;
            }
            if ('email' === $f['type'] && ! is_email($v)) {
                return new WP_Error('email', wipishop_t('ایمیل واردشده معتبر نیست.'), $k);
            }
            if ('phone' === $k && ! WIPIShop_Util::valid_phone($v)) {
                return new WP_Error('phone', wipishop_t('شمارهٔ موبایل معتبر نیست (مثال: 09123456789).'), $k);
            }
            if ('phone' === $k) {
                $v = WIPIShop_Util::clean_phone($v);
            }
            if ('select' === $f['type'] && ! in_array($v, self::options($f), true)) {
                return new WP_Error('sel', sprintf(wipishop_t('مقدار فیلد «%s» معتبر نیست.'), $f['label']), $k);
            }
            $out[ $k ] = $v;
        }
        return $out;
    }

    public static function ajax(): void
    {
        WIPIShop_Util::check_nonce();
        if (! is_user_logged_in()) {
            WIPIShop_Util::json_err(wipishop_t('برای ادامه وارد حساب خود شوید.'), [ 'login' => WIPIShop_Util::page_url('login') ]);
        }
        if (! WIPIShop_Util::rate('checkout', 20, 10 * MINUTE_IN_SECONDS)) {
            WIPIShop_Util::json_err(wipishop_t('تعداد درخواست‌ها زیاد است؛ کمی بعد دوباره تلاش کنید.'));
        }
        $op = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : 'place';
        $t  = WIPIShop_Cart::totals();
        if (! $t['lines']) {
            WIPIShop_Util::json_err(wipishop_t('سبد خرید شما خالی است.'));
        }
        $prob = WIPIShop_Extras::order_problem($t);
        if ('' !== $prob) {
            WIPIShop_Util::json_err($prob);
        }
        if (WIPIShop_Settings::get('cart', 'terms_on', 0) && empty($_POST['terms'])) { // phpcs:ignore WordPress.Security.NonceVerification
            WIPIShop_Util::json_err(wipishop_t('برای ادامه باید قوانین و مقررات را بپذیرید.'));
        }
        $in = isset($_POST['f']) && is_array($_POST['f']) ? wp_unslash($_POST['f']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $fields = WIPIShop_Settings::active_fields($t['physical'], $t['digital']);
        $vals   = self::validate($fields, $in);
        if (is_wp_error($vals)) {
            WIPIShop_Util::json_err($vals->get_error_message(), [ 'field' => (string) $vals->get_error_data() ]);
        }

        $state = (string) ($vals['state'] ?? '');
        if ('' !== $state) {
            $t = WIPIShop_Cart::totals($state);
        }
        $uid  = get_current_user_id();
        $free = $t['total'] <= 0;
        $gw   = isset($_POST['gateway']) ? sanitize_key(wp_unslash($_POST['gateway'])) : '';
        if (! $free) {
            $avail = WIPIShop_Payments::available($t['physical'], 'order');
            if (! isset($avail[ $gw ])) {
                WIPIShop_Util::json_err(wipishop_t('یک روش پرداخت انتخاب کنید.'));
            }
            if ('wallet' === $gw && WIPIShop_Wallet::balance($uid) < $t['total']) {
                WIPIShop_Util::json_err(wipishop_t('موجودی کیف پول کافی نیست.'));
            }
        } else {
            $gw = 'free';
        }

        $prob2 = WIPIShop_Extras::checkout_problem($uid, $state);
        if ('' !== $prob2) {
            WIPIShop_Util::json_err($prob2);
        }
        $lock = 'wipishop_lock_' . $uid;
        if (get_transient($lock)) {
            WIPIShop_Util::json_err(wipishop_t('سفارش شما در حال ثبت است؛ چند ثانیه صبر کنید.'));
        }
        set_transient($lock, 1, 8);
        $order_id = WIPIShop_Orders::create([ 'user_id' => $uid, 'totals' => $t, 'gateway' => $gw, 'fields' => $vals ]);
        if (is_wp_error($order_id)) {
            delete_transient($lock);
            WIPIShop_Util::json_err($order_id->get_error_message());
        }
        update_user_meta($uid, 'wipishop_fields', $vals);
        $cu = wp_get_current_user();
        if ('' === (string) $cu->user_email && ! empty($vals['email']) && ! email_exists($vals['email'])) {
            wp_update_user([ 'ID' => $uid, 'user_email' => $vals['email'] ]);
        }
        if (! empty($vals['phone']) && ! get_user_meta($uid, 'wipishop_phone', true)) {
            update_user_meta($uid, 'wipishop_phone', $vals['phone']);
        }
        if (! empty($vals['first_name']) && ! get_user_meta($uid, 'first_name', true)) {
            update_user_meta($uid, 'first_name', $vals['first_name']);
        }
        if (! empty($vals['last_name']) && ! get_user_meta($uid, 'last_name', true)) {
            update_user_meta($uid, 'last_name', $vals['last_name']);
        }

        $o = WIPIShop_Orders::get((int) $order_id);
        if ($free) {
            WIPIShop_Orders::payment_complete((int) $order_id, 'free', 'free');
            WIPIShop_Cart::clear();
            WIPIShop_Util::json_ok([ 'redirect' => WIPIShop_Payments::order_url($o) ]);
        }
        $res = WIPIShop_Payments::process($o, $gw);
        if (empty($res['ok'])) {
            WIPIShop_Util::json_err($res['message'] ?? wipishop_t('پرداخت انجام نشد.'));
        }
        if (! in_array($gw, WIPIShop_Payments::ONLINE, true)) {
            WIPIShop_Cart::clear();
        }
        WIPIShop_Util::json_ok([ 'redirect' => $res['redirect'] ]);
    }
}
