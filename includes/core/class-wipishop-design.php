<?php
defined('ABSPATH') || exit;

/**
 * WIPI Design System.
 *
 * One source of truth for the visual identity of the whole plugin: storefront, account panel,
 * admin screens, page builder, e-mails and invoices all read their colours, shapes and type from here.
 *
 * A "theme" (preset) is a bundle of
 *   - a light palette and a dark palette,
 *   - shape knobs (radius, border width, hard shadow, button shape),
 *   - a display typeface for headings,
 *   - a signature (the CSS in assets/css/ds-*.css that is keyed by the body class "wsd-<theme>").
 *
 * Choosing a theme copies its values into Settings > Look and colours, so every single value stays editable
 * afterwards (in Settings and in the builder). Light / dark / auto is an independent switch (brand.theme).
 */
final class WIPIShop_Design
{
    const DEFAULT_PRESET = 'luxe';

    /** Brand keys that a theme writes when it is applied. */
    const KEYS = [
        'primary', 'primary_dark', 'primary_soft', 'accent', 'bg', 'surface', 'text', 'text_second', 'muted', 'muted_2',
        'border', 'border_2', 'success', 'warning', 'danger',
        'radius_sm', 'radius_md', 'radius_lg', 'border_w', 'shadow', 'btn_style', 'sidebar', 'h_weight', 'font_display', 'card_hover',
    ];

    public static function init(): void
    {
        add_filter('body_class', [ __CLASS__, 'front_body_class' ]);
    }

    /* ------------------------------------------------------------------ data */

    public static function presets(): array
    {
        return (array) apply_filters('wipishop_design_presets', self::base_presets());
    }

    public static function base_presets(): array
    {
        $t = 'wipishop_t';
        return [
            'luxe'  => [
                'name'   => $t('شب‌زر'),
                'mood'   => $t('لوکس و آرام'),
                'desc'   => $t('سبز عمیق با تأکید برنجی، فضای خالی زیاد و سایه‌های نرم. گران‌قیمت و بی‌ادعا.'),
                'light'  => [
                    'primary' => '#0F4A3C', 'primary_dark' => '#0A3329', 'primary_soft' => '#E0ECE6', 'accent' => '#B98A3E',
                    'bg' => '#EDF0EB', 'surface' => '#FFFFFF', 'text' => '#10221C', 'text_second' => '#34483F',
                    'muted' => '#586A61', 'muted_2' => '#8A9890', 'border' => '#DBE1DB', 'border_2' => '#C0C9C2',
                    'success' => '#2E7D5B', 'warning' => '#B7791F', 'danger' => '#B3382C',
                ],
                'dark'   => [
                    'primary' => '#D4A957', 'primary_dark' => '#BE9242', 'primary_soft' => '#2A2414', 'accent' => '#D4A957',
                    'bg' => '#06130E', 'surface' => '#0D211A', 'text' => '#EDE8D8', 'text_second' => '#CFC9B5',
                    'muted' => '#9AA69F', 'muted_2' => '#75837B', 'border' => '#1D3A2F', 'border_2' => '#2B5042',
                ],
                'shape'  => [
                    'radius_sm' => 10, 'radius_md' => 16, 'radius_lg' => 26, 'border_w' => 1, 'shadow' => 0, 'btn_style' => 'pill',
                    'sidebar' => 'dark', 'h_weight' => 700, 'font_display' => 'vazir', 'card_hover' => 'lift',
                ],
            ],
        ];
    }

    /** Valid theme key. */
    public static function clean_key($key): string
    {
        $key = is_string($key) ? $key : '';
        return isset(self::presets()[ $key ]) ? $key : self::DEFAULT_PRESET;
    }

    /** Theme key chosen in the settings. */
    public static function key(): string
    {
        return self::clean_key((string) WIPIShop_Settings::get('brand', 'preset', self::DEFAULT_PRESET));
    }

    public static function preset(string $key = ''): array
    {
        $key = '' === $key ? self::key() : self::clean_key($key);
        return self::presets()[ $key ];
    }

    /** Flat "brand" array that applying the theme writes into the settings. */
    public static function brand_values(string $key): array
    {
        $p = self::preset($key);
        $v = array_merge($p['light'], $p['shape']);
        $v['preset'] = self::clean_key($key);
        return $v;
    }

    /** Light values of the default theme (used as the settings defaults). */
    public static function default_brand(): array
    {
        return self::brand_values(self::DEFAULT_PRESET);
    }

    /* ---------------------------------------------------------------- helpers */

    /** Readable ink colour (near-black or white) for text placed on the given colour. */
    public static function on(string $hex): string
    {
        $h = ltrim($hex, '#');
        if (3 === strlen($h)) {
            $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        if (6 !== strlen($h) || ! ctype_xdigit($h)) {
            return '#FFFFFF';
        }
        $c = [ hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2)) ];
        foreach ($c as $i => $v) {
            $v      = $v / 255;
            $c[ $i ] = $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
        }
        $l = 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        return $l > 0.2 ? '#14110F' : '#FFFFFF';
    }

    private static function hex($v, string $d): string
    {
        $c = sanitize_hex_color((string) $v);
        return $c ? $c : $d;
    }

    /** Display (heading) font stack. */
    public static function display_font(array $b): string
    {
        return 'var(--ws-font)';
    }

    /* ---------------------------------------------------------------- body classes */

    public static function front_body_class($classes)
    {
        $classes   = is_array($classes) ? $classes : [];
        $classes[] = 'wsd';
        $classes[] = 'wsd-' . self::key();
        return $classes;
    }

    /** For admin_body_class (a string). */
    public static function admin_body_class(string $classes): string
    {
        $th = (string) WIPIShop_Settings::get('brand', 'admin_theme', 'light');
        $th = in_array($th, [ 'light', 'dark', 'auto' ], true) ? $th : 'light';
        return $classes . ' wsd wsd-' . self::key() . ' wsd-mode-' . $th;
    }

    /* ---------------------------------------------------------------- CSS output */

    /**
     * Storefront additions: accent / on-colours / display font, plus the dark palette of the active theme.
     * Appended after the base token block of WIPIShop_Assets::vars().
     */
    public static function front_css(array $b): string
    {
        $p   = self::preset(isset($b['preset']) ? (string) $b['preset'] : '');
        $pri = self::hex($b['primary'] ?? '', $p['light']['primary']);
        $acc = self::hex($b['accent'] ?? '', $p['light']['accent']);
        $css = '.wipishop{--ws-accent:' . $acc . ';--ws-on-primary:' . self::on($pri) . ';--ws-on-accent:' . self::on($acc) . ';--ws-fd:' . self::display_font($b) . ';}';

        $d   = $p['dark'];
        // Accent colours the owner picked stay in dark mode; otherwise the theme's own dark accent is used.
        $own = strtolower($pri) !== strtolower($p['light']['primary']);
        $dp  = $own ? $pri : $d['primary'];
        $dpd = $own ? self::hex($b['primary_dark'] ?? '', $d['primary_dark']) : $d['primary_dark'];
        $dac = strtolower($acc) !== strtolower($p['light']['accent']) ? $acc : $d['accent'];
        $map = '--ws-bg:' . $d['bg'] . ';--ws-surface:' . $d['surface'] . ';--ws-text:' . $d['text'] . ';--ws-text2:' . $d['text_second'] . ';'
            . '--ws-muted:' . $d['muted'] . ';--ws-muted2:' . $d['muted_2'] . ';--ws-border:' . $d['border'] . ';--ws-border2:' . $d['border_2'] . ';'
            . '--ws-primary:' . $dp . ';--ws-primary-dk:' . $dpd . ';--ws-soft:' . $d['primary_soft'] . ';--ws-accent:' . $dac . ';'
            . '--ws-on-primary:' . self::on($dp) . ';--ws-on-accent:' . self::on($dac) . ';color-scheme:dark;';
        $css .= '.wipishop[data-theme="dark"]{' . $map . '}';
        $css .= '@media (prefers-color-scheme:dark){.wipishop[data-theme="auto"]{' . $map . '}}';
        return $css;
    }

    /**
     * Admin screens. The admin stylesheet speaks --p, --ink, --bd … ; this adds the accent, on-colours,
     * display font and the dark palette (body.wsd-mode-dark, or body.wsd-mode-auto on a dark device).
     */
    public static function admin_css(array $b): string
    {
        $p   = self::preset(isset($b['preset']) ? (string) $b['preset'] : '');
        $pri = self::hex($b['primary'] ?? '', $p['light']['primary']);
        $acc = self::hex($b['accent'] ?? '', $p['light']['accent']);
        $sel = '.wsa-wrap,.wsa-box,.wsaz,body.wipishop-admin #wpbody-content .wrap';
        $hw  = isset($b['h_weight']) && is_numeric($b['h_weight']) ? max(400, min(900, (int) $b['h_weight'])) : (int) $p['shape']['h_weight'];
        $css = $sel . '{--accent:' . $acc . ';--on-p:' . self::on($pri) . ';--on-accent:' . self::on($acc) . ';--fd:' . self::display_font($b) . ';--hw:' . $hw . ';}';
        $bgl  = self::hex($b['bg'] ?? '', $p['light']['bg']);
        $css .= 'body.wipishop-admin{--wsd-page:' . $bgl . ';}html.wp-toolbar:has(body.wipishop-admin){background:' . $bgl . ';}';

        $d   = $p['dark'];
        $map = '--paper:' . $d['bg'] . ';--bg:' . $d['bg'] . ';--surface:' . $d['surface'] . ';--ink:' . $d['text'] . ';--text:' . $d['text'] . ';--text2:' . $d['text_second'] . ';'
            . '--mut:' . $d['muted'] . ';--mut2:' . $d['muted_2'] . ';--bd:' . $d['border'] . ';--bd2:' . $d['border_2'] . ';'
            . '--p:' . $d['primary'] . ';--p-dk:' . $d['primary_dark'] . ';--p-soft:' . $d['primary_soft'] . ';--accent:' . $d['accent'] . ';'
            . '--on-p:' . self::on($d['primary']) . ';--on-accent:' . self::on($d['accent']) . ';color-scheme:dark;';
        $dark = 'body.wsd-mode-dark:not(.block-editor-page) :is(.wsa-wrap,.wsa-box,.wsaz,#wpbody-content .wrap)';
        $auto = 'body.wsd-mode-auto:not(.block-editor-page) :is(.wsa-wrap,.wsa-box,.wsaz,#wpbody-content .wrap)';
        $css .= $dark . '{' . $map . '}';
        $css .= '@media (prefers-color-scheme:dark){' . $auto . '{' . $map . '}}';
        $css .= 'body.wsd-mode-dark.wipishop-admin{--wsd-page:' . $d['bg'] . ';}html.wp-toolbar:has(body.wsd-mode-dark.wipishop-admin){background:' . $d['bg'] . ';}';
        $css .= '@media (prefers-color-scheme:dark){body.wsd-mode-auto.wipishop-admin{--wsd-page:' . $d['bg'] . ';}html.wp-toolbar:has(body.wsd-mode-auto.wipishop-admin){background:' . $d['bg'] . ';}}';
        return $css;
    }

    /** Theme cards for the setup wizard (plain radio buttons, no script needed). */
    public static function wizard_cards(string $name = 'setup[theme]'): string
    {
        $cur = self::key();
        $out = '<div class="wsa-themes__grid" role="radiogroup">';
        foreach (self::presets() as $k => $p) {
            $l    = $p['light'];
            $sty  = '--t-bg:' . $l['bg'] . ';--t-sf:' . $l['surface'] . ';--t-p:' . $l['primary'] . ';--t-ac:' . $l['accent'] . ';--t-tx:' . $l['text'] . ';--t-soft:' . $l['primary_soft'] . ';--t-line:' . $l['border_2'];
            $out .= '<label class="wsa-theme" data-key="' . esc_attr($k) . '" style="' . esc_attr($sty) . '"><input type="radio" name="' . esc_attr($name) . '" value="' . esc_attr($k) . '" ' . checked($k, $cur, false) . ' class="screen-reader-text">'
                . '<span class="wsa-theme__pv"><span class="wsa-theme__side"><i></i><i></i><i></i></span><span class="wsa-theme__card"><span class="wsa-theme__img"></span><span class="wsa-theme__ln"></span><span class="wsa-theme__ln is-s"></span><span class="wsa-theme__btn"></span></span>'
                . '<span class="wsa-theme__sw"><i style="background:' . esc_attr($l['primary']) . '"></i><i style="background:' . esc_attr($l['accent']) . '"></i><i style="background:' . esc_attr($l['text']) . '"></i></span></span>'
                . '<span class="wsa-theme__n">' . esc_html($p['name']) . '</span><span class="wsa-theme__m">' . esc_html($p['mood']) . '</span></label>';
        }
        return $out . '</div>';
    }

    /** Invoice signature per theme (printable: no animations, solid colours). Uses the --inv-* variables. */
    public static function invoice_css(): string
    {
        $k = self::key();
        $c = '.inv-hd-mark{display:none}';
        if ('ink' === $k) {
            $c .= '.inv{border:1px solid var(--inv-ln);border-inline-start:8px solid var(--inv-p);border-radius:4px}'
                . '.inv-h{border-bottom:6px double var(--inv-ln)}.inv-h h1{font-weight:900}.inv-brand{font-weight:900}'
                . '.inv-st{border-radius:3px;background:var(--inv-a);color:#14110F;transform:rotate(-3deg);outline:2px solid #14110F;outline-offset:-4px;padding:1px 14px}'
                . '.inv-box{border-radius:3px;border-inline-start:4px solid var(--inv-p)}'
                . '.inv-it th{background:transparent;color:var(--inv-t);border-bottom:3px double var(--inv-ln)}.inv-it td{border-bottom:1px dotted var(--inv-ln)}'
                . '.inv-tot tr:last-child td{border-top:3px double var(--inv-ln)}';
        } elseif ('block' === $k) {
            $c .= '.inv{border:2px solid var(--inv-t);box-shadow:-8px 8px 0 var(--inv-t);border-radius:12px}'
                . '.inv-h{border-bottom:2px solid var(--inv-t)}.inv-h h1{font-weight:900;background:var(--inv-a);padding:0 10px;border:2px solid var(--inv-t);box-shadow:-3px 3px 0 var(--inv-t)}'
                . '.inv-st{background:var(--inv-a);color:#14110F;border:2px solid var(--inv-t);border-radius:6px;box-shadow:-2px 2px 0 var(--inv-t)}'
                . '.inv-box{border:2px solid var(--inv-t);border-radius:8px}.inv-box h3{color:var(--inv-t)}'
                . '.inv-it th{background:var(--inv-a);color:#14110F;border-bottom:2px solid var(--inv-t)}.inv-it td{border-bottom:1px solid var(--inv-t)}'
                . '.inv-tot tr:last-child td{border-top:2px solid var(--inv-t);background:var(--inv-a);color:#14110F}'
                . '.inv-note{border:2px solid var(--inv-t)}';
        } elseif ('luxe' === $k) {
            $c .= '.inv{border:1px solid var(--inv-a);border-radius:22px;box-shadow:0 30px 60px -40px rgba(8,38,29,.45)}'
                . '.inv-h{border-bottom:1px solid var(--inv-a)}.inv-h h1{font-weight:700}.inv-brand{letter-spacing:0}'
                . '.inv-st{background:transparent;border:1px solid var(--inv-a);color:var(--inv-p)}'
                . '.inv-box{border:1px solid var(--inv-a);border-radius:14px}.inv-box h3{color:var(--inv-a)}'
                . '.inv-it th{background:var(--inv-p);color:var(--inv-on,#fff)}.inv-it th:first-child{border-start-start-radius:12px}.inv-it th:last-child{border-start-end-radius:12px}'
                . '.inv-it td{border-bottom:1px solid #ECE8DC}'
                . '.inv-tot tr:last-child td{border-top:1px solid var(--inv-a)}';
        } elseif ('pop' === $k) {
            $c .= '.inv{border:2px solid var(--inv-ln);border-radius:28px;box-shadow:0 8px 0 var(--inv-soft)}'
                . '.inv-h{border-bottom:6px solid var(--inv-a)}.inv-h h1{font-weight:900}'
                . '.inv-st{background:var(--inv-a);color:#14110F;font-weight:900}'
                . '.inv-box{background:var(--inv-soft);border:0;border-radius:20px}.inv-box h3{color:var(--inv-p)}'
                . '.inv-it th{background:var(--inv-p);color:var(--inv-on,#fff)}.inv-it th:first-child{border-start-start-radius:16px}.inv-it th:last-child{border-start-end-radius:16px}'
                . '.inv-it td{border-bottom:2px dashed var(--inv-ln)}'
                . '.inv-tot tr:last-child td{background:var(--inv-p);color:var(--inv-on,#fff);border-top:0;border-radius:14px}';
        }
        return $c;
    }

    /** Skin of the bundled sections editor (same source as the page-builder chrome, re-prefixed). */
    public static function wipib_css(): string
    {
        $f = (defined('WIPISHOP_BUILDER_DIR') ? WIPISHOP_BUILDER_DIR : WIPISHOP_DIR) . 'assets/wb/css/ds-wipib.css';
        if (! is_readable($f)) {
            return '';
        }
        return (string) file_get_contents($f); // phpcs:ignore WordPress.WP.AlternativeFunctions
    }

    /** Everything the JavaScript (builder preview, settings theme picker) needs. */
    public static function client(): array
    {
        $out = [];
        foreach (self::presets() as $k => $p) {
            $out[ $k ] = [
                'name'  => $p['name'],
                'mood'  => $p['mood'],
                'desc'  => $p['desc'],
                'brand' => array_merge($p['light'], $p['shape'], [ 'preset' => $k ]),
                'dark'  => $p['dark'],
            ];
        }
        return [
            'default' => self::DEFAULT_PRESET,
            'keys'    => self::KEYS,
            'presets' => $out,
        ];
    }

    /**
     * Settings > Look and colours: the theme gallery, the light / dark switch and a live preview.
     * The behaviour lives in assets/js/ds-admin.js; this only prints markup.
     */
    public static function picker_html(): string
    {
        $cur = self::key();
        $b   = WIPIShop_Settings::all()['brand'];
        $out = '<div class="wsa-card wsa-themes" id="wsa-themes"><h2>' . esc_html(wipishop_t('تم طراحی')) . '<small>' . esc_html(wipishop_t('هویت بصری همهٔ بخش‌ها. با انتخاب هر تم، رنگ‌ها و شکل‌ها پر می‌شوند و بعد هرکدام را می‌توانید جداگانه تغییر دهید.')) . '</small></h2>';
        $out .= '<div class="wsa-themes__grid" role="radiogroup" aria-label="' . esc_attr(wipishop_t('تم طراحی')) . '">';
        foreach (self::presets() as $k => $p) {
            $l    = $p['light'];
            $sty  = '--t-bg:' . $l['bg'] . ';--t-sf:' . $l['surface'] . ';--t-p:' . $l['primary'] . ';--t-ac:' . $l['accent'] . ';--t-tx:' . $l['text'] . ';--t-soft:' . $l['primary_soft'] . ';--t-line:' . $l['border_2'];
            $out .= '<button type="button" class="wsa-theme' . ($k === $cur ? ' is-on' : '') . '" data-key="' . esc_attr($k) . '" style="' . esc_attr($sty) . '" role="radio" aria-checked="' . ($k === $cur ? 'true' : 'false') . '">'
                . '<span class="wsa-theme__pv"><span class="wsa-theme__side"><i></i><i></i><i></i></span><span class="wsa-theme__card"><span class="wsa-theme__img"></span><span class="wsa-theme__ln"></span><span class="wsa-theme__ln is-s"></span><span class="wsa-theme__btn"></span></span>'
                . '<span class="wsa-theme__sw"><i style="background:' . esc_attr($l['primary']) . '"></i><i style="background:' . esc_attr($l['accent']) . '"></i><i style="background:' . esc_attr($l['text']) . '"></i></span></span>'
                . '<span class="wsa-theme__n">' . esc_html($p['name']) . '</span><span class="wsa-theme__m">' . esc_html($p['mood']) . '</span></button>';
        }
        $out .= '</div>';
        $modes = [ 'light' => wipishop_t('روشن'), 'dark' => wipishop_t('تیره'), 'auto' => wipishop_t('خودکار') ];
        $mode  = isset($b['theme']) && isset($modes[ $b['theme'] ]) ? (string) $b['theme'] : 'light';
        $out  .= '<div class="wsa-modes" role="radiogroup" aria-label="' . esc_attr(wipishop_t('حالت نمایش فروشگاه')) . '">';
        foreach ($modes as $mk => $ml) {
            $out .= '<button type="button" data-mode="' . esc_attr($mk) . '" class="' . ($mk === $mode ? 'is-on' : '') . '" role="radio" aria-checked="' . ($mk === $mode ? 'true' : 'false') . '">' . esc_html($ml) . '</button>';
        }
        $out .= '</div><p class="wsa-themes__note">' . esc_html(wipishop_t('پیش‌نمایش زیر با هر تغییر رنگ، گوشه، دکمه و سایه در همین صفحه به‌روز می‌شود. برای چیدمان صفحه‌ها از «سازندهٔ صفحه‌ها» استفاده کنید.')) . '</p>';
        $out .= '<div class="wsa-live" aria-label="' . esc_attr(wipishop_t('پیش‌نمایش زنده')) . '"><div class="wipishop" id="wsa-live" data-theme="light" dir="rtl">'
            . '<article class="ws-pcard"><span class="ws-pcard__img"><svg viewBox="0 0 240 190" width="100%" height="100%" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="240" height="190" fill="currentColor" opacity=".08"/><circle cx="120" cy="92" r="46" fill="currentColor" opacity=".18"/><rect x="92" y="66" width="56" height="56" rx="14" fill="currentColor" opacity=".5"/></svg><span class="ws-badges"><span class="ws-badge ws-badge--sale">' . esc_html(wipishop_t('۲۰٪ تخفیف')) . '</span></span></span>'
            . '<div class="ws-pcard__body"><span class="ws-pcard__cat">' . esc_html(wipishop_t('دستهٔ نمونه')) . '</span><h3 class="ws-pcard__t">' . esc_html(wipishop_t('محصول نمونه')) . '</h3>'
            . '<div class="ws-pcard__price"><span class="ws-pcard__pr"><del>۶۰۰٬۰۰۰</del><span class="ws-price"><b>۴۸۰٬۰۰۰</b> <small>' . esc_html(wipishop_t('تومان')) . '</small></span></span><span class="ws-pcard__ar"></span></div>'
            . '<div class="ws-pcard__act"><span class="ws-btn">' . esc_html(wipishop_t('افزودن به سبد')) . '</span><span class="ws-icon-btn" aria-hidden="true"></span></div></div></article>'
            . '<div class="ws-card" style="padding:18px"><h3 class="ws-card__title">' . esc_html(wipishop_t('فرم و نشان‌ها')) . '</h3><div class="ws-field"><label>' . esc_html(wipishop_t('نام و نام خانوادگی')) . '</label><input type="text" value="' . esc_attr(wipishop_t('سارا احمدی')) . '" tabindex="-1" readonly></div>'
            . '<p style="display:flex;gap:8px;flex-wrap:wrap;margin:14px 0"><span class="ws-st ws-st--processing">' . esc_html(wipishop_t('در حال پردازش')) . '</span><span class="ws-st ws-st--completed">' . esc_html(wipishop_t('تکمیل‌شده')) . '</span><span class="ws-st ws-st--cancelled">' . esc_html(wipishop_t('لغوشده')) . '</span></p>'
            . '<p style="display:flex;gap:8px;flex-wrap:wrap;margin:0"><span class="ws-btn">' . esc_html(wipishop_t('دکمهٔ اصلی')) . '</span><span class="ws-btn ws-btn--ghost">' . esc_html(wipishop_t('دکمهٔ ثانویه')) . '</span></p></div>'
            . '</div></div></div>';
        return $out;
    }

    /**
     * Compact token set for documents that cannot use CSS variables (e-mails, invoices).
     */
    public static function doc(array $b): array
    {
        $k   = self::clean_key(isset($b['preset']) ? (string) $b['preset'] : '');
        $p   = self::preset($k);
        $pri = self::hex($b['primary'] ?? '', $p['light']['primary']);
        $acc = self::hex($b['accent'] ?? '', $p['light']['accent']);
        return [
            'preset'  => $k,
            'primary' => $pri,
            'dark'    => self::hex($b['primary_dark'] ?? '', $p['light']['primary_dark']),
            'soft'    => self::hex($b['primary_soft'] ?? '', $p['light']['primary_soft']),
            'accent'  => $acc,
            'bg'      => self::hex($b['bg'] ?? '', $p['light']['bg']),
            'surface' => self::hex($b['surface'] ?? '', $p['light']['surface']),
            'text'    => self::hex($b['text'] ?? '', $p['light']['text']),
            'muted'   => self::hex($b['muted'] ?? '', $p['light']['muted']),
            'border'  => self::hex($b['border'] ?? '', $p['light']['border']),
            'line'    => self::hex($b['border_2'] ?? '', $p['light']['border_2']),
            'on_p'    => self::on($pri),
            'on_acc'  => self::on($acc),
            'r'       => isset($b['radius_md']) && is_numeric($b['radius_md']) ? max(0, min(30, (int) $b['radius_md'])) : (int) $p['shape']['radius_md'],
            'rl'      => isset($b['radius_lg']) && is_numeric($b['radius_lg']) ? max(0, min(40, (int) $b['radius_lg'])) : (int) $p['shape']['radius_lg'],
            'bw'      => isset($b['border_w']) && is_numeric($b['border_w']) ? max(0, min(4, (float) $b['border_w'])) : (float) $p['shape']['border_w'],
        ];
    }
}
