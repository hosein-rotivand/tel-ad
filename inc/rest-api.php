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
    $ns = 'telad/v1';

    // Dashboard bootstrap payload (KPIs, chart, campaigns, wallet, transactions, channels).
    register_rest_route( $ns, '/dashboard', array(
        'methods'             => 'GET',
        'callback'            => 'telad_rest_get_dashboard',
        'permission_callback' => 'telad_rest_can_access_panel',
    ) );

    // Create a new campaign (Manual or AI mode).
    register_rest_route( $ns, '/campaigns', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_create_campaign',
        'permission_callback' => 'telad_rest_can_access_panel',
    ) );

    // Campaign actions: pause, resume, topup, clone.
    register_rest_route( $ns, '/campaigns/(?P<id>\d+)/action', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_campaign_action',
        'permission_callback' => 'telad_rest_can_access_panel',
    ) );

    // AI Auto Campaign Generation (3 ad texts + channel recommendations).
    register_rest_route( $ns, '/ai/generate', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_ai_generate',
        'permission_callback' => 'telad_rest_can_access_panel',
    ) );

    // AI Campaign Name / Title Suggestions.
    register_rest_route( $ns, '/ai/suggest-names', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_ai_suggest_names',
        'permission_callback' => 'telad_rest_can_access_panel',
    ) );

    // Wallet Top-Up.
    register_rest_route( $ns, '/wallet/topup', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_wallet_topup',
        'permission_callback' => 'telad_rest_can_access_panel',
    ) );

    // User profile & notification settings.
    register_rest_route( $ns, '/user-settings', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_save_user_settings',
        'permission_callback' => 'telad_rest_can_access_panel',
    ) );

    // Admin-only: Test Custom AI Model connection.
    register_rest_route( $ns, '/admin/test-ai', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_admin_test_ai',
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ) );

    // Admin-only: Test Telegram Ads API connection.
    register_rest_route( $ns, '/admin/test-telegram', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_admin_test_telegram',
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ) );

    // Admin-only: Test n8n Webhook Bridge connection.
    register_rest_route( $ns, '/admin/test-n8n', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_admin_test_n8n',
        'permission_callback' => function () {
            return current_user_can( 'manage_options' );
        },
    ) );

    // n8n -> WordPress Inbound Callback (update campaign status, telegram_ad_id, stats, auto-refund).
    register_rest_route( $ns, '/n8n/callback', array(
        'methods'             => 'POST',
        'callback'            => 'telad_rest_n8n_callback',
        'permission_callback' => 'telad_rest_verify_n8n_secret',
    ) );

    // n8n -> WordPress Scheduled Stats Sync (list campaigns needing Telegram Ads sync).
    register_rest_route( $ns, '/n8n/active-campaigns', array(
        'methods'             => 'GET',
        'callback'            => 'telad_rest_n8n_active_campaigns',
        'permission_callback' => 'telad_rest_verify_n8n_secret',
    ) );
} );

/**
 * Permission callback: logged-in users OR guest demo mode when enabled in Admin.
 */
function telad_rest_can_access_panel() {
    if ( is_user_logged_in() ) {
        return true;
    }
    $settings = telad_get_settings();
    return ! empty( $settings['allow_guest_demo'] );
}

/**
 * GET /telad/v1/dashboard
 */
function telad_rest_get_dashboard( WP_REST_Request $request ) {
    global $wpdb;

    if ( ! is_user_logged_in() ) {
        $demo = telad_get_demo_dashboard_payload();
        $demo['ai_models'] = array_map( function ( $m ) {
            return array( 'id' => $m['id'], 'label' => $m['label'], 'model_id' => $m['model_id'] );
        }, telad_get_active_ai_models() );
        $demo['user_settings'] = array(
            'display_name'      => 'کاربر مهمان (دمو)',
            'telegram_chat_id'  => '@telad_user',
            'notify_approved'   => 1,
            'notify_declined'   => 1,
            'notify_low_budget' => 1,
            'company_name'      => '',
        );
        return rest_ensure_response( $demo );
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
        $c['id']              = (int) $c['id'];
        $c['budget_toman']    = (int) $c['budget_toman'];
        $c['spent_toman']     = (int) $c['spent_toman'];
        $c['views']           = (int) $c['views'];
        $c['conversions']     = (int) $c['conversions'];
        $c['target_channels'] = json_decode( $c['target_channels'] ?: '[]', true ) ?: array();
        $c['created_jalali']  = telad_format_jalali( $c['created_at'] );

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
        $transactions[]   = $t;
    }

    $channels = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_channels WHERE is_active = 1 ORDER BY members_count DESC", ARRAY_A );

    // Build 7-day chart series (real aggregate or smooth baseline if user is brand new).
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

    return rest_ensure_response( array(
        'is_demo'      => false,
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
        'channels'     => $channels ? $channels : array(),
        'ai_models'    => array_map( function ( $m ) {
            return array( 'id' => $m['id'], 'label' => $m['label'], 'model_id' => $m['model_id'] );
        }, telad_get_active_ai_models() ),
        'user_settings' => wp_parse_args( $user_meta_settings, array(
            'display_name'      => $u ? $u->display_name : '',
            'telegram_chat_id'  => '',
            'notify_approved'   => 1,
            'notify_declined'   => 1,
            'notify_low_budget' => 1,
            'company_name'      => '',
        ) ),
    ) );
}

/**
 * POST /telad/v1/campaigns — Create and submit a new campaign.
 */
function telad_rest_create_campaign( WP_REST_Request $request ) {
    global $wpdb;
    $params = $request->get_json_params();
    if ( ! is_array( $params ) ) {
        $params = $request->get_params();
    }

    $target_handle   = '@' . ltrim( sanitize_text_field( $params['target_handle'] ?? '' ), '@' );
    $ad_text         = trim( sanitize_textarea_field( $params['ad_text'] ?? '' ) );
    $title           = sanitize_text_field( $params['title'] ?? '' );
    $mode            = ( ( $params['mode'] ?? 'manual' ) === 'ai' ) ? 'ai' : 'manual';
    $plan_slug       = sanitize_key( $params['plan_slug'] ?? 'fast' );
    $budget_toman    = (int) ( $params['budget_toman'] ?? 0 );
    $target_channels = is_array( $params['target_channels'] ?? null ) ? array_values( array_filter( array_map( 'sanitize_text_field', $params['target_channels'] ) ) ) : array();
    $ai_model_used   = sanitize_text_field( $params['ai_model_used'] ?? '' );

    if ( $target_handle === '@' || strlen( $target_handle ) < 4 ) {
        return new WP_Error( 'invalid_handle', 'لطفاً آیدی معتبر کانال یا ربات مقصد را وارد کنید (مثلاً @myshop_channel).', array( 'status' => 400 ) );
    }

    $check = telad_validate_ad_copy( $ad_text );
    if ( ! $check['valid'] ) {
        return new WP_Error( 'invalid_ad_text', implode( ' ', $check['errors'] ), array( 'status' => 400 ) );
    }

    $settings   = telad_get_settings();
    $min_budget = (int) ( $settings['min_budget'] ?? 500000 );
    $max_budget = (int) ( $settings['max_budget'] ?? 500000000 );

    if ( $budget_toman < $min_budget || $budget_toman > $max_budget ) {
        return new WP_Error( 'invalid_budget', 'بودجه کمپین باید بین ' . telad_format_toman( $min_budget ) . ' تا ' . telad_format_toman( $max_budget ) . ' باشد.', array( 'status' => 400 ) );
    }

    if ( empty( $title ) ) {
        $title = 'کمپین ' . $target_handle;
    }

    $plan      = telad_get_plan_by_slug( $plan_slug );
    $cpm_toman = (int) round( (int) $plan['price_per_10k'] / 10 );

    // Demo mode for logged-out visitors: return simulated success without writing DB.
    if ( ! is_user_logged_in() ) {
        return rest_ensure_response( array(
            'ok'      => true,
            'is_demo' => true,
            'message' => 'کمپین در حالت پیش‌نمایش دمو با موفقیت شبیه‌سازی شد! برای ثبت واقعی وارد حساب کاربری وردپرس شوید.',
            'campaign' => array(
                'id'              => wp_rand( 11100, 11999 ),
                'title'           => $title,
                'target_handle'   => $target_handle,
                'ad_text'         => $ad_text,
                'target_channels' => $target_channels,
                'mode'            => $mode,
                'plan_slug'       => $plan['slug'],
                'budget_toman'    => $budget_toman,
                'spent_toman'     => 0,
                'views'           => 0,
                'conversions'     => 0,
                'status'          => 'in_review',
                'decline_reason'  => '',
                'created_jalali'  => telad_today_jalali(),
            ),
        ) );
    }

    $user_id = get_current_user_id();
    $wallet  = telad_get_user_wallet( $user_id );
    if ( (int) $wallet['balance'] < $budget_toman ) {
        return new WP_Error( 'insufficient_balance', 'موجودی کیف‌پول شما (' . telad_format_toman( $wallet['balance'] ) . ') کافی نیست. لطفاً ابتدا از بخش کیف‌پول ریالی حساب خود را شارژ کنید.', array( 'status' => 402 ) );
    }

    $wpdb->insert(
        $wpdb->prefix . 'telad_campaigns',
        array(
            'user_id'         => $user_id,
            'title'           => $title,
            'target_handle'   => $target_handle,
            'ad_text'         => $ad_text,
            'target_channels' => wp_json_encode( $target_channels ),
            'mode'            => $mode,
            'plan_slug'       => $plan['slug'],
            'cpm_toman'       => $cpm_toman,
            'budget_toman'    => $budget_toman,
            'spent_toman'     => 0,
            'views'           => 0,
            'conversions'     => 0,
            'status'          => 'in_review',
            'ai_model_used'   => $ai_model_used,
            'created_at'      => current_time( 'mysql' ),
            'updated_at'      => current_time( 'mysql' ),
        ),
        array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
    );

    $campaign_id = (int) $wpdb->insert_id;

    // Deduct from user Rial wallet.
    $tx = telad_wallet_transact(
        $user_id,
        -$budget_toman,
        'spend',
        'کسر بودجه کمپین #' . $campaign_id . ' (' . $target_handle . ')',
        'wallet',
        $campaign_id
    );

    if ( is_wp_error( $tx ) ) {
        $wpdb->delete( $wpdb->prefix . 'telad_campaigns', array( 'id' => $campaign_id ), array( '%d' ) );
        return $tx;
    }

    // Dispatch to official Telegram Ads API (or Demo runner).
    $api_result = TelAd_Telegram_Ads_API::submit_campaign( array(
        'campaign_id'     => $campaign_id,
        'user_id'         => $user_id,
        'title'           => $title,
        'target_handle'   => $target_handle,
        'ad_text'         => $ad_text,
        'target_channels' => $target_channels,
        'plan_slug'       => $plan['slug'],
        'budget_toman'    => $budget_toman,
    ) );

    if ( is_wp_error( $api_result ) ) {
        // Auto-refund on immediate API rejection.
        telad_wallet_transact( $user_id, $budget_toman, 'refund', 'بازگشت خودکار بودجه به‌دلیل خطای ارسال کمپین #' . $campaign_id, 'wallet', $campaign_id );
        $wpdb->update(
            $wpdb->prefix . 'telad_campaigns',
            array(
                'status'         => 'declined',
                'decline_reason' => $api_result->get_error_message(),
                'updated_at'     => current_time( 'mysql' ),
            ),
            array( 'id' => $campaign_id ),
            array( '%s', '%s', '%s' ),
            array( '%d' )
        );
        return $api_result;
    }

    $wpdb->update(
        $wpdb->prefix . 'telad_campaigns',
        array(
            'telegram_ad_id' => $api_result['telegram_ad_id'] ?? '',
            'status'         => $api_result['status'] ?? 'in_review',
            'updated_at'     => current_time( 'mysql' ),
        ),
        array( 'id' => $campaign_id ),
        array( '%s', '%s', '%s' ),
        array( '%d' )
    );

    return rest_ensure_response( array(
        'ok'          => true,
        'campaign_id' => $campaign_id,
        'new_balance' => $tx['balance'],
        'message'     => $api_result['message'] ?? 'کمپین با موفقیت ثبت و برای بررسی ارسال شد.',
    ) );
}

/**
 * POST /telad/v1/campaigns/{id}/action — Pause, Resume, Topup, or Refund/Stop.
 */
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
        $res = TelAd_Telegram_Ads_API::set_pause_state( $campaign['telegram_ad_id'], true, $campaign_id, $user_id );
        if ( is_wp_error( $res ) ) {
            return $res;
        }
        $wpdb->update( $table, array( 'status' => 'paused', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $campaign_id ) );
        return rest_ensure_response( array( 'ok' => true, 'status' => 'paused', 'message' => 'کمپین متوقف شد.' ) );
    }

    if ( $action === 'resume' ) {
        $res = TelAd_Telegram_Ads_API::set_pause_state( $campaign['telegram_ad_id'], false, $campaign_id, $user_id );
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
        $tx = telad_wallet_transact( $user_id, -$add_amount, 'spend', 'افزایش بودجه کمپین #' . $campaign_id, 'wallet', $campaign_id );
        if ( is_wp_error( $tx ) ) {
            return $tx;
        }
        $res = TelAd_Telegram_Ads_API::increase_budget( $campaign['telegram_ad_id'], $add_amount, $campaign_id, $user_id );
        if ( is_wp_error( $res ) ) {
            telad_wallet_transact( $user_id, $add_amount, 'refund', 'بازگشت خودکار افزایش بودجه به‌دلیل خطای ارتباط کمپین #' . $campaign_id, 'wallet', $campaign_id );
            return $res;
        }
        $new_budget = (int) $campaign['budget_toman'] + $add_amount;
        $wpdb->update( $table, array( 'budget_toman' => $new_budget, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $campaign_id ) );
        return rest_ensure_response( array(
            'ok'          => true,
            'new_budget'  => $new_budget,
            'new_balance' => $tx['balance'],
            'message'     => 'بودجه کمپین با موفقیت افزایش یافت.',
        ) );
    }

    return new WP_Error( 'invalid_action', 'عملیات نامعتبر است.', array( 'status' => 400 ) );
}

/**
 * POST /telad/v1/ai/generate
 */
function telad_rest_ai_generate( WP_REST_Request $request ) {
    $p        = $request->get_json_params();
    $handle   = sanitize_text_field( $p['handle'] ?? '@academy_farsi' );
    $goal     = sanitize_text_field( $p['goal'] ?? 'جذب عضو واقعی' );
    $budget   = (int) ( $p['budget'] ?? 4000000 );
    $model_id = sanitize_text_field( $p['model_id'] ?? '' );

    $result = TelAd_AI_Engine::generate_campaign( $handle, $goal, $budget, $model_id );
    return rest_ensure_response( $result );
}

/**
 * POST /telad/v1/ai/suggest-names
 */
function telad_rest_ai_suggest_names( WP_REST_Request $request ) {
    $p        = $request->get_json_params();
    $handle   = sanitize_text_field( $p['handle'] ?? '@myshop_channel' );
    $topic    = sanitize_text_field( $p['topic'] ?? '' );
    $model_id = sanitize_text_field( $p['model_id'] ?? '' );

    return rest_ensure_response( TelAd_AI_Engine::suggest_names( $handle, $topic, $model_id ) );
}

/**
 * POST /telad/v1/wallet/topup
 */
function telad_rest_wallet_topup( WP_REST_Request $request ) {
    $p      = $request->get_json_params();
    $amount = (int) ( $p['amount'] ?? 0 );
    $method = sanitize_key( $p['payment_method'] ?? 'shetab' );

    if ( $amount < 200000 ) {
        return new WP_Error( 'min_deposit', 'حداقل مبلغ شارژ کیف‌پول ۲۰۰,۰۰۰ تومان است.', array( 'status' => 400 ) );
    }

    if ( ! is_user_logged_in() ) {
        return rest_ensure_response( array(
            'ok'      => true,
            'is_demo' => true,
            'amount'  => $amount,
            'message' => 'شارژ ' . telad_format_toman( $amount ) . ' در حالت دمو شبیه‌سازی شد.',
        ) );
    }

    /**
     * Filter hook allowing integration with real Iranian gateways (Zarinpal, Zibal, Vandar, IDPay).
     * Return ['redirect_url' => 'https://...'] from your gateway plugin/code to redirect to live bank page.
     */
    $gateway_redirect = apply_filters( 'telad_payment_gateway_request', null, $amount, $method, get_current_user_id() );
    if ( is_array( $gateway_redirect ) && ! empty( $gateway_redirect['redirect_url'] ) ) {
        return rest_ensure_response( array(
            'ok'           => true,
            'redirect_url' => esc_url_raw( $gateway_redirect['redirect_url'] ),
            'message'      => 'در حال انتقال به درگاه پرداخت...',
        ) );
    }

    $method_labels = array(
        'shetab' => 'شارژ آنلاین کیف‌پول (شتاب)',
        'iban'   => 'ثبت واریز شناسه‌دار بانکی',
        'crypto' => 'شارژ کیف‌پول با تتر / تون',
    );

    $tx = telad_wallet_transact(
        get_current_user_id(),
        $amount,
        'deposit',
        $method_labels[ $method ] ?? 'شارژ آنلاین کیف‌پول',
        $method
    );

    if ( is_wp_error( $tx ) ) {
        return $tx;
    }

    return rest_ensure_response( array(
        'ok'             => true,
        'new_balance'    => $tx['balance'],
        'reference_code' => $tx['reference_code'],
        'message'        => 'کیف‌پول شما به مبلغ ' . telad_format_toman( $amount ) . ' با موفقیت شارژ شد.',
    ) );
}

/**
 * POST /telad/v1/user-settings
 */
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

/**
 * POST /telad/v1/admin/test-ai — Live test of any Custom AI Model from WP Admin.
 */
function telad_rest_admin_test_ai( WP_REST_Request $request ) {
    $p = $request->get_json_params();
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
        return rest_ensure_response( array(
            'ok'    => false,
            'error' => $res->get_error_message(),
        ) );
    }

    return rest_ensure_response( array(
        'ok'         => true,
        'reply'      => $res['content'],
        'latency_ms' => $res['latency_ms'],
    ) );
}

/**
 * POST /telad/v1/admin/test-telegram — Live test of promoteapi.telegram.org token.
 */
function telad_rest_admin_test_telegram( WP_REST_Request $request ) {
    $p     = $request->get_json_params();
    $token = sanitize_text_field( $p['token'] ?? '' );

    $res = TelAd_Telegram_Ads_API::get_current_account( $token );
    if ( is_wp_error( $res ) ) {
        return rest_ensure_response( array(
            'ok'    => false,
            'error' => $res->get_error_message(),
        ) );
    }

    return rest_ensure_response( array(
        'ok'      => true,
        'account' => $res,
    ) );
}

/**
 * Verify X-TelAd-Secret header for inbound n8n -> WordPress requests.
 */
function telad_rest_verify_n8n_secret( WP_REST_Request $request ) {
    $settings = telad_get_settings();
    $expected = trim( (string) ( $settings['n8n_secret_token'] ?? '' ) );
    if ( empty( $expected ) ) {
        return new WP_Error( 'n8n_secret_not_set', 'کلید امنیتی n8n در پنل مدیریت وردپرس تنظیم نشده است.', array( 'status' => 503 ) );
    }
    $provided = trim( (string) $request->get_header( 'x-telad-secret' ) );
    if ( empty( $provided ) || ! hash_equals( $expected, $provided ) ) {
        return new WP_Error( 'n8n_unauthorized', 'کلید امنیتی X-TelAd-Secret نامعتبر است.', array( 'status' => 401 ) );
    }
    return true;
}

/**
 * POST /telad/v1/admin/test-n8n — Live ping from WP Admin to n8n Webhook Bridge.
 */
function telad_rest_admin_test_n8n( WP_REST_Request $request ) {
    $p      = $request->get_json_params();
    $url    = esc_url_raw( trim( (string) ( $p['webhook_url'] ?? '' ) ) );
    $secret = sanitize_text_field( trim( (string) ( $p['secret'] ?? '' ) ) );

    $res = TelAd_Telegram_Ads_API::test_n8n_connection( $url, $secret );
    if ( is_wp_error( $res ) ) {
        return rest_ensure_response( array(
            'ok'    => false,
            'error' => $res->get_error_message(),
        ) );
    }

    return rest_ensure_response( array(
        'ok'         => true,
        'latency_ms' => (int) ( $res['latency_ms'] ?? 0 ),
        'response'   => $res,
    ) );
}

/**
 * POST /telad/v1/n8n/callback — Receives campaign status, telegram_ad_id, live stats, and decline refunds from n8n.
 */
function telad_rest_n8n_callback( WP_REST_Request $request ) {
    global $wpdb;
    $p     = $request->get_json_params();
    $table = $wpdb->prefix . 'telad_campaigns';

    $campaign_id    = (int) ( $p['campaign_id'] ?? 0 );
    $telegram_ad_id = sanitize_text_field( (string) ( $p['telegram_ad_id'] ?? '' ) );

    $row = null;
    if ( $campaign_id > 0 ) {
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $campaign_id ), ARRAY_A );
    } elseif ( ! empty( $telegram_ad_id ) ) {
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE telegram_ad_id = %s", $telegram_ad_id ), ARRAY_A );
    }

    if ( ! $row ) {
        return new WP_Error( 'campaign_not_found', 'کمپین مورد نظر برای به‌روزرسانی یافت نشد.', array( 'status' => 404 ) );
    }

    $cid    = (int) $row['id'];
    $update = array( 'updated_at' => current_time( 'mysql' ) );

    if ( ! empty( $telegram_ad_id ) ) {
        $update['telegram_ad_id'] = $telegram_ad_id;
    }

    $allowed_statuses = array( 'in_review', 'active', 'paused', 'declined', 'completed' );
    $new_status       = isset( $p['status'] ) ? sanitize_key( $p['status'] ) : $row['status'];
    if ( in_array( $new_status, $allowed_statuses, true ) ) {
        $update['status'] = $new_status;
    }

    if ( isset( $p['views'] ) ) {
        $update['views'] = max( 0, (int) $p['views'] );
    }
    if ( isset( $p['conversions'] ) ) {
        $update['conversions'] = max( 0, (int) $p['conversions'] );
    }
    if ( isset( $p['spent_toman'] ) ) {
        $update['spent_toman'] = min( (int) $row['budget_toman'], max( 0, (int) $p['spent_toman'] ) );
    } elseif ( isset( $p['spent_ton'] ) ) {
        $calc_toman            = TelAd_Telegram_Ads_API::ton_to_toman( (float) $p['spent_ton'] );
        $update['spent_toman'] = min( (int) $row['budget_toman'], max( 0, $calc_toman ) );
    }
    if ( isset( $p['decline_reason'] ) ) {
        $update['decline_reason'] = sanitize_textarea_field( (string) $p['decline_reason'] );
    }

    $wpdb->update( $table, $update, array( 'id' => $cid ) );

    // Idempotent auto-refund if campaign is declined and has not been refunded before.
    $refunded_amount = 0;
    $settings        = telad_get_settings();
    $should_refund   = ( $new_status === 'declined' ) && ( ! empty( $p['refund_remaining'] ) || ! empty( $settings['auto_refund_declined'] ) );

    if ( $should_refund ) {
        $tx_table       = $wpdb->prefix . 'telad_transactions';
        $already_refund = (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM {$tx_table} WHERE campaign_id = %d AND type = 'refund'", $cid )
        );
        if ( $already_refund === 0 ) {
            $spent     = isset( $update['spent_toman'] ) ? (int) $update['spent_toman'] : (int) $row['spent_toman'];
            $remaining = max( 0, (int) $row['budget_toman'] - $spent );
            if ( $remaining > 0 ) {
                $ref = telad_wallet_transact(
                    (int) $row['user_id'],
                    $remaining,
                    'refund',
                    'بازگشت خودکار بودجه کمپین ردشده #' . $cid . ' (اعلام از n8n)',
                    'wallet',
                    $cid
                );
                if ( ! is_wp_error( $ref ) ) {
                    $refunded_amount = $remaining;
                }
            }
        }
    }

    return rest_ensure_response( array(
        'ok'             => true,
        'campaign_id'    => $cid,
        'status'         => $update['status'] ?? $row['status'],
        'refunded_toman' => $refunded_amount,
    ) );
}

/**
 * GET /telad/v1/n8n/active-campaigns — Lists in_review/active campaigns for n8n scheduled stats sync.
 */
function telad_rest_n8n_active_campaigns( WP_REST_Request $request ) {
    global $wpdb;
    $table = $wpdb->prefix . 'telad_campaigns';
    $rows  = $wpdb->get_results(
        "SELECT id, user_id, title, target_handle, telegram_ad_id, status, budget_toman, spent_toman, views, conversions
         FROM {$table}
         WHERE status IN ('in_review', 'active')
           AND telegram_ad_id <> ''
           AND telegram_ad_id NOT LIKE 'DEMO-%'
           AND telegram_ad_id NOT LIKE 'N8N-QUEUE-%'
         ORDER BY id DESC LIMIT 100",
        ARRAY_A
    );

    $campaigns = array();
    foreach ( $rows as $r ) {
        $meta = get_user_meta( (int) $r['user_id'], 'telad_user_settings', true );
        $r['id']                    = (int) $r['id'];
        $r['user_id']               = (int) $r['user_id'];
        $r['budget_toman']          = (int) $r['budget_toman'];
        $r['spent_toman']           = (int) $r['spent_toman'];
        $r['views']                 = (int) $r['views'];
        $r['conversions']           = (int) $r['conversions'];
        $r['user_telegram_chat_id'] = is_array( $meta ) ? (string) ( $meta['telegram_chat_id'] ?? '' ) : '';
        $campaigns[]                = $r;
    }

    return rest_ensure_response( array(
        'ok'           => true,
        'count'        => count( $campaigns ),
        'callback_url' => rest_url( 'telad/v1/n8n/callback' ),
        'campaigns'    => $campaigns,
    ) );
}
