<?php
/**
 * Main Index Template (Elementor Compatible)
 *
 * @package TelAd
 */

get_header();
?>
<main id="primary" class="telad-site-main">
    <div class="telad-container telad-content-area">
        <?php if ( have_posts() ) : ?>
            <?php while ( have_posts() ) : the_post(); ?>
                <article id="post-<?php the_ID(); ?>" <?php post_class( 'telad-article-card' ); ?>>
                    <h2 class="telad-article-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
                    <div class="telad-article-excerpt"><?php the_excerpt(); ?></div>
                </article>
            <?php endwhile; ?>
            <?php the_posts_pagination(); ?>
        <?php else : ?>
            <div class="telad-empty-box">
                <h2><?php esc_html_e( 'محتوایی یافت نشد', 'telad' ); ?></h2>
                <p><?php esc_html_e( 'صفحه اصلی و صفحات محتوایی را می‌توانید به سادگی با صفحه‌ساز المنتور طراحی کنید یا مستقیماً وارد پنل کاربری تل‌اد شوید.', 'telad' ); ?></p>
                <a href="<?php echo esc_url( telad_get_dashboard_url() ); ?>" class="telad-btn-primary"><?php esc_html_e( 'ورود به پنل کاربری تل‌اد', 'telad' ); ?></a>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php
get_footer();
