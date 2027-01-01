<?php
/**
 * TelAd REST API Endpoints (namespace: telad/v1)
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'rest_api_init', function () {
    $ns          = 'telad/v1';
    $panel_perm  = 'telad_rest_can_access_panel';
    $login_perm  = 'telad_rest_require_login';
    $admin_perm  = function () {
        return current_user_can( 'manage_options' );
    };

    // Dashboard bootstrap payload.
    register_rest_route( $ns, '/dashboard', array(
        'methods'             => 'GET',
        'callback'            => 'telad_rest_get_dashboard',
        'permission_callback' => $panel_perm,
    ) );

    // Ad media upload (photo / video / website photo) + Telegram Ads API upload.
    register_rest_route( $ns, '/media/upload', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_media_upload',
        'permission_callback' => $panel_perm,
    ) );

    // Targeting helpers (languages / topics / countries / channel check).
    register_rest_route( $ns, '/targeting/lists', array(
        'methods'             => 'GET',
        'callback'            => 'telad_rest_targeting_lists',
        'permission_callback' => $panel_perm,
    ) );
    register_rest_route( $ns, '/targeting/channel', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_targeting_channel',
        'permission_callback' => $panel_perm,
    ) );
    register_rest_route( $ns, '/targeting/channel-info', array(
        'methods'             => 'GET',
        'callback'            => 'telad_rest_channel_info',
        'permission_callback' => $panel_perm,
    ) );

    // Create a new campaign (Manual or AI mode).
    register_rest_route( $ns, '/campaigns', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_create_campaign',
        'permission_callback' => $panel_perm,
    ) );

    // Campaign actions: pause, resume, topup, sync.
    register_rest_route( $ns, '/campaigns/(?P<id>\d+)/action', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_campaign_action',
        'permission_callback' => $panel_perm,
    ) );

    // AI Auto Campaign Generation.
    register_rest_route( $ns, '/ai/generate', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_ai_generate',
        'permission_callback' => $panel_perm,
    ) );

    // AI Campaign Name Suggestions.
    register_rest_route( $ns, '/ai/suggest-names', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_ai_suggest_names',
        'permission_callback' => $panel_perm,
    ) );

    // Wallet Top-Up (Rial gateway or crypto).
    register_rest_route( $ns, '/wallet/topup', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_wallet_topup',
        'permission_callback' => $panel_perm,
    ) );

    // Gateway return URL (ZarinPal / Zibal: GET, IDPay: POST). Public.
    register_rest_route( $ns, '/payment/callback/(?P<gw>[a-z]+)', array(
        'methods'             => 'GET, POST',
        'callback'            => 'telad_rest_payment_callback',
        'permission_callback' => '__return_true',
    ) );

    // Support Tickets.
    register_rest_route( $ns, '/tickets', array(
        array(
            'methods'             => 'GET',
            'callback'            => 'telad_rest_tickets_list',
            'permission_callback' => $panel_perm,
        ),
        array(
            'methods'             => 'POST',
            'callback'            => 'telad_rest_ticket_create',
            'permission_callback' => $login_perm,
        ),
    ) );
    register_rest_route( $ns, '/tickets/(?P<id>\d+)', array(
        'methods'             => 'GET',
        'callback'            => 'telad_rest_ticket_get',
        'permission_callback' => $panel_perm,
    ) );

    // Official Telegram bot: updates forwarded by the foreign relay.
    register_rest_route( $ns, '/telegram/webhook', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_telegram_webhook',
        'permission_callback' => 'telad_rest_verify_bot_webhook',
    ) );

    // Telegram Mini App login (signed initData — no cookie needed to call).
    register_rest_route( $ns, '/telegram/webapp-auth', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_telegram_webapp_auth',
        'permission_callback' => '__return_true',
    ) );

    // Link / unlink the Telegram account from the dashboard.
    register_rest_route( $ns, '/telegram/status', array(
        'methods'             => 'GET',
        'callback'            => 'telad_rest_telegram_status',
        'permission_callback' => $panel_perm,
    ) );
    register_rest_route( $ns, '/telegram/link-code', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_telegram_link_code',
        'permission_callback' => $login_perm,
    ) );
    register_rest_route( $ns, '/telegram/unlink', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_telegram_unlink',
        'permission_callback' => $login_perm,
    ) );
    register_rest_route( $ns, '/tickets/(?P<id>\d+)/reply', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_ticket_reply',
        'permission_callback' => $login_perm,
    ) );

    // User profile & notification settings.
    register_rest_route( $ns, '/user-settings', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_save_user_settings',
        'permission_callback' => $panel_perm,
    ) );

    /* ---------------- Admin-only endpoints ---------------- */

    register_rest_route( $ns, '/admin/test-ai', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_admin_test_ai',
        'permission_callback' => $admin_perm,
    ) );

    register_rest_route( $ns, '/admin/test-relay', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_admin_test_relay',
        'permission_callback' => $admin_perm,
    ) );

    register_rest_route( $ns, '/admin/test-telegram', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_admin_test_telegram',
        'permission_callback' => $admin_perm,
    ) );

    register_rest_route( $ns, '/admin/relay-token', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_admin_relay_token',
        'permission_callback' => $admin_perm,
    ) );

    register_rest_route( $ns, '/admin/sync-now', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_admin_sync_now',
        'permission_callback' => $admin_perm,
    ) );

    register_rest_route( $ns, '/admin/deposit-action', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_admin_deposit_action',
        'permission_callback' => $admin_perm,
    ) );

    register_rest_route( $ns, '/admin/ticket-reply', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_admin_ticket_reply',
        'permission_callback' => $admin_perm,
    ) );
} );

/**
 * Permission callback: logged-in users OR guest demo mode.
 */
function telad_rest_can_access_panel() {
    if ( is_user_logged_in() ) {
        return true;
    }
    $settings = telad_get_settings();
    return ! empty( $settings['allow_guest_demo'] );
}

/**
 * Permission callback: logged-in users only.
 */
function telad_rest_require_login() {
    return is_user_logged_in();
}

/* ==================================================================
 * DASHBOARD
 * ================================================================== */

function telad_rest_get_dashboard( WP_REST_Request $request ) {
    global $wpdb;

    $ai_models = array_map( function ( $m ) {
        return array( 'id' => $m['id'], 'label' => $m['label'], 'model_id' => $m['model_id'] );
    }, telad_get_active_ai_models() );

    $common = array(
        'ai_models'          => $ai_models,
        'payment_methods'    => telad_get_enabled_payment_methods(),
        'mode'               => TelAd_Telegram_Ads_API::get_mode(),
        'placement_labels'   => array_map( function ( $p ) {
            return $p['label'];
        }, telad_placements() ),
        'crypto_rates'       => array_map( function ( $a ) {
            return array( 'id' => $a['id'], 'label' => $a['label'], 'network' => $a['network'], 'toman' => (int) round( $a['usd_rate'] * (float) telad_get_settings()['usd_toman_rate'] * ( 1 + (float) telad_get_settings()['fx_buffer_percent'] / 100 ) ) );
        }, telad_crypto_assets() ),
        'support_telegram'   => telad_get_settings()['support_telegram'] ?? '',
        'min_deposit'        => 200000,
    );

    if ( ! is_user_logged_in() ) {
        $demo = telad_get_demo_dashboard_payload();
        $demo['user_settings'] = array(
            'display_name'      => 'کاربر مهمان (دمو)',
            'telegram_chat_id'  => '@telad_user',
            'notify_approved'   => 1,
            'notify_declined'   => 1,
            'notify_low_budget' => 1,
            'company_name'      => '',
        );
        return rest_ensure_response( array_merge( $demo, $common ) );
    }

    $user_id = get_current_user_id();
    $wallet  = telad_get_user_wallet( $user_id );

    $raw_campaigns = $wpdb->get_results(
        $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}telad_campaigns WHERE user_id = %d ORDER BY id DESC LIMIT 100", $user_id ),
        ARRAY_A
    );

    $campaigns        = array();
    $active_count     = 0;
    $total_views      = 0;
    $total_conversion = 0;

    foreach ( $raw_campaigns as $c ) {
        $c['id']                   = (int) $c['id'];
        $c['budget_toman']         = (int) $c['budget_toman'];
        $c['spent_toman']          = (int) $c['spent_toman'];
        $c['views']                = (int) $c['views'];
        $c['conversions']          = (int) $c['conversions'];
        $c['clicks']               = (int) $c['clicks'];
        $c['opens']                = (int) $c['opens'];
        $c['actions']              = (int) $c['actions'];
        $c['show_userpic']         = (int) $c['show_userpic'];
        $c['refunded']             = (int) $c['refunded'];
        $c['target_channels']      = json_decode( $c['target_channels'] ?: '[]', true ) ?: array();
        $c['target_config']        = json_decode( $c['target_config'] ?: '{}', true ) ?: array();
        $c['created_jalali']       = telad_format_jalali( $c['created_at'] );
        $c['activate_jalali']      = ! empty( $c['activate_at'] ) ? telad_format_jalali_datetime( $c['activate_at'] ) : '';
        $c['deactivate_jalali']    = ! empty( $c['deactivate_at'] ) ? telad_format_jalali_datetime( $c['deactivate_at'] ) : '';

        if ( $c['status'] === 'active' ) {
            $active_count++;
        }
        $total_views      += $c['views'];
        $total_conversion += $c['conversions'];
        $campaigns[]       = $c;
    }

    $raw_txs = $wpdb->get_results(
        $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}telad_transactions WHERE user_id = %d ORDER BY id DESC LIMIT 100", $user_id ),
        ARRAY_A
    );
    $transactions = array();
    foreach ( $raw_txs as $t ) {
        $t['id']          = (int) $t['id'];
        $t['amount']      = (int) $t['amount'];
        $t['date_jalali'] = telad_format_jalali( $t['created_at'] );
        unset( $t['sender_wallet'] );
        $transactions[]   = $t;
    }

    // Tickets (without heavy fields).
    $tickets = array_map( 'telad_ticket_format', (array) $wpdb->get_results(
        $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}telad_tickets WHERE user_id = %d ORDER BY updated_at DESC LIMIT 50", $user_id ),
        ARRAY_A
    ) );

    $channels = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_channels WHERE is_active = 1 ORDER BY members_count DESC", ARRAY_A );

    // 7-day chart series.
    $labels = array();
    $views  = array();
    $spend  = array();
    $base_v = $total_views > 0 ? max( 1000, (int) ( $total_views / 7 ) ) : 0;
    $base_s = (int) $wallet['total_spent'] > 0 ? max( 100000, (int) ( $wallet['total_spent'] / 7 ) ) : 0;
    $curve  = array( 0.55, 0.95, 0.70, 1.35, 0.85, 1.15, 1.45 );

    for ( $i = 6; $i >= 0; $i-- ) {
        $ts       = current_time( 'timestamp' ) - ( $i * DAY_IN_SECONDS );
        $labels[] = telad_format_jalali( gmdate( 'Y-m-d', $ts ) );
        $idx      = 6 - $i;
        $views[]  = $base_v > 0 ? (int) round( $base_v * $curve[ $idx ] ) : 0;
        $spend[]  = $base_s > 0 ? (int) round( $base_s * $curve[ $idx ] ) : 0;
    }

    $u = get_userdata( $user_id );
    $user_meta_settings = get_user_meta( $user_id, 'telad_user_settings', true );
    if ( ! is_array( $user_meta_settings ) ) {
        $user_meta_settings = array();
    }

    return rest_ensure_response( array_merge( $common, array(
        'is_demo'      => false,
        'is_admin'     => current_user_can( 'manage_options' ),
        'wallet'       => array(
            'balance'         => (int) $wallet['balance'],
            'total_deposited' => (int) $wallet['total_deposited'],
            'total_spent'     => (int) $wallet['total_spent'],
        ),
        'kpis'         => array(
            'active_campaigns'  => $active_count,
            'weekly_views'      => $total_views,
            'views_trend'       => $total_views > 0 ? '+۱۸٪' : '۰٪',
            'conversions'       => $total_conversion,
            'conversions_trend' => $total_conversion > 0 ? '+۱۲٪' : '۰٪',
        ),
        'chart'        => array(
            'labels' => $labels,
            'views'  => $views,
            'spend'  => $spend,
        ),
        'campaigns'    => $campaigns,
        'transactions' => $transactions,
        'tickets'      => $tickets,
        'channels'     => $channels ? $channels : array(),
        'user_settings' => wp_parse_args( $user_meta_settings, array(
            'display_name'      => $u ? $u->display_name : '',
            'telegram_chat_id'  => '',
            'notify_approved'   => 1,
            'notify_declined'   => 1,
            'notify_low_budget' => 1,
            'company_name'      => '',
        ) ),
        'telegram'     => telad_rest_telegram_status_data( $user_id ),
    ) ) );
}

/**
 * Telegram bot link status for a user (used by dashboard payload + /telegram/status).
 */
function telad_rest_telegram_status_data( $user_id ) {
    $bot  = telad_bot_settings();
    $link = $user_id ? telad_bot_user_link( $user_id ) : null;

    return array(
        'enabled'  => (bool) $bot['enabled'],
        'username' => $bot['username'],
        'ready'    => '' !== $bot['token'] && telad_bot_relay_ready(),
        'linked'   => (bool) $link,
        'tg_username' => $link ? $link['username'] : '',
        'tg_name'     => $link ? $link['name'] : '',
        'linked_at'   => $link ? $link['at'] : '',
    );
}

/* ==================================================================
 * MEDIA UPLOAD
 * ================================================================== */

function telad_rest_media_upload( WP_REST_Request $request ) {
    $kind  = sanitize_key( $request->get_param( 'kind' ) ?: 'photo' );
    $files = $request->get_file_params();

    if ( ! in_array( $kind, array( 'photo', 'video', 'website_photo' ), true ) ) {
        $kind = 'photo';
    }
    if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
        return new WP_Error( 'no_file', 'فایلی برای آپلود دریافت نشد.', array( 'status' => 400 ) );
    }

    $file = $files['file'];
    if ( ! empty( $file['error'] ) ) {
        return new WP_Error( 'upload_error', 'خطای آپلود فایل (کد ' . (int) $file['error'] . '). حجم مجاز را بررسی کنید.', array( 'status' => 400 ) );
    }

    $check = telad_validate_ad_media( $file['tmp_name'], $kind );
    if ( empty( $check['ok'] ) ) {
        return new WP_Error( 'invalid_media', $check['error'], array( 'status' => 400 ) );
    }

    // Guests (demo): simulate, don't store.
    if ( ! is_user_logged_in() ) {
        return rest_ensure_response( array(
            'ok'         => true,
            'is_demo'    => true,
            'media_type' => $kind,
            'media_url'  => '',
            'telegram_media_id' => 'DEMO-' . strtoupper( $kind ) . '-' . wp_rand( 1000, 9999 ),
            'width'      => $check['width'] ?? 0,
            'height'     => $check['height'] ?? 0,
            'message'    => 'فایل در حالت دمو تأیید شد. برای ارسال واقعی وارد حساب کاربری شوید.',
        ) );
    }

    $ext_map = array( 'photo' => ( $check['mime'] === 'image/png' ? 'png' : 'jpg' ), 'website_photo' => ( $check['mime'] === 'image/png' ? 'png' : 'jpg' ), 'video' => 'mp4' );
    $ext     = $ext_map[ $kind ];

    $upload = wp_upload_dir();
    $subdir = '/telad-ads/' . gmdate( 'Y/m' );
    $dir    = $upload['basedir'] . $subdir;
    if ( ! wp_mkdir_p( $dir ) ) {
        return new WP_Error( 'upload_dir', 'پوشه آپلود قابل ایجاد نیست.', array( 'status' => 500 ) );
    }

    $name = sprintf( 'telad-%s-%d-%s.%s', $kind, get_current_user_id(), strtolower( wp_generate_password( 10, false, false ) ), $ext );
    $dest = trailingslashit( $dir ) . $name;

    if ( ! @move_uploaded_file( $file['tmp_name'], $dest ) ) {
        return new WP_Error( 'upload_move', 'انتقال فایل به پوشه آپلود ناموفق بود. دسترسی پوشه uploads را بررسی کنید.', array( 'status' => 500 ) );
    }
    @chmod( $dest, 0644 );

    $url = $upload['baseurl'] . $subdir . '/' . $name;

    // Upload to Telegram Ads (Relay / Live). In demo mode this returns a DEMO id.
    $tg = TelAd_Telegram_Ads_API::upload_media( $kind, $dest );

    if ( is_wp_error( $tg ) ) {
        return rest_ensure_response( array(
            'ok'                => false,
            'stored'            => true,
            'media_type'        => $kind,
            'media_url'         => esc_url_raw( $url ),
            'telegram_media_id' => '',
            'error'             => $tg->get_error_message(),
            'message'           => 'فایل ذخیره شد اما آپلود در Telegram Ads ناموفق بود: ' . $tg->get_error_message(),
        ) );
    }

    return rest_ensure_response( array(
        'ok'                => true,
        'is_demo'           => ! empty( $tg['demo'] ),
        'media_type'        => $kind,
        'media_url'         => esc_url_raw( $url ),
        'telegram_media_id' => (string) ( ! empty( $tg['video_id'] ) ? $tg['video_id'] : ( $tg['photo_id'] ?? '' ) ),
        'width'             => $check['width'] ?? 0,
        'height'            => $check['height'] ?? 0,
        'message'           => ! empty( $tg['demo'] ) ? 'فایل ذخیره شد (حالت دمو — ارسال واقعی غیرفعال است).' : 'فایل با موفقیت آپلود شد.',
    ) );
}

/* ==================================================================
 * TARGETING
 * ================================================================== */

function telad_rest_targeting_lists( WP_REST_Request $request ) {
    return rest_ensure_response( TelAd_Telegram_Ads_API::get_targeting_lists( (bool) $request->get_param( 'force' ) ) );
}

function telad_rest_targeting_channel( WP_REST_Request $request ) {
    if ( ! TelAd_Telegram_Ads_API::is_live() ) {
        return rest_ensure_response( array( 'ok' => false, 'message' => 'بررسی کانال نیازمند اتصال زنده به تلگرام است (حالت دمو).' ) );
    }
    $p   = $request->get_json_params();
    $res = TelAd_Telegram_Ads_API::call( 'getTargetChannel', array( 'channel_id' => sanitize_text_field( $p['channel'] ?? '' ) ) );
    if ( is_wp_error( $res ) ) {
        return rest_ensure_response( array( 'ok' => false, 'message' => $res->get_error_message() ) );
    }
    return rest_ensure_response( array( 'ok' => true, 'channel' => $res['result'] ?? array() ) );
}

/**
 * GET /targeting/channel-info?handle=@name — title, username & logo of a destination channel/bot.
 */
function telad_rest_channel_info( WP_REST_Request $request ) {
    $handle = sanitize_text_field( (string) $request->get_param( 'handle' ) );
    if ( '' === TelAd_Telegram_Ads_API::normalize_handle( $handle ) ) {
        return rest_ensure_response( array( 'ok' => false, 'message' => 'آیدی وارد شده معتبر نیست.' ) );
    }
    $info = TelAd_Telegram_Ads_API::get_target_channel( $handle );
    if ( is_wp_error( $info ) ) {
        return rest_ensure_response( array( 'ok' => false, 'message' => $info->get_error_message() ) );
    }
    return rest_ensure_response( array( 'ok' => true, 'channel' => $info ) );
}

/* ==================================================================
 * CAMPAIGNS
 * ================================================================== */

function telad_rest_create_campaign( WP_REST_Request $request ) {
    global $wpdb;
    $params = $request->get_json_params();
    if ( ! is_array( $params ) ) {
        $params = $request->get_params();
    }

    $placements  = telad_placements();
    $placement   = sanitize_key( $params['placement'] ?? 'channel_post' );
    if ( ! isset( $placements[ $placement ] ) ) {
        $placement = 'channel_post';
    }
    $target_type = sanitize_key( $params['target_type'] ?? $placements[ $placement ]['target'] );
    if ( ! in_array( $target_type, array( 'channels', 'users', 'bots', 'search' ), true ) ) {
        $target_type = $placements[ $placement ]['target'];
    }

    $title          = sanitize_text_field( $params['title'] ?? '' );
    $target_handle  = '@' . ltrim( sanitize_text_field( $params['target_handle'] ?? '' ), '@' );
    $ad_text        = trim( sanitize_textarea_field( $params['ad_text'] ?? '' ) );
    $mode           = ( ( $params['mode'] ?? 'manual' ) === 'ai' ) ? 'ai' : 'manual';
    $plan_slug      = sanitize_key( $params['plan_slug'] ?? 'fast' );
    $budget_toman   = (int) ( $params['budget_toman'] ?? 0 );
    $daily_limit    = max( 0, (int) ( $params['daily_budget_limit_toman'] ?? 0 ) );
    $frequency      = max( 1, min( 4, (int) ( $params['impression_frequency'] ?? 1 ) ) );
    $show_userpic   = ! empty( $params['show_userpic'] ) ? 1 : 0;
    $ai_model_used  = sanitize_text_field( $params['ai_model_used'] ?? '' );
    $promote_type   = ( ( $params['promote_type'] ?? 'channel' ) === 'website' ) ? 'website' : 'channel';
    $website_name   = sanitize_text_field( $params['website_name'] ?? '' );
    $button         = sanitize_key( $params['button'] ?? '' );
    if ( ! array_key_exists( $button, telad_ad_buttons() ) ) {
        $button = '';
    }
    $media_type = sanitize_key( $params['media_type'] ?? '' );
    if ( ! in_array( $media_type, array( 'photo', 'video', 'website_photo' ), true ) ) {
        $media_type = '';
    }
    $media_url          = esc_url_raw( $params['media_url'] ?? '' );
    $telegram_media_id  = sanitize_text_field( $params['telegram_media_id'] ?? '' );
    $target_channels    = is_array( $params['target_channels'] ?? null ) ? array_values( array_filter( array_map( 'sanitize_text_field', $params['target_channels'] ) ) ) : array();

    $target_config = is_array( $params['target_config'] ?? null ) ? $params['target_config'] : array();
    $target_config = telad_sanitize_target_config( $target_config );

    // Promote URL.
    $promote_url = esc_url_raw( $params['promote_url'] ?? '' );
    if ( 'website' === $promote_type ) {
        if ( empty( $promote_url ) || ! preg_match( '#^https?://#i', $promote_url ) ) {
            return new WP_Error( 'invalid_promote_url', 'آدرس وب‌سایت مقصد تبلیغ باید با http:// یا https:// شروع شود.', array( 'status' => 400 ) );
        }
        if ( empty( $website_name ) ) {
            return new WP_Error( 'missing_website_name', 'برای تبلیغ وب‌سایت، نام نمایشی سایت (حداکثر ۴۰ کاراکتر) را وارد کنید.', array( 'status' => 400 ) );
        }
        $website_name = mb_substr( $website_name, 0, 40, 'UTF-8' );
    } else {
        if ( $target_handle === '@' || strlen( $target_handle ) < 4 ) {
            return new WP_Error( 'invalid_handle', 'لطفاً آیدی معتبر کانال یا ربات مقصد را وارد کنید (مثلاً @myshop_channel).', array( 'status' => 400 ) );
        }
        if ( empty( $promote_url ) ) {
            $promote_url = 'https://t.me/' . ltrim( $target_handle, '@' );
        }
    }

    if ( 'search_result' !== $placement ) {
        $check = telad_validate_ad_copy( $ad_text );
        if ( ! $check['valid'] ) {
            return new WP_Error( 'invalid_ad_text', implode( ' ', $check['errors'] ), array( 'status' => 400 ) );
        }
    } else {
        $ad_text = mb_substr( $ad_text, 0, 160, 'UTF-8' );
    }

    // Placement-specific target validation.
    if ( 'search_result' === $placement && empty( $target_config['search_queries'] ) ) {
        return new WP_Error( 'missing_search', 'برای جایگاه «نتایج جستجو» حداقل یک کلمه کلیدی وارد کنید (حداکثر ۱۰ مورد).', array( 'status' => 400 ) );
    }
    if ( 'bot_banner' === $placement && empty( $target_config['bots'] ) ) {
        return new WP_Error( 'missing_bots', 'برای جایگاه «بنر ربات‌ها» حداقل یک آیدی ربات وارد کنید (مثلاً @mybot).', array( 'status' => 400 ) );
    }
    if ( 'channel_post' === $placement && empty( $target_channels ) && empty( $target_config['topics'] ) && empty( $target_config['languages'] ) ) {
        return new WP_Error( 'missing_channels', 'برای جایگاه «پست کانال‌ها» حداقل یک کانال هدف، یک موضوع یا یک زبان انتخاب کنید.', array( 'status' => 400 ) );
    }

    $settings   = telad_get_settings();
    $min_budget = (int) ( $settings['min_budget'] ?? 500000 );
    $max_budget = (int) ( $settings['max_budget'] ?? 500000000 );

    if ( $budget_toman < $min_budget || $budget_toman > $max_budget ) {
        return new WP_Error( 'invalid_budget', 'بودجه کمپین باید بین ' . telad_format_toman( $min_budget ) . ' تا ' . telad_format_toman( $max_budget ) . ' باشد.', array( 'status' => 400 ) );
    }

    if ( empty( $title ) ) {
        $title = 'کمپین ' . $placements[ $placement ]['label'];
    }

    $plan      = telad_get_plan_by_slug( $plan_slug );
    $cpm_toman = (int) round( (int) $plan['price_per_10k'] / 10 );

    $row = array(
        'user_id'                  => get_current_user_id(),
        'title'                    => $title,
        'target_handle'            => 'website' === $promote_type ? '@website' : $target_handle,
        'ad_text'                  => $ad_text,
        'target_channels'          => $target_channels,
        'mode'                     => $mode,
        'plan_slug'                => $plan['slug'],
        'cpm_toman'                => $cpm_toman,
        'budget_toman'             => $budget_toman,
        'spent_toman'              => 0,
        'views'                    => 0,
        'conversions'              => 0,
        'status'                   => 'in_review',
        'decline_reason'           => '',
        'telegram_ad_id'           => '',
        'ai_model_used'            => $ai_model_used,
        'placement'                => $placement,
        'target_type'              => $target_type,
        'target_config'            => $target_config,
        'promote_url'              => $promote_url,
        'promote_type'             => $promote_type,
        'website_name'             => $website_name,
        'button'                   => $button,
        'media_type'               => $media_type ? $media_type : null,
        'media_url'                => $media_url,
        'media_file'               => '',
        'telegram_media_id'        => $telegram_media_id,
        'show_userpic'             => $show_userpic,
        'impression_frequency'     => $frequency,
        'daily_budget_limit_toman' => $daily_limit,
        'telegram_status'          => '',
        'refunded'                 => 0,
        'created_at'               => current_time( 'mysql' ),
    );

    // Demo for guests.
    if ( ! is_user_logged_in() ) {
        $row['id']                  = wp_rand( 11100, 11999 );
        $row['target_config']       = (object) $target_config;
        $row['created_jalali']      = telad_today_jalali();
        $row['created_at']          = current_time( 'mysql' );
        $row['activate_jalali']     = '';
        $row['deactivate_jalali']   = '';
        $row['telegram_status']     = '';
        return rest_ensure_response( array(
            'ok'        => true,
            'is_demo'   => true,
            'message'   => 'کمپین در حالت پیش‌نمایش دمو شبیه‌سازی شد! برای ثبت واقعی وارد حساب کاربری وردپرس شوید.',
            'campaign'  => $row,
        ) );
    }

    $user_id = get_current_user_id();
    $wallet  = telad_get_user_wallet( $user_id );
    if ( (int) $wallet['balance'] < $budget_toman ) {
        return new WP_Error( 'insufficient_balance', 'موجودی کیف‌پول شما (' . telad_format_toman( $wallet['balance'] ) . ') کافی نیست. لطفاً ابتدا از بخش کیف‌پول حساب خود را شارژ کنید.', array( 'status' => 402 ) );
    }

    // Telegram Ads rejects destination channels below the minimum size (CHANNEL_TOO_SMALL).
    // Check it before charging the wallet so the user gets a clear message and no failed charge.
    if ( 'channel' === $promote_type && TelAd_Telegram_Ads_API::is_live() && 'search_result' !== $placement ) {
        $chan_info = TelAd_Telegram_Ads_API::get_target_channel( $target_handle );
        if ( is_wp_error( $chan_info ) ) {
            return new WP_Error( 'target_channel_missing', 'کانال مقصد در تلگرام پیدا نشد: ' . $chan_info->get_error_message(), array( 'status' => 422 ) );
        }
        $members = (int) ( $chan_info['members_count'] ?? 0 );
        $min_sub = (int) ( $chan_info['min_subs'] ?? 0 );
        if ( ! empty( $chan_info['is_private'] ) ) {
            return new WP_Error( 'channel_private', 'کانال مقصد خصوصی است. برای Telegram Ads کانال باید عمومی و دارای یوزرنیم باشد.', array( 'status' => 422 ) );
        }
        if ( $members > 0 && $min_sub > 0 && $members < $min_sub ) {
            return new WP_Error(
                'channel_too_small',
                'کانال مقصد فقط ' . telad_fa_digits( number_format( $members ) ) . ' عضو دارد؛ Telegram Ads حداقل ' . telad_fa_digits( number_format( $min_sub ) ) . ' عضو برای کانال مقصد لازم دارد (کد CHANNEL_TOO_SMALL).',
                array( 'status' => 422, 'members_count' => $members, 'min_subs' => $min_sub )
            );
        }
    }

    $row['target_config'] = wp_json_encode( $target_config );
    $row['target_channels'] = wp_json_encode( $target_channels );
    $row['activate_at']   = null;
    $row['deactivate_at'] = null;

    if ( ! empty( $params['activate_jalali'] ) ) {
        $ts = telad_parse_jalali_datetime( $params['activate_jalali'], (int) ( $params['activate_hour'] ?? 0 ), (int) ( $params['activate_minute'] ?? 0 ) );
        if ( $ts > time() ) {
            $row['activate_at'] = gmdate( 'Y-m-d H:i:s', $ts + 12600 );
        }
    }
    if ( ! empty( $params['deactivate_jalali'] ) ) {
        $ts = telad_parse_jalali_datetime( $params['deactivate_jalali'], 23, 59 );
        if ( $ts > time() ) {
            $row['deactivate_at'] = gmdate( 'Y-m-d H:i:s', $ts + 12600 );
        }
    }

    $wpdb->insert( $wpdb->prefix . 'telad_campaigns', $row );
    $campaign_id = (int) $wpdb->insert_id;

    if ( ! $campaign_id ) {
        return new WP_Error( 'db_error', 'ثبت کمپین در دیتابیس ناموفق بود.', array( 'status' => 500 ) );
    }

    $label = 'website' === $promote_type ? $website_name : $target_handle;
    $tx    = telad_wallet_transact( $user_id, -$budget_toman, 'spend', 'کسر بودجه کمپین #' . $campaign_id . ' (' . $label . ')', 'wallet', $campaign_id );

    if ( is_wp_error( $tx ) ) {
        $wpdb->delete( $wpdb->prefix . 'telad_campaigns', array( 'id' => $campaign_id ), array( '%d' ) );
        return $tx;
    }

    // Load stored row (with converted dates) for the API client.
    $stored = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}telad_campaigns WHERE id = %d", $campaign_id ), ARRAY_A );

    $api_result = TelAd_Telegram_Ads_API::create_ad_for_campaign( $stored );

    if ( is_wp_error( $api_result ) ) {
        telad_wallet_transact( $user_id, $budget_toman, 'refund', 'بازگشت خودکار بودجه به‌دلیل خطای ارسال کمپین #' . $campaign_id, 'wallet', $campaign_id );
        $wpdb->update(
            $wpdb->prefix . 'telad_campaigns',
            array(
                'status'         => 'declined',
                'decline_reason' => $api_result->get_error_message(),
                'refunded'       => 1,
                'updated_at'     => current_time( 'mysql' ),
            ),
            array( 'id' => $campaign_id )
        );
        do_action( 'telad_campaign_failed', $campaign_id, $row, $api_result );
        return new WP_Error( 'api_error', $api_result->get_error_message() . ' — بودجه به کیف‌پول شما بازگشت.', array( 'status' => 422 ) );
    }

    do_action( 'telad_campaign_created', $campaign_id, $row, $api_result );

    $wpdb->update(
        $wpdb->prefix . 'telad_campaigns',
        array(
            'telegram_ad_id'  => $api_result['telegram_ad_id'] ?? '',
            'telegram_status' => $api_result['telegram_status'] ?? 'in_review',
            'status'          => $api_result['status'] ?? 'in_review',
            'updated_at'      => current_time( 'mysql' ),
        ),
        array( 'id' => $campaign_id )
    );

    return rest_ensure_response( array(
        'ok'          => true,
        'campaign_id' => $campaign_id,
        'new_balance' => $tx['balance'],
        'telegram_ad_id' => $api_result['telegram_ad_id'] ?? '',
        'message'     => $api_result['message'] ?? 'کمپین با موفقیت ثبت و برای بررسی ارسال شد.',
    ) );
}

/**
 * Sanitize targeting config arrays.
 */
function telad_sanitize_target_config( $c ) {
    $list = function ( $v ) {
        return is_array( $v ) ? array_values( array_filter( array_map( 'sanitize_text_field', $v ) ) ) : array();
    };
    $ints = function ( $v ) {
        return is_array( $v ) ? array_values( array_filter( array_map( 'intval', $v ) ) ) : array();
    };

    return array(
        'exclude_channels'           => array_slice( $list( $c['exclude_channels'] ?? array() ), 0, 100 ),
        'topics'                     => array_slice( $ints( $c['topics'] ?? array() ), 0, 20 ),
        'exclude_topics'             => array_slice( $ints( $c['exclude_topics'] ?? array() ), 0, 20 ),
        'languages'                  => array_slice( array_map( 'sanitize_key', $list( $c['languages'] ?? array() ) ), 0, 8 ),
        'countries'                  => array_slice( array_map( 'strtoupper', $list( $c['countries'] ?? array( 'IR' ) ) ), 0, 8 ),
        'exclude_countries'          => array_slice( array_map( 'strtoupper', $list( $c['exclude_countries'] ?? array() ) ), 0, 8 ),
        'audience_channels'          => array_slice( $list( $c['audience_channels'] ?? array() ), 0, 100 ),
        'audience_bots'              => array_slice( $list( $c['audience_bots'] ?? array() ), 0, 100 ),
        'bots'                       => array_slice( $list( $c['bots'] ?? array() ), 0, 100 ),
        'search_queries'             => array_slice( $list( $c['search_queries'] ?? array() ), 0, 10 ),
        'device'                     => in_array( $c['device'] ?? '', array( 'ios', 'android', 'mobile', 'desktop' ), true ) ? $c['device'] : '',
        'exclude_political_channels' => ! empty( $c['exclude_political_channels'] ) ? 1 : 0,
    );
}

function telad_rest_campaign_action( WP_REST_Request $request ) {
    global $wpdb;
    $campaign_id = (int) $request['id'];
    $params      = $request->get_json_params();
    $action      = sanitize_key( $params['action'] ?? '' );

    if ( ! is_user_logged_in() ) {
        return rest_ensure_response( array(
            'ok'      => true,
            'is_demo' => true,
            'message' => 'عملیات در حالت دمو اعمال شد.',
        ) );
    }

    $user_id  = get_current_user_id();
    $table    = $wpdb->prefix . 'telad_campaigns';
    $campaign = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND user_id = %d", $campaign_id, $user_id ), ARRAY_A );

    if ( ! $campaign ) {
        return new WP_Error( 'not_found', 'کمپین مورد نظر پیدا نشد.', array( 'status' => 404 ) );
    }

    if ( $action === 'pause' ) {
        $res = TelAd_Telegram_Ads_API::set_pause_state( $campaign['telegram_ad_id'], true );
        if ( is_wp_error( $res ) ) {
            return $res;
        }
        $wpdb->update( $table, array( 'status' => 'paused', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $campaign_id ) );
        return rest_ensure_response( array( 'ok' => true, 'status' => 'paused', 'message' => 'کمپین متوقف شد.' ) );
    }

    if ( $action === 'resume' ) {
        $res = TelAd_Telegram_Ads_API::set_pause_state( $campaign['telegram_ad_id'], false );
        if ( is_wp_error( $res ) ) {
            return $res;
        }
        $wpdb->update( $table, array( 'status' => 'active', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $campaign_id ) );
        return rest_ensure_response( array( 'ok' => true, 'status' => 'active', 'message' => 'اجرای کمپین از سر گرفته شد.' ) );
    }

    if ( $action === 'topup' ) {
        $add_amount = (int) ( $params['amount'] ?? 0 );
        if ( $add_amount < 200000 ) {
            return new WP_Error( 'min_topup', 'حداقل مبلغ افزایش بودجه ۲۰۰,۰۰۰ تومان است.', array( 'status' => 400 ) );
        }
        if ( ! in_array( $campaign['status'], array( 'active', 'in_review', 'paused', 'completed' ), true ) ) {
            return new WP_Error( 'invalid_state', 'امکان افزایش بودجه این کمپین وجود ندارد.', array( 'status' => 400 ) );
        }
        $tx = telad_wallet_transact( $user_id, -$add_amount, 'spend', 'افزایش بودجه کمپین #' . $campaign_id, 'wallet', $campaign_id );
        if ( is_wp_error( $tx ) ) {
            return $tx;
        }
        $res = TelAd_Telegram_Ads_API::increase_budget( $campaign['telegram_ad_id'], $add_amount );
        if ( is_wp_error( $res ) ) {
            telad_wallet_transact( $user_id, $add_amount, 'refund', 'بازگشت خودکار افزایش بودجه به‌دلیل خطای ارتباط کمپین #' . $campaign_id, 'wallet', $campaign_id );
            return $res;
        }
        $new_budget = (int) $campaign['budget_toman'] + $add_amount;
        $new_status = ( 'completed' === $campaign['status'] ) ? 'active' : $campaign['status'];
        $wpdb->update( $table, array( 'budget_toman' => $new_budget, 'status' => $new_status, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $campaign_id ) );
        return rest_ensure_response( array(
            'ok'          => true,
            'new_budget'  => $new_budget,
            'status'      => $new_status,
            'new_balance' => $tx['balance'],
            'message'     => 'بودجه کمپین با موفقیت افزایش یافت.',
        ) );
    }

    if ( $action === 'sync' ) {
        $res = TelAd_Telegram_Ads_API::sync_campaign( $campaign_id );
        if ( is_wp_error( $res ) ) {
            return rest_ensure_response( array( 'ok' => false, 'message' => $res->get_error_message() ) );
        }
        return rest_ensure_response( array( 'ok' => true, 'message' => 'آمار کمپین از تلگرام به‌روزرسانی شد.', 'sync' => $res ) );
    }

    return new WP_Error( 'invalid_action', 'عملیات نامعتبر است.', array( 'status' => 400 ) );
}

/* ==================================================================
 * AI
 * ================================================================== */

function telad_rest_ai_generate( WP_REST_Request $request ) {
    $p        = $request->get_json_params();
    $handle   = sanitize_text_field( $p['handle'] ?? '' );
    $goal     = mb_substr( sanitize_textarea_field( $p['goal'] ?? '' ), 0, 400, 'UTF-8' );
    $budget   = (int) ( $p['budget'] ?? 4000000 );
    $model_id = sanitize_text_field( $p['model_id'] ?? '' );

    if ( mb_strlen( trim( $goal ), 'UTF-8' ) < 3 ) {
        return new WP_Error( 'goal_required', 'لطفاً هدف یا زمینه کاری تبلیغ را بنویسید تا هوش مصنوعی متن بسازد.', array( 'status' => 400 ) );
    }
    if ( '' !== $handle ) {
        $handle = TelAd_Telegram_Ads_API::normalize_handle( $handle );
    }

    return rest_ensure_response( TelAd_AI_Engine::generate_campaign( $handle, $goal, $budget, $model_id ) );
}

function telad_rest_ai_suggest_names( WP_REST_Request $request ) {
    $p        = $request->get_json_params();
    $handle   = sanitize_text_field( $p['handle'] ?? '@myshop_channel' );
    $topic    = sanitize_text_field( $p['topic'] ?? '' );
    $model_id = sanitize_text_field( $p['model_id'] ?? '' );

    return rest_ensure_response( TelAd_AI_Engine::suggest_names( $handle, $topic, $model_id ) );
}

/* ==================================================================
 * WALLET TOP-UP (Rial gateway + Crypto)
 * ================================================================== */

function telad_rest_wallet_topup( WP_REST_Request $request ) {
    $p      = $request->get_json_params();
    $amount = (int) ( $p['amount'] ?? 0 );
    $method = sanitize_key( $p['payment_method'] ?? 'gateway' );
    $txh    = sanitize_text_field( $p['tx_hash'] ?? '' );

    if ( $amount < 200000 ) {
        return new WP_Error( 'min_deposit', 'حداقل مبلغ شارژ کیف‌پول ۲۰۰,۰۰۰ تومان است.', array( 'status' => 400 ) );
    }

    $s         = telad_get_settings();
    $available = wp_list_pluck( telad_get_enabled_payment_methods(), 'id' );
    if ( ! in_array( $method, $available, true ) ) {
        return new WP_Error( 'method_unavailable', 'این روش پرداخت در حال حاضر فعال نیست.', array( 'status' => 400 ) );
    }

    if ( ! is_user_logged_in() ) {
        return rest_ensure_response( array(
            'ok'      => true,
            'is_demo' => true,
            'amount'  => $amount,
            'message' => 'شارژ ' . telad_format_toman( $amount ) . ' در حالت دمو شبیه‌سازی شد.',
        ) );
    }

    $user_id = get_current_user_id();
    $gateway = (string) ( $s['pay_gateway'] ?? 'zarinpal' );

    // --- Rial gateway ---
    if ( 'gateway' === $method ) {
        if ( empty( $s['pay_merchant'] ) ) {
            return new WP_Error( 'gateway_not_configured', 'درگاه پرداخت هنوز توسط مدیر سایت پیکربندی نشده است.', array( 'status' => 503 ) );
        }

        $deposit = telad_create_pending_deposit( $user_id, $amount, 'gateway', array(
            'gateway'     => $gateway,
            'description' => 'شارژ آنلاین کیف‌پول',
        ) );

        $gw = telad_gateway_create_payment( $amount, $gateway, $s['pay_merchant'], 'شارژ کیف‌پول تل‌اد — سفارش ' . $deposit['reference_code'], $deposit['reference_code'] );

        if ( is_wp_error( $gw ) ) {
            telad_reject_deposit( (int) $deposit['id'], $gw->get_error_message(), 'failed' );
            return new WP_Error( 'gateway_error', $gw->get_error_message(), array( 'status' => 502 ) );
        }

        global $wpdb;
        $wpdb->update( $wpdb->prefix . 'telad_transactions', array( 'gateway_ref' => $gw['gateway_ref'] ), array( 'id' => (int) $deposit['id'] ) );

        return rest_ensure_response( array(
            'ok'             => true,
            'redirect_url'   => $gw['redirect_url'],
            'reference_code' => $deposit['reference_code'],
            'message'        => 'در حال انتقال به درگاه پرداخت...',
        ) );
    }

    // --- Crypto ---
    $assets = telad_crypto_assets();
    $asset  = null;
    foreach ( $assets as $a ) {
        if ( $a['method'] === $method ) {
            $asset = $a;
            break;
        }
    }
    if ( ! $asset || empty( $asset['address'] ) ) {
        return new WP_Error( 'crypto_unavailable', 'این کیف‌پول رمزارزی هنوز توسط مدیر تنظیم نشده است.', array( 'status' => 400 ) );
    }

    $crypto_amount = telad_toman_to_crypto( $amount, $asset['id'] );

    $deposit = telad_create_pending_deposit( $user_id, $amount, $method, array(
        'description'     => 'شارژ کیف‌پول با ' . $asset['label'],
        'crypto_currency' => $asset['id'],
        'crypto_amount'   => (string) $crypto_amount,
        'tx_hash'         => $txh,
    ) );

    return rest_ensure_response( array(
        'ok'             => true,
        'pending'        => true,
        'reference_code' => $deposit['reference_code'],
        'crypto'         => array(
            'asset'    => $asset['id'],
            'label'    => $asset['label'],
            'network'  => $asset['network'],
            'address'  => $asset['address'],
            'amount'   => (string) $crypto_amount,
        ),
        'message'        => 'سفارش شارژ ثبت شد. مبلغ را دقیقاً به آدرس زیر واریز و هش تراکنش را ثبت کنید. پس از تأیید مدیر، موجودی شارژ می‌شود.',
    ) );
}

/* ==================================================================
 * TICKETS
 * ================================================================== */

function telad_rest_tickets_list( WP_REST_Request $request ) {
    global $wpdb;
    if ( ! is_user_logged_in() ) {
        return rest_ensure_response( array( 'ok' => true, 'is_demo' => true, 'tickets' => telad_get_demo_dashboard_payload()['tickets'] ) );
    }
    $rows = $wpdb->get_results(
        $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}telad_tickets WHERE user_id = %d ORDER BY updated_at DESC LIMIT 100", get_current_user_id() ),
        ARRAY_A
    );
    return rest_ensure_response( array( 'ok' => true, 'tickets' => array_map( 'telad_ticket_format', (array) $rows ) ) );
}

function telad_rest_ticket_create( WP_REST_Request $request ) {
    $p = $request->get_json_params();
    $id = telad_ticket_create(
        get_current_user_id(),
        (string) ( $p['subject'] ?? '' ),
        sanitize_key( $p['category'] ?? 'general' ),
        sanitize_key( $p['priority'] ?? 'normal' ),
        (string) ( $p['message'] ?? '' )
    );
    if ( is_wp_error( $id ) ) {
        return $id;
    }
    return rest_ensure_response( array( 'ok' => true, 'ticket_id' => $id, 'message' => 'تیکت شما با موفقیت ثبت شد. کارشناسان پشتیبانی به‌زودی پاسخ می‌دهند.' ) );
}

function telad_rest_ticket_get( WP_REST_Request $request ) {
    global $wpdb;
    $tid = (int) $request['id'];

    if ( ! is_user_logged_in() ) {
        $demo = telad_get_demo_dashboard_payload()['tickets'];
        $t    = null;
        foreach ( $demo as $d ) {
            if ( (int) $d['id'] === $tid ) {
                $t = $d;
                break;
            }
        }
        if ( ! $t ) {
            $t = $demo[0];
        }
        return rest_ensure_response( array(
            'ok'     => true,
            'ticket' => $t,
            'thread' => array(
                array( 'id' => 1, 'is_admin' => 0, 'author' => 'کاربر مهمان (دمو)', 'message' => $t['subject'], 'created_jalali' => $t['created_jalali'], 'created_time' => '۱۰:۰۰' ),
                array( 'id' => 2, 'is_admin' => 1, 'author' => 'پشتیبانی تل‌اد', 'message' => $t['last_message'], 'created_jalali' => $t['updated_jalali'] ?? '', 'created_time' => '۱۱:۳۰' ),
            ),
        ) );
    }

    $ticket = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}telad_tickets WHERE id = %d AND user_id = %d", $tid, get_current_user_id() ), ARRAY_A );
    if ( ! $ticket ) {
        return new WP_Error( 'not_found', 'تیکت پیدا نشد.', array( 'status' => 404 ) );
    }

    $wpdb->update( $wpdb->prefix . 'telad_tickets', array( 'user_unread' => 0 ), array( 'id' => $tid ) );

    return rest_ensure_response( array(
        'ok'     => true,
        'ticket' => telad_ticket_format( $ticket ),
        'thread' => telad_ticket_thread( $tid ),
    ) );
}

function telad_rest_ticket_reply( WP_REST_Request $request ) {
    global $wpdb;
    $tid = (int) $request['id'];
    $p   = $request->get_json_params();

    $ticket = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}telad_tickets WHERE id = %d AND user_id = %d", $tid, get_current_user_id() ), ARRAY_A );
    if ( ! $ticket ) {
        return new WP_Error( 'not_found', 'تیکت پیدا نشد.', array( 'status' => 404 ) );
    }
    if ( 'closed' === $ticket['status'] ) {
        return new WP_Error( 'ticket_closed', 'این تیکت بسته شده است.', array( 'status' => 400 ) );
    }

    $res = telad_ticket_reply( $tid, (string) ( $p['message'] ?? '' ), false, get_current_user_id() );
    if ( is_wp_error( $res ) ) {
        return $res;
    }
    return rest_ensure_response( array( 'ok' => true, 'message' => 'پاسخ شما ثبت شد.', 'thread' => telad_ticket_thread( $tid ) ) );
}

/* ==================================================================
 * USER SETTINGS
 * ================================================================== */

function telad_rest_save_user_settings( WP_REST_Request $request ) {
    if ( ! is_user_logged_in() ) {
        return rest_ensure_response( array( 'ok' => true, 'message' => 'تنظیمات در حالت دمو ذخیره شد.' ) );
    }

    $p       = $request->get_json_params();
    $user_id = get_current_user_id();

    $clean = array(
        'display_name'      => sanitize_text_field( $p['display_name'] ?? '' ),
        'telegram_chat_id'  => sanitize_text_field( $p['telegram_chat_id'] ?? '' ),
        'company_name'      => sanitize_text_field( $p['company_name'] ?? '' ),
        'notify_approved'   => ! empty( $p['notify_approved'] ) ? 1 : 0,
        'notify_declined'   => ! empty( $p['notify_declined'] ) ? 1 : 0,
        'notify_low_budget' => ! empty( $p['notify_low_budget'] ) ? 1 : 0,
    );

    if ( ! empty( $clean['display_name'] ) ) {
        wp_update_user( array( 'ID' => $user_id, 'display_name' => $clean['display_name'] ) );
    }
    update_user_meta( $user_id, 'telad_user_settings', $clean );

    return rest_ensure_response( array( 'ok' => true, 'message' => 'تنظیمات حساب کاربری با موفقیت ذخیره شد.' ) );
}

/* ==================================================================
 * ADMIN ENDPOINTS
 * ================================================================== */

function telad_rest_admin_test_ai( WP_REST_Request $request ) {
    $p     = $request->get_json_params();
    $model = array(
        'label'       => sanitize_text_field( $p['label'] ?? 'Custom Model' ),
        'base_url'    => esc_url_raw( $p['base_url'] ?? '' ),
        'model_id'    => sanitize_text_field( $p['model_id'] ?? '' ),
        'api_key'     => sanitize_text_field( $p['api_key'] ?? '' ),
        'temperature' => (float) ( $p['temperature'] ?? 0.7 ),
        'max_tokens'  => 120,
    );

    $res = TelAd_AI_Engine::test_model( $model );
    if ( is_wp_error( $res ) ) {
        return rest_ensure_response( array( 'ok' => false, 'error' => $res->get_error_message() ) );
    }
    return rest_ensure_response( array( 'ok' => true, 'reply' => $res['content'], 'latency_ms' => $res['latency_ms'] ) );
}

/**
 * Test the foreign-host Relay (ping + Telegram account check through relay).
 */
function telad_rest_admin_test_relay( WP_REST_Request $request ) {
    $p      = $request->get_json_params();
    $url    = esc_url_raw( trim( (string) ( $p['relay_url'] ?? '' ) ) );
    $secret = sanitize_text_field( trim( (string) ( $p['relay_secret'] ?? '' ) ) );

    $res = TelAd_Telegram_Ads_API::ping_relay( $url, $secret );
    if ( is_wp_error( $res ) ) {
        return rest_ensure_response( array( 'ok' => false, 'error' => $res->get_error_message() ) );
    }

    return rest_ensure_response( array( 'ok' => true, 'relay' => $res ) );
}

/**
 * Test the raw Telegram Ads token (only works when the host can reach Telegram).
 */
function telad_rest_admin_test_telegram( WP_REST_Request $request ) {
    $p     = $request->get_json_params();
    $token = sanitize_text_field( $p['token'] ?? '' );

    $res = TelAd_Telegram_Ads_API::get_current_account( $token );
    if ( is_wp_error( $res ) ) {
        return rest_ensure_response( array( 'ok' => false, 'error' => $res->get_error_message() ) );
    }
    return rest_ensure_response( array( 'ok' => true, 'account' => $res ) );
}

/**
 * Run a manual sync of all campaigns via the configured mode.
 */
function telad_rest_admin_relay_token( WP_REST_Request $request ) {
    $p   = $request->get_json_params();
    $res = TelAd_Telegram_Ads_API::relay_set_token(
        sanitize_text_field( $p['token'] ?? '' ),
        esc_url_raw( trim( (string) ( $p['relay_url'] ?? '' ) ) ),
        sanitize_text_field( trim( (string) ( $p['relay_secret'] ?? '' ) ) )
    );
    if ( is_wp_error( $res ) ) {
        return rest_ensure_response( array( 'ok' => false, 'error' => $res->get_error_message() ) );
    }
    return rest_ensure_response( array( 'ok' => true ) );
}

function telad_rest_admin_sync_now( WP_REST_Request $request ) {
    $res = TelAd_Telegram_Ads_API::sync_all_campaigns();
    return rest_ensure_response( array( 'ok' => true, 'result' => $res, 'message' => 'همگام‌سازی انجام شد.' ) );
}

/**
 * Approve / reject a pending deposit order.
 */
function telad_rest_admin_deposit_action( WP_REST_Request $request ) {
    global $wpdb;
    $p       = $request->get_json_params();
    $tx_id   = (int) ( $p['tx_id'] ?? 0 );
    $action  = sanitize_key( $p['action'] ?? 'approve' );
    $note    = sanitize_text_field( $p['note'] ?? '' );
    $tx_hash = sanitize_text_field( $p['tx_hash'] ?? '' );
    $ref     = sanitize_text_field( $p['ref_id'] ?? '' );

    $table = $wpdb->prefix . 'telad_transactions';
    $tx    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND type = 'deposit'", $tx_id ), ARRAY_A );
    if ( ! $tx ) {
        return new WP_Error( 'not_found', 'سفارش پرداخت پیدا نشد.', array( 'status' => 404 ) );
    }

    if ( 'approve' === $action ) {
        if ( $tx_hash ) {
            $wpdb->update( $table, array( 'tx_hash' => $tx_hash ), array( 'id' => $tx_id ) );
        }
        $res = telad_complete_deposit( $tx_id, $ref ? $ref : 'ADMIN-APPROVED' );
        if ( is_wp_error( $res ) ) {
            return $res;
        }
        return rest_ensure_response( array( 'ok' => true, 'message' => 'شارژ کیف‌پول کاربر تأیید شد.' ) );
    }

    telad_reject_deposit( $tx_id, $note ? $note : 'رد شده توسط مدیر', 'rejected' );
    return rest_ensure_response( array( 'ok' => true, 'message' => 'سفارش پرداخت رد شد.' ) );
}

/**
 * Admin reply to a ticket from the admin panel.
 */
function telad_rest_admin_ticket_reply( WP_REST_Request $request ) {
    $p  = $request->get_json_params();
    $res = telad_ticket_reply( (int) ( $p['ticket_id'] ?? 0 ), (string) ( $p['message'] ?? '' ), true, get_current_user_id() );
    if ( is_wp_error( $res ) ) {
        return $res;
    }
    return rest_ensure_response( array( 'ok' => true, 'message' => 'پاسخ ارسال شد.' ) );
}
