<?php
/**
 * TelAd WordPress Theme — Main Bootstrap (v1.0.0)
 *
 * @package TelAd
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'TELAD_VERSION', '1.0.0' );
define( 'TELAD_DIR', get_template_directory() );
define( 'TELAD_URI', get_template_directory_uri() );

/**
 * Load modular theme components.
 */
require_once TELAD_DIR . '/inc/helpers.php';
require_once TELAD_DIR . '/inc/database.php';
require_once TELAD_DIR . '/inc/telegram-ads-api.php';
require_once TELAD_DIR . '/inc/payments.php';
require_once TELAD_DIR . '/inc/tickets.php';
require_once TELAD_DIR . '/inc/ai-engine.php';
require_once TELAD_DIR . '/inc/rest-api.php';
require_once TELAD_DIR . '/inc/admin-panel.php';
require_once TELAD_DIR . '/inc/elementor-support.php';

/**
 * Theme Setup.
 */
function telad_theme_setup() {
    load_theme_textdomain( 'telad', TELAD_DIR . '/languages' );

    add_theme_support( 'title-tag' );
    add_theme_support( 'post-thumbnails' );
    add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
    add_theme_support( 'align-wide' );
    add_theme_support( 'responsive-embeds' );
    add_theme_support( 'custom-logo', array(
        'height'      => 120,
        'width'       => 120,
        'flex-height' => true,
        'flex-width'  => true,
    ) );

    register_nav_menus( array(
        'primary' => __( 'منوی اصلی (هدر)', 'telad' ),
        'footer'  => __( 'منوی فوتر', 'telad' ),
    ) );
}
add_action( 'after_setup_theme', 'telad_theme_setup' );

/**
 * Create database tables, default options, and the /panel/ page upon theme activation.
 */
function telad_on_theme_activation() {
    telad_install_tables();
    telad_seed_default_options();
    telad_maybe_create_dashboard_page();
    flush_rewrite_rules();
}
add_action( 'after_switch_theme', 'telad_on_theme_activation' );

/**
 * Also ensure tables & default options exist if theme was upgraded or copied directly.
 */
function telad_ensure_installed() {
    if ( get_option( 'telad_db_version' ) !== TELAD_DB_VERSION ) {
        telad_install_tables();
        telad_seed_default_options();
        telad_maybe_create_dashboard_page();
        update_option( 'telad_db_version', TELAD_DB_VERSION );
    }
}
add_action( 'init', 'telad_ensure_installed' );

/**
 * Auto-create the User Dashboard page (/panel/) using the dedicated template if it does not exist yet.
 */
function telad_maybe_create_dashboard_page() {
    $existing_id = (int) get_option( 'telad_dashboard_page_id', 0 );
    if ( $existing_id && get_post_status( $existing_id ) && get_post_status( $existing_id ) !== 'trash' ) {
        return $existing_id;
    }

    $page = get_page_by_path( 'panel' );
    if ( $page ) {
        update_post_meta( $page->ID, '_wp_page_template', 'templates/template-telad-dashboard.php' );
        update_option( 'telad_dashboard_page_id', $page->ID );
        return $page->ID;
    }

    $page_id = wp_insert_post( array(
        'post_title'   => 'پنل کاربری تل‌اد',
        'post_name'    => 'panel',
        'post_status'  => 'publish',
        'post_type'    => 'page',
        'post_content' => '[telad_dashboard]',
    ) );

    if ( $page_id && ! is_wp_error( $page_id ) ) {
        update_post_meta( $page_id, '_wp_page_template', 'templates/template-telad-dashboard.php' );
        update_option( 'telad_dashboard_page_id', $page_id );
    }

    return $page_id;
}

/**
 * Detect whether current request renders the TelAd Dashboard UI.
 */
function telad_is_dashboard_view() {
    if ( is_page_template( 'templates/template-telad-dashboard.php' ) ) {
        return true;
    }
    global $post;
    if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'telad_dashboard' ) ) {
        return true;
    }
    return false;
}

/**
 * Enqueue frontend fonts, styles, and scripts.
 */
function telad_enqueue_assets() {
    wp_enqueue_style(
        'telad-vazirmatn',
        'https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800&display=swap',
        array(),
        null
    );

    wp_enqueue_style(
        'telad-base',
        TELAD_URI . '/assets/css/telad-base.css',
        array( 'telad-vazirmatn' ),
        TELAD_VERSION
    );

    if ( telad_is_dashboard_view() ) {
        telad_enqueue_dashboard_assets();
    }
}
add_action( 'wp_enqueue_scripts', 'telad_enqueue_assets' );

/**
 * Enqueue strictly scoped TelAd Dashboard CSS & JS (also callable from shortcode / Elementor widget).
 */
function telad_enqueue_dashboard_assets() {
    wp_enqueue_style(
        'telad-dashboard',
        TELAD_URI . '/assets/css/telad-dashboard.css',
        array( 'telad-vazirmatn' ),
        TELAD_VERSION
    );

    $settings = telad_get_settings();
    if ( ! empty( $settings['enable_mini_app'] ) ) {
        wp_enqueue_script(
            'telegram-webapp-sdk',
            'https://telegram.org/js/telegram-web-app.js',
            array(),
            null,
            false
        );
    }

    wp_enqueue_script(
        'telad-dashboard',
        TELAD_URI . '/assets/js/telad-dashboard.js',
        array(),
        TELAD_VERSION,
        true
    );

    $user_id   = get_current_user_id();
    $user_data = null;
    if ( $user_id ) {
        $u = get_userdata( $user_id );
        $user_data = array(
            'id'           => $user_id,
            'display_name' => $u ? $u->display_name : 'کاربر تل‌اد',
            'email'        => $u ? $u->user_email : '',
            'is_admin'     => current_user_can( 'manage_options' ),
        );
    }

    $lists = TelAd_Telegram_Ads_API::get_targeting_lists();

    wp_localize_script( 'telad-dashboard', 'TELAD_CONFIG', array(
        'restUrl'        => esc_url_raw( rest_url( 'telad/v1' ) ),
        'nonce'          => wp_create_nonce( 'wp_rest' ),
        'loginUrl'       => wp_login_url( get_permalink() ),
        'adminUrl'       => admin_url( 'admin.php?page=telad-admin' ),
        'homeUrl'        => home_url( '/' ),
        'isLoggedIn'     => is_user_logged_in(),
        'isAdmin'        => current_user_can( 'manage_options' ),
        'allowGuestDemo' => ! empty( $settings['allow_guest_demo'] ),
        'brandName'      => ! empty( $settings['brand_name'] ) ? $settings['brand_name'] : 'تل‌اد',
        'brandBadge'     => ! empty( $settings['brand_badge'] ) ? $settings['brand_badge'] : 'نسخه رسمی',
        'logoUrl'        => telad_get_logo_url(),
        'todayJalali'    => telad_today_jalali(),
        'user'           => $user_data,
        'plans'          => telad_get_speed_plans(),
        'paymentMethods' => telad_get_enabled_payment_methods(),
        'cryptoAssets'   => array_map( function ( $a ) {
            return array(
                'id'          => $a['id'],
                'label'       => $a['label'],
                'network'     => $a['network'],
                'method'      => $a['method'],
                'address'     => $a['address'],
                'precision'   => $a['precision'],
                'usdRate'     => $a['usd_rate'],
                'placeholder' => $a['placeholder'],
            );
        }, telad_crypto_assets() ),
        'usdTomanRate'   => (float) ( $settings['usd_toman_rate'] ?? 294000 ),
        'fxBuffer'       => (float) ( $settings['fx_buffer_percent'] ?? 3 ),
        'minBudget'      => (int) ( $settings['min_budget'] ?? 500000 ),
        'maxBudget'      => (int) ( $settings['max_budget'] ?? 500000000 ),
        'vatPercent'     => (float) ( $settings['vat_percent'] ?? 0 ),
        'aiModelsCount'  => count( telad_get_active_ai_models() ),
        'placements'     => telad_placements(),
        'buttons'        => telad_ad_buttons(),
        'targeting'      => $lists,
        'supportTelegram'=> (string) ( $settings['support_telegram'] ?? '' ),
        'apiMode'        => TelAd_Telegram_Ads_API::get_mode(),
        'uploadLimits'   => array(
            'photo'         => 5 * 1024 * 1024,
            'video'         => 20 * 1024 * 1024,
            'website_photo' => 1 * 1024 * 1024,
        ),
    ) );
}

/**
 * Output TelAd Favicon automatically if no custom Site Icon is set in WP Customizer.
 */
function telad_output_default_favicon() {
    if ( ! has_site_icon() ) {
        echo '<link rel="icon" type="image/png" href="' . esc_url( TELAD_URI . '/assets/images/favicon.png' ) . '">' . "\n";
        echo '<link rel="apple-touch-icon" href="' . esc_url( TELAD_URI . '/assets/images/apple-touch-icon.png' ) . '">' . "\n";
    }
}
add_action( 'wp_head', 'telad_output_default_favicon', 5 );
add_action( 'admin_head', 'telad_output_default_favicon', 5 );

/**
 * Shortcode [telad_dashboard] so the dashboard can also be embedded inside any Elementor page.
 */
function telad_dashboard_shortcode( $atts = array() ) {
    $atts = shortcode_atts( array(
        'default_tab' => 'dashboard',
    ), $atts, 'telad_dashboard' );

    telad_enqueue_dashboard_assets();

    ob_start();
    $telad_initial_tab = sanitize_key( $atts['default_tab'] );
    include TELAD_DIR . '/templates/partials/dashboard-app.php';
    return ob_get_clean();
}
add_shortcode( 'telad_dashboard', 'telad_dashboard_shortcode' );

/**
 * Hide WordPress admin bar on the full-screen Dashboard App template for clean SaaS UX.
 */
function telad_maybe_hide_admin_bar( $show ) {
    if ( is_page_template( 'templates/template-telad-dashboard.php' ) ) {
        return false;
    }
    return $show;
}
add_filter( 'show_admin_bar', 'telad_maybe_hide_admin_bar' );

/* ==================================================================
 * WP-Cron: automatic Telegram Ads stats sync (via Relay or Live).
 * ================================================================== */

function telad_cron_sync_campaigns() {
    if ( ! TelAd_Telegram_Ads_API::is_live() ) {
        return;
    }
    $settings = telad_get_settings();
    if ( empty( $settings['auto_sync_stats'] ) ) {
        return;
    }
    TelAd_Telegram_Ads_API::sync_all_campaigns();
}
add_action( 'telad_sync_stats_event', 'telad_cron_sync_campaigns' );

/**
 * Register a 15-minute cron event (frequency = sync_interval minutes, min 5).
 */
function telad_schedule_cron() {
    $settings = telad_get_settings();
    $interval = max( 5, (int) ( $settings['sync_interval'] ?? 15 ) );

    add_filter( 'cron_schedules', function ( $schedules ) use ( $interval ) {
        $schedules['telad_sync'] = array(
            'interval' => $interval * MINUTE_IN_SECONDS,
            'display'  => 'TelAd — همگام‌سازی آمار تلگرام ادز',
        );
        return $schedules;
    } );

    if ( ! wp_next_scheduled( 'telad_sync_stats_event' ) ) {
        wp_schedule_event( time() + 60, 'telad_sync', 'telad_sync_stats_event' );
    }
}
add_action( 'init', 'telad_schedule_cron' );

/**
 * Clear cron on theme switch away.
 */
function telad_clear_cron() {
    wp_clear_scheduled_hook( 'telad_sync_stats_event' );
}
add_action( 'switch_theme', 'telad_clear_cron' );
