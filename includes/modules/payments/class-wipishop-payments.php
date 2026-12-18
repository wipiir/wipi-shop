<?php
defined('ABSPATH') || exit;

final class WIPIShop_Payments
{
    /** Redirect-style online gateways handled by the generic callback. */
    /** Redirect-style gateways built into the core. Add-ons extend the list through the filter below. */
    const ONLINE = [ 'zarinpal', 'zibal' ];

    /** @return string[] */
    public static function online(): array
    {
        return array_values(array_unique(array_merge(self::ONLINE, (array) apply_filters('wipishop_online_gateways', []))));
    }

    public static function init(): void
    {
        add_action('template_redirect', [ __CLASS__, 'callback' ]);
    }

    public static function opt(string $k, $d = '')
    {
        return WIPIShop_Settings::get('payments', $k, $d);
    }

    /**
     * Gateways usable right now.
     *
     * @return array<string,string> id => title
     */
    public static function available(bool $has_physical, string $kind = 'order'): array
    {
        $out = [];
        if ('order' === $kind && WIPIShop_Addons::has('wallet') && self::opt('wallet_on', 1) && is_user_logged_in()) {
            $out['wallet'] = wipishop_t('کیف پول') . ' (' . WIPIShop_Util::price(WIPIShop_Wallet::balance(get_current_user_id())) . ')';
        }
        $creds = [ 'zarinpal' => 'zarinpal_merchant', 'zibal' => 'zibal_merchant' ];
        foreach ($creds as $gw => $key) {
            if (self::opt($gw . '_on', 0) && '' !== trim((string) self::opt($key, ''))) {
                $out[ $gw ] = (string) self::opt($gw . '_title', wipishop_t('پرداخت آنلاین'));
            }
        }
        if (self::opt('bank_on', 0) && 'order' === $kind) {
            $out['bank'] = (string) self::opt('bank_title', wipishop_t('کارت به کارت'));
        }
        if (self::opt('cod_on', 0) && 'order' === $kind && $has_physical) {
            $out['cod'] = (string) self::opt('cod_title', wipishop_t('پرداخت در محل'));
        }
        return (array) apply_filters('wipishop_gateways', $out, $has_physical, $kind);
    }


    public static function order_url(array $o): string
    {
        return 'topup' === $o['kind'] ? WIPIShop_Util::account_url('wallet') : WIPIShop_Util::account_url('orders', [ 'id' => (int) $o['id'], 'new' => 1 ]);
    }

    /**
     * @return array{ok:bool,redirect?:string,message?:string}
     */
    public static function process(array $o, string $gateway): array
    {
        $id = (int) $o['id'];
        WIPIShop_Orders::set_gateway($id, $gateway);
        $done = [ 'ok' => true, 'redirect' => self::order_url($o) ];

        if ('wallet' === $gateway) {
            $r = WIPIShop_Wallet::debit((int) $o['user_id'], (float) $o['total'], 'order', sprintf(wipishop_t('پرداخت سفارش %s'), '#' . $id), 'order:' . $id);
            if (is_wp_error($r)) {
                WIPIShop_Orders::update_status($id, 'failed');
                return [ 'ok' => false, 'message' => $r->get_error_message() ];
            }
            WIPIShop_Orders::payment_complete($id, 'wallet', 'wallet');
            return $done;
        }
        if ('bank' === $gateway || 'cod' === $gateway) {
            WIPIShop_Orders::update_status($id, 'onhold');
            WIPIShop_Notify::admin_new_order($id);
            return $done;
        }
        if (in_array($gateway, self::online(), true)) {
            return self::request($gateway, $o);
        }
        $res = apply_filters('wipishop_gateway_process', null, $o, $gateway);
        if (is_array($res)) {
            return $res;
        }
        return [ 'ok' => false, 'message' => wipishop_t('روش پرداخت نامعتبر است.') ];
    }

    /* ---------------- helpers ---------------- */

    public static function unit(): string
    {
        return (string) apply_filters('wipishop_gateway_unit', (string) self::opt('gw_unit', 'toman'));
    }

    public static function rial(float $total): int
    {
        return (int) round('rial' === self::unit() ? $total : $total * 10);
    }

    public static function toman(float $total): int
    {
        return (int) round('rial' === self::unit() ? $total / 10 : $total);
    }

    public static function post(string $url, array $body, array $headers = []): array
    {
        $r = wp_remote_post($url, [
            'timeout' => 25,
            'headers' => array_merge([ 'Content-Type' => 'application/json', 'Accept' => 'application/json' ], $headers),
            'body'    => wp_json_encode($body),
        ]);
        if (is_wp_error($r)) {
            return [ '_code' => 0, '_error' => $r->get_error_message() ];
        }
        $j = json_decode((string) wp_remote_retrieve_body($r), true);
        $j = is_array($j) ? $j : [];
        $j['_code'] = (int) wp_remote_retrieve_response_code($r);
        return $j;
    }


    public static function store_ref(int $id, string $ref): void
    {
        global $wpdb;
        $wpdb->update(WIPIShop_Install::table('orders'), [ 'gateway_ref' => $ref ], [ 'id' => $id ]);
    }

    public static function callback_url(string $gw, int $id): string
    {
        return add_query_arg([ 'wipishop_pay' => $gw, 'order' => $id, 'k' => WIPIShop_Orders::key($id) ], home_url('/'));
    }

    /* ---------------- request ---------------- */

    private static function request(string $gw, array $o): array
    {
        $id   = (int) $o['id'];
        $cb   = self::callback_url($gw, $id);
        $desc = sprintf(wipishop_t('سفارش %s'), '#' . $id);
        $fail = [ 'ok' => false, 'message' => wipishop_t('اتصال به درگاه پرداخت انجام نشد؛ دوباره تلاش کنید.') ];
        $ref  = '';
        $go   = '';

        if ('zarinpal' === $gw) {
            $base = self::opt('zarinpal_sandbox', 0) ? 'https://sandbox.zarinpal.com' : 'https://payment.zarinpal.com';
            $r    = self::post($base . '/pg/v4/payment/request.json', [
                'merchant_id' => trim((string) self::opt('zarinpal_merchant', '')), 'amount' => self::rial((float) $o['total']), 'callback_url' => $cb, 'description' => $desc,
            ]);
            $ref = (string) ($r['data']['authority'] ?? '');
            if ($ref && 100 === (int) ($r['data']['code'] ?? 0)) {
                $go = $base . '/pg/StartPay/' . rawurlencode($ref);
            }
        } elseif ('zibal' === $gw) {
            $r   = self::post('https://gateway.zibal.ir/v1/request', [
                'merchant' => trim((string) self::opt('zibal_merchant', '')), 'amount' => self::rial((float) $o['total']), 'callbackUrl' => $cb, 'description' => $desc, 'orderId' => (string) $id,
            ]);
            $ref = (string) ($r['trackId'] ?? '');
            if ($ref && 100 === (int) ($r['result'] ?? 0)) {
                $go = 'https://gateway.zibal.ir/start/' . rawurlencode($ref);
            }
        } else {
            // Gateways supplied by add-ons (see "Extra payment gateways").
            $x = apply_filters('wipishop_gateway_request', null, $gw, $o, $cb, $desc);
            if (is_array($x)) {
                $ref = (string) ($x['ref'] ?? '');
                $go  = (string) ($x['go'] ?? '');
            }
        }
        if ('' === $go) {
            WIPIShop_Orders::update_status($id, 'failed');
            return $fail;
        }
        self::store_ref($id, $ref);
        return [ 'ok' => true, 'redirect' => $go ];
    }

    /* ---------------- callback ---------------- */

    public static function callback(): void
    {
        $gw = isset($_REQUEST['wipishop_pay']) ? sanitize_key(wp_unslash($_REQUEST['wipishop_pay'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        if (! in_array($gw, self::online(), true)) {
            return;
        }
        $id = isset($_REQUEST['order']) ? absint($_REQUEST['order']) : 0; // phpcs:ignore WordPress.Security.NonceVerification
        $k  = isset($_REQUEST['k']) ? sanitize_text_field(wp_unslash($_REQUEST['k'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        $o  = $id ? WIPIShop_Orders::get($id) : null;
        if (! $o || ! hash_equals(WIPIShop_Orders::key($id), $k)) {
            wp_die(esc_html(wipishop_t('درخواست نامعتبر است.')), '', [ 'response' => 400 ]);
        }
        $back = self::order_url($o);
        if (! empty($o['paid_at'])) {
            wp_safe_redirect($back);
            exit;
        }
        if (isset($_GET['go'])) { // phpcs:ignore WordPress.Security.NonceVerification
            do_action('wipishop_gateway_go', $gw, $o);
        }
        $res = self::verify($gw, $o);
        if (! empty($res['ok'])) {
            WIPIShop_Orders::payment_complete($id, (string) $res['ref'], $gw);
            if ('order' === $o['kind']) {
                WIPIShop_Cart::clear();
            }
            wp_safe_redirect($back);
            exit;
        }
        WIPIShop_Orders::update_status($id, 'failed');
        wp_safe_redirect(add_query_arg('ws_notice', 'pay_failed', $back));
        exit;
    }


    /**
     * Ask the gateway whether the payment really happened.
     *
     * @return array{ok:bool,ref?:string}
     */
    private static function verify(string $gw, array $o): array
    {
        $r   = wp_unslash($_REQUEST); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
        $get = static function ($key) use ($r) {
            return isset($r[ $key ]) && is_scalar($r[ $key ]) ? sanitize_text_field((string) $r[ $key ]) : '';
        };
        $stored = (string) $o['gateway_ref'];
        $total  = (float) $o['total'];

        if ('zarinpal' === $gw) {
            $auth = $get('Authority');
            if ('OK' !== $get('Status') || '' === $auth || ! hash_equals($stored, $auth)) {
                return [ 'ok' => false ];
            }
            $base = self::opt('zarinpal_sandbox', 0) ? 'https://sandbox.zarinpal.com' : 'https://payment.zarinpal.com';
            $res  = self::post($base . '/pg/v4/payment/verify.json', [ 'merchant_id' => trim((string) self::opt('zarinpal_merchant', '')), 'amount' => self::rial($total), 'authority' => $auth ]);
            $code = (int) ($res['data']['code'] ?? 0);
            return [ 'ok' => 100 === $code || 101 === $code, 'ref' => (string) ($res['data']['ref_id'] ?? $auth) ];
        }
        if ('zibal' === $gw) {
            $track = $get('trackId');
            if ('1' !== $get('success') || '' === $track || ! hash_equals($stored, $track)) {
                return [ 'ok' => false ];
            }
            $res = self::post('https://gateway.zibal.ir/v1/verify', [ 'merchant' => trim((string) self::opt('zibal_merchant', '')), 'trackId' => (int) $track ]);
            $ok  = in_array((int) ($res['result'] ?? 0), [ 100, 201 ], true) && ( ! isset($res['amount']) || (int) $res['amount'] === self::rial($total) );
            return [ 'ok' => $ok, 'ref' => (string) ($res['refNumber'] ?? $track) ];
        }
        $x = apply_filters('wipishop_gateway_verify', null, $gw, $o, $get);
        if (is_array($x)) {
            return $x;
        }
        return [ 'ok' => false ];
    }
}
