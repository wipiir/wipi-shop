<?php
defined('ABSPATH') || exit;

final class WIPIShop_Products
{
    const CPT = 'wipishop_product';
    const TAX = 'wipishop_cat';
    const DIR = 'wipishop-protected';

    public static function init(): void
    {
        add_action('init', [ __CLASS__, 'register' ]);
        add_action('add_meta_boxes', [ __CLASS__, 'add_box' ]);
        add_action('save_post_' . self::CPT, [ __CLASS__, 'save' ], 10, 2);
        add_action('post_edit_form_tag', [ __CLASS__, 'form_tag' ]);
        add_filter('manage_' . self::CPT . '_posts_columns', [ __CLASS__, 'columns' ]);
        add_action('manage_' . self::CPT . '_posts_custom_column', [ __CLASS__, 'column' ], 10, 2);
        add_filter('term_link', [ __CLASS__, 'term_link' ], 10, 3);
    }

    public static function register(): void
    {
        $t = 'wipishop_t';
        register_post_type(self::CPT, [
            'labels'       => [
                'name'          => $t('محصولات'),
                'singular_name' => $t('محصول'),
                'add_new'       => $t('افزودن محصول'),
                'add_new_item'  => $t('افزودن محصول تازه'),
                'edit_item'     => $t('ویرایش محصول'),
                'all_items'     => $t('همهٔ محصولات'),
                'search_items'  => $t('جستجوی محصول'),
                'not_found'     => $t('محصولی پیدا نشد.'),
                'menu_name'     => $t('محصولات'),
            ],
            'public'       => true,
            'show_in_menu' => 'wipi-shop',
            'has_archive'  => false,
            'menu_icon'    => 'dashicons-cart',
            'supports'     => [ 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ],
            'rewrite'      => [ 'slug' => 'shop-product', 'with_front' => false ],
            'show_in_rest' => true,
        ]);
        register_taxonomy(self::TAX, self::CPT, [
            'labels'       => [
                'name'          => $t('دسته‌بندی محصولات'),
                'singular_name' => $t('دسته‌بندی'),
                'add_new_item'  => $t('افزودن دسته‌بندی'),
                'menu_name'     => $t('دسته‌بندی‌ها'),
            ],
            'hierarchical' => true,
            'public'       => true,
            'show_in_rest' => true,
            'show_admin_column' => true,
            'rewrite'      => [ 'slug' => 'shop-category', 'with_front' => false ],
        ]);
    }

    public static function term_link($url, $term, $taxonomy)
    {
        if (self::TAX === $taxonomy) {
            return add_query_arg('cat', $term->slug, WIPIShop_Util::page_url('shop'));
        }
        return $url;
    }

    /* ---------------- Meta box ---------------- */

    public static function form_tag($post): void
    {
        if ($post && self::CPT === $post->post_type) {
            echo ' enctype="multipart/form-data"';
        }
    }

    public static function add_box(): void
    {
        add_meta_box('wipishop_data', wipishop_t('اطلاعات محصول'), [ __CLASS__, 'box' ], self::CPT, 'normal', 'high');
        add_meta_box('wipishop_gallery', wipishop_t('گالری تصاویر'), [ __CLASS__, 'box_gallery' ], self::CPT, 'side');
    }

    private static function m(int $id, string $key, $d = '')
    {
        $v = get_post_meta($id, '_ws_' . $key, true);
        return '' === $v || null === $v ? $d : $v;
    }

    public static function box($post): void
    {
        $id   = (int) $post->ID;
        $mode = WIPIShop_Settings::mode();
        $type = self::type_of($id);
        $attrs = self::m($id, 'attrs', []);
        $attrs = is_array($attrs) ? $attrs : [];
        wp_nonce_field('wipishop_product', 'wipishop_product_nonce');
        echo '<div class="wsa-box">';

        if ('mixed' === $mode) {
            echo '<div class="wsa-row"><label>' . esc_html(wipishop_t('نوع محصول')) . '</label><div class="wsa-radios">';
            echo '<label><input type="radio" name="ws[type]" value="physical" ' . checked($type, 'physical', false) . '> ' . esc_html(wipishop_t('فیزیکی')) . '</label>';
            echo '<label><input type="radio" name="ws[type]" value="digital" ' . checked($type, 'digital', false) . '> ' . esc_html(wipishop_t('مجازی (دانلودی)')) . '</label>';
            echo '</div></div>';
        } else {
            echo '<input type="hidden" name="ws[type]" value="' . esc_attr($type) . '">';
            echo '<p class="wsa-note">' . esc_html('digital' === $mode ? wipishop_t('فروشگاه در حالت «فقط مجازی» است.') : wipishop_t('فروشگاه در حالت «فقط فیزیکی» است.')) . '</p>';
        }

        $ptype = 'variable' === self::m($id, 'ptype', 'simple') ? 'variable' : 'simple';
        echo '<div class="wsa-row"><label>' . esc_html(wipishop_t('نوع قیمت‌گذاری')) . '</label><div class="wsa-radios">';
        echo '<label><input type="radio" name="ws[ptype]" value="simple" ' . checked($ptype, 'simple', false) . '> ' . esc_html(wipishop_t('ساده')) . '</label>';
        echo '<label><input type="radio" name="ws[ptype]" value="variable" ' . checked($ptype, 'variable', false) . '> ' . esc_html(wipishop_t('متغیر (رنگ، سایز و …)')) . '</label>';
        echo '</div></div>';
        echo '<div class="wsa-grid">';
        self::inp('price', wipishop_t('قیمت'), self::m($id, 'price'), 'number');
        self::inp('sale', wipishop_t('قیمت با تخفیف'), self::m($id, 'sale'), 'number');
        self::inp('sku', wipishop_t('کد محصول (SKU)'), self::m($id, 'sku'), 'text');
        self::inp('badge', wipishop_t('برچسب روی کارت'), self::m($id, 'badge'), 'text');
        echo '</div>';

        echo '<div class="wsa-grid" data-ws-show="physical">';
        self::inp('weight', wipishop_t('وزن (گرم)'), self::m($id, 'weight'), 'number');
        echo '</div>';

        echo '<div class="wsa-grid">';
        echo '<div class="wsa-row"><label>' . esc_html(wipishop_t('مدیریت موجودی')) . '</label><label class="wsa-sw"><input type="checkbox" name="ws[manage]" value="1" ' . checked((int) self::m($id, 'manage', 0), 1, false) . '> ' . esc_html(wipishop_t('فعال')) . '</label></div>';
        self::inp('stock', wipishop_t('تعداد موجودی'), self::m($id, 'stock', 0), 'number');
        echo '<div class="wsa-row"><label>' . esc_html(wipishop_t('فروش تکی')) . '</label><label class="wsa-sw"><input type="checkbox" name="ws[single]" value="1" ' . checked((int) self::m($id, 'single', 0), 1, false) . '> ' . esc_html(wipishop_t('فقط یک عدد در هر سفارش')) . '</label></div>';
        echo '</div>';

        echo '<div class="wsa-row"><label>' . esc_html(wipishop_t('مالیات')) . '</label><label class="wsa-sw"><input type="checkbox" name="ws[notax]" value="1" ' . checked((int) self::m($id, 'notax', 0), 1, false) . '> ' . esc_html(wipishop_t('معاف از مالیات')) . '</label></div>';
        self::variable_box($id);

        echo '<div class="wsa-digital" data-ws-show="digital"><h4>' . esc_html(wipishop_t('فایل دانلودی')) . '</h4>';
        $fname = (string) self::m($id, 'file_name');
        if (self::m($id, 'file_path')) {
            echo '<p class="wsa-note">' . esc_html(sprintf(wipishop_t('فایل ذخیره‌شده: %s'), $fname)) . '</p>';
        }
        echo '<div class="wsa-row"><label>' . esc_html(wipishop_t('بارگذاری فایل (پوشهٔ محافظت‌شده)')) . '</label><input type="file" name="ws_file_upload"></div>';
        echo '<div class="wsa-row"><label>' . esc_html(wipishop_t('یا نشانی فایل خارجی')) . '</label><input type="url" class="widefat" name="ws[file_url]" value="' . esc_attr((string) self::m($id, 'file_url')) . '" placeholder="https://"></div>';
        echo '<div class="wsa-grid">';
        self::inp('dl_limit', wipishop_t('سقف دانلود (۰ = پیش‌فرض)'), self::m($id, 'dl_limit', 0), 'number');
        echo '</div></div>';

        echo '<h4>' . esc_html(wipishop_t('ویژگی‌ها و مشخصات')) . '</h4><div class="wsa-attrs" id="wsa-attrs">';
        foreach ($attrs as $i => $a) {
            echo '<div class="wsa-attr"><input type="text" name="ws[attrs][' . (int) $i . '][name]" value="' . esc_attr((string) ($a['name'] ?? '')) . '" placeholder="' . esc_attr(wipishop_t('ویژگی')) . '"><input type="text" name="ws[attrs][' . (int) $i . '][value]" value="' . esc_attr((string) ($a['value'] ?? '')) . '" placeholder="' . esc_attr(wipishop_t('مقدار')) . '"><button type="button" class="button wsa-rm">&times;</button></div>';
        }
        echo '</div><p><button type="button" class="button" id="wsa-add-attr">' . esc_html(wipishop_t('افزودن ویژگی')) . '</button></p>';
        echo '</div>';
        echo '<script>window.WIPISHOP_MODE=' . wp_json_encode($mode) . ';</script>';
    }

    private static function var_row(string $i, array $row): string
    {
        $attrs = isset($row['attrs']) && is_array($row['attrs']) ? $row['attrs'] : [];
        $n     = 'ws[vars][' . $i . ']';
        $label = implode(' / ', array_filter(array_values($attrs), 'strlen'));
        $h     = '<tr class="wsa-vrow" data-key="' . esc_attr(wp_json_encode($attrs, JSON_UNESCAPED_UNICODE)) . '"><td><b>' . esc_html($label) . '</b><input type="hidden" name="' . $n . '[id]" value="' . (int) ($row['id'] ?? 0) . '">';
        foreach ($attrs as $k => $v) {
            $h .= '<input type="hidden" name="' . $n . '[attrs][' . esc_attr((string) $k) . ']" value="' . esc_attr((string) $v) . '">';
        }
        $h .= '</td><td><input type="number" step="any" min="0" name="' . $n . '[price]" value="' . esc_attr((string) ($row['price'] ?? '')) . '"></td>';
        $h .= '<td><input type="number" step="any" min="0" name="' . $n . '[sale]" value="' . esc_attr((string) ($row['sale'] ?? '')) . '"></td>';
        $h .= '<td><input type="text" name="' . $n . '[sku]" value="' . esc_attr((string) ($row['sku'] ?? '')) . '"></td>';
        $h .= '<td><label><input type="checkbox" name="' . $n . '[manage]" value="1"' . checked((int) ($row['manage'] ?? 0), 1, false) . '></label> <input type="number" min="0" class="small-text" name="' . $n . '[stock]" value="' . esc_attr((string) ($row['stock'] ?? 0)) . '"></td>';
        return $h . '<td><label><input type="checkbox" name="' . $n . '[_delete]" value="1"> ' . esc_html(wipishop_t('حذف')) . '</label></td></tr>';
    }

    private static function variable_box(int $id): void
    {
        $vattrs = self::m($id, 'vattrs', []);
        $vars   = self::m($id, 'vars', []);
        $vattrs = is_array($vattrs) ? $vattrs : [];
        $vars   = is_array($vars) ? $vars : [];
        echo '<div class="wsa-variable" data-ws-ptype="variable"><h4>' . esc_html(wipishop_t('ویژگی‌های متغیر')) . '</h4>';
        echo '<p class="description">' . esc_html(wipishop_t('مثال: ویژگی «رنگ» با گزینه‌های قرمز و آبی. سپس «ساخت ترکیب‌ها» را بزنید و برای هر ترکیب قیمت و موجودی بدهید. قیمت خالی یعنی قیمت اصلی محصول.')) . '</p>';
        echo '<div id="wsa-vattrs">';
        foreach ($vattrs as $i => $a) {
            $type = in_array((string) ($a['type'] ?? 'auto'), [ 'auto', 'select', 'color' ], true) ? (string) $a['type'] : 'auto';
            $nm   = 'ws[vattrs][' . (int) $i . ']';
            echo '<div class="wsa-vattr" data-i="' . (int) $i . '" data-colors="' . esc_attr((string) wp_json_encode((object) (is_array($a['colors'] ?? null) ? $a['colors'] : []))) . '">';
            echo '<div class="wsa-vattr__head"><input type="text" name="' . esc_attr($nm) . '[name]" value="' . esc_attr((string) ($a['name'] ?? '')) . '" placeholder="' . esc_attr(wipishop_t('نام ویژگی')) . '">';
            echo '<select class="wsa-vtype" name="' . esc_attr($nm) . '[type]">';
            foreach ([ 'auto' => wipishop_t('نمایش: خودکار'), 'select' => wipishop_t('نمایش: لیست کشویی'), 'color' => wipishop_t('نمایش: دایره‌های رنگ') ] as $k => $lab) {
                echo '<option value="' . esc_attr($k) . '"' . selected($type, $k, false) . '>' . esc_html($lab) . '</option>';
            }
            echo '</select></div>';
            echo '<textarea name="' . esc_attr($nm) . '[options]" rows="2" placeholder="' . esc_attr(wipishop_t('گزینه‌ها؛ هر کدام در یک خط')) . '">' . esc_textarea(implode("\n", (array) ($a['options'] ?? []))) . '</textarea>';
            echo '<button type="button" class="button wsa-rm-vattr">&times;</button><div class="wsa-swatches"></div></div>';
        }
        echo '</div><p><button type="button" class="button" id="wsa-add-vattr">' . esc_html(wipishop_t('افزودن ویژگی متغیر')) . '</button> <button type="button" class="button button-primary" id="wsa-gen">' . esc_html(wipishop_t('ساخت ترکیب‌ها')) . '</button></p>';
        echo '<div class="wsa-tablewrap"><table class="widefat"><thead><tr><th>' . esc_html(wipishop_t('ترکیب')) . '</th><th>' . esc_html(wipishop_t('قیمت')) . '</th><th>' . esc_html(wipishop_t('قیمت با تخفیف')) . '</th><th>SKU</th><th>' . esc_html(wipishop_t('موجودی')) . '</th><th></th></tr></thead><tbody id="wsa-vars">';
        foreach ($vars as $i => $row) {
            echo self::var_row((string) $i, (array) $row); // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</tbody></table></div></div>';
    }

    private static function inp(string $key, string $label, $val, string $type): void
    {
        echo '<div class="wsa-row"><label>' . esc_html($label) . '</label><input type="' . esc_attr($type) . '" name="ws[' . esc_attr($key) . ']" value="' . esc_attr((string) $val) . '" class="widefat"' . ('number' === $type ? ' min="0" step="any"' : '') . '></div>';
    }

    public static function box_gallery($post): void
    {
        $ids = array_filter(array_map('intval', explode(',', (string) self::m((int) $post->ID, 'gallery'))));
        echo '<div class="wsa-gal" id="wsa-gal">';
        foreach ($ids as $i) {
            echo '<span class="wsa-gi" data-id="' . (int) $i . '">' . wp_get_attachment_image($i, [ 70, 70 ]) . '<b>&times;</b></span>';
        }
        echo '</div><input type="hidden" name="ws[gallery]" id="wsa-gal-input" value="' . esc_attr(implode(',', $ids)) . '">';
        echo '<p><button type="button" class="button" id="wsa-gal-add">' . esc_html(wipishop_t('افزودن تصویر')) . '</button></p>';
    }

    public static function save($post_id, $post): void
    {
        if (! isset($_POST['wipishop_product_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wipishop_product_nonce'])), 'wipishop_product')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (! current_user_can('edit_post', $post_id)) {
            return;
        }
        $in = isset($_POST['ws']) && is_array($_POST['ws']) ? wp_unslash($_POST['ws']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $num = static function ($v) {
            $v = WIPIShop_Util::ascii_digits((string) $v);
            return is_numeric($v) && (float) $v >= 0 ? (string) (0 + $v) : '';
        };
        $mode = WIPIShop_Settings::mode();
        $type = 'digital' === $mode ? 'digital' : ('physical' === $mode ? 'physical' : (($in['type'] ?? '') === 'digital' ? 'digital' : 'physical'));
        update_post_meta($post_id, '_ws_type', $type);
        update_post_meta($post_id, '_ws_ptype', ($in['ptype'] ?? '') === 'variable' ? 'variable' : 'simple');
        update_post_meta($post_id, '_ws_notax', ! empty($in['notax']) ? 1 : 0);
        self::save_variations($post_id, $in, $num);
        update_post_meta($post_id, '_ws_price', $num($in['price'] ?? ''));
        update_post_meta($post_id, '_ws_sale', $num($in['sale'] ?? ''));
        update_post_meta($post_id, '_ws_sku', sanitize_text_field((string) ($in['sku'] ?? '')));
        update_post_meta($post_id, '_ws_badge', sanitize_text_field((string) ($in['badge'] ?? '')));
        update_post_meta($post_id, '_ws_weight', $num($in['weight'] ?? ''));
        update_post_meta($post_id, '_ws_manage', ! empty($in['manage']) ? 1 : 0);
        update_post_meta($post_id, '_ws_stock', (int) $num($in['stock'] ?? 0));
        update_post_meta($post_id, '_ws_single', ! empty($in['single']) ? 1 : 0);
        update_post_meta($post_id, '_ws_dl_limit', (int) $num($in['dl_limit'] ?? 0));
        update_post_meta($post_id, '_ws_file_url', esc_url_raw((string) ($in['file_url'] ?? '')));
        $gal = array_filter(array_map('intval', explode(',', (string) ($in['gallery'] ?? ''))));
        update_post_meta($post_id, '_ws_gallery', implode(',', $gal));

        $attrs = [];
        if (! empty($in['attrs']) && is_array($in['attrs'])) {
            foreach ($in['attrs'] as $a) {
                $n = sanitize_text_field((string) ($a['name'] ?? ''));
                $v = sanitize_text_field((string) ($a['value'] ?? ''));
                if ('' !== $n && '' !== $v) {
                    $attrs[] = [ 'name' => $n, 'value' => $v ];
                }
            }
        }
        update_post_meta($post_id, '_ws_attrs', $attrs);

        if ('digital' === $type && ! empty($_FILES['ws_file_upload']['name'])) {
            self::store_upload($post_id);
        }
    }


    /* ---------------- Colour swatches for variable products ---------------- */

    /** Normalise a colour label so "آبی تیره", "آبی‌تیره" and "Dark Blue" compare equal. */
    public static function color_key(string $s): string
    {
        $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
        $s = str_replace([ 'ي', 'ك', 'ە' ], [ 'ی', 'ک', 'ه' ], $s);
        return (string) preg_replace('/[\x{200C}\x{200B}\s_\-]+/u', '', $s);
    }

    /** Built-in colour names (Persian + English) => hex, keyed by color_key(). Extend with the wipishop_color_map filter. */
    public static function color_map(): array
    {
        $raw = [
            'مشکی' => '#1B1B1B', 'سیاه' => '#1B1B1B', 'black' => '#1B1B1B',
            'سفید' => '#FFFFFF', 'white' => '#FFFFFF',
            'قرمز' => '#D32F2F', 'red' => '#D32F2F',
            'زرشکی' => '#7B1E3A', 'burgundy' => '#7B1E3A', 'maroon' => '#7B1E3A',
            'آبی' => '#1E5FD8', 'blue' => '#1E5FD8',
            'آبیتیره' => '#173A8C', 'darkblue' => '#173A8C',
            'سرمهای' => '#1F2A5A', 'navy' => '#1F2A5A',
            'آبیروشن' => '#64B5F6', 'lightblue' => '#64B5F6', 'آسمانی' => '#64B5F6', 'skyblue' => '#64B5F6',
            'فیروزهای' => '#20B2AA', 'turquoise' => '#20B2AA', 'teal' => '#13877F', 'cyan' => '#18C2D8',
            'سبز' => '#2E9E57', 'green' => '#2E9E57',
            'سبزتیره' => '#1B5E3A', 'darkgreen' => '#1B5E3A',
            'سبزروشن' => '#8BD17C', 'lightgreen' => '#8BD17C',
            'یشمی' => '#2F8F83', 'jade' => '#2F8F83',
            'زیتونی' => '#7A7A2C', 'olive' => '#7A7A2C',
            'لیمویی' => '#D4E157', 'lime' => '#C6DC3B',
            'زرد' => '#F6C90E', 'yellow' => '#F6C90E',
            'نارنجی' => '#F28C28', 'orange' => '#F28C28',
            'بنفش' => '#7B3FA0', 'purple' => '#7B3FA0', 'violet' => '#7B3FA0',
            'یاسی' => '#B39DDB', 'lavender' => '#B39DDB', 'lilac' => '#B39DDB',
            'صورتی' => '#EC6FA3', 'pink' => '#EC6FA3',
            'سرخابی' => '#D81B7A', 'magenta' => '#D81B7A', 'fuchsia' => '#D81B7A',
            'قهوهای' => '#7A4B2A', 'brown' => '#7A4B2A',
            'شکلاتی' => '#4E2E1E', 'chocolate' => '#4E2E1E',
            'خاکستری' => '#8A8D91', 'طوسی' => '#8A8D91', 'gray' => '#8A8D91', 'grey' => '#8A8D91',
            'طوسیتیره' => '#52555A', 'darkgray' => '#52555A', 'darkgrey' => '#52555A', 'زغالی' => '#36393D', 'charcoal' => '#36393D',
            'نقرهای' => '#C0C4C8', 'silver' => '#C0C4C8',
            'طلایی' => '#C9A227', 'gold' => '#C9A227',
            'مسی' => '#B87333', 'copper' => '#B87333', 'برنزی' => '#A9743A', 'bronze' => '#A9743A',
            'بژ' => '#D9C3A0', 'beige' => '#D9C3A0',
            'کرم' => '#F1E6CC', 'کرمی' => '#F1E6CC', 'cream' => '#F1E6CC', 'ivory' => '#F4EFDF',
            'استخوانی' => '#EDE6D3',
        ];
        $map = [];
        foreach ($raw as $k => $v) {
            $map[ self::color_key((string) $k) ] = $v;
        }
        $map = apply_filters('wipishop_color_map', $map);
        return is_array($map) ? $map : [];
    }

    public static function color_of(string $label): string
    {
        $map = self::color_map();
        $k   = self::color_key($label);
        return $map[ $k ] ?? '';
    }

    /** Should this variation attribute be shown as colour swatches? type: auto | select | color */
    public static function attr_is_color(array $a): bool
    {
        $type = (string) ($a['type'] ?? 'auto');
        if ('color' === $type) {
            return true;
        }
        if ('select' === $type) {
            return false;
        }
        $name = self::color_key((string) ($a['name'] ?? ''));
        if (preg_match('/رنگ|colou?r/u', $name)) {
            return true;
        }
        $opts = (array) ($a['options'] ?? []);
        if (! $opts) {
            return false;
        }
        foreach ($opts as $o) {
            if ('' === self::color_of((string) $o)) {
                return false;
            }
        }
        return true;
    }

    /** option => hex for a colour attribute (saved choice first, then auto-detected, then neutral grey). */
    public static function attr_swatches(array $a): array
    {
        $saved = is_array($a['colors'] ?? null) ? $a['colors'] : [];
        $out   = [];
        foreach ((array) ($a['options'] ?? []) as $o) {
            $o = (string) $o;
            $c = isset($saved[ $o ]) ? (string) sanitize_hex_color((string) $saved[ $o ]) : '';
            if ('' === $c) {
                $c = self::color_of($o);
            }
            $out[ $o ] = '' !== $c ? $c : '#CBCBCB';
        }
        return $out;
    }

    private static function split_options(string $raw): array
    {
        $parts = preg_split('/[\r\n,،]+/u', $raw) ?: [];
        $out   = [];
        foreach ($parts as $x) {
            $x = trim(sanitize_text_field($x));
            if ('' !== $x && ! in_array($x, $out, true)) {
                $out[] = $x;
            }
        }
        return $out;
    }

    private static function save_variations(int $post_id, array $in, callable $num): void
    {
        $attrs = [];
        $names = [];
        if (! empty($in['vattrs']) && is_array($in['vattrs'])) {
            foreach ($in['vattrs'] as $a) {
                $n   = sanitize_text_field((string) ($a['name'] ?? ''));
                $opt = self::split_options((string) ($a['options'] ?? ''));
                if ('' !== $n && $opt && ! in_array($n, $names, true)) {
                    $type = in_array((string) ($a['type'] ?? 'auto'), [ 'auto', 'select', 'color' ], true) ? (string) $a['type'] : 'auto';
                    $row  = [ 'name' => $n, 'options' => $opt ];
                    if ('auto' !== $type) {
                        $row['type'] = $type;
                    }
                    $colors = [];
                    foreach ((array) ($a['sw'] ?? []) as $sw) {
                        $lab = sanitize_text_field((string) ($sw['label'] ?? ''));
                        $hex = sanitize_hex_color((string) ($sw['color'] ?? ''));
                        if ('' !== $lab && $hex && in_array($lab, $opt, true)) {
                            $colors[ $lab ] = $hex;
                        }
                    }
                    if ($colors) {
                        $row['colors'] = $colors;
                    }
                    $attrs[] = $row;
                    $names[] = $n;
                }
            }
        }
        update_post_meta($post_id, '_ws_vattrs', $attrs);

        $next = max(1, (int) get_post_meta($post_id, '_ws_vnext', true));
        $vars = [];
        if (! empty($in['vars']) && is_array($in['vars'])) {
            foreach ($in['vars'] as $r) {
                if (! is_array($r) || ! empty($r['_delete'])) {
                    continue;
                }
                $clean = [];
                foreach ((array) ($r['attrs'] ?? []) as $k => $v) {
                    $k = sanitize_text_field((string) $k);
                    $v = sanitize_text_field((string) $v);
                    if (in_array($k, $names, true)) {
                        $clean[ $k ] = $v;
                    }
                }
                if (! $clean) {
                    continue;
                }
                $vid = (int) ($r['id'] ?? 0);
                if ($vid <= 0) {
                    $vid = $next++;
                } elseif ($vid >= $next) {
                    $next = $vid + 1;
                }
                $vars[] = [
                    'id'     => $vid,
                    'attrs'  => $clean,
                    'price'  => $num($r['price'] ?? ''),
                    'sale'   => $num($r['sale'] ?? ''),
                    'sku'    => sanitize_text_field((string) ($r['sku'] ?? '')),
                    'manage' => ! empty($r['manage']) ? 1 : 0,
                    'stock'  => (int) $num($r['stock'] ?? 0),
                ];
            }
        }
        update_post_meta($post_id, '_ws_vars', $vars);
        update_post_meta($post_id, '_ws_vnext', $next);
    }

    private static function store_upload(int $post_id): void
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $filter = static function ($d) {
            $d['subdir'] = '/' . WIPIShop_Products::DIR;
            $d['path']   = $d['basedir'] . $d['subdir'];
            $d['url']    = $d['baseurl'] . $d['subdir'];
            return $d;
        };
        self::protect_dir();
        add_filter('upload_dir', $filter);
        $res = wp_handle_upload($_FILES['ws_file_upload'], [ // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            'test_form'                => false,
            'unique_filename_callback' => static function ($dir, $name, $ext) {
                return wp_generate_password(14, false) . '-' . sanitize_file_name($name);
            },
        ]);
        remove_filter('upload_dir', $filter);
        if (is_array($res) && ! empty($res['file'])) {
            $up   = wp_upload_dir();
            $rel  = ltrim(str_replace(wp_normalize_path($up['basedir']), '', wp_normalize_path($res['file'])), '/');
            $orig = isset($_FILES['ws_file_upload']['name']) ? sanitize_file_name(wp_unslash($_FILES['ws_file_upload']['name'])) : basename($res['file']); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            update_post_meta($post_id, '_ws_file_path', $rel);
            update_post_meta($post_id, '_ws_file_name', $orig);
        }
    }

    public static function protect_dir(): void
    {
        $up  = wp_upload_dir();
        $dir = trailingslashit($up['basedir']) . self::DIR;
        if (! is_dir($dir)) {
            wp_mkdir_p($dir);
        }
        $ht = $dir . '/.htaccess';
        if (! file_exists($ht)) {
            file_put_contents($ht, "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions
        }
        $ix = $dir . '/index.php';
        if (! file_exists($ix)) {
            file_put_contents($ix, "<?php\n// Silence is golden.\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions
        }
    }

    /* ---------------- Admin list columns ---------------- */

    public static function columns($cols): array
    {
        $out = [];
        foreach ($cols as $k => $v) {
            $out[ $k ] = $v;
            if ('title' === $k) {
                $out['ws_price'] = wipishop_t('قیمت');
                $out['ws_type']  = wipishop_t('نوع');
                $out['ws_stock'] = wipishop_t('موجودی');
            }
        }
        return $out;
    }

    public static function column($col, $id): void
    {
        $p = self::get((int) $id);
        if (! $p) {
            return;
        }
        if ('ws_price' === $col) {
            if ($p['is_variable'] && $p['price'] !== $p['price_max']) {
                echo esc_html(WIPIShop_Util::price($p['price']) . ' – ' . WIPIShop_Util::price($p['price_max']));
                return;
            }
            echo wp_kses_post($p['on_sale'] ? '<del>' . esc_html(WIPIShop_Util::price($p['regular'])) . '</del> ' . WIPIShop_Util::price_html($p['price']) : WIPIShop_Util::price_html($p['price']));
        } elseif ('ws_type' === $col) {
            echo esc_html('digital' === $p['type'] ? wipishop_t('مجازی') : wipishop_t('فیزیکی'));
        } elseif ('ws_stock' === $col) {
            echo esc_html($p['manage'] ? WIPIShop_Util::digits((string) $p['stock']) : '—');
        }
    }

    /* ---------------- Data helpers ---------------- */

    public static function type_of(int $id): string
    {
        $mode = WIPIShop_Settings::mode();
        if ('digital' === $mode || 'physical' === $mode) {
            return $mode;
        }
        return 'digital' === get_post_meta($id, '_ws_type', true) ? 'digital' : 'physical';
    }

    /** Normalised product array or null. */
    public static function get(int $id, int $vid = 0): ?array
    {
        $post = get_post($id);
        if (! $post || self::CPT !== $post->post_type) {
            return null;
        }
        $regular = (float) self::m($id, 'price', 0);
        $sale    = (float) self::m($id, 'sale', 0);
        $on_sale = $sale > 0 && $sale < $regular;
        $manage  = (int) self::m($id, 'manage', 0);
        $stock   = (int) self::m($id, 'stock', 0);
        $gal     = array_filter(array_map('intval', explode(',', (string) self::m($id, 'gallery'))));
        $thumb   = (int) get_post_thumbnail_id($id);
        if ($thumb) {
            array_unshift($gal, $thumb);
        }
        $p = [
            'id'       => $id,
            'key'      => (string) $id,
            'title'    => get_the_title($id),
            'url'      => get_permalink($id),
            'status'   => $post->post_status,
            'type'     => self::type_of($id),
            'regular'  => $regular,
            'sale'     => $sale,
            'on_sale'  => $on_sale,
            'price'    => $on_sale ? $sale : $regular,
            'sku'      => (string) self::m($id, 'sku'),
            'badge'    => (string) self::m($id, 'badge'),
            'weight'   => (float) self::m($id, 'weight', 0),
            'manage'   => $manage,
            'stock'    => $stock,
            'in_stock' => ! $manage || $stock > 0,
            'single'   => (int) self::m($id, 'single', 0),
            'dl_limit' => (int) self::m($id, 'dl_limit', 0),
            'attrs'    => (array) self::m($id, 'attrs', []),
            'gallery'  => array_values(array_unique($gal)),
            'thumb'    => $thumb,
            'ptype'    => 'variable' === self::m($id, 'ptype', 'simple') ? 'variable' : 'simple',
            'is_variable' => false,
            'variation'   => null,
            'vattrs'      => [],
            'vars'        => [],
            'price_max'   => $on_sale ? $sale : $regular,
            'taxable'     => ! (int) self::m($id, 'notax', 0),
            'rating'      => (float) self::m($id, 'rating_avg', 0),
            'rating_count' => (int) self::m($id, 'rating_count', 0),
        ];
        if ('variable' === $p['ptype']) {
            return self::apply_variations($p, $vid);
        }
        return $p;
    }

    /** Normalised variation rows with their effective prices and stock. */
    public static function variations(array $p): array
    {
        $rows = get_post_meta((int) $p['id'], '_ws_vars', true);
        $out  = [];
        foreach ((array) $rows as $r) {
            if (! is_array($r) || empty($r['id'])) {
                continue;
            }
            $reg  = isset($r['price']) && '' !== $r['price'] && is_numeric($r['price']) ? (float) $r['price'] : (float) $p['regular'];
            $sale = isset($r['sale']) && '' !== $r['sale'] && is_numeric($r['sale']) ? (float) $r['sale'] : 0.0;
            $on   = $sale > 0 && $sale < $reg;
            $own  = ! empty($r['manage']);
            $mng  = $own ? 1 : (int) $p['manage'];
            $stk  = $own ? (int) ($r['stock'] ?? 0) : (int) $p['stock'];
            $attrs = (array) ($r['attrs'] ?? []);
            $out[] = [
                'id'       => (int) $r['id'],
                'attrs'    => $attrs,
                'label'    => implode(' / ', array_filter(array_values($attrs), 'strlen')),
                'regular'  => $reg,
                'sale'     => $sale,
                'on_sale'  => $on,
                'price'    => $on ? $sale : $reg,
                'sku'      => '' !== (string) ($r['sku'] ?? '') ? (string) $r['sku'] : (string) $p['sku'],
                'manage'   => $mng,
                'own'      => $own,
                'stock'    => $stk,
                'in_stock' => ! $mng || $stk > 0,
            ];
        }
        return $out;
    }

    private static function apply_variations(array $p, int $vid): ?array
    {
        $vars = self::variations($p);
        $p['is_variable'] = true;
        $p['vattrs']      = array_values((array) get_post_meta((int) $p['id'], '_ws_vattrs', true));
        $p['vars']        = $vars;
        if ($vid > 0) {
            foreach ($vars as $v) {
                if ($v['id'] === $vid) {
                    $p['variation'] = [ 'id' => $vid, 'label' => $v['label'], 'attrs' => $v['attrs'] ];
                    foreach ([ 'regular', 'sale', 'on_sale', 'price', 'sku', 'manage', 'stock', 'in_stock' ] as $k) {
                        $p[ $k ] = $v[ $k ];
                    }
                    $p['price_max'] = $v['price'];
                    $p['key']       = $p['id'] . '-' . $vid;
                    return $p;
                }
            }
            return null;
        }
        $avail = array_values(array_filter($vars, static function ($v) {
            return $v['in_stock'];
        }));
        $use    = $avail ? $avail : $vars;
        $prices = array_column($use, 'price');
        $p['price']     = $prices ? min($prices) : 0.0;
        $p['price_max'] = $prices ? max($prices) : 0.0;
        $p['regular']   = $p['price'];
        $p['sale']      = 0.0;
        $p['on_sale']   = false;
        $p['in_stock']  = (bool) $avail;
        return $p;
    }

    /** Add (or subtract) stock for a product or one of its variations. */
    public static function adjust_stock(int $pid, int $vid, int $delta): void
    {
        if ($vid > 0 && 'variable' === get_post_meta($pid, '_ws_ptype', true)) {
            $rows = get_post_meta($pid, '_ws_vars', true);
            if (is_array($rows)) {
                foreach ($rows as $i => $r) {
                    if ((int) ($r['id'] ?? 0) === $vid && ! empty($r['manage'])) {
                        $rows[ $i ]['stock'] = max(0, (int) ($r['stock'] ?? 0) + $delta);
                        update_post_meta($pid, '_ws_vars', $rows);
                        return;
                    }
                }
            }
        }
        if ((int) get_post_meta($pid, '_ws_manage', true)) {
            global $wpdb;
            // One atomic UPDATE so concurrent orders cannot overwrite each other's stock change.
            $n = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value = GREATEST(0, CAST(meta_value AS SIGNED) + %d) WHERE post_id = %d AND meta_key = '_ws_stock'", $delta, $pid)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            if (! $n) {
                update_post_meta($pid, '_ws_stock', max(0, (int) get_post_meta($pid, '_ws_stock', true) + $delta));
            }
            wp_cache_delete($pid, 'post_meta');
        }
    }

    public static function purchasable(?array $p): bool
    {
        return $p && 'publish' === $p['status'] && $p['price'] >= 0 && $p['in_stock'] && $p['regular'] > 0 && ( ! $p['is_variable'] || ! empty($p['variation']) );
    }

    public static function max_qty(array $p): int
    {
        if ($p['single']) {
            return 1;
        }
        $max = $p['manage'] ? max(0, (int) $p['stock']) : 99;
        $cap = (int) WIPIShop_Settings::get('cart', 'max_qty', 0);
        return $cap > 0 ? min($max, $cap) : $max;
    }

    public static function image(array $p, string $size = 'woocommerce_thumbnail'): string
    {
        $size = has_image_size($size) ? $size : 'medium';
        if ($p['thumb']) {
            return wp_get_attachment_image($p['thumb'], $size, false, [ 'loading' => 'lazy', 'alt' => esc_attr($p['title']) ]);
        }
        return '<span class="ws-noimg">' . WIPIShop_Util::icon('bag', 36) . '</span>';
    }
}
