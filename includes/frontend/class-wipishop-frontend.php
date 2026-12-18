<?php
defined('ABSPATH') || exit;

final class WIPIShop_Frontend
{
    public static function init(): void
    {
        add_shortcode('wipishop_shop', [ __CLASS__, 'sc_shop' ]);
        add_shortcode('wipishop_products', [ __CLASS__, 'sc_products' ]);
        add_shortcode('wipishop_cart', [ __CLASS__, 'sc_cart' ]);
        add_shortcode('wipishop_cart_button', [ __CLASS__, 'sc_cart_button' ]);
        add_shortcode('wipishop_checkout', [ 'WIPIShop_Checkout', 'render' ]);
        add_shortcode('wipishop_account', [ 'WIPIShop_Account', 'render' ]);
        add_shortcode('wipishop_login', [ 'WIPIShop_Auth', 'render' ]);
        add_filter('the_content', [ __CLASS__, 'single_content' ], 20);
        add_action('wp_footer', [ __CLASS__, 'floating_cart' ]);
        add_filter('body_class', [ __CLASS__, 'body_class' ]);
        add_filter('template_include', [ __CLASS__, 'standalone' ], 99);
    }

    public static function body_class($c)
    {
        $pages = get_option('wipishop_pages', []);
        if (is_page() && is_array($pages) && isset($pages['login']) && (int) $pages['login'] === get_queried_object_id()) {
            $c[] = 'wipishop-login-page';
        }
        return $c;
    }

    /** Login page and the app-style account page use a bare template (no theme header/footer). */
    public static function standalone($template)
    {
        if (! is_page()) {
            return $template;
        }
        $pages = get_option('wipishop_pages', []);
        $id    = get_queried_object_id();
        if (! is_array($pages) || ! $id) {
            return $template;
        }
        $is_login   = isset($pages['login']) && (int) $pages['login'] === $id;
        $is_account = isset($pages['account']) && (int) $pages['account'] === $id && 'app' === WIPIShop_Settings::get('general', 'account_layout', 'app');
        if (! $is_login && ! $is_account) {
            return $template;
        }
        if (! (bool) apply_filters('wipishop_standalone_template', true, $id)) {
            return $template;
        }
        return WIPISHOP_DIR . 'templates/standalone.php';
    }

    private static function theme(): string
    {
        return esc_attr((string) WIPIShop_Settings::get('brand', 'theme', 'light'));
    }

    public static function footer_html(): string
    {
        $t = trim((string) WIPIShop_Settings::get('brand', 'footer_text', ''));
        if ('' === $t) {
            $t = '© ' . WIPIShop_Util::digits(wp_date('Y')) . ' ' . WIPIShop_Util::brand_name();
        }
        return '<div class="ws-foot">' . wp_kses_post($t) . '</div>';
    }

    /* ---------------- Product cards ---------------- */

    public static function card(array $p): string
    {
        $badges = '';
        if ($p['on_sale'] && $p['regular'] > 0 && WIPIShop_Settings::get('catalog', 'sale_badge', 1)) {
            $pct     = (int) round((1 - $p['sale'] / $p['regular']) * 100);
            $badges .= '<span class="ws-badge ws-badge--sale">' . esc_html(WIPIShop_Util::digits((string) $pct)) . '٪ ' . esc_html(wipishop_t('تخفیف')) . '</span>';
        }
        if ('' !== $p['badge']) {
            $badges .= '<span class="ws-badge">' . esc_html($p['badge']) . '</span>';
        }
        if ('mixed' === WIPIShop_Settings::mode() && 'digital' === $p['type']) {
            $badges .= '<span class="ws-badge ws-badge--soft">' . esc_html(wipishop_t('مجازی')) . '</span>';
        }
        $badges .= WIPIShop_Extras::card_badges($p);
        if ($p['is_variable']) {
            $price = '<span class="ws-from">' . esc_html(wipishop_t('از')) . '</span>' . WIPIShop_Util::price_html($p['price']);
        } else {
            $price = $p['on_sale'] ? '<del>' . esc_html(WIPIShop_Util::price($p['regular'])) . '</del>' . WIPIShop_Util::price_html($p['price']) : WIPIShop_Util::price_html($p['price']);
        }
        $wish  = WIPIShop_Addons::has('wishlist') && WIPIShop_Wishlist::wished((int) $p['id']);
        $sid   = 'shop_card';
        $ratio = (string) WIPIShop_Builder::opt($sid, 'image', 'ratio', '4/3');
        $ist   = ( '' !== $ratio && '4/3' !== $ratio ) ? ' style="aspect-ratio:' . esc_attr($ratio) . '"' : '';
        $parts = [];
        $parts['image'] = '<a class="ws-pcard__img"' . $ist . ' href="' . esc_url($p['url']) . '">' . WIPIShop_Products::image($p, 'medium') . ( WIPIShop_Builder::flag($sid, 'image', 'badges', 1) ? '<span class="ws-badges">' . $badges . '</span>' : '' ) . '</a>';
        $cterms = wp_get_post_terms((int) $p['id'], WIPIShop_Products::TAX);
        $cname  = ( ! is_wp_error($cterms) && $cterms ) ? (string) $cterms[0]->name : '';
        $cwords = max(3, min(60, (int) WIPIShop_Builder::opt($sid, 'title', 'words', 14)));
        $cex    = WIPIShop_Builder::flag($sid, 'title', 'excerpt', 1) ? wp_trim_words(wp_strip_all_tags((string) get_post_field('post_excerpt', (int) $p['id'])), $cwords, '…') : '';
        if (! WIPIShop_Builder::flag($sid, 'title', 'cat', 1)) {
            $cname = '';
        }
        $parts['title']  = ( '' !== $cname ? '<span class="ws-pcard__cat">' . esc_html($cname) . '</span>' : '' )
            . '<h3 class="ws-pcard__t"><a href="' . esc_url($p['url']) . '">' . esc_html($p['title']) . '</a></h3>'
            . ( '' !== $cex ? '<p class="ws-pcard__ex">' . esc_html($cex) . '</p>' : '' );
        $parts['rating'] = $p['rating_count'] > 0 ? WIPIShop_Reviews::stars($p['rating'], $p['rating_count']) : '';
        $parts['price']  = '<div class="ws-pcard__price"><span class="ws-pcard__pr">' . $price . '</span><a class="ws-pcard__ar" href="' . esc_url($p['url']) . '" aria-label="' . esc_attr(wipishop_t('مشاهدهٔ محصول')) . '"></a></div>';
        $act = '<div class="ws-pcard__act">';
        if ($p['is_variable'] && $p['in_stock']) {
            $act .= '<a class="ws-btn" href="' . esc_url($p['url']) . '">' . WIPIShop_Util::icon('tag', 16) . '<span>' . esc_html(wipishop_t('انتخاب گزینه‌ها')) . '</span></a>';
        } elseif (WIPIShop_Products::purchasable($p)) {
            $act .= '<button type="button" class="ws-btn" data-ws-add="' . (int) $p['id'] . '">' . WIPIShop_Util::icon('cart', 16) . '<span>' . esc_html(WIPIShop_Builder::txt($sid, 'actions', 'add_text', wipishop_t('افزودن به سبد'))) . '</span></button>';
        } else {
            $act .= '<span class="ws-btn ws-btn--off">' . esc_html(wipishop_t('ناموجود')) . '</span>';
        }
        if (WIPIShop_Addons::has('wishlist') && WIPIShop_Builder::opt($sid, 'actions', 'wish', 1)) {
            $act .= '<button type="button" class="ws-icon-btn' . ($wish ? ' is-on' : '') . '" data-ws-wish="' . (int) $p['id'] . '" aria-label="' . esc_attr(wipishop_t('علاقه‌مندی')) . '">' . WIPIShop_Util::icon('heart', 18) . '</button>';
        }
        $parts['actions'] = $act . '</div>';
        $cls = 'ws-pcard';
        if (! WIPIShop_Builder::flag($sid, 'image', 'zoom', 1)) {
            $cls .= ' no-zoom';
        }
        if (! WIPIShop_Builder::flag($sid, 'image', 'lift', 1)) {
            $cls .= ' no-lift';
        }
        if (! WIPIShop_Builder::flag($sid, 'price', 'arrow', 1)) {
            $cls .= ' no-arrow';
        }
        $cv = '--ws-lines:' . max(1, min(3, (int) WIPIShop_Builder::opt($sid, 'title', 'lines', 2))) . ';';
        return '<article class="' . $cls . '"' . WIPIShop_Builder::style_attr($sid, $cv) . '>' . WIPIShop_Builder::compose($sid, $parts) . '</article>';
    }

    /** Search term from the shop's own parameter (the bare "s" is reserved by WordPress and turns the page into a site search). */
    public static function search_term(): string
    {
        // phpcs:disable WordPress.Security.NonceVerification
        if (isset($_GET['ws_s'])) {
            return sanitize_text_field(wp_unslash($_GET['ws_s']));
        }
        // phpcs:enable WordPress.Security.NonceVerification
        return '';
    }

    /** Hidden inputs that keep a URL's own query args (e.g. ?page_id=6 with plain permalinks) when a GET form posts to it. */
    public static function url_hidden(string $url): string
    {
        $q = (string) wp_parse_url($url, PHP_URL_QUERY);
        if ('' === $q) {
            return '';
        }
        $args = [];
        wp_parse_str($q, $args);
        $h = '';
        foreach ($args as $k => $v) {
            if (is_scalar($v)) {
                $h .= '<input type="hidden" name="' . esc_attr((string) $k) . '" value="' . esc_attr((string) $v) . '">';
            }
        }
        return $h;
    }

    public static function query(array $a, bool $use_get = true): WP_Query
    {
        $args = [
            'post_type'      => WIPIShop_Products::CPT,
            'post_status'    => 'publish',
            'posts_per_page' => max(1, (int) $a['per_page']),
            'paged'          => $use_get && isset($_GET['pg']) ? max(1, absint($_GET['pg'])) : 1, // phpcs:ignore WordPress.Security.NonceVerification
            'no_found_rows'  => false,
        ];
        $cat   = $use_get && isset($_GET['cat']) ? sanitize_title(wp_unslash($_GET['cat'])) : (string) $a['cat']; // phpcs:ignore WordPress.Security.NonceVerification
        $sort  = $use_get && isset($_GET['sort']) ? sanitize_key(wp_unslash($_GET['sort'])) : (string) $a['orderby']; // phpcs:ignore WordPress.Security.NonceVerification
        $type  = $use_get && isset($_GET['type']) ? sanitize_key(wp_unslash($_GET['type'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        if ($use_get && '' !== self::search_term()) {
            $args['s'] = self::search_term();
        }
        if ($cat) {
            $args['tax_query'] = [ [ 'taxonomy' => WIPIShop_Products::TAX, 'field' => 'slug', 'terms' => $cat ] ];
        }
        if (in_array($type, [ 'physical', 'digital' ], true) && 'mixed' === WIPIShop_Settings::mode()) {
            $args['meta_query'] = [ [ 'key' => '_ws_type', 'value' => $type ] ];
        }
        if ('hide' === (string) WIPIShop_Settings::get('catalog', 'oos', 'show')) {
            $mq            = isset($args['meta_query']) ? (array) $args['meta_query'] : [];
            $mq[]          = WIPIShop_Extras::oos_meta_query();
            $mq['relation'] = 'AND';
            $args['meta_query'] = $mq;
        }
        if ('price_asc' === $sort || 'price_desc' === $sort) {
            $args['meta_key'] = '_ws_price'; // phpcs:ignore WordPress.DB.SlowDBQuery
            $args['orderby']  = 'meta_value_num';
            $args['order']    = 'price_asc' === $sort ? 'ASC' : 'DESC';
        } elseif ('title' === $sort) {
            $args['orderby'] = 'title';
            $args['order']   = 'ASC';
        } else {
            $args['orderby'] = 'date';
            $args['order']   = 'DESC';
        }
        return new WP_Query($args);
    }

    public static function grid(WP_Query $q, int $cols): string
    {
        if (! $q->have_posts()) {
            return '<div class="ws-card ws-emptybox">' . WIPIShop_Util::icon('box', 40) . '<h3>' . esc_html(wipishop_t('محصولی پیدا نشد.')) . '</h3></div>';
        }
        $h = '<div class="ws-grid" style="--cols:' . max(1, min(6, $cols)) . '">';
        while ($q->have_posts()) {
            $q->the_post();
            $p = WIPIShop_Products::get((int) get_the_ID());
            if ($p) {
                $h .= self::card($p);
            }
        }
        wp_reset_postdata();
        return $h . '</div>';
    }

    public static function sc_shop($atts): string
    {
        WIPIShop_Assets::front();
        $wb = WIPIShop_WB::maybe('shop');
        if ('' !== $wb) {
            return $wb;
        }
        $a = shortcode_atts([ 'per_page' => WIPIShop_Settings::get('general', 'per_page', 12), 'columns' => WIPIShop_Settings::get('general', 'columns', 4), 'cat' => '', 'orderby' => WIPIShop_Extras::default_sort(), 'filters' => '1' ], (array) $atts);
        $q = self::query($a, true);

        $cur_cat  = isset($_GET['cat']) ? sanitize_title(wp_unslash($_GET['cat'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        $cur_sort = isset($_GET['sort']) ? sanitize_key(wp_unslash($_GET['sort'])) : (string) $a['orderby']; // phpcs:ignore WordPress.Security.NonceVerification
        $cur_type = isset($_GET['type']) ? sanitize_key(wp_unslash($_GET['type'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        $cur_s    = self::search_term();

        $parts = [];
        $h     = '';
        if ('0' !== (string) $a['filters']) {
            $action = get_permalink() ?: home_url('/');
            $fcls  = WIPIShop_Builder::flag('shop_page', 'filters', 'search', 1) ? '' : ' no-search';
            $fcls .= WIPIShop_Builder::flag('shop_page', 'filters', 'cats', 1) ? '' : ' no-cats';
            $fcls .= WIPIShop_Builder::flag('shop_page', 'filters', 'sort', 1) ? '' : ' no-sort';
            $h .= '<form class="ws-filters' . $fcls . '" method="get" action="' . esc_url($action) . '">' . self::url_hidden($action) . '<div class="ws-search">' . WIPIShop_Util::icon('search', 18) . '<input type="search" name="ws_s" value="' . esc_attr($cur_s) . '" placeholder="' . esc_attr(wipishop_t('جستجوی محصول…')) . '"></div>';
            $terms = get_terms([ 'taxonomy' => WIPIShop_Products::TAX, 'hide_empty' => true ]);
            if (! is_wp_error($terms) && $terms) {
                $h .= '<select name="cat"><option value="">' . esc_html(wipishop_t('همهٔ دسته‌ها')) . '</option>';
                foreach ($terms as $t) {
                    $h .= '<option value="' . esc_attr($t->slug) . '"' . selected($cur_cat, $t->slug, false) . '>' . esc_html($t->name) . '</option>';
                }
                $h .= '</select>';
            }
            if ('mixed' === WIPIShop_Settings::mode()) {
                $h .= '<select name="type"><option value="">' . esc_html(wipishop_t('همهٔ انواع')) . '</option><option value="physical"' . selected($cur_type, 'physical', false) . '>' . esc_html(wipishop_t('فیزیکی')) . '</option><option value="digital"' . selected($cur_type, 'digital', false) . '>' . esc_html(wipishop_t('مجازی')) . '</option></select>';
            }
            $sorts = [ 'date' => wipishop_t('جدیدترین'), 'price_asc' => wipishop_t('ارزان‌ترین'), 'price_desc' => wipishop_t('گران‌ترین'), 'title' => wipishop_t('بر اساس نام') ];
            $h    .= '<select name="sort">';
            foreach ($sorts as $k => $v) {
                $h .= '<option value="' . esc_attr($k) . '"' . selected($cur_sort, $k, false) . '>' . esc_html($v) . '</option>';
            }
            $h .= '</select><button class="ws-btn" type="submit">' . esc_html(WIPIShop_Builder::txt('shop_page', 'filters', 'btn_text', wipishop_t('اعمال'))) . '</button></form>';
        }
        $parts['filters'] = $h;
        $ht = trim((string) WIPIShop_Builder::opt('shop_page', 'head', 'title', ''));
        if ('' !== $ht) {
            $hs = trim((string) WIPIShop_Builder::opt('shop_page', 'head', 'sub', ''));
            $parts['head'] = '<div class="ws-shophead' . ( 'center' === (string) WIPIShop_Builder::opt('shop_page', 'head', 'align', 'start') ? ' is-center' : '' ) . '"><h1>' . esc_html($ht) . '</h1>' . ( '' !== $hs ? '<p>' . esc_html($hs) . '</p>' : '' ) . '</div>';
        }
        $gap = (int) WIPIShop_Builder::opt('shop_page', 'grid', 'gap', 26);
        $gv  = ( $gap >= 0 && $gap <= 80 ) ? '--ws-gap:' . $gap . 'px;' : '';
        $cols = (int) WIPIShop_Builder::opt('shop_page', 'grid', 'columns', (int) $a['columns']);
        $parts['grid']    = WIPIShop_Extras::notice_html() . WIPIShop_Extras::count_html($q) . self::grid($q, $cols > 0 ? $cols : (int) $a['columns']);
        if ($q->max_num_pages > 1) {
            $pag = paginate_links([
                'base'      => add_query_arg('pg', '%#%'),
                'format'    => '',
                'total'     => (int) $q->max_num_pages,
                'current'   => max(1, isset($_GET['pg']) ? absint($_GET['pg']) : 1), // phpcs:ignore WordPress.Security.NonceVerification
                'type'      => 'list',
                'prev_text' => '‹',
                'next_text' => '›',
            ]);
            $parts['pager'] = '<nav class="ws-pager">' . $pag . '</nav>';
        }
        $parts['footer'] = self::footer_html();
        return '<div class="wipishop ws-wrap"' . WIPIShop_Builder::style_attr('shop_page', $gv) . ' data-theme="' . self::theme() . '">' . WIPIShop_Builder::compose('shop_page', $parts) . '</div>';
    }

    public static function sc_products($atts): string
    {
        WIPIShop_Assets::front();
        $a = shortcode_atts([ 'per_page' => 4, 'columns' => 4, 'cat' => '', 'orderby' => 'date' ], (array) $atts);
        return '<div class="wipishop ws-wrap" data-theme="' . self::theme() . '">' . self::grid(self::query($a, false), (int) $a['columns']) . '</div>';
    }

    /* ---------------- Single product ---------------- */

    public static function single_content($content)
    {
        if (! is_singular(WIPIShop_Products::CPT) || ! in_the_loop() || ! is_main_query() || WIPIShop_WB::is_rendering('product')) {
            return $content;
        }
        $wb = WIPIShop_WB::maybe('product');
        if ('' !== $wb) {
            return $wb;
        }
        return self::single_html((string) $content, (int) get_the_ID());
    }

    public static function single_html(string $content, int $pid): string
    {
        $p = WIPIShop_Products::get($pid);
        if (! $p) {
            return $content;
        }
        WIPIShop_Assets::front();

        $gbadge = '';
        if ($p['on_sale'] && $p['regular'] > 0 && WIPIShop_Builder::flag('shop_product', 'gallery', 'badge', 1)) {
            $gbadge = '<span class="ws-dc">' . esc_html(WIPIShop_Util::digits((string) (int) round((1 - $p['sale'] / $p['regular']) * 100))) . '٪ ' . esc_html(wipishop_t('تخفیف')) . '</span>';
        }
        $imgs = '<div class="ws-gallery"><div class="ws-gallery__main" id="ws-main-img">' . WIPIShop_Products::image($p, 'large') . $gbadge . '</div>';
        if (count($p['gallery']) > 1 && WIPIShop_Builder::flag('shop_product', 'gallery', 'thumbs', 1)) {
            $imgs .= '<div class="ws-gallery__thumbs">';
            foreach ($p['gallery'] as $i => $gid) {
                $imgs .= '<button type="button" class="' . ($i ? '' : 'is-on') . '" data-ws-thumb="' . esc_url((string) wp_get_attachment_image_url($gid, 'large')) . '">' . wp_get_attachment_image($gid, 'thumbnail') . '</button>';
            }
            $imgs .= '</div>';
        }
        $imgs .= '</div>';

        if ($p['is_variable']) {
            $price = '<span class="ws-from">' . esc_html(wipishop_t('از')) . '</span>' . WIPIShop_Util::price_html($p['price']);
        } else {
            $price = $p['on_sale'] ? '<del>' . esc_html(WIPIShop_Util::price($p['regular'])) . '</del>' . WIPIShop_Util::price_html($p['price']) : WIPIShop_Util::price_html($p['price']);
        }
        $sterms = wp_get_post_terms((int) $p['id'], WIPIShop_Products::TAX);
        $scat   = ( ! is_wp_error($sterms) && $sterms ) ? (string) $sterms[0]->name : '';
        $info   = '<div class="ws-single__info">';
        if ('' !== $scat && WIPIShop_Builder::flag('shop_product', 'info', 'kick', 1)) {
            $info .= '<span class="ws-kick">' . esc_html($scat) . '</span>';
        }
        if ($p['rating_count'] > 0 && WIPIShop_Builder::flag('shop_product', 'info', 'rating', 1)) {
            $info .= '<div class="ws-sline"><span class="ws-rs">' . WIPIShop_Reviews::stars($p['rating'], $p['rating_count']) . '</span></div>';
        }
        if (has_excerpt() && WIPIShop_Builder::flag('shop_product', 'info', 'excerpt', 1)) {
            $info .= '<div class="ws-single__excerpt">' . wp_kses_post(get_the_excerpt()) . '</div>';
        }
        $facts   = [];
        $facts[] = [ wipishop_t('نوع محصول'), 'digital' === $p['type'] ? wipishop_t('مجازی؛ دانلود از پنل پس از پرداخت') : wipishop_t('فیزیکی؛ ارسال به نشانی شما') ];
        if ('' !== $scat) {
            $facts[] = [ wipishop_t('دسته‌بندی'), $scat ];
        }
        if ('' !== $p['sku']) {
            $facts[] = [ wipishop_t('کد محصول'), $p['sku'] ];
        }
        if ($p['manage'] && $p['stock'] > 0 && $p['stock'] <= 5) {
            $facts[] = [ wipishop_t('موجودی'), sprintf(wipishop_t('فقط %s عدد باقی مانده'), WIPIShop_Util::digits((string) $p['stock'])) ];
        } elseif (! $p['is_variable']) {
            $facts[] = [ wipishop_t('موجودی'), $p['in_stock'] ? wipishop_t('موجود') : wipishop_t('ناموجود') ];
        }
        if (WIPIShop_Builder::flag('shop_product', 'info', 'facts', 1)) {
            $info .= '<dl class="ws-facts">';
            foreach ($facts as $f) {
                $info .= '<div><dt>' . esc_html((string) $f[0]) . '</dt><dd>' . esc_html((string) $f[1]) . '</dd></div>';
            }
            $info .= '</dl>';
        }
        $info .= '<div class="ws-buy' . ( 'plain' === (string) WIPIShop_Builder::opt('shop_product', 'info', 'box', 'card') ? ' is-plain' : '' ) . '"><span class="ws-buy__l">' . esc_html(WIPIShop_Builder::txt('shop_product', 'info', 'price_label', wipishop_t('قیمت نهایی'))) . '</span><div class="ws-single__price" id="ws-price">' . $price . '</div>';

        if ($p['is_variable']) {
            $vj = [];
            foreach ($p['vars'] as $v) {
                $vj[] = [
                    'id'       => $v['id'],
                    'attrs'    => (object) $v['attrs'],
                    'html'     => ($v['on_sale'] ? '<del>' . esc_html(WIPIShop_Util::price($v['regular'])) . '</del>' : '') . WIPIShop_Util::price_html($v['price']),
                    'in_stock' => $v['in_stock'],
                    'max'      => $p['single'] ? 1 : ($v['manage'] ? max(0, (int) $v['stock']) : 99),
                ];
            }
            $info .= '<div class="ws-vars" data-ws-vars="' . esc_attr((string) wp_json_encode($vj)) . '">';
            foreach ($p['vattrs'] as $a) {
                $aname = (string) ($a['name'] ?? '');
                $sel   = '<select data-ws-vattr="' . esc_attr($aname) . '"' . ( WIPIShop_Products::attr_is_color($a) ? ' hidden' : '' ) . '><option value="">' . esc_html(wipishop_t('انتخاب کنید')) . '</option>';
                foreach ((array) $a['options'] as $o) {
                    $sel .= '<option value="' . esc_attr((string) $o) . '">' . esc_html((string) $o) . '</option>';
                }
                $sel .= '</select>';
                if (WIPIShop_Products::attr_is_color($a)) {
                    $sw = '<div class="ws-swatches" role="radiogroup" aria-label="' . esc_attr($aname) . '">';
                    foreach (WIPIShop_Products::attr_swatches($a) as $opt => $hex) {
                        $sw .= '<button type="button" class="ws-swatch" role="radio" aria-checked="false" data-ws-swatch="' . esc_attr((string) $opt) . '" title="' . esc_attr((string) $opt) . '" aria-label="' . esc_attr((string) $opt) . '" style="--sw:' . esc_attr($hex) . '"><span></span></button>';
                    }
                    $sw  .= '</div>';
                    $info .= '<div class="ws-field ws-field--swatch"><label>' . esc_html($aname) . ' <b class="ws-swatch-cur"></b></label>' . $sw . $sel . '</div>';
                } else {
                    $info .= '<div class="ws-field"><label>' . esc_html($aname) . '</label>' . $sel . '</div>';
                }
            }
            $info .= '<p class="ws-vnote" id="ws-vnote" hidden></p></div>';
        }

        $can = $p['is_variable'] ? $p['in_stock'] : WIPIShop_Products::purchasable($p);
        if ($can) {
            $max   = $p['is_variable'] ? ($p['single'] ? 1 : 99) : WIPIShop_Products::max_qty($p);
            $info .= '<div class="ws-single__buy">';
            if ($max > 1) {
                $info .= '<div class="ws-qty" data-max="' . (int) $max . '"><button type="button" data-ws-step="-1" aria-label="-">' . WIPIShop_Util::icon('minus', 14) . '</button><input type="number" id="ws-qty" value="1" min="1" max="' . (int) $max . '" inputmode="numeric"><button type="button" data-ws-step="1" aria-label="+">' . WIPIShop_Util::icon('plus', 14) . '</button></div>';
            }
            $info .= '<button type="button" class="ws-btn ws-btn--lg" data-ws-add="' . (int) $p['id'] . '" data-ws-qty-input="ws-qty"' . ($p['is_variable'] ? ' data-ws-needvar="1"' : '') . '>' . WIPIShop_Util::icon('cart', 18) . '<span>' . esc_html(WIPIShop_Builder::txt('shop_product', 'info', 'add_text', wipishop_t('افزودن به سبد'))) . '</span></button>';
            if (WIPIShop_Builder::flag('shop_product', 'info', 'quick', 1)) {
                $info .= '<button type="button" class="ws-btn ws-btn--ghost ws-btn--lg" data-ws-add="' . (int) $p['id'] . '" data-ws-qty-input="ws-qty" data-ws-go="checkout"' . ($p['is_variable'] ? ' data-ws-needvar="1"' : '') . '>' . esc_html(WIPIShop_Builder::txt('shop_product', 'info', 'quick_text', wipishop_t('خرید سریع'))) . '</button>';
            }
            $info .= '</div>';
        } else {
            $info .= '<p class="ws-note ws-note--warn">' . esc_html(wipishop_t('این محصول در حال حاضر موجود نیست.')) . '</p>';
        }
        $trust = 'digital' === $p['type']
            ? [ wipishop_t('دانلود فوری پس از پرداخت موفق'), wipishop_t('پرداخت امن'), wipishop_t('فایل در حساب شما ذخیره می‌ماند'), wipishop_t('پشتیبانی پس از خرید') ]
            : [ wipishop_t('ارسال به نشانی شما'), wipishop_t('پرداخت امن'), wipishop_t('پیگیری سفارش از پنل کاربری'), wipishop_t('پشتیبانی پس از خرید') ];
        $tcustom = trim((string) WIPIShop_Builder::opt('shop_product', 'info', 'trust_text', ''));
        if ('' !== $tcustom) {
            $trust = [];
            foreach (preg_split('/\r\n|\r|\n/', $tcustom) as $tl) {
                $tl = trim((string) $tl);
                if ('' !== $tl) {
                    $trust[] = $tl;
                }
            }
        }
        if ($trust && WIPIShop_Builder::flag('shop_product', 'info', 'trust', 1)) {
            $info .= '<ul class="ws-trust">';
            foreach ($trust as $tt) {
                $info .= '<li>' . esc_html($tt) . '</li>';
            }
            $info .= '</ul>';
        }
        $info .= '</div></div>';

        $tabs  = '<div class="ws-tabs-c"><div class="ws-tabs"><button type="button" class="is-on" data-ws-panel="desc">' . esc_html(WIPIShop_Builder::txt('shop_product', 'tabs', 'desc_label', wipishop_t('توضیحات'))) . '</button>';
        if ($p['attrs']) {
            $tabs .= '<button type="button" data-ws-panel="specs">' . esc_html(WIPIShop_Builder::txt('shop_product', 'tabs', 'specs_label', wipishop_t('مشخصات'))) . '</button>';
        }
        if (WIPIShop_Reviews::enabled()) {
            $tabs .= '<button type="button" data-ws-panel="reviews">' . esc_html(WIPIShop_Builder::txt('shop_product', 'tabs', 'reviews_label', wipishop_t('نظرات'))) . ' (' . esc_html(WIPIShop_Util::digits((string) $p['rating_count'])) . ')</button>';
        }
        $tabs .= '</div><div class="ws-panel is-on" data-panel="desc"><div class="ws-prose">' . $content . '</div></div>';
        if ($p['attrs']) {
            $tabs .= '<div class="ws-panel" data-panel="specs"><table class="ws-table">';
            foreach ($p['attrs'] as $a) {
                $tabs .= '<tr><th>' . esc_html((string) ($a['name'] ?? '')) . '</th><td>' . esc_html((string) ($a['value'] ?? '')) . '</td></tr>';
            }
            $tabs .= '</table></div>';
        }
        if (WIPIShop_Reviews::enabled()) {
            $tabs .= '<div class="ws-panel" data-panel="reviews">' . WIPIShop_Reviews::render((int) $p['id']) . '</div>';
        }
        $tabs .= '</div>';

        $related = '';
        $terms   = wp_get_post_terms($p['id'], WIPIShop_Products::TAX, [ 'fields' => 'ids' ]);
        if (! is_wp_error($terms) && $terms) {
            $rq = new WP_Query([
                'post_type'      => WIPIShop_Products::CPT,
                'post_status'    => 'publish',
                'posts_per_page' => max(1, min(12, (int) WIPIShop_Builder::opt('shop_product', 'related', 'count', 4))),
                'post__not_in'   => [ $p['id'] ],
                'tax_query'      => [ [ 'taxonomy' => WIPIShop_Products::TAX, 'field' => 'term_id', 'terms' => $terms ] ],
                'no_found_rows'  => true,
            ]);
            if ($rq->have_posts()) {
                $related = '<section class="ws-related"><h3>' . esc_html((string) WIPIShop_Builder::opt('shop_product', 'related', 'title', wipishop_t('محصولات مرتبط'))) . '</h3>' . self::grid($rq, max(2, min(4, (int) WIPIShop_Builder::opt('shop_product', 'related', 'cols', 4)))) . '</section>';
            }
        }
        $parts = [ 'gallery' => $imgs, 'info' => $info, 'tabs' => $tabs, 'related' => $related ];
        $sb = '';
        if ($can && ! $p['is_variable'] && WIPIShop_Builder::flag('shop_product', 'info', 'sbar', 1)) {
            $sb = '<div class="ws-sb"><b>' . WIPIShop_Util::price_html($p['price']) . '</b><button type="button" class="ws-btn" data-ws-add="' . (int) $p['id'] . '">' . esc_html(WIPIShop_Builder::txt('shop_product', 'info', 'add_text', wipishop_t('افزودن به سبد'))) . '</button></div>';
        }
        $gr = (string) WIPIShop_Builder::opt('shop_product', 'gallery', 'ratio', '1/1');
        $gv = in_array($gr, [ '1/1', '4/3', '3/4', '16/9' ], true) ? '--ws-gr:' . $gr . ';' : '';
        return '<div class="wipishop ws-wrap ws-single"' . WIPIShop_Builder::style_attr('shop_product', $gv) . ' data-gsticky="' . ( WIPIShop_Builder::flag('shop_product', 'gallery', 'sticky', 0) ? '1' : '0' ) . '" data-theme="' . self::theme() . '"><div class="ws-single__comp">' . WIPIShop_Builder::compose('shop_product', $parts) . '</div>' . $sb . '</div>';
    }

    /* ---------------- Cart ---------------- */

    public static function totals_html(array $t): string
    {
        $h = '<dl class="ws-totals"><div><dt>' . esc_html(wipishop_t('جمع کالاها')) . '</dt><dd>' . esc_html(WIPIShop_Util::price($t['subtotal'])) . '</dd></div>';
        if ($t['discount'] > 0) {
            $h .= '<div class="is-good"><dt>' . esc_html(sprintf(wipishop_t('تخفیف (%s)'), $t['coupon'])) . '</dt><dd>− ' . esc_html(WIPIShop_Util::price($t['discount'])) . '</dd></div>';
        }
        if ($t['physical']) {
            $h .= '<div><dt>' . esc_html(wipishop_t('هزینهٔ ارسال')) . '</dt><dd>' . esc_html($t['shipping'] > 0 ? WIPIShop_Util::price($t['shipping']) : wipishop_t('رایگان')) . '</dd></div>';
        }
        if (! empty($t['tax']) && $t['tax'] > 0) {
            $lab = ! empty($t['tax_included']) ? sprintf(wipishop_t('مالیات (شامل در قیمت، %s٪)'), WIPIShop_Util::digits((string) (0 + $t['tax_rate']))) : sprintf(wipishop_t('مالیات (%s٪)'), WIPIShop_Util::digits((string) (0 + $t['tax_rate'])));
            $tl  = trim((string) WIPIShop_Settings::get('tax', 'label', ''));
            if ('' !== $tl) {
                $lab = $tl . ' (' . ( ! empty($t['tax_included']) ? wipishop_t('شامل در قیمت') . '، ' : '' ) . WIPIShop_Util::digits((string) (0 + $t['tax_rate'])) . '٪)';
            }
            $h  .= '<div><dt>' . esc_html($lab) . '</dt><dd>' . esc_html(WIPIShop_Util::price($t['tax'])) . '</dd></div>';
        }
        $h .= '<div class="is-total"><dt>' . esc_html(wipishop_t('مبلغ قابل پرداخت')) . '</dt><dd>' . esc_html(WIPIShop_Util::price($t['total'])) . '</dd></div></dl>';
        return $h;
    }

    public static function cart_inner(array $t): string
    {
        if (! $t['lines']) {
            $eu = trim((string) WIPIShop_Builder::opt('shop_cart', 'empty', 'btn_url', ''));
            $eu = '' !== $eu ? $eu : WIPIShop_Util::page_url('shop');
            return '<div class="ws-card ws-emptybox wb-sec wb-sec--empty">' . WIPIShop_Util::icon('cart', 40) . '<h3>' . esc_html(WIPIShop_Builder::txt('shop_cart', 'empty', 'title', wipishop_t('سبد خرید شما خالی است.'))) . '</h3><a class="ws-btn" href="' . esc_url($eu) . '">' . esc_html(WIPIShop_Builder::txt('shop_cart', 'empty', 'btn_text', wipishop_t('بازگشت به فروشگاه'))) . '</a></div>';
        }
        $h = '<div class="ws-cart' . ( WIPIShop_Builder::flag('shop_cart', 'list', 'thumb', 1) ? '' : ' no-thumb' ) . '"><div class="ws-card ws-cart__list wb-sec wb-sec--list">';
        foreach ($t['lines'] as $l) {
            $p  = $l['product'];
            $h .= '<div class="ws-line"><a class="ws-line__img" href="' . esc_url($p['url']) . '">' . WIPIShop_Products::image($p, 'thumbnail') . '</a>';
            $h .= '<div class="ws-line__info"><a href="' . esc_url($p['url']) . '">' . esc_html($p['title']) . '</a>' . ($p['variation'] ? '<small>' . esc_html($p['variation']['label']) . '</small>' : '') . ( WIPIShop_Builder::flag('shop_cart', 'list', 'price', 1) ? '<small>' . esc_html(WIPIShop_Util::price($p['price'])) . '</small>' : '' ) . '</div>';
            $h .= '<div class="ws-qty" data-key="' . esc_attr($l['key']) . '"><button type="button" data-ws-cartstep="-1" aria-label="-">' . WIPIShop_Util::icon('minus', 14) . '</button><span>' . esc_html(WIPIShop_Util::digits((string) $l['qty'])) . '</span><button type="button" data-ws-cartstep="1" aria-label="+">' . WIPIShop_Util::icon('plus', 14) . '</button></div>';
            $h .= '<b class="ws-line__total">' . esc_html(WIPIShop_Util::price($l['total'])) . '</b>';
            $h .= '<button type="button" class="ws-x" data-ws-remove="' . esc_attr($l['key']) . '" aria-label="' . esc_attr(wipishop_t('حذف')) . '">' . WIPIShop_Util::icon('x', 16) . '</button></div>';
        }
        $h .= '</div><aside class="ws-card ws-cart__side wb-sec wb-sec--summary"><h3 class="ws-card__title">' . esc_html(WIPIShop_Builder::txt('shop_cart', 'summary', 'title', wipishop_t('خلاصهٔ سفارش'))) . '</h3><div data-ws-totals>' . self::totals_html($t) . '</div>';
        if (WIPIShop_Builder::flag('shop_cart', 'summary', 'coupon', 1) && WIPIShop_Extras::coupons_on()) {
            $h .= '<div class="ws-coupon"><input type="text" id="ws-coupon" placeholder="' . esc_attr(wipishop_t('کد تخفیف')) . '" value="' . esc_attr($t['coupon']) . '"><button type="button" class="ws-btn ws-btn--ghost" data-ws-coupon>' . esc_html(wipishop_t('اعمال')) . '</button></div>';
        }
        $h .= '<div class="ws-msg" id="ws-msg" role="alert" hidden></div>';
        $prob = WIPIShop_Extras::order_problem($t);
        if ('' !== $prob) {
            $h .= '<p class="ws-note ws-note--warn">' . esc_html($prob) . '</p><span class="ws-btn ws-btn--lg ws-btn--block ws-btn--off">' . esc_html(WIPIShop_Builder::txt('shop_cart', 'summary', 'btn_text', wipishop_t('ادامه و تسویه‌حساب'))) . '</span>';
        } else {
            $h .= '<a class="ws-btn ws-btn--lg ws-btn--block" href="' . esc_url(WIPIShop_Util::page_url('checkout')) . '">' . esc_html(WIPIShop_Builder::txt('shop_cart', 'summary', 'btn_text', wipishop_t('ادامه و تسویه‌حساب'))) . '</a>';
        }
        $cn = trim((string) WIPIShop_Builder::opt('shop_cart', 'summary', 'note', ''));
        if ('' !== $cn) {
            $h .= '<p class="ws-sumnote">' . esc_html($cn) . '</p>';
        }
        $h .= '</aside></div>';
        return $h;
    }

    public static function sc_cart(): string
    {
        WIPIShop_Assets::front();
        $wb = WIPIShop_WB::maybe('cart');
        if ('' !== $wb) {
            return $wb;
        }
        return '<div class="wipishop ws-wrap"' . WIPIShop_Builder::style_attr('shop_cart') . ' data-theme="' . self::theme() . '">' . WIPIShop_Extras::notice_html() . '<div id="ws-cart">' . self::cart_inner(WIPIShop_Cart::totals()) . '</div></div>';
    }

    public static function sc_cart_button(): string
    {
        WIPIShop_Assets::front();
        $t = WIPIShop_Cart::totals();
        return '<a class="wipishop ws-cartlink" href="' . esc_url(WIPIShop_Util::page_url('cart')) . '">' . WIPIShop_Util::icon('cart', 20) . '<i data-ws-count>' . esc_html(WIPIShop_Util::digits((string) $t['count'])) . '</i></a>';
    }

    public static function floating_cart(): void
    {
        if (is_admin() || ! WIPIShop_Settings::get('general', 'floating_cart', 1)) {
            return;
        }
        $pages = get_option('wipishop_pages', []);
        $pid   = is_page() ? get_queried_object_id() : 0;
        if ($pid && is_array($pages) && in_array($pid, array_map('intval', [ $pages['cart'] ?? 0, $pages['checkout'] ?? 0, $pages['login'] ?? 0 ]), true)) {
            return;
        }
        WIPIShop_Assets::front();
        $t = WIPIShop_Cart::totals();
        echo '<div class="wipishop ws-fab" data-theme="' . self::theme() . '"><button type="button" class="ws-fab__btn" data-ws-drawer aria-label="' . esc_attr(wipishop_t('سبد خرید')) . '">' . WIPIShop_Util::icon('cart', 22) . '<i data-ws-count>' . esc_html(WIPIShop_Util::digits((string) $t['count'])) . '</i></button>';
        echo '<div class="ws-drawer" hidden><div class="ws-drawer__shade" data-ws-drawer></div><div class="ws-drawer__panel"><div class="ws-drawer__head"><b>' . esc_html(wipishop_t('سبد خرید')) . '</b><button type="button" class="ws-x" data-ws-drawer aria-label="' . esc_attr(wipishop_t('بستن')) . '">' . WIPIShop_Util::icon('x', 18) . '</button></div><div id="ws-mini">' . WIPIShop_Cart::mini_html($t) . '</div></div></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
    }

    /* ---------------- Wishlist ---------------- */
}
