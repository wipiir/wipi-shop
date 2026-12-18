<?php
/**
 * WIPI Shop — standalone full-screen template (login + app-style account page).
 * Renders only the shortcode, without the theme header/footer, so the full-screen
 * layout can never be squeezed by the theme's containers.
 */
defined('ABSPATH') || exit;

WIPIShop_Assets::front();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class('wipishop-standalone'); ?>>
<?php
if (function_exists('wp_body_open')) {
    wp_body_open();
}
if (have_posts()) {
    while (have_posts()) {
        the_post();
        echo do_shortcode((string) get_post_field('post_content', get_the_ID())); // phpcs:ignore WordPress.Security.EscapeOutput
    }
}
wp_footer();
?>
</body>
</html>
