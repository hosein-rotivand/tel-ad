<?php
/**
 * Single Post Template (Elementor Pro Compatible)
 *
 * @package TelAd
 */

get_header();

if ( ! function_exists( 'elementor_theme_do_location' ) || ! elementor_theme_do_location( 'single' ) ) :
    while ( have_posts() ) :
        the_post();
        ?>
        <main id="primary" class="telad-site-main">
            <div class="telad-container telad-content-area">
                <article id="post-<?php the_ID(); ?>" <?php post_class( 'telad-article-card' ); ?>>
                    <h1 class="telad-page-title"><?php the_title(); ?></h1>
                    <div class="telad-page-content"><?php the_content(); ?></div>
                </article>
            </div>
        </main>
        <?php
    endwhile;
endif;

get_footer();
