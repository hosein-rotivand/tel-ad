<?php
/**
 * Page Template (100% Elementor Compatible)
 *
 * @package TelAd
 */

get_header();

while ( have_posts() ) :
    the_post();

    $is_elementor = false;
    if ( class_exists( '\Elementor\Plugin' ) ) {
        $doc = \Elementor\Plugin::$instance->documents->get( get_the_ID() );
        if ( $doc && $doc->is_built_with_elementor() ) {
            $is_elementor = true;
        }
    }

    if ( $is_elementor ) :
        echo '<main id="primary" class="telad-elementor-main">';
        the_content();
        echo '</main>';
    else :
        ?>
        <main id="primary" class="telad-site-main">
            <div class="telad-container telad-content-area">
                <article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
                    <?php if ( ! telad_is_dashboard_view() ) : ?>
                        <h1 class="telad-page-title"><?php the_title(); ?></h1>
                    <?php endif; ?>
                    <div class="telad-page-content"><?php the_content(); ?></div>
                </article>
            </div>
        </main>
        <?php
    endif;
endwhile;

get_footer();
