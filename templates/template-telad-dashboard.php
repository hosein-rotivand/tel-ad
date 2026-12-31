<?php
/**
 * Template Name: تل‌اد — پنل کاربری تمام‌صفحه (TelAd Dashboard App)
 * Template Post Type: page
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

telad_enqueue_dashboard_assets();
?><!doctype html>
<html <?php language_attributes(); ?> dir="rtl">
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <?php wp_head(); ?>
</head>
<body <?php body_class( 'telad-dashboard-body' ); ?>>
<?php wp_body_open(); ?>

<?php
$telad_initial_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
include TELAD_DIR . '/templates/partials/dashboard-app.php';
?>

<?php wp_footer(); ?>
</body>
</html>
