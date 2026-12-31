<?php
/**
 * Theme Header (Elementor Pro Theme Builder Compatible)
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?><!doctype html>
<html <?php language_attributes(); ?> dir="rtl">
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<?php
if ( ! function_exists( 'elementor_theme_do_location' ) || ! elementor_theme_do_location( 'header' ) ) :
    $dashboard_url = telad_get_dashboard_url();
    $settings      = telad_get_settings();
    $brand_name    = ! empty( $settings['brand_name'] ) ? $settings['brand_name'] : 'تل‌اد';
?>
<header class="telad-site-header">
    <div class="telad-container telad-header-inner">
        <a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="telad-brand-link">
            <img src="<?php echo esc_url( telad_get_logo_url() ); ?>" alt="<?php echo esc_attr( $brand_name ); ?>" class="telad-brand-img" width="38" height="38">
            <span class="telad-brand-name"><?php echo esc_html( $brand_name ); ?></span>
        </a>

        <nav class="telad-primary-nav" aria-label="<?php esc_attr_e( 'منوی اصلی', 'telad' ); ?>">
            <?php
            if ( has_nav_menu( 'primary' ) ) {
                wp_nav_menu( array(
                    'theme_location' => 'primary',
                    'container'      => false,
                    'menu_class'     => 'telad-nav-list',
                    'fallback_cb'    => false,
                ) );
            }
            ?>
        </nav>

        <div class="telad-header-actions">
            <a href="<?php echo esc_url( $dashboard_url ); ?>" class="telad-btn-primary">
                <?php echo is_user_logged_in() ? esc_html__( 'ورود به پنل کاربری', 'telad' ) : esc_html__( 'شروع ساخت تبلیغ', 'telad' ); ?>
            </a>
        </div>
    </div>
</header>
<?php endif; ?>
