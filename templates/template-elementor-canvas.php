<?php
/**
 * Template Name: تل‌اد — صفحه تمام‌عرض المنتور (Elementor Full Width)
 * Template Post Type: page, post
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
?>
<main id="primary" class="telad-elementor-fullwidth">
    <?php
    while ( have_posts() ) :
        the_post();
        the_content();
    endwhile;
    ?>
</main>
<?php
get_footer();
