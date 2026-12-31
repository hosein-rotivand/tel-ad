<?php
/**
 * Theme Footer (Elementor Pro Theme Builder Compatible)
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'elementor_theme_do_location' ) || ! elementor_theme_do_location( 'footer' ) ) :
    $settings   = telad_get_settings();
    $brand_name = ! empty( $settings['brand_name'] ) ? $settings['brand_name'] : 'تل‌اد';
?>
<footer class="telad-site-footer">
    <div class="telad-container telad-footer-inner">
        <div class="telad-footer-brand">
            <img src="<?php echo esc_url( telad_get_logo_url() ); ?>" alt="<?php echo esc_attr( $brand_name ); ?>" width="28" height="28">
            <span><?php echo esc_html( $brand_name ); ?> — پلتفرم خودکار تبلیغات رسمی تلگرام</span>
        </div>
        <div class="telad-footer-copy">
            &copy; <?php echo esc_html( date_i18n( 'Y' ) ); ?> <?php echo esc_html( $brand_name ); ?> (telad.ir)
        </div>
    </div>
</footer>
<?php endif; ?>

<?php wp_footer(); ?>
</body>
</html>
