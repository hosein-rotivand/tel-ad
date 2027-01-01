<?php
/**
 * TelAd WordPress Admin Dashboard (پنل مدیریت تل‌اد)
 *
 * Tabs: Overview + Site/API info, Campaigns, Custom AI Models, Telegram Ads API & Foreign Relay,
 * Payments (Rial gateway + Crypto), Support Tickets, Speed Plans, Channel Bank.
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register top-level WordPress Admin menu & subpages.
 */
function telad_register_admin_menu() {
    add_menu_page(
        'پنل مدیریت تل‌اد',
        'تل‌اد (TelAd)',
        'manage_options',
        'telad-admin',
        'telad_render_admin_page',
        'dashicons-megaphone',
        3
    );

    $subpages = array(
        'telad-admin'           => 'داشبورد و وضعیت سایت',
        'telad-admin-campaigns' => 'مدیریت کمپین‌ها',
        'telad-admin-telegram'  => 'API تلگرام و سرور خارج',
        'telad-admin-bot'       => 'ربات تلگرام',
        'telad-admin-payments'  => 'پرداخت‌ها و برندینگ',
        'telad-admin-wallets'   => 'کیف پول‌های کاربران',
        'telad-admin-tickets'   => 'پشتیبانی (تیکت‌ها)',
        'telad-admin-ai'        => 'مدل‌های هوش مصنوعی (AI)',
        'telad-admin-pricing'   => 'تعرفه‌ها و پلن‌ها',
        'telad-admin-channels'  => 'بانک کانال‌های هدف',
    );

    foreach ( $subpages as $slug => $label ) {
        add_submenu_page(
            'telad-admin',
            $label . ' — تل‌اد',
            $label,
            'manage_options',
            $slug,
            'telad_render_admin_page'
        );
    }
}
add_action( 'admin_menu', 'telad_register_admin_menu' );

/**
 * Enqueue Admin CSS & JS strictly on TelAd admin screens.
 */
function telad_enqueue_admin_assets( $hook ) {
    if ( strpos( (string) $hook, 'telad-admin' ) === false ) {
        return;
    }

    wp_enqueue_style(
        'telad-fonts-admin',
        TELAD_URI . '/assets/css/telad-fonts.css',
        array(),
        TELAD_VERSION
    );
    wp_enqueue_style(
        'telad-admin-css',
        TELAD_URI . '/assets/css/telad-admin.css',
        array( 'telad-fonts-admin' ),
        TELAD_VERSION
    );
    wp_enqueue_script(
        'telad-admin-js',
        TELAD_URI . '/assets/js/telad-admin.js',
        array(),
        TELAD_VERSION,
        true
    );

    wp_localize_script( 'telad-admin-js', 'TELAD_ADMIN', array(
        'restUrl' => esc_url_raw( rest_url( 'telad/v1' ) ),
        'nonce'   => wp_create_nonce( 'wp_rest' ),
    ) );
}
add_action( 'admin_enqueue_scripts', 'telad_enqueue_admin_assets' );

/**
 * Store a relay ping result (shown on overview).
 */
function telad_store_relay_status( $res ) {
    if ( is_wp_error( $res ) ) {
        update_option( 'telad_relay_status', array(
            'ok'         => false,
            'error'      => $res->get_error_message(),
            'checked_at' => current_time( 'mysql' ),
        ), false );
        return;
    }

    $status = array(
        'ok'            => true,
        'latency_ms'    => (int) ( $res['latency_ms'] ?? 0 ),
        'version'       => (string) ( $res['version'] ?? '' ),
        'php'           => (string) ( $res['php_version'] ?? '' ),
        'telegram_ok'   => ! empty( $res['telegram_ok'] ),
        'telegram_error'=> (string) ( $res['telegram_error'] ?? '' ),
        'checked_at'    => current_time( 'mysql' ),
    );

    if ( ! empty( $res['telegram'] ) ) {
        $status['account'] = $res['telegram'];
        update_option( 'telad_tg_account', $res['telegram'], false );
    }

    update_option( 'telad_relay_status', $status, false );
}

/**
 * Process all Admin POST form submissions safely with nonce checks.
 */
function telad_handle_admin_actions() {
    if ( ! current_user_can( 'manage_options' ) || empty( $_POST['telad_admin_action'] ) ) {
        return;
    }

    check_admin_referer( 'telad_admin_save', 'telad_admin_nonce' );

    global $wpdb;
    $action   = sanitize_key( $_POST['telad_admin_action'] );
    $settings = telad_get_settings();
    $notice   = '';
    $error    = '';

    /* ---------- AI models & prompts ---------- */
    if ( 'save_ai_models' === $action ) {
        $raw_models = isset( $_POST['ai_models'] ) && is_array( $_POST['ai_models'] ) ? $_POST['ai_models'] : array();
        $cleaned    = array();

        foreach ( $raw_models as $idx => $m ) {
            $label    = sanitize_text_field( wp_unslash( $m['label'] ?? '' ) );
            $base_url = esc_url_raw( trim( wp_unslash( $m['base_url'] ?? '' ) ) );
            $model_id = sanitize_text_field( trim( wp_unslash( $m['model_id'] ?? '' ) ) );
            if ( empty( $label ) && empty( $model_id ) ) {
                continue;
            }
            $id = sanitize_key( $m['id'] ?? ( 'model-' . $idx . '-' . wp_rand( 100, 999 ) ) );
            if ( empty( $id ) ) {
                $id = 'custom-model-' . $idx;
            }
            $cleaned[] = array(
                'id'          => $id,
                'label'       => $label ? $label : $model_id,
                'provider'    => sanitize_text_field( wp_unslash( $m['provider'] ?? 'Custom Endpoint' ) ),
                'base_url'    => $base_url,
                'model_id'    => $model_id,
                'api_key'     => sanitize_text_field( trim( wp_unslash( $m['api_key'] ?? '' ) ) ),
                'temperature' => max( 0, min( 2, (float) ( $m['temperature'] ?? 0.7 ) ) ),
                'max_tokens'  => max( 100, min( 8000, (int) ( $m['max_tokens'] ?? 700 ) ) ),
                'enabled'     => ! empty( $m['enabled'] ) ? 1 : 0,
            );
        }

        if ( ! empty( $cleaned ) ) {
            update_option( 'telad_ai_models', $cleaned );
        }

        $settings['ai_default_model_id']     = sanitize_key( $_POST['ai_default_model_id'] ?? ( $cleaned[0]['id'] ?? '' ) );
        $settings['ai_prompt_ad_copy']       = sanitize_textarea_field( wp_unslash( $_POST['ai_prompt_ad_copy'] ?? $settings['ai_prompt_ad_copy'] ) );
        $settings['ai_prompt_campaign_name'] = sanitize_textarea_field( wp_unslash( $_POST['ai_prompt_campaign_name'] ?? $settings['ai_prompt_campaign_name'] ) );
        $settings['ai_prompt_moderation']    = sanitize_textarea_field( wp_unslash( $_POST['ai_prompt_moderation'] ?? $settings['ai_prompt_moderation'] ) );
        update_option( 'telad_settings', $settings );
        $notice = 'تنظیمات مدل‌های سفارشی هوش مصنوعی و پرامپت‌ها ذخیره شد.';
    }

    /* ---------- Telegram Ads API / Relay / FX ---------- */
    if ( 'save_telegram_api' === $action ) {
        $raw_mode                = sanitize_key( $_POST['tg_api_mode'] ?? 'demo' );
        $settings['tg_api_mode'] = in_array( $raw_mode, array( 'demo', 'relay', 'live' ), true ) ? $raw_mode : 'demo';

        $relay_url               = esc_url_raw( trim( wp_unslash( $_POST['relay_url'] ?? '' ) ) );
        $settings['relay_url']   = $relay_url;
        $settings['relay_secret']= sanitize_text_field( trim( wp_unslash( $_POST['relay_secret'] ?? '' ) ) );
        $settings['relay_timeout']= max( 10, min( 120, (int) ( $_POST['relay_timeout'] ?? 40 ) ) );

        $settings['tg_api_token']        = sanitize_text_field( trim( wp_unslash( $_POST['tg_api_token'] ?? '' ) ) );
        $settings['tg_account_currency'] = in_array( $_POST['tg_account_currency'] ?? 'TON', array( 'TON', 'EUR', 'XTR' ), true ) ? $_POST['tg_account_currency'] : 'TON';
        $settings['ton_usd_rate']        = max( 0.0001, (float) ( $_POST['ton_usd_rate'] ?? 0.68 ) );
        $settings['usd_toman_rate']      = max( 1000, (float) ( $_POST['usd_toman_rate'] ?? 294000 ) );
        $settings['fx_buffer_percent']   = max( 0, min( 50, (float) ( $_POST['fx_buffer_percent'] ?? 3 ) ) );
        $settings['usdt_usd_rate']       = max( 0.5, min( 1.5, (float) ( $_POST['usdt_usd_rate'] ?? 1 ) ) );
        $settings['auto_submit_to_tg']   = ! empty( $_POST['auto_submit_to_tg'] ) ? 1 : 0;
        $settings['auto_refund_declined']= ! empty( $_POST['auto_refund_declined'] ) ? 1 : 0;
        $settings['auto_sync_stats']     = ! empty( $_POST['auto_sync_stats'] ) ? 1 : 0;
        $settings['sync_interval']       = max( 5, min( 1440, (int) ( $_POST['sync_interval'] ?? 15 ) ) );

        update_option( 'telad_settings', $settings );
        telad_clear_cron_scheduled_only();
        $notice = 'تنظیمات API تلگرام ادز، پل سرور خارج و نرخ‌های خزانه ذخیره شد.';

        if ( 'relay' === $settings['tg_api_mode'] && empty( $relay_url ) ) {
            $error = 'حالت «پل سرور خارج» انتخاب شده اما آدرس Relay وارد نشده است؛ سیستم فعلاً در حالت دمو اجرا می‌شود.';
        }
    }

    /* ---------- Pricing & Speed Plans ---------- */
    if ( 'save_pricing' === $action ) {
        $raw_plans = isset( $_POST['plans'] ) && is_array( $_POST['plans'] ) ? $_POST['plans'] : array();
        $plans     = array();
        $rec_slug  = sanitize_key( $_POST['recommended_plan'] ?? 'fast' );

        foreach ( $raw_plans as $p ) {
            $slug = sanitize_key( $p['slug'] ?? '' );
            if ( empty( $slug ) ) {
                continue;
            }
            $plans[] = array(
                'slug'           => $slug,
                'name'           => sanitize_text_field( wp_unslash( $p['name'] ?? $slug ) ),
                'price_per_10k'  => max( 50000, (int) ( $p['price_per_10k'] ?? 400000 ) ),
                'cpm_ton'        => max( 0.01, (float) ( $p['cpm_ton'] ?? 0.12 ) ),
                'priority_label' => sanitize_text_field( wp_unslash( $p['priority_label'] ?? '' ) ),
                'subtitle'       => sanitize_text_field( wp_unslash( $p['subtitle'] ?? '' ) ),
                'start_time'     => sanitize_text_field( wp_unslash( $p['start_time'] ?? '' ) ),
                'recommended'    => ( $slug === $rec_slug ) ? 1 : 0,
            );
        }
        if ( ! empty( $plans ) ) {
            update_option( 'telad_speed_plans', $plans );
        }
        $settings['min_budget']  = max( 100000, (int) ( $_POST['min_budget'] ?? 500000 ) );
        $settings['max_budget']  = max( 1000000, (int) ( $_POST['max_budget'] ?? 500000000 ) );
        $settings['vat_percent'] = max( 0, min( 30, (float) ( $_POST['vat_percent'] ?? 0 ) ) );
        update_option( 'telad_settings', $settings );
        $notice = 'تعرفه‌ها و پلن‌های سرعت به‌روزرسانی شد.';
    }

    /* ---------- Channel bank ---------- */
    if ( 'add_channel' === $action ) {
        $handle = '@' . ltrim( sanitize_text_field( wp_unslash( $_POST['ch_handle'] ?? '' ) ), '@' );
        $title  = sanitize_text_field( wp_unslash( $_POST['ch_title'] ?? '' ) );
        if ( strlen( $handle ) > 2 && ! empty( $title ) ) {
            $wpdb->replace(
                $wpdb->prefix . 'telad_channels',
                array(
                    'handle'        => $handle,
                    'title'         => $title,
                    'category'      => sanitize_text_field( wp_unslash( $_POST['ch_category'] ?? 'عمومی' ) ),
                    'members_count' => max( 1000, (int) ( $_POST['ch_members'] ?? 10000 ) ),
                    'avg_views'     => max( 100, (int) ( $_POST['ch_views'] ?? 2000 ) ),
                    'avatar_letter' => mb_substr( $title, 0, 1, 'UTF-8' ),
                    'is_active'     => 1,
                ),
                array( '%s', '%s', '%s', '%d', '%d', '%s', '%d' )
            );
            $notice = 'کانال ' . $handle . ' به بانک کانال‌ها اضافه شد.';
        }
    }

    if ( 'delete_channel' === $action ) {
        $ch_id = (int) ( $_POST['channel_id'] ?? 0 );
        if ( $ch_id > 0 ) {
            $wpdb->delete( $wpdb->prefix . 'telad_channels', array( 'id' => $ch_id ), array( '%d' ) );
            $notice = 'کانال مورد نظر حذف شد.';
        }
    }

    /* ---------- Campaign moderation ---------- */
    if ( 'update_campaign' === $action ) {
        $cid    = (int) ( $_POST['campaign_id'] ?? 0 );
        $status = sanitize_key( $_POST['status'] ?? 'in_review' );
        $reason = sanitize_textarea_field( wp_unslash( $_POST['decline_reason'] ?? '' ) );
        $views  = max( 0, (int) ( $_POST['views'] ?? 0 ) );
        $convs  = max( 0, (int) ( $_POST['conversions'] ?? 0 ) );
        $spent  = max( 0, (int) ( $_POST['spent_toman'] ?? 0 ) );
        $refund = ! empty( $_POST['refund_remaining'] );

        $table = $wpdb->prefix . 'telad_campaigns';
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $cid ), ARRAY_A );
        if ( $row ) {
            $wpdb->update(
                $table,
                array(
                    'status'         => $status,
                    'decline_reason' => $reason,
                    'views'          => $views,
                    'conversions'    => $convs,
                    'spent_toman'    => min( (int) $row['budget_toman'], $spent ),
                    'updated_at'     => current_time( 'mysql' ),
                ),
                array( 'id' => $cid )
            );

            if ( $refund && $status === 'declined' ) {
                $remaining = max( 0, (int) $row['budget_toman'] - $spent );
                if ( $remaining > 0 ) {
                    telad_wallet_transact( (int) $row['user_id'], $remaining, 'refund', 'بازگشت خودکار بودجه کمپین ردشده #' . $cid, 'wallet', $cid );
                }
                $wpdb->update( $table, array( 'refunded' => 1 ), array( 'id' => $cid ) );
            }
            $notice = 'وضعیت کمپین #' . $cid . ' به‌روزرسانی شد.';
        }
    }

    if ( 'sync_campaign' === $action ) {
        $cid = (int) ( $_POST['campaign_id'] ?? 0 );
        $res = TelAd_Telegram_Ads_API::sync_campaign( $cid );
        if ( is_wp_error( $res ) ) {
            $error = $res->get_error_message();
        } else {
            $notice = 'آمار کمپین #' . $cid . ' از Telegram Ads همگام‌سازی شد.';
        }
    }

    /* ---------- Payments & branding ---------- */
    if ( 'save_payments_branding' === $action ) {
        $settings['brand_name']            = sanitize_text_field( wp_unslash( $_POST['brand_name'] ?? 'تل‌اد' ) );
        $settings['brand_badge']           = sanitize_text_field( wp_unslash( $_POST['brand_badge'] ?? 'نسخه رسمی' ) );
        $settings['custom_logo_url']       = esc_url_raw( trim( wp_unslash( $_POST['custom_logo_url'] ?? '' ) ) );
        $settings['allow_guest_demo']      = ! empty( $_POST['allow_guest_demo'] ) ? 1 : 0;
        $settings['enable_mini_app']       = ! empty( $_POST['enable_mini_app'] ) ? 1 : 0;
        $settings['telegram_bot_username'] = sanitize_text_field( wp_unslash( $_POST['telegram_bot_username'] ?? '@telad_ir_bot' ) );
        $settings['support_telegram']      = sanitize_text_field( wp_unslash( $_POST['support_telegram'] ?? '@telad_support' ) );

        $settings['pay_gateway_enabled'] = ! empty( $_POST['pay_gateway_enabled'] ) ? 1 : 0;
        $gw                              = sanitize_key( $_POST['pay_gateway'] ?? 'zarinpal' );
        $settings['pay_gateway']         = array_key_exists( $gw, telad_gateways() ) ? $gw : 'zarinpal';
        $settings['pay_merchant']        = sanitize_text_field( trim( wp_unslash( $_POST['pay_merchant'] ?? '' ) ) );

        $settings['pay_crypto_enabled']          = ! empty( $_POST['pay_crypto_enabled'] ) ? 1 : 0;
        $settings['pay_crypto_ton_address']      = sanitize_text_field( trim( wp_unslash( $_POST['pay_crypto_ton_address'] ?? '' ) ) );
        $settings['pay_crypto_usdt_trc20_address']= sanitize_text_field( trim( wp_unslash( $_POST['pay_crypto_usdt_trc20_address'] ?? '' ) ) );
        $settings['pay_crypto_usdt_ton_address'] = sanitize_text_field( trim( wp_unslash( $_POST['pay_crypto_usdt_ton_address'] ?? '' ) ) );

        update_option( 'telad_settings', $settings );
        $notice = 'تنظیمات پرداخت، کیف‌پول و برندینگ ذخیره شد.';
    }

    /* ---------- Official Telegram bot ---------- */
    if ( 'save_bot' === $action ) {
        $settings['bot_enabled']       = ! empty( $_POST['bot_enabled'] ) ? 1 : 0;
        $settings['bot_username']      = ltrim( sanitize_text_field( trim( wp_unslash( $_POST['bot_username'] ?? '' ) ) ), '@' );
        $settings['bot_notify_users']  = ! empty( $_POST['bot_notify_users'] ) ? 1 : 0;
        $settings['bot_notify_admins'] = ! empty( $_POST['bot_notify_admins'] ) ? 1 : 0;
        $settings['min_channel_subs']  = max( 0, (int) ( $_POST['min_channel_subs'] ?? 1000 ) );

        $new_token = trim( sanitize_text_field( wp_unslash( $_POST['bot_token'] ?? '' ) ) );
        if ( $new_token ) {
            if ( ! preg_match( '/^\d{6,14}:[A-Za-z0-9_-]{30,40}$/', $new_token ) ) {
                $error = 'فرمت توکن ربات نامعتبر است. توکن را کامل از @BotFather کپی کنید (مثل 123456789:AA...).';
                $new_token = '';
            } else {
                $settings['bot_token'] = $new_token;
            }
        }

        update_option( 'telad_settings', $settings );

        if ( ! $error ) {
            if ( $settings['bot_enabled'] && ! empty( $settings['bot_token'] ) ) {
                $sync = telad_bot_sync_webhook();
                if ( is_wp_error( $sync ) ) {
                    $error = 'تنظیمات ذخیره شد، اما ثبت وبهوک ربات ناموفق بود: ' . $sync->get_error_message();
                } else {
                    $notice = 'ربات تلگرام فعال شد' . ( ! empty( $sync['me']['username'] ) ? ' (@' . $sync['me']['username'] . ')' : '' ) . ' و وبهوک آن روی سرور خارج ثبت شد.';
                }
            } else {
                $notice = 'تنظیمات ربات تلگرام ذخیره شد.';
            }
        }
    }

    if ( 'bot_resync' === $action ) {
        $sync = telad_bot_sync_webhook();
        if ( is_wp_error( $sync ) ) {
            $error = $sync->get_error_message();
        } else {
            $notice = 'وبهوک ربات دوباره روی تلگرام ثبت شد.';
        }
    }

    /* ---------- Deposit approve / reject ---------- */
    if ( 'deposit_action' === $action ) {
        $tx_id = (int) ( $_POST['tx_id'] ?? 0 );
        $act   = sanitize_key( $_POST['deposit_act'] ?? 'approve' );
        $txh   = sanitize_text_field( trim( wp_unslash( $_POST['tx_hash'] ?? '' ) ) );
        $ref   = sanitize_text_field( trim( wp_unslash( $_POST['ref_id'] ?? '' ) ) );
        $note  = sanitize_text_field( trim( wp_unslash( $_POST['note'] ?? '' ) ) );
        $table = $wpdb->prefix . 'telad_transactions';
        $tx    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND type = 'deposit'", $tx_id ), ARRAY_A );

        if ( ! $tx ) {
            $error = 'سفارش پرداخت پیدا نشد.';
        } elseif ( 'approve' === $act ) {
            if ( $txh ) {
                $wpdb->update( $table, array( 'tx_hash' => $txh ), array( 'id' => $tx_id ) );
            }
            $res = telad_complete_deposit( $tx_id, $ref ? $ref : 'ADMIN-APPROVED' );
            if ( is_wp_error( $res ) ) {
                $error = $res->get_error_message();
            } else {
                $u      = get_userdata( (int) $tx['user_id'] );
                $notice = 'سفارش ' . $tx['reference_code'] . ' تأیید شد و ' . telad_format_toman( abs( (int) $tx['amount'] ) ) . ' به کیف‌پول ' . ( $u ? $u->display_name : 'کاربر' ) . ' اضافه شد.';
            }
        } else {
            telad_reject_deposit( $tx_id, $note ? $note : 'رد شده توسط مدیر', 'rejected' );
            $notice = 'سفارش ' . $tx['reference_code'] . ' رد شد.';
        }
    }

    /* ---------- Manual wallet adjust ---------- */
    if ( 'manual_wallet_adjust' === $action ) {
        $uid  = (int) ( $_POST['target_user_id'] ?? 0 );
        $amt  = (int) ( $_POST['adjust_amount'] ?? 0 );
        $dir  = ( ( $_POST['adjust_dir'] ?? 'credit' ) === 'debit' ) ? -1 : 1;
        $note = sanitize_text_field( wp_unslash( $_POST['adjust_note'] ?? 'تنظیم دستی موجودی توسط مدیریت' ) );

        if ( $uid > 0 && $amt > 0 ) {
            $res = telad_wallet_transact( $uid, $amt * $dir, $dir > 0 ? 'deposit' : 'spend', $note, 'admin' );
            if ( is_wp_error( $res ) ) {
                $error = $res->get_error_message();
            } else {
                $notice = 'موجودی کیف‌پول کاربر به‌روزرسانی شد. موجودی جدید: ' . telad_format_toman( $res['balance'] );
            }
        }
    }

    /* ---------- Tickets ---------- */
    if ( 'reply_ticket' === $action ) {
        $tid = (int) ( $_POST['ticket_id'] ?? 0 );
        $res = telad_ticket_reply( $tid, wp_unslash( $_POST['ticket_message'] ?? '' ), true, get_current_user_id() );
        if ( is_wp_error( $res ) ) {
            $error = $res->get_error_message();
        } else {
            $notice = 'پاسخ شما به تیکت TKT-' . ( 1000 + $tid ) . ' ارسال شد.';
        }
    }

    if ( 'close_ticket' === $action ) {
        $tid = (int) ( $_POST['ticket_id'] ?? 0 );
        $wpdb->update( $wpdb->prefix . 'telad_tickets', array( 'status' => 'closed', 'admin_unread' => 0, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $tid ) );
        $notice = 'تیکت بسته شد.';
    }

    if ( 'reopen_ticket' === $action ) {
        $tid = (int) ( $_POST['ticket_id'] ?? 0 );
        $wpdb->update( $wpdb->prefix . 'telad_tickets', array( 'status' => 'open', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $tid ) );
        $notice = 'تیکت بازگشایی شد.';
    }

    if ( $notice ) {
        set_transient( 'telad_admin_notice', $notice, 30 );
    }
    if ( $error ) {
        set_transient( 'telad_admin_error', $error, 30 );
    }

    $redirect_page = isset( $_POST['telad_return_page'] ) ? sanitize_key( $_POST['telad_return_page'] ) : 'telad-admin';
    if ( ! $redirect_page || strpos( $redirect_page, 'telad-admin' ) !== 0 ) {
        $redirect_page = 'telad-admin';
    }
    $args = array();
    if ( ! empty( $_POST['telad_ticket_id'] ) ) {
        $args['ticket_id'] = (int) $_POST['telad_ticket_id'];
    }

    wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . $redirect_page ) ) );
    exit;
}
add_action( 'admin_init', 'telad_handle_admin_actions' );

/**
 * Re-schedule the cron after interval change.
 */
function telad_clear_cron_scheduled_only() {
    wp_clear_scheduled_hook( 'telad_sync_stats_event' );
}

/**
 * Small status pill helper for admin.
 */
function telad_admin_pill( $text, $type = 'muted' ) {
    return '<span class="telad-adm-pill telad-adm-pill-' . esc_attr( $type ) . '">' . esc_html( $text ) . '</span>';
}

/**
 * Compute site & API status info array.
 */
function telad_get_site_status() {
    global $wpdb;
    $s            = telad_get_settings();
    $mode         = TelAd_Telegram_Ads_API::get_mode();
    $relay_status = get_option( 'telad_relay_status', array() );
    $account      = get_option( 'telad_tg_account', array() );
    $gws          = telad_gateways();

    $upload_max = wp_max_upload_size();

    return array(
        'site_url'          => home_url( '/' ),
        'ssl'               => is_ssl(),
        'wp_version'        => get_bloginfo( 'version' ),
        'php_version'       => PHP_VERSION,
        'curl'              => function_exists( 'curl_init' ),
        'openssl'           => function_exists( 'openssl_encrypt' ),
        'upload_max'        => $upload_max,
        'memory_limit'      => WP_MEMORY_LIMIT,
        'cron_disabled'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
        'next_cron'         => wp_next_scheduled( 'telad_sync_stats_event' ),
        'api_mode'          => $mode,
        'api_mode_setting'  => $s['tg_api_mode'],
        'relay_url'         => $s['relay_url'],
        'relay_status'      => is_array( $relay_status ) ? $relay_status : array(),
        'account'           => is_array( $account ) ? $account : array(),
        'last_sync'         => get_option( 'telad_last_sync', '' ),
        'gateway'           => $gws[ $s['pay_gateway'] ]['label'] ?? $s['pay_gateway'],
        'gateway_ready'     => ! empty( $s['pay_gateway_enabled'] ) && ! empty( $s['pay_merchant'] ),
        'crypto_ready'      => array_filter( array(
            $s['pay_crypto_ton_address'] ?? '',
            $s['pay_crypto_usdt_trc20_address'] ?? '',
            $s['pay_crypto_usdt_ton_address'] ?? '',
        ) ),
        'pending_deposits'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}telad_transactions WHERE type = 'deposit' AND status = 'pending'" ),
        'open_tickets'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}telad_tickets WHERE status IN ('pending','open')" ),
        'total_users'       => (int) count_users()['total_users'],
        'total_campaigns'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}telad_campaigns" ),
        'active_campaigns'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}telad_campaigns WHERE status = 'active'" ),
        'review_campaigns'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}telad_campaigns WHERE status = 'in_review'" ),
        'ai_models'         => count( telad_get_active_ai_models() ),
    );
}

/**
 * Render the active TelAd Admin Page.
 */
function telad_render_admin_page() {
    $page     = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'telad-admin';
    $settings = telad_get_settings();
    $notice   = get_transient( 'telad_admin_notice' );
    $error    = get_transient( 'telad_admin_error' );
    delete_transient( 'telad_admin_notice' );
    delete_transient( 'telad_admin_error' );

    $nav_items = array(
        'telad-admin'           => 'داشبورد و وضعیت سایت',
        'telad-admin-campaigns' => 'کمپین‌ها',
        'telad-admin-telegram'  => 'API تلگرام و سرور خارج',
        'telad-admin-bot'       => 'ربات تلگرام',
        'telad-admin-payments'  => 'پرداخت‌ها و برندینگ',
        'telad-admin-wallets'   => 'کیف پول کاربران',
        'telad-admin-tickets'   => 'تیکت‌ها',
        'telad-admin-ai'        => 'هوش مصنوعی (AI)',
        'telad-admin-pricing'   => 'تعرفه‌ها',
        'telad-admin-channels'  => 'بانک کانال‌ها',
    );
    ?>
    <div class="wrap telad-admin-wrap" dir="rtl">
        <div class="telad-admin-header">
            <div class="telad-admin-brand">
                <img src="<?php echo esc_url( telad_get_logo_url() ); ?>" alt="TelAd" class="telad-admin-logo">
                <div>
                    <h1>پنل مدیریت <?php echo esc_html( $settings['brand_name'] ); ?> <span class="telad-ver-badge">v<?php echo esc_html( TELAD_VERSION ); ?></span></h1>
                    <p>مدیریت خودکار تبلیغات رسمی تلگرام، پل سرور خارج، درگاه ریالی، رمزارز، هوش مصنوعی و پشتیبانی</p>
                </div>
            </div>
            <div class="telad-admin-header-actions">
                <a href="<?php echo esc_url( telad_get_dashboard_url() ); ?>" target="_blank" class="telad-adm-btn telad-adm-btn-primary">مشاهده پنل کاربری ↗</a>
            </div>
        </div>

        <nav class="telad-admin-tabs">
            <?php foreach ( $nav_items as $slug => $title ) :
                $badge = '';
                if ( 'telad-admin-tickets' === $slug ) {
                    global $wpdb;
                    $cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}telad_tickets WHERE admin_unread > 0" );
                    $badge = $cnt ? ' <span class="telad-tab-count">' . esc_html( telad_fa_digits( $cnt ) ) . '</span>' : '';
                }
                ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="telad-admin-tab <?php echo $page === $slug ? 'is-active' : ''; ?>">
                    <?php echo esc_html( $title ); ?><?php echo $badge; // phpcs:ignore ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if ( $notice ) : ?>
            <div class="telad-adm-alert telad-adm-alert-success"><?php echo esc_html( $notice ); ?></div>
        <?php endif; ?>
        <?php if ( $error ) : ?>
            <div class="telad-adm-alert telad-adm-alert-error"><?php echo esc_html( $error ); ?></div>
        <?php endif; ?>

        <div class="telad-admin-body">
            <?php
            switch ( $page ) {
                case 'telad-admin-ai':
                    telad_admin_tab_ai( $settings );
                    break;
                case 'telad-admin-campaigns':
                    telad_admin_tab_campaigns();
                    break;
                case 'telad-admin-telegram':
                    telad_admin_tab_telegram( $settings );
                    break;
                case 'telad-admin-bot':
                    telad_admin_tab_bot( $settings );
                    break;
                case 'telad-admin-payments':
                    telad_admin_tab_payments( $settings );
                    break;
                case 'telad-admin-wallets':
                    telad_admin_tab_wallets();
                    break;
                case 'telad-admin-tickets':
                    telad_admin_tab_tickets();
                    break;
                case 'telad-admin-pricing':
                    telad_admin_tab_pricing( $settings );
                    break;
                case 'telad-admin-channels':
                    telad_admin_tab_channels();
                    break;
                default:
                    telad_admin_tab_overview( $settings );
                    break;
            }
            ?>
        </div>
    </div>
    <?php
}

/**
 * TAB 1: Overview + Site/API status.
 */
function telad_admin_tab_overview( $settings ) {
    global $wpdb;
    $st               = telad_get_site_status();
    $total_deposits   = (int) $wpdb->get_var( "SELECT COALESCE(SUM(total_deposited), 0) FROM {$wpdb->prefix}telad_wallets" );
    $total_balances   = (int) $wpdb->get_var( "SELECT COALESCE(SUM(balance), 0) FROM {$wpdb->prefix}telad_wallets" );
    $active_channels  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}telad_channels WHERE is_active = 1" );
    $recent_campaigns = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_campaigns ORDER BY id DESC LIMIT 8", ARRAY_A );
    $recent_deposits  = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_transactions WHERE type = 'deposit' ORDER BY id DESC LIMIT 8", ARRAY_A );
    $default_ai       = telad_get_ai_model_by_id();

    $mode_labels = array(
        'demo'  => array( 'حالت دمو (بدون ارسال واقعی)', 'amber' ),
        'relay' => array( 'پل سرور خارج (Relay فعال)', 'green' ),
        'live'  => array( 'اتصال مستقیم Live', 'green' ),
    );
    $mode_info  = $mode_labels[ $st['api_mode'] ] ?? $mode_labels['demo'];
    $rs         = $st['relay_status'];
    $acc        = $st['account'];

    if ( empty( $rs ) ) {
        $relay_txt = 'هنوز تست نشده';
        $relay_typ = 'muted';
    } elseif ( ! empty( $rs['ok'] ) && ! empty( $rs['telegram_ok'] ) ) {
        $relay_txt = 'آنلاین — ' . telad_fa_digits( (int) ( $rs['latency_ms'] ?? 0 ) ) . ' میلی‌ثانیه';
        $relay_typ = 'green';
    } else {
        $relay_txt = 'خطا: ' . ( $rs['telegram_error'] ?? $rs['error'] ?? 'نامشخص' );
        $relay_typ = 'red';
    }
    ?>
    <div class="telad-adm-kpi-grid">
        <div class="telad-adm-kpi">
            <span class="kpi-label">کل واریزی کاربران</span>
            <strong class="kpi-val"><?php echo esc_html( telad_format_toman( $total_deposits ) ); ?></strong>
            <span class="kpi-sub">موجودی فعلی کیف‌پول‌ها: <?php echo esc_html( telad_format_toman( $total_balances ) ); ?></span>
        </div>
        <div class="telad-adm-kpi">
            <span class="kpi-label">کمپین‌ها</span>
            <strong class="kpi-val"><?php echo esc_html( telad_fa_digits( $st['total_campaigns'] ) ); ?> کمپین</strong>
            <span class="kpi-sub"><?php echo esc_html( telad_fa_digits( $st['active_campaigns'] ) ); ?> فعال • <?php echo esc_html( telad_fa_digits( $st['review_campaigns'] ) ); ?> در صف بررسی</span>
        </div>
        <div class="telad-adm-kpi">
            <span class="kpi-label">کاربران ثبت‌نام‌شده</span>
            <strong class="kpi-val"><?php echo esc_html( telad_fa_digits( $st['total_users'] ) ); ?> کاربر</strong>
            <span class="kpi-sub"><?php echo esc_html( telad_fa_digits( $st['ai_models'] ) ); ?> مدل AI فعال • پیش‌فرض: <?php echo esc_html( $default_ai ? $default_ai['model_id'] : 'تنظیم نشده' ); ?></span>
        </div>
        <div class="telad-adm-kpi">
            <span class="kpi-label">در انتظار اقدام مدیر</span>
            <strong class="kpi-val"><?php echo esc_html( telad_fa_digits( $st['pending_deposits'] ) ); ?> پرداخت • <?php echo esc_html( telad_fa_digits( $st['open_tickets'] ) ); ?> تیکت</strong>
            <span class="kpi-sub">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=telad-admin-payments' ) ); ?>">تأیید پرداخت‌ها</a> •
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=telad-admin-tickets' ) ); ?>">پاسخ به تیکت‌ها</a>
            </span>
        </div>
    </div>

    <div class="telad-adm-card">
        <div class="telad-adm-card-head">
            <div>
                <h2>اطلاعات سایت و وضعیت API تلگرام</h2>
                <p class="telad-adm-muted">وضعیت کامل سرور، اتصال به Telegram Ads API، پل سرور خارج و درگاه‌های پرداخت در یک نگاه.</p>
            </div>
            <div class="telad-adm-btn-row">
                <button type="button" class="telad-adm-btn telad-adm-btn-outline" id="telad-test-relay-now">تست اتصال Relay</button>
                <button type="button" class="telad-adm-btn telad-adm-btn-outline" id="telad-sync-now">همگام‌سازی آمار</button>
            </div>
        </div>
        <div id="telad-status-test-result" class="telad-test-result" style="margin-bottom:12px;"></div>

        <div class="telad-status-grid">
            <div class="telad-status-box">
                <h3>اتصال Telegram Ads</h3>
                <div class="telad-status-row"><span>حالت اجرا</span><?php echo telad_admin_pill( $mode_info[0], $mode_info[1] ); // phpcs:ignore ?></div>
                <div class="telad-status-row"><span>وضعیت پل سرور خارج</span><?php echo telad_admin_pill( $relay_txt, $relay_typ ); // phpcs:ignore ?></div>
                <?php if ( ! empty( $rs['checked_at'] ) ) : ?>
                    <div class="telad-status-row"><span>آخرین تست</span><strong><?php echo esc_html( telad_format_jalali_datetime( $rs['checked_at'] ) ); ?></strong></div>
                <?php endif; ?>
                <?php if ( ! empty( $acc ) ) : ?>
                    <div class="telad-status-row"><span>اکانت تبلیغاتی</span><strong><?php echo esc_html( ( $acc['title'] ?? '' ) . ' — ' . ( $acc['account_id'] ?? '' ) ); ?></strong></div>
                    <div class="telad-status-row"><span>موجودی اکانت تلگرام</span><strong dir="ltr"><?php echo esc_html( telad_fa_digits( number_format( (float) ( $acc['remaining_budget'] ?? 0 ), 2 ) ) . ' ' . ( $acc['currency'] ?? $settings['tg_account_currency'] ) ); ?></strong></div>
                <?php else : ?>
                    <div class="telad-status-row"><span>اکانت تبلیغاتی</span><span class="telad-adm-muted">پس از اولین تست موفق نمایش داده می‌شود</span></div>
                <?php endif; ?>
                <div class="telad-status-row"><span>آدرس Relay</span><code dir="ltr"><?php echo esc_html( $st['relay_url'] ? $st['relay_url'] : 'وارد نشده' ); ?></code></div>
                <div class="telad-status-row"><span>آخرین همگام‌سازی</span><strong><?php echo esc_html( $st['last_sync'] ? telad_format_jalali_datetime( $st['last_sync'] ) : 'هنوز انجام نشده' ); ?></strong></div>
            </div>

            <div class="telad-status-box">
                <h3>سرور و وردپرس</h3>
                <div class="telad-status-row"><span>نسخه وردپرس</span><strong><?php echo esc_html( $st['wp_version'] ); ?></strong></div>
                <div class="telad-status-row"><span>نسخه PHP</span><strong dir="ltr"><?php echo esc_html( $st['php_version'] ); ?></strong></div>
                <div class="telad-status-row"><span>SSL (HTTPS)</span><?php echo $st['ssl'] ? telad_admin_pill( 'فعال', 'green' ) : telad_admin_pill( 'غیرفعال', 'red' ); // phpcs:ignore ?></div>
                <div class="telad-status-row"><span>cURL / OpenSSL</span><?php echo telad_admin_pill( ( $st['curl'] ? 'cURL ✓' : 'cURL ✗' ) . ' / ' . ( $st['openssl'] ? 'SSL ✓' : 'SSL ✗' ), ( $st['curl'] && $st['openssl'] ) ? 'green' : 'red' ); // phpcs:ignore ?></div>
                <div class="telad-status-row"><span>حداکثر حجم آپلود</span><strong><?php echo esc_html( telad_fa_digits( size_format( $st['upload_max'] ) ) ); ?></strong></div>
                <div class="telad-status-row"><span>WP-Cron</span><?php echo $st['cron_disabled'] ? telad_admin_pill( 'غیرفعال (DISABLE_WP_CRON)', 'red' ) : telad_admin_pill( 'فعال', 'green' ); // phpcs:ignore ?></div>
                <div class="telad-status-row"><span>همگام‌سازی بعدی</span><strong><?php echo esc_html( $st['next_cron'] ? telad_format_jalali_datetime( gmdate( 'Y-m-d H:i:s', $st['next_cron'] ) ) : '—' ); ?></strong></div>
            </div>

            <div class="telad-status-box">
                <h3>پرداخت‌ها</h3>
                <div class="telad-status-row"><span>درگاه ریالی</span><?php echo telad_admin_pill( $st['gateway'], $st['gateway_ready'] ? 'green' : 'amber' ); // phpcs:ignore ?></div>
                <div class="telad-status-row"><span>مرچند کد</span><?php echo ! empty( $settings['pay_merchant'] ) ? telad_admin_pill( 'تنظیم شده', 'green' ) : telad_admin_pill( 'وارد نشده', 'amber' ); // phpcs:ignore ?></div>
                <div class="telad-status-row"><span>کیف‌پول‌های رمزارزی فعال</span><strong><?php echo $st['crypto_ready'] ? esc_html( telad_fa_digits( count( $st['crypto_ready'] ) ) . ' کیف‌پول' ) : 'تنظیم نشده'; ?></strong></div>
                <div class="telad-status-row"><span>پرداخت‌های در انتظار</span><strong><?php echo esc_html( telad_fa_digits( $st['pending_deposits'] ) ); ?></strong></div>
                <div class="telad-status-row"><span>کانال‌های بانک کانال</span><strong><?php echo esc_html( telad_fa_digits( $active_channels ) ); ?></strong></div>
            </div>
        </div>
    </div>

    <div class="telad-adm-grid-2">
        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <h2>آخرین کمپین‌های ثبت‌شده</h2>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=telad-admin-campaigns' ) ); ?>" class="telad-adm-link">مشاهده همه ←</a>
            </div>
            <?php if ( empty( $recent_campaigns ) ) : ?>
                <p class="telad-adm-muted">هنوز کمپینی ثبت نشده است.</p>
            <?php else : ?>
                <table class="telad-adm-table">
                    <thead>
                        <tr><th>#</th><th>عنوان / مقصد</th><th>جایگاه</th><th>بودجه</th><th>وضعیت</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $recent_campaigns as $c ) :
                            $pls = telad_placements();
                        ?>
                            <tr>
                                <td>#<?php echo (int) $c['id']; ?></td>
                                <td><strong><?php echo esc_html( $c['title'] ); ?></strong><br><small dir="ltr"><?php echo esc_html( $c['target_handle'] ); ?></small></td>
                                <td><?php echo esc_html( $pls[ $c['placement'] ?? 'channel_post' ]['short'] ?? 'کانال' ); ?></td>
                                <td><?php echo esc_html( telad_format_toman( $c['budget_toman'] ) ); ?></td>
                                <td><?php echo telad_admin_pill( telad_status_labels()[ $c['status'] ] ?? $c['status'], 'active' === $c['status'] ? 'green' : ( 'declined' === $c['status'] ? 'red' : 'amber' ) ); // phpcs:ignore ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <h2>آخرین پرداخت‌ها و سفارشات</h2>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=telad-admin-payments' ) ); ?>" class="telad-adm-link">مدیریت پرداخت‌ها ←</a>
            </div>
            <?php if ( empty( $recent_deposits ) ) : ?>
                <p class="telad-adm-muted">هنوز پرداختی ثبت نشده است.</p>
            <?php else : ?>
                <table class="telad-adm-table">
                    <thead>
                        <tr><th>کد سفارش</th><th>روش</th><th>مبلغ</th><th>وضعیت</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $recent_deposits as $t ) :
                            $stype = 'success' === $t['status'] ? 'green' : ( 'pending' === $t['status'] ? 'amber' : 'red' );
                            $slbl  = array( 'success' => 'موفق', 'pending' => 'در انتظار تأیید', 'rejected' => 'رد شده', 'failed' => 'ناموفق' )[ $t['status'] ] ?? $t['status'];
                        ?>
                            <tr>
                                <td><code dir="ltr"><?php echo esc_html( $t['reference_code'] ); ?></code></td>
                                <td><?php echo esc_html( telad_payment_method_label( $t['payment_method'], $t['gateway'], $t['crypto_currency'] ) ); ?></td>
                                <td><?php echo esc_html( telad_format_toman( abs( (int) $t['amount'] ) ) ); ?></td>
                                <td><?php echo telad_admin_pill( $slbl, $stype ); // phpcs:ignore ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

/**
 * Persian label for a payment method row.
 */
function telad_payment_method_label( $method, $gateway = '', $crypto = '' ) {
    $gws = telad_gateways();
    switch ( $method ) {
        case 'gateway':
            return 'درگاه ' . ( $gws[ $gateway ]['label'] ?? 'بانکی' );
        case 'crypto_ton':
            return 'Gram (TON)';
        case 'crypto_usdt_trc20':
            return 'USDT (TRC20)';
        case 'crypto_usdt_ton':
            return 'USDT (TON)';
        case 'wallet':
            return 'کیف‌پول تل‌اد';
        case 'admin':
            return 'دستی (مدیر)';
        default:
            return $crypto ? $crypto : $method;
    }
}

/**
 * TAB 2: Custom AI Models Manager & System Prompts.
 */
function telad_admin_tab_ai( $settings ) {
    $models = telad_get_ai_models();
    ?>
    <form method="post" class="telad-adm-form" id="telad-ai-models-form">
        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
        <input type="hidden" name="telad_admin_action" value="save_ai_models">
        <input type="hidden" name="telad_return_page" value="telad-admin-ai">

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>مدیریت مدل‌های سفارشی هوش مصنوعی (Custom AI Models)</h2>
                    <p class="telad-adm-muted">هر تعداد مدل دلخواه (OpenAI، OpenRouter، AvalAI، GapGPT، DeepSeek، Gemini یا Ollama) اضافه کنید و مدل پیش‌فرض را انتخاب نمایید.</p>
                </div>
                <button type="button" class="telad-adm-btn telad-adm-btn-primary" id="telad-add-ai-model">+ افزودن مدل سفارشی جدید</button>
            </div>

            <div id="telad-ai-models-list" class="telad-ai-models-list">
                <?php foreach ( $models as $idx => $m ) :
                    $is_default = ( $settings['ai_default_model_id'] === $m['id'] );
                    ?>
                    <div class="telad-ai-model-card" data-index="<?php echo (int) $idx; ?>">
                        <input type="hidden" name="ai_models[<?php echo (int) $idx; ?>][id]" value="<?php echo esc_attr( $m['id'] ); ?>">

                        <div class="telad-ai-model-top">
                            <label class="telad-radio-default">
                                <input type="radio" name="ai_default_model_id" value="<?php echo esc_attr( $m['id'] ); ?>" <?php checked( $is_default ); ?>>
                                <strong>مدل پیش‌فرض سیستم</strong>
                            </label>
                            <div class="telad-ai-model-top-actions">
                                <label class="telad-switch-label">
                                    <input type="checkbox" name="ai_models[<?php echo (int) $idx; ?>][enabled]" value="1" <?php checked( ! empty( $m['enabled'] ) ); ?>>
                                    <span>فعال</span>
                                </label>
                                <button type="button" class="telad-adm-btn telad-adm-btn-outline telad-test-ai-btn">تست اتصال زنده</button>
                                <button type="button" class="telad-adm-btn telad-adm-btn-danger telad-remove-ai-btn">حذف</button>
                            </div>
                        </div>

                        <div class="telad-adm-fields-3">
                            <div class="telad-field">
                                <label>نام نمایشی مدل</label>
                                <input type="text" name="ai_models[<?php echo (int) $idx; ?>][label]" value="<?php echo esc_attr( $m['label'] ); ?>" placeholder="مثلاً: GPT-4o Mini یا AvalAI Gemini" required>
                            </div>
                            <div class="telad-field">
                                <label>پیش‌تنظیم سریع سرویس‌دهنده</label>
                                <select class="telad-provider-preset" name="ai_models[<?php echo (int) $idx; ?>][provider]">
                                    <option value="OpenAI Compatible" <?php selected( $m['provider'] ?? '', 'OpenAI Compatible' ); ?>>OpenAI (api.openai.com)</option>
                                    <option value="AvalAI" <?php selected( $m['provider'] ?? '', 'AvalAI' ); ?>>AvalAI ایران (api.avalai.ir)</option>
                                    <option value="OpenRouter" <?php selected( $m['provider'] ?? '', 'OpenRouter' ); ?>>OpenRouter (openrouter.ai)</option>
                                    <option value="GapGPT" <?php selected( $m['provider'] ?? '', 'GapGPT' ); ?>>GapGPT (api.gapgpt.app)</option>
                                    <option value="DeepSeek" <?php selected( $m['provider'] ?? '', 'DeepSeek' ); ?>>DeepSeek (api.deepseek.com)</option>
                                    <option value="Custom Endpoint" <?php selected( $m['provider'] ?? '', 'Custom Endpoint' ); ?>>آدرس سفارشی (Custom / Ollama)</option>
                                </select>
                            </div>
                            <div class="telad-field">
                                <label>شناسه دقیق مدل (Model ID)</label>
                                <input type="text" dir="ltr" class="js-model-id" name="ai_models[<?php echo (int) $idx; ?>][model_id]" value="<?php echo esc_attr( $m['model_id'] ); ?>" placeholder="gpt-4o-mini / gemini-2.5-flash" required>
                            </div>
                        </div>

                        <div class="telad-adm-fields-4">
                            <div class="telad-field telad-col-span-2">
                                <label>آدرس API Endpoint (Base URL)</label>
                                <input type="url" dir="ltr" class="js-base-url" name="ai_models[<?php echo (int) $idx; ?>][base_url]" value="<?php echo esc_attr( $m['base_url'] ); ?>" placeholder="https://api.openai.com/v1" required>
                            </div>
                            <div class="telad-field telad-col-span-2">
                                <label>کلید API (Bearer Token)</label>
                                <input type="password" dir="ltr" class="js-api-key" name="ai_models[<?php echo (int) $idx; ?>][api_key]" value="<?php echo esc_attr( $m['api_key'] ); ?>" placeholder="sk-..." autocomplete="off">
                            </div>
                        </div>

                        <div class="telad-adm-fields-4">
                            <div class="telad-field">
                                <label>دمای خلاقیت (Temperature)</label>
                                <input type="number" step="0.05" min="0" max="2" class="js-temperature" name="ai_models[<?php echo (int) $idx; ?>][temperature]" value="<?php echo esc_attr( $m['temperature'] ?? 0.7 ); ?>">
                            </div>
                            <div class="telad-field">
                                <label>حداکثر توکن (Max Tokens)</label>
                                <input type="number" min="100" max="8000" name="ai_models[<?php echo (int) $idx; ?>][max_tokens]" value="<?php echo esc_attr( $m['max_tokens'] ?? 700 ); ?>">
                            </div>
                            <div class="telad-field telad-col-span-2">
                                <div class="telad-test-result js-test-result"></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>پرامپت‌های اختصاصی سیستم</h2>
                    <p class="telad-adm-muted">رفتار مدل‌ها در «پیشنهاد متن تبلیغ»، «پیشنهاد اسم کمپین» و «بررسی قوانین تلگرام» را دقیقاً شخصی‌سازی کنید.</p>
                </div>
            </div>

            <div class="telad-field">
                <label>۱. پرامپت پیشنهاد ۳ متن تبلیغاتی (سازگار با قوانین ۱۶۰ کاراکتری تلگرام)</label>
                <textarea name="ai_prompt_ad_copy" rows="4"><?php echo esc_textarea( $settings['ai_prompt_ad_copy'] ); ?></textarea>
            </div>
            <div class="telad-field">
                <label>۲. پرامپت پیشنهاد اسم کمپین، تیتر و عنوان</label>
                <textarea name="ai_prompt_campaign_name" rows="3"><?php echo esc_textarea( $settings['ai_prompt_campaign_name'] ); ?></textarea>
            </div>
            <div class="telad-field">
                <label>۳. پرامپت بررسی قوانین و اصلاح تبلیغات ردشده</label>
                <textarea name="ai_prompt_moderation" rows="3"><?php echo esc_textarea( $settings['ai_prompt_moderation'] ); ?></textarea>
            </div>

            <div class="telad-adm-submit-row">
                <button type="submit" class="telad-adm-btn telad-adm-btn-primary">ذخیره تمام مدل‌ها و پرامپت‌ها</button>
            </div>
        </div>
    </form>
    <?php
}

/**
 * TAB 3: Campaigns Moderation & Stats Manager.
 */
function telad_admin_tab_campaigns() {
    global $wpdb;
    $rows        = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_campaigns ORDER BY id DESC LIMIT 100", ARRAY_A );
    $placements  = telad_placements();
    $target_lbl  = array( 'channels' => 'کانال‌ها', 'users' => 'کاربران', 'bots' => 'ربات‌ها', 'search' => 'کلمات جستجو' );
    ?>
    <div class="telad-adm-card">
        <div class="telad-adm-card-head">
            <div>
                <h2>مدیریت و نظارت بر کمپین‌های کاربران</h2>
                <p class="telad-adm-muted">جایگاه، نوع هدف‌گیری، فایل تبلیغ و شناسه آگهی تلگرام برای هر کمپین. «همگام‌سازی» وضعیت و آمار را از Telegram Ads می‌خواند.</p>
            </div>
        </div>

        <?php if ( empty( $rows ) ) : ?>
            <p class="telad-adm-muted">هیچ کمپینی در دیتابیس ثبت نشده است.</p>
        <?php else : ?>
            <div class="telad-adm-table-wrap">
                <table class="telad-adm-table">
                    <thead>
                        <tr>
                            <th>شناسه / کاربر</th>
                            <th>تبلیغ، مقصد و هدف‌گیری</th>
                            <th>بودجه و جایگاه</th>
                            <th>به‌روزرسانی وضعیت و آمار</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $rows as $c ) :
                            $u      = get_userdata( (int) $c['user_id'] );
                            $cfg    = json_decode( $c['target_config'] ?: '{}', true ) ?: array();
                            $chs    = json_decode( $c['target_channels'] ?: '[]', true ) ?: array();
                            $place  = $c['placement'] ?? 'channel_post';
                            $tg_st  = $c['telegram_status'] ? $c['telegram_status'] : '—';
                            ?>
                            <tr>
                                <td style="min-width:130px;">
                                    <strong>#<?php echo (int) $c['id']; ?></strong><br>
                                    <small><?php echo esc_html( $u ? $u->display_name : 'کاربر #' . $c['user_id'] ); ?></small><br>
                                    <small class="telad-adm-muted"><?php echo esc_html( telad_format_jalali( $c['created_at'] ) ); ?></small>
                                    <?php if ( ! empty( $c['refunded'] ) ) : ?>
                                        <br><?php echo telad_admin_pill( 'بازگشت بودجه انجام شد', 'muted' ); // phpcs:ignore ?>
                                    <?php endif; ?>
                                </td>
                                <td style="max-width:380px;">
                                    <?php if ( ! empty( $c['media_url'] ) ) : ?>
                                        <?php if ( 'video' === $c['media_type'] ) : ?>
                                            <video src="<?php echo esc_url( $c['media_url'] ); ?>" class="telad-camp-media" muted preload="metadata"></video>
                                        <?php else : ?>
                                            <img src="<?php echo esc_url( $c['media_url'] ); ?>" alt="" class="telad-camp-media">
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <strong><?php echo esc_html( $c['title'] ); ?></strong>
                                    <?php if ( 'website' === ( $c['promote_type'] ?? 'channel' ) ) : ?>
                                        — <code dir="ltr"><?php echo esc_html( $c['promote_url'] ); ?></code>
                                        <small class="telad-adm-muted">(وب‌سایت: <?php echo esc_html( $c['website_name'] ); ?><?php echo $c['button'] ? ' — دکمه: ' . esc_html( telad_ad_buttons()[ $c['button'] ] ?? $c['button'] ) : ''; ?>)</small>
                                    <?php else : ?>
                                        — <code dir="ltr"><?php echo esc_html( $c['target_handle'] ); ?></code>
                                    <?php endif; ?>
                                    <p style="margin:6px 0 4px;font-size:12px;color:#475569;"><?php echo esc_html( $c['ad_text'] ); ?></p>
                                    <div class="telad-camp-target-line">
                                        جایگاه: <strong><?php echo esc_html( $placements[ $place ]['label'] ?? $place ); ?></strong>
                                        | هدف: <strong><?php echo esc_html( $target_lbl[ $c['target_type'] ?? 'channels' ] ?? 'کانال‌ها' ); ?></strong>
                                    </div>
                                    <?php if ( $chs ) : ?>
                                        <small dir="ltr"><?php echo esc_html( implode( ', ', array_slice( $chs, 0, 6 ) ) . ( count( $chs ) > 6 ? ' +' . ( count( $chs ) - 6 ) : '' ) ); ?></small>
                                    <?php elseif ( 'search' === ( $c['target_type'] ?? '' ) && ! empty( $cfg['search_queries'] ) ) : ?>
                                        <small>کلمات: <?php echo esc_html( implode( ', ', (array) $cfg['search_queries'] ) ); ?></small>
                                    <?php elseif ( 'bots' === ( $c['target_type'] ?? '' ) && ! empty( $cfg['bots'] ) ) : ?>
                                        <small dir="ltr">ربات‌ها: <?php echo esc_html( implode( ', ', (array) $cfg['bots'] ) ); ?></small>
                                    <?php else : ?>
                                        <small>زبان: <?php echo esc_html( implode( ', ', (array) ( $cfg['languages'] ?? array( 'fa' ) ) ) ); ?><?php echo ! empty( $cfg['countries'] ) ? ' | کشور: ' . esc_html( implode( ', ', (array) $cfg['countries'] ) ) : ''; ?></small>
                                    <?php endif; ?>
                                    <?php if ( ! empty( $c['telegram_ad_id'] ) ) : ?>
                                        <br><small>TG Ad ID: <code dir="ltr"><?php echo esc_html( $c['telegram_ad_id'] ); ?></code> (<?php echo esc_html( $tg_st ); ?>)</small>
                                    <?php endif; ?>
                                    <?php if ( ! empty( $c['decline_reason'] ) ) : ?>
                                        <p class="telad-decline-note"><?php echo esc_html( $c['decline_reason'] ); ?></p>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo esc_html( telad_format_toman( $c['budget_toman'] ) ); ?></strong><br>
                                    <small>مصرف: <?php echo esc_html( telad_format_toman( $c['spent_toman'] ) ); ?> | بازدید: <?php echo esc_html( telad_fa_digits( number_format( (int) $c['views'] ) ) ); ?></small><br>
                                    <small>پلن: <?php echo esc_html( $c['plan_slug'] ); ?> | <?php echo 'ai' === $c['mode'] ? 'AI' : 'دستی'; ?></small>
                                </td>
                                <td style="min-width:260px;">
                                    <form method="post" class="telad-inline-campaign-form">
                                        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
                                        <input type="hidden" name="telad_admin_action" value="update_campaign">
                                        <input type="hidden" name="telad_return_page" value="telad-admin-campaigns">
                                        <input type="hidden" name="campaign_id" value="<?php echo (int) $c['id']; ?>">
                                        <div class="telad-inline-grid">
                                            <select name="status">
                                                <option value="in_review" <?php selected( $c['status'], 'in_review' ); ?>>در صف بررسی</option>
                                                <option value="active" <?php selected( $c['status'], 'active' ); ?>>در حال اجرا</option>
                                                <option value="paused" <?php selected( $c['status'], 'paused' ); ?>>متوقف شده</option>
                                                <option value="declined" <?php selected( $c['status'], 'declined' ); ?>>رد شده</option>
                                                <option value="completed" <?php selected( $c['status'], 'completed' ); ?>>تکمیل شده</option>
                                            </select>
                                            <input type="number" name="views" value="<?php echo (int) $c['views']; ?>" placeholder="بازدید" title="بازدید">
                                            <input type="number" name="conversions" value="<?php echo (int) $c['conversions']; ?>" placeholder="اقدام" title="اقدام / عضویت">
                                            <input type="number" name="spent_toman" value="<?php echo (int) $c['spent_toman']; ?>" placeholder="مصرف (تومان)" title="مصرف‌شده (تومان)">
                                        </div>
                                        <input type="text" name="decline_reason" value="<?php echo esc_attr( $c['decline_reason'] ); ?>" placeholder="دلیل رد شدن..." style="width:100%;margin:6px 0;">
                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                                            <label style="font-size:12px;"><input type="checkbox" name="refund_remaining" value="1"> بازگشت باقی‌مانده بودجه (در حالت رد شده)</label>
                                            <button type="submit" class="telad-adm-btn telad-adm-btn-primary telad-adm-btn-sm">ذخیره</button>
                                        </div>
                                    </form>
                                    <form method="post" style="margin-top:6px;">
                                        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
                                        <input type="hidden" name="telad_admin_action" value="sync_campaign">
                                        <input type="hidden" name="telad_return_page" value="telad-admin-campaigns">
                                        <input type="hidden" name="campaign_id" value="<?php echo (int) $c['id']; ?>">
                                        <button type="submit" class="telad-adm-btn telad-adm-btn-outline telad-adm-btn-sm">⟳ همگام‌سازی با Telegram Ads</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * TAB 4: Official Telegram Ads API & Foreign PHP Relay.
 */
function telad_admin_tab_telegram( $settings ) {
    $ton_toman  = round( (float) $settings['ton_usd_rate'] * (float) $settings['usd_toman_rate'] * ( 1 + ( (float) $settings['fx_buffer_percent'] / 100 ) ) );
    $relay_file = TELAD_DIR . '/foreign-relay/telad-relay.php';
    ?>
    <form method="post" class="telad-adm-form">
        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
        <input type="hidden" name="telad_admin_action" value="save_telegram_api">
        <input type="hidden" name="telad_return_page" value="telad-admin-telegram">

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>حالت اتصال به Telegram Ads API</h2>
                    <p class="telad-adm-muted">چون هاست داخل ایران به <code dir="ltr">promoteapi.telegram.org</code> دسترسی ندارد، حالت <strong>«پل سرور خارج»</strong> را انتخاب کنید. در این حالت فقط آدرس فایل Relay روی سرور خارج و کلید امنیتی آن را وارد می‌کنید.</p>
                </div>
            </div>

            <div class="telad-mode-cards">
                <label class="telad-mode-card <?php echo 'demo' === $settings['tg_api_mode'] ? 'is-selected' : ''; ?>">
                    <input type="radio" name="tg_api_mode" value="demo" <?php checked( $settings['tg_api_mode'], 'demo' ); ?>>
                    <strong>حالت دمو</strong>
                    <span>کمپین‌ها ثبت می‌شوند اما به تلگرام ارسال نمی‌شوند (برای تست اولیه).</span>
                </label>
                <label class="telad-mode-card <?php echo 'relay' === $settings['tg_api_mode'] ? 'is-selected' : ''; ?>">
                    <input type="radio" name="tg_api_mode" value="relay" <?php checked( $settings['tg_api_mode'], 'relay' ); ?>>
                    <strong>پل سرور خارج (پیشنهادی برای هاست ایران)</strong>
                    <span>تمام درخواست‌ها با هدر امنیتی به فایل PHP روی سرور خارج ارسال و از آنجا به تلگرام منتقل می‌شوند.</span>
                </label>
                <label class="telad-mode-card <?php echo 'live' === $settings['tg_api_mode'] ? 'is-selected' : ''; ?>">
                    <input type="radio" name="tg_api_mode" value="live" <?php checked( $settings['tg_api_mode'], 'live' ); ?>>
                    <strong>اتصال مستقیم Live</strong>
                    <span>فقط اگر خود سایت روی سرور خارج از ایران میزبانی شود.</span>
                </label>
            </div>
        </div>

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>پل سرور خارج (Foreign Relay)</h2>
                    <p class="telad-adm-muted">فایل <code dir="ltr">telad-relay.php</code> را روی هاست دوم (خارج از ایران) آپلود کنید، یک‌بار در مرورگر باز کنید و کلید امنیتی + توکن تلگرام را آنجا وارد کنید. سپس آدرس و همان کلید را اینجا بگذارید.</p>
                </div>
                <button type="button" class="telad-adm-btn telad-adm-btn-outline" id="telad-test-relay-btn">تست اتصال زنده Relay</button>
            </div>

            <div id="telad-relay-test-result" class="telad-test-result" style="margin-bottom:14px;"></div>

            <div class="telad-adm-fields-3">
                <div class="telad-field telad-col-span-2">
                    <label>آدرس فایل Relay روی سرور خارج</label>
                    <input type="url" dir="ltr" id="telad-relay-url-input" name="relay_url" value="<?php echo esc_attr( $settings['relay_url'] ); ?>" placeholder="https://relay.yourdomain.com/telad-relay.php">
                </div>
                <div class="telad-field">
                    <label>حداکثر زمان انتظار (ثانیه)</label>
                    <input type="number" min="10" max="120" name="relay_timeout" value="<?php echo (int) $settings['relay_timeout']; ?>">
                </div>
            </div>
            <div class="telad-adm-fields-3">
                <div class="telad-field telad-col-span-2">
                    <label>کلید امنیتی Relay (Secret — همان مقدار در فرم راه‌اندازی فایل Relay)</label>
                    <div style="display:flex;gap:8px;">
                        <input type="text" dir="ltr" id="telad-relay-secret-input" name="relay_secret" value="<?php echo esc_attr( $settings['relay_secret'] ); ?>" placeholder="telad_sec_..." style="flex:1;">
                        <button type="button" class="telad-adm-btn telad-adm-btn-outline" id="telad-gen-secret-btn">تولید کلید</button>
                    </div>
                </div>
                <div class="telad-field">
                    <label>واحد ارز اکانت تبلیغاتی</label>
                    <select name="tg_account_currency">
                        <option value="TON" <?php selected( $settings['tg_account_currency'], 'TON' ); ?>>TON / Gram</option>
                        <option value="EUR" <?php selected( $settings['tg_account_currency'], 'EUR' ); ?>>EUR (اکانت آژانسی)</option>
                        <option value="XTR" <?php selected( $settings['tg_account_currency'], 'XTR' ); ?>>XTR (Telegram Stars)</option>
                    </select>
                </div>
            </div>

            <div class="telad-fx-preview-box" style="margin-top:12px;line-height:2;">
                <div><strong>راهنمای راه‌اندازی (۴ مرحله):</strong></div>
                <div>۱. فایل <code dir="ltr">foreign-relay/telad-relay.php</code> (موجود در بسته قالب) را با FTP/cPanel File Manager روی هاست خارج آپلود کنید؛ مثلاً <code dir="ltr">public_html/relay/telad-relay.php</code>.</div>
                <div>۲. آدرس آن را در مرورگر باز کنید، «کلید امنیتی» (همین مقدار بالا) و «توکن API تلگرام ادز» را وارد و ذخیره کنید. توکن در سرور خارج به‌صورت AES-256 رمزنگاری می‌شود.</div>
                <div>۳. حالت اجرا را روی «پل سرور خارج» بگذارید و این فرم را ذخیره کنید.</div>
                <div>۴. دکمه «تست اتصال زنده Relay» را بزنید؛ باید اطلاعات اکانت تلگرام نمایش داده شود.</div>
            </div>
        </div>

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>توکن تلگرام برای حالت مستقیم (Live)</h2>
                    <p class="telad-adm-muted">فقط در حالت Live لازم است. برای تغییر توکن روی Relay از بخش «به‌روزرسانی امن توکن Relay» در پایین استفاده کنید.</p>
                </div>
                <button type="button" class="telad-adm-btn telad-adm-btn-outline" id="telad-test-tg-btn">تست مستقیم</button>
            </div>
            <div id="telad-tg-test-result" class="telad-test-result" style="margin-bottom:14px;"></div>
            <div class="telad-field">
                <label>کلید API تلگرام ادز (ads.telegram.org/account/api)</label>
                <input type="password" dir="ltr" id="telad-tg-token-input" name="tg_api_token" value="<?php echo esc_attr( $settings['tg_api_token'] ); ?>" placeholder="tgads_..." autocomplete="off">
            </div>
        </div>

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>نرخ تبدیل TON و خودکارسازی</h2>
                    <p class="telad-adm-muted">تبدیل خودکار بودجه تومانی کاربران به TON برای Telegram Ads و محاسبه مبلغ رمزارزی شارژ کیف‌پول.</p>
                </div>
            </div>

            <div class="telad-adm-fields-4">
                <div class="telad-field">
                    <label>نرخ TON به دلار (USD)</label>
                    <input type="number" step="0.0001" min="0.0001" name="ton_usd_rate" value="<?php echo esc_attr( $settings['ton_usd_rate'] ); ?>">
                </div>
                <div class="telad-field">
                    <label>نرخ دلار به تومان</label>
                    <input type="number" step="100" name="usd_toman_rate" value="<?php echo esc_attr( $settings['usd_toman_rate'] ); ?>">
                </div>
                <div class="telad-field">
                    <label>حاشیه امن نوسان (درصد)</label>
                    <input type="number" step="0.5" min="0" max="50" name="fx_buffer_percent" value="<?php echo esc_attr( $settings['fx_buffer_percent'] ); ?>">
                </div>
                <div class="telad-field">
                    <label>نرخ USDT (نرمال ۱.۰۰)</label>
                    <input type="number" step="0.01" min="0.5" max="1.5" name="usdt_usd_rate" value="<?php echo esc_attr( $settings['usdt_usd_rate'] ?? 1 ); ?>">
                </div>
            </div>

            <div class="telad-fx-preview-box">
                هر ۱ TON = <strong><?php echo esc_html( telad_format_toman( $ton_toman ) ); ?></strong> | هر ۱ USDT = <strong><?php echo esc_html( telad_format_toman( round( (float) ( $settings['usdt_usd_rate'] ?? 1 ) * (float) $settings['usd_toman_rate'] * ( 1 + (float) $settings['fx_buffer_percent'] / 100 ) ) ) ); ?></strong>
            </div>

            <div class="telad-adm-checks">
                <label><input type="checkbox" name="auto_submit_to_tg" value="1" <?php checked( ! empty( $settings['auto_submit_to_tg'] ) ); ?>> ارسال خودکار آگهی برای بررسی تلگرام بلافاصله پس از ساخت (submitAdForReview)</label>
                <label><input type="checkbox" name="auto_refund_declined" value="1" <?php checked( ! empty( $settings['auto_refund_declined'] ) ); ?>> بازگشت خودکار بودجه به کیف‌پول در صورت خطای ارسال یا رد شدن آگهی</label>
                <label><input type="checkbox" name="auto_sync_stats" value="1" <?php checked( ! empty( $settings['auto_sync_stats'] ) ); ?>> همگام‌سازی خودکار وضعیت و آمار کمپین‌ها از تلگرام (WP-Cron)</label>
            </div>
            <div class="telad-field" style="max-width:260px;">
                <label>فاصله همگام‌سازی خودکار (دقیقه — حداقل ۵)</label>
                <input type="number" min="5" max="1440" name="sync_interval" value="<?php echo (int) ( $settings['sync_interval'] ?? 15 ); ?>">
            </div>

            <div class="telad-adm-submit-row">
                <button type="submit" class="telad-adm-btn telad-adm-btn-primary">ذخیره تنظیمات API، Relay و خزانه</button>
            </div>
        </div>
    </form>

    <div class="telad-adm-card">
        <div class="telad-adm-card-head">
            <div>
                <h2>به‌روزرسانی امن توکن Relay</h2>
                <p class="telad-adm-muted">توکن جدید تلگرام را وارد کنید تا با کلید امنیتی فوق، رمزنگاری و در فایل Relay سرور خارج جایگزین شود (نیازی به تنظیم مجدد هاست خارج نیست).</p>
            </div>
            <button type="button" class="telad-adm-btn telad-adm-btn-outline" id="telad-relay-update-token-btn">ارسال توکن جدید به Relay</button>
        </div>
        <div id="telad-relay-token-result" class="telad-test-result"></div>
        <div class="telad-field" style="max-width:520px;">
            <label>توکن جدید Telegram Ads</label>
            <input type="password" dir="ltr" id="telad-relay-new-token" placeholder="tgads_..." autocomplete="off">
        </div>
    </div>
    <?php
}

/**
 * TAB 5: Payments (Rial gateway + Crypto), pending orders, transactions, manual adjust & branding.
 */
/**
 * TAB: Official TelAd Telegram bot (token, webhook, notifications, linked users).
 */
function telad_admin_tab_bot( $settings ) {
    global $wpdb;
    $bot        = telad_bot_settings();
    $relay_ok   = telad_bot_relay_ready();
    $wh_status  = get_option( 'telad_bot_webhook_status', array() );
    $wh_live    = telad_bot_webhook_info();
    $linked_cnt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} u INNER JOIN {$wpdb->usermeta} m ON m.user_id = u.ID AND m.meta_key = 'telad_tg_id' WHERE m.meta_value <> '' AND m.meta_value <> '0'" );
    $linked     = get_users( array( 'meta_key' => 'telad_tg_id', 'meta_value_num' => 0, 'meta_compare' => '>', 'number' => 15, 'orderby' => 'registered', 'order' => 'DESC' ) );
    ?>
    <div class="telad-status-grid" style="margin-top:0;">
        <div class="telad-status-box">
            <h3>وضعیت ربات</h3>
            <?php echo $bot['enabled'] ? telad_admin_pill( 'فعال', 'green' ) : telad_admin_pill( 'غیرفعال', 'muted' ); // phpcs:ignore ?>
        </div>
        <div class="telad-status-box">
            <h3>یوزرنیم ربات</h3>
            <strong style="font-size:18px;" dir="ltr"><?php echo $bot['username'] ? '@' . esc_html( $bot['username'] ) : '—'; ?></strong>
        </div>
        <div class="telad-status-box">
            <h3>کاربران متصل</h3>
            <strong style="font-size:20px;"><?php echo esc_html( telad_fa_digits( $linked_cnt ) ); ?></strong>
        </div>
        <div class="telad-status-box">
            <h3>وبهوک تلگرام</h3>
            <?php
            if ( is_wp_error( $wh_live ) ) {
                echo telad_admin_pill( 'ثبت نشده', 'red' ); // phpcs:ignore
            } elseif ( ! empty( $wh_live['url'] ) ) {
                echo telad_admin_pill( 'ثبت شده', 'green' ); // phpcs:ignore
                if ( ! empty( $wh_live['last_error_message'] ) ) {
                    echo '<p class="telad-adm-muted" style="margin:6px 0 0;">آخرین خطا: ' . esc_html( $wh_live['last_error_message'] ) . '</p>';
                }
            } else {
                echo telad_admin_pill( 'ثبت نشده', 'amber' ); // phpcs:ignore
            }
            ?>
        </div>
    </div>

    <div class="telad-adm-card" style="margin-top:16px;">
        <div class="telad-adm-card-head">
            <div>
                <h2>ربات رسمی تلگرام تلاد</h2>
                <p class="telad-adm-muted">ربات روی سرور خارج (Relay) اجرا می‌شود؛ شما فقط توکن را اینجا وارد می‌کنید و تلاد خودش وبهوک را ثبت می‌کند. کاربران از داخل ربات به داشبورد (Mini App) دسترسی دارند و اعلان شارژ، کمپین و تیکت دریافت می‌کنند.</p>
            </div>
        </div>

        <?php if ( ! $relay_ok ) : ?>
            <div class="telad-adm-alert telad-adm-alert-error">برای فعال‌سازی ربات، ابتدا در تب «API تلگرام و سرور خارج» آدرس و کلید Relay را ذخیره و تست کنید. ربات هم از همان مسیر به تلگرام متصل می‌شود.</div>
        <?php endif; ?>

        <form method="post" class="telad-adm-form">
            <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
            <input type="hidden" name="telad_admin_action" value="save_bot">
            <input type="hidden" name="telad_return_page" value="telad-admin-bot">

            <label class="telad-toggle-row"><input type="checkbox" name="bot_enabled" value="1" <?php checked( ! empty( $settings['bot_enabled'] ) ); ?>> فعال‌سازی ربات رسمی تلگرام</label>

            <div class="telad-inline-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));margin-top:14px;">
                <label>یوزرنیم ربات (بدون @)
                    <input type="text" name="bot_username" dir="ltr" value="<?php echo esc_attr( $settings['bot_username'] ?? '' ); ?>" placeholder="telad_ir_bot">
                </label>
                <label>توکن ربات (از @BotFather)
                    <input type="password" name="bot_token" dir="ltr" autocomplete="off" value="" placeholder="<?php echo ! empty( $settings['bot_token'] ) ? 'ذخیره شده — برای تغییر مقدار جدید وارد کنید' : '123456789:AAH...'; ?>">
                </label>
                <label>حداقل اعضای کانال مقصد (قانون Telegram Ads)
                    <input type="number" name="min_channel_subs" min="0" step="100" value="<?php echo (int) ( $settings['min_channel_subs'] ?? 1000 ); ?>">
                </label>
            </div>

            <label class="telad-toggle-row" style="margin-top:12px;"><input type="checkbox" name="bot_notify_users" value="1" <?php checked( ! empty( $settings['bot_notify_users'] ) ); ?>> ارسال اعلان به کاربران (شارژ کیف پول، ثبت کمپین، پاسخ تیکت)</label>
            <label class="telad-toggle-row"><input type="checkbox" name="bot_notify_admins" value="1" <?php checked( ! empty( $settings['bot_notify_admins'] ) ); ?>> ارسال اعلان به مدیران متصل (کمپین جدید، تیکت جدید)</label>

            <div class="telad-adm-submit-row">
                <button type="submit" class="telad-adm-btn telad-adm-btn-primary">ذخیره و ثبت وبهوک ربات</button>
            </div>
        </form>

        <form method="post" style="margin-top:8px;">
            <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
            <input type="hidden" name="telad_admin_action" value="bot_resync">
            <input type="hidden" name="telad_return_page" value="telad-admin-bot">
            <button type="submit" class="telad-adm-btn telad-adm-btn-outline telad-adm-btn-sm">ثبت مجدد وبهوک (Sync Webhook)</button>
        </form>
    </div>

    <div class="telad-adm-card" style="margin-top:16px;">
        <div class="telad-adm-card-head"><h2>راهنمای راه‌اندازی ربات</h2></div>
        <ol class="telad-adm-muted" style="line-height:2;margin:0;padding-inline-start:20px;">
            <li>در تلگرام به <code>@BotFather</code> پیام دهید و با <code>/newbot</code> یک ربات بسازید.</li>
            <li>توکن دریافتی را در کادر «توکن ربات» بالا وارد کنید و «ذخیره و ثبت وبهوک» را بزنید.</li>
            <li>برای فعال کردن دکمه‌ی Mini App داخل ربات، در @BotFather دستور <code>/setmenubutton</code> را اجرا و آدرس <code dir="ltr"><?php echo esc_html( telad_get_dashboard_url() ); ?></code> را وارد کنید.</li>
            <li>سایت باید HTTPS داشته باشد؛ وبهوک از طریق سرور خارج (Relay) به سایت منتقل می‌شود.</li>
            <li>کاربران از «تنظیمات ← اتصال به ربات تلگرام» حساب خود را متصل می‌کنند و از داخل تلگرام وارد Mini App می‌شوند.</li>
        </ol>
    </div>

    <div class="telad-adm-card" style="margin-top:16px;">
        <div class="telad-adm-card-head"><h2>آخرین کاربران متصل</h2></div>
        <div class="telad-wallet-table-wrap">
            <table class="widefat striped telad-adm-table">
                <thead><tr><th>کاربر</th><th>تلگرام</th><th>تاریخ اتصال</th></tr></thead>
                <tbody>
                <?php if ( empty( $linked ) ) : ?>
                    <tr><td colspan="3">هنوز کاربری حساب خود را به ربات متصل نکرده است.</td></tr>
                <?php else : foreach ( $linked as $u ) : ?>
                    <tr>
                        <td><strong><?php echo esc_html( $u->display_name ); ?></strong><br><small><?php echo esc_html( $u->user_email ); ?></small></td>
                        <td dir="ltr">
                            <?php
                            $tgu = (string) get_user_meta( $u->ID, 'telad_tg_username', true );
                            $tgn = (string) get_user_meta( $u->ID, 'telad_tg_name', true );
                            echo esc_html( $tgu ? '@' . $tgu : ( $tgn ? $tgn : get_user_meta( $u->ID, 'telad_tg_id', true ) ) );
                            ?>
                        </td>
                        <td><?php echo esc_html( telad_fa_digits( (string) get_user_meta( $u->ID, 'telad_tg_linked_at', true ) ) ); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

function telad_admin_tab_payments( $settings ) {
    global $wpdb;
    $users     = get_users( array( 'number' => 200, 'fields' => array( 'ID', 'display_name', 'user_email' ) ) );
    $gateways  = telad_gateways();
    $gw        = $settings['pay_gateway'] ?? 'zarinpal';
    $usd_toman = max( 1000, (float) $settings['usd_toman_rate'] );
    $buffer    = 1 + ( (float) $settings['fx_buffer_percent'] / 100 );

    $pending = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_transactions WHERE type = 'deposit' AND status = 'pending' ORDER BY id DESC LIMIT 100", ARRAY_A );
    $history = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_transactions WHERE type = 'deposit' AND status <> 'pending' ORDER BY id DESC LIMIT 50", ARRAY_A );
    ?>
    <div class="telad-adm-grid-2">
        <form method="post" class="telad-adm-card telad-adm-form">
            <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
            <input type="hidden" name="telad_admin_action" value="save_payments_branding">
            <input type="hidden" name="telad_return_page" value="telad-admin-payments">

            <div class="telad-adm-card-head">
                <h2>تنظیمات درگاه پرداخت و برندینگ</h2>
            </div>

            <div class="telad-adm-fields-2">
                <div class="telad-field">
                    <label>نام برند</label>
                    <input type="text" name="brand_name" value="<?php echo esc_attr( $settings['brand_name'] ); ?>">
                </div>
                <div class="telad-field">
                    <label>برچسب کنار لوگو</label>
                    <input type="text" name="brand_badge" value="<?php echo esc_attr( $settings['brand_badge'] ); ?>">
                </div>
            </div>
            <div class="telad-field">
                <label>آدرس لوگوی اختصاصی (خالی بگذارید تا لوگوی رسمی تل‌اد نمایش داده شود)</label>
                <input type="url" dir="ltr" name="custom_logo_url" value="<?php echo esc_attr( $settings['custom_logo_url'] ); ?>" placeholder="<?php echo esc_attr( TELAD_URI . '/assets/images/logo-icon.png' ); ?>">
            </div>
            <div class="telad-adm-fields-2">
                <div class="telad-field">
                    <label>آیدی ربات تلگرام سایت (برای مینی‌اپ)</label>
                    <input type="text" dir="ltr" name="telegram_bot_username" value="<?php echo esc_attr( $settings['telegram_bot_username'] ); ?>" placeholder="@telad_ir_bot">
                </div>
                <div class="telad-field">
                    <label>آیدی پشتیبانی تلگرام</label>
                    <input type="text" dir="ltr" name="support_telegram" value="<?php echo esc_attr( $settings['support_telegram'] ); ?>" placeholder="@telad_support">
                </div>
            </div>

            <div class="telad-adm-checks">
                <label><input type="checkbox" name="allow_guest_demo" value="1" <?php checked( ! empty( $settings['allow_guest_demo'] ) ); ?>> فعال‌سازی حالت پیش‌نمایش دمو برای کاربران مهمان (لاگین‌نشده)</label>
                <label><input type="checkbox" name="enable_mini_app" value="1" <?php checked( ! empty( $settings['enable_mini_app'] ) ); ?>> پشتیبانی خودکار از مینی‌اپ تلگرام (Telegram WebApp SDK)</label>
            </div>

            <hr class="telad-adm-hr">
            <h3>پرداخت ریالی (شتاب)</h3>

            <label class="telad-check-head"><input type="checkbox" name="pay_gateway_enabled" value="1" <?php checked( ! empty( $settings['pay_gateway_enabled'] ) ); ?>> فعال‌سازی درگاه پرداخت ریالی</label>
            <div class="telad-adm-fields-2">
                <div class="telad-field">
                    <label>درگاه متصل</label>
                    <select name="pay_gateway">
                        <?php foreach ( $gateways as $key => $g ) : ?>
                            <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $gw, $key ); ?>><?php echo esc_html( $g['label'] ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="telad-field">
                    <label>مرچند کد (Merchant ID)</label>
                    <input type="text" dir="ltr" name="pay_merchant" value="<?php echo esc_attr( $settings['pay_merchant'] ); ?>" placeholder="<?php echo esc_attr( $gateways[ $gw ]['placeholder'] ?? 'xxxxxxxx-xxxx-...' ); ?>">
                </div>
            </div>
            <p class="telad-adm-muted" style="margin:0 0 12px;font-size:12px;">کاربر پس از پرداخت به‌صورت خودکار به پنل بازمی‌گردد و موجودی بلافاصله شارژ می‌شود. آدرس بازگشت: <code dir="ltr"><?php echo esc_html( telad_payment_callback_url( $gw ) ); ?></code></p>

            <hr class="telad-adm-hr">
            <h3>پرداخت رمزارزی (Gram / TON و USDT)</h3>

            <label class="telad-check-head"><input type="checkbox" name="pay_crypto_enabled" value="1" <?php checked( ! empty( $settings['pay_crypto_enabled'] ) ); ?>> فعال‌سازی پرداخت با رمزارز (فقط کیف‌پول‌هایی که آدرس دارند نمایش داده می‌شوند)</label>

            <div class="telad-field">
                <label>آدرس کیف‌پول Gram (TON)</label>
                <input type="text" dir="ltr" name="pay_crypto_ton_address" value="<?php echo esc_attr( $settings['pay_crypto_ton_address'] ?? '' ); ?>" placeholder="UQ... / EQ... / T...">
                <?php if ( ! empty( $settings['pay_crypto_ton_address'] ) ) : ?>
                    <small class="telad-adm-muted">مبلغ معادل ۱۰۰,۰۰۰ تومان ≈ <?php echo esc_html( telad_fa_digits( telad_toman_to_crypto( 100000, 'TON' ) ) ); ?> TON</small>
                <?php endif; ?>
            </div>
            <div class="telad-field">
                <label>آدرس کیف‌پول USDT — شبکه TRC20 (ترون)</label>
                <input type="text" dir="ltr" name="pay_crypto_usdt_trc20_address" value="<?php echo esc_attr( $settings['pay_crypto_usdt_trc20_address'] ?? '' ); ?>" placeholder="T... (TRC20)">
                <?php if ( ! empty( $settings['pay_crypto_usdt_trc20_address'] ) ) : ?>
                    <small class="telad-adm-muted">مبلغ معادل ۱۰۰,۰۰۰ تومان ≈ <?php echo esc_html( telad_fa_digits( telad_toman_to_crypto( 100000, 'USDT_TRC20' ) ) ); ?> USDT</small>
                <?php endif; ?>
            </div>
            <div class="telad-field">
                <label>آدرس کیف‌پول USDT — شبکه TON (Jetton)</label>
                <input type="text" dir="ltr" name="pay_crypto_usdt_ton_address" value="<?php echo esc_attr( $settings['pay_crypto_usdt_ton_address'] ?? '' ); ?>" placeholder="UQ... / EQ...">
                <?php if ( ! empty( $settings['pay_crypto_usdt_ton_address'] ) ) : ?>
                    <small class="telad-adm-muted">مبلغ معادل ۱۰۰,۰۰۰ تومان ≈ <?php echo esc_html( telad_fa_digits( telad_toman_to_crypto( 100000, 'USDT_TON' ) ) ); ?> USDT</small>
                <?php endif; ?>
            </div>
            <p class="telad-adm-muted" style="font-size:12px;margin:0;">نرخ تبدیل: هر USDT = <?php echo esc_html( telad_format_toman( round( (float) ( $settings['usdt_usd_rate'] ?? 1 ) * $usd_toman * $buffer ) ) ); ?> | هر TON = <?php echo esc_html( telad_format_toman( round( (float) $settings['ton_usd_rate'] * $usd_toman * $buffer ) ) ); ?> (قابل تغییر در تب API تلگرام و خزانه)</p>

            <div class="telad-adm-submit-row">
                <button type="submit" class="telad-adm-btn telad-adm-btn-primary">ذخیره تنظیمات پرداخت و برند</button>
            </div>
        </form>

        <form method="post" class="telad-adm-card telad-adm-form">
            <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
            <input type="hidden" name="telad_admin_action" value="manual_wallet_adjust">
            <input type="hidden" name="telad_return_page" value="telad-admin-payments">

            <div class="telad-adm-card-head">
                <h2>شارژ یا کسر دستی کیف‌پول کاربران</h2>
            </div>
            <p class="telad-adm-muted">برای اعطای اعتبار هدیه، جبران یا تنظیم دستی موجودی کاربران از این فرم استفاده کنید.</p>

            <div class="telad-field">
                <label>انتخاب کاربر</label>
                <select name="target_user_id" required>
                    <?php foreach ( $users as $u ) :
                        $w = telad_get_user_wallet( $u->ID );
                        ?>
                        <option value="<?php echo (int) $u->ID; ?>">
                            <?php echo esc_html( $u->display_name . ' (' . $u->user_email . ') — موجودی: ' . telad_format_toman( $w['balance'] ) ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="telad-adm-fields-2">
                <div class="telad-field">
                    <label>نوع عملیات</label>
                    <select name="adjust_dir">
                        <option value="credit">افزایش موجودی (+ شارژ)</option>
                        <option value="debit">کسر از موجودی (- برداشت)</option>
                    </select>
                </div>
                <div class="telad-field">
                    <label>مبلغ (تومان)</label>
                    <input type="number" step="100000" min="10000" name="adjust_amount" value="5000000" required>
                </div>
            </div>

            <div class="telad-field">
                <label>شرح تراکنش (در تاریخچه کاربر نمایش داده می‌شود)</label>
                <input type="text" name="adjust_note" value="تنظیم دستی موجودی توسط مدیریت">
            </div>

            <button type="submit" class="telad-adm-btn telad-adm-btn-primary">اعمال تغییر در کیف‌پول کاربر</button>
        </form>
    </div>

    <div class="telad-adm-card">
        <div class="telad-adm-card-head">
            <div>
                <h2>پرداخت‌های در انتظار تأیید (<?php echo esc_html( telad_fa_digits( count( $pending ) ) ); ?>)</h2>
                <p class="telad-adm-muted">سفارشات رمزارزی پس از واریز کاربر اینجا می‌مانند. هش تراکنش را در شبکه (Tonkeeper / TronScan) بررسی و سپس تأیید کنید.</p>
            </div>
        </div>

        <?php if ( empty( $pending ) ) : ?>
            <p class="telad-adm-muted">هیچ پرداخت در انتظاری وجود ندارد.</p>
        <?php else : ?>
            <div class="telad-adm-table-wrap">
                <table class="telad-adm-table">
                    <thead>
                        <tr><th>سفارش</th><th>کاربر</th><th>روش / مبلغ رمزارزی</th><th>هش تراکنش</th><th>مبلغ تومانی</th><th>اقدام</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $pending as $t ) :
                            $u = get_userdata( (int) $t['user_id'] );
                            ?>
                            <tr>
                                <td><code dir="ltr"><?php echo esc_html( $t['reference_code'] ); ?></code><br><small><?php echo esc_html( telad_format_jalali_datetime( $t['created_at'] ) ); ?></small></td>
                                <td><strong><?php echo esc_html( $u ? $u->display_name : '#' . $t['user_id'] ); ?></strong><br><small><?php echo esc_html( $u ? $u->user_email : '' ); ?></small></td>
                                <td><?php echo esc_html( telad_payment_method_label( $t['payment_method'], $t['gateway'], $t['crypto_currency'] ) ); ?><br><strong dir="ltr"><?php echo esc_html( telad_fa_digits( $t['crypto_amount'] ) ); ?></strong></td>
                                <td style="max-width:200px;word-break:break-all;"><code dir="ltr" style="font-size:10px;"><?php echo esc_html( $t['tx_hash'] ? $t['tx_hash'] : '—' ); ?></code></td>
                                <td><strong><?php echo esc_html( telad_format_toman( abs( (int) $t['amount'] ) ) ); ?></strong></td>
                                <td style="min-width:240px;">
                                    <form method="post" style="display:flex;flex-direction:column;gap:6px;">
                                        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
                                        <input type="hidden" name="telad_admin_action" value="deposit_action">
                                        <input type="hidden" name="telad_return_page" value="telad-admin-payments">
                                        <input type="hidden" name="tx_id" value="<?php echo (int) $t['id']; ?>">
                                        <input type="text" dir="ltr" name="tx_hash" value="<?php echo esc_attr( $t['tx_hash'] ); ?>" placeholder="هش تراکنش (اختیاری)">
                                        <input type="text" name="ref_id" placeholder="کد پیگیری درگاه/شبکه (اختیاری)">
                                        <div style="display:flex;gap:6px;">
                                            <button type="submit" name="deposit_act" value="approve" class="telad-adm-btn telad-adm-btn-primary telad-adm-btn-sm" onclick="return confirm('این پرداخت تأیید و موجودی کاربر شارژ شود؟');">✓ تأیید و شارژ</button>
                                            <button type="submit" name="deposit_act" value="reject" class="telad-adm-btn telad-adm-btn-danger telad-adm-btn-sm" onclick="return confirm('این پرداخت رد شود؟');">✕ رد</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="telad-adm-card">
        <div class="telad-adm-card-head">
            <h2>آخرین پرداخت‌ها</h2>
        </div>
        <?php if ( empty( $history ) ) : ?>
            <p class="telad-adm-muted">پرداختی ثبت نشده است.</p>
        <?php else : ?>
            <div class="telad-adm-table-wrap">
                <table class="telad-adm-table">
                    <thead>
                        <tr><th>تاریخ</th><th>سفارش</th><th>کاربر</th><th>روش</th><th>مبلغ</th><th>رسید / هش</th><th>وضعیت</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $history as $t ) :
                            $u = get_userdata( (int) $t['user_id'] );
                            $stype = 'success' === $t['status'] ? 'green' : 'red';
                            $slbl  = array( 'success' => 'موفق', 'rejected' => 'رد شده', 'failed' => 'ناموفق' )[ $t['status'] ] ?? $t['status'];
                            ?>
                            <tr>
                                <td><small><?php echo esc_html( telad_format_jalali( $t['created_at'] ) ); ?></small></td>
                                <td><code dir="ltr"><?php echo esc_html( $t['reference_code'] ); ?></code></td>
                                <td><?php echo esc_html( $u ? $u->display_name : '#' . $t['user_id'] ); ?></td>
                                <td><?php echo esc_html( telad_payment_method_label( $t['payment_method'], $t['gateway'], $t['crypto_currency'] ) ); ?></td>
                                <td><strong><?php echo esc_html( telad_format_toman( abs( (int) $t['amount'] ) ) ); ?></strong><?php echo $t['crypto_amount'] ? '<br><small dir="ltr">' . esc_html( telad_fa_digits( $t['crypto_amount'] ) . ' ' . $t['crypto_currency'] ) . '</small>' : ''; ?></td>
                                <td style="max-width:180px;word-break:break-all;"><small dir="ltr"><?php echo esc_html( $t['gateway_ref_id'] ? $t['gateway_ref_id'] : ( $t['tx_hash'] ? $t['tx_hash'] : '—' ) ); ?></small></td>
                                <td><?php echo telad_admin_pill( $slbl, $stype ); // phpcs:ignore ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * TAB 6: Support Tickets.
 */
function telad_admin_tab_tickets() {
    global $wpdb;
    $tickets_t = $wpdb->prefix . 'telad_tickets';
    $filter    = isset( $_GET['tstatus'] ) ? sanitize_key( $_GET['tstatus'] ) : 'all';
    $open_tid  = isset( $_GET['ticket_id'] ) ? (int) $_GET['ticket_id'] : 0;

    $where = "1=1";
    if ( 'pending' === $filter ) {
        $where = "status IN ('pending','open')";
    } elseif ( 'answered' === $filter ) {
        $where = "status = 'answered'";
    } elseif ( 'closed' === $filter ) {
        $where = "status = 'closed'";
    }

    $tickets = $wpdb->get_results( "SELECT * FROM {$tickets_t} WHERE {$where} ORDER BY (admin_unread > 0) DESC, updated_at DESC LIMIT 200", ARRAY_A );

    if ( ! $open_tid && ! empty( $tickets[0] ) ) {
        $open_tid = (int) $tickets[0]['id'];
    }
    $open = $open_tid ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tickets_t} WHERE id = %d", $open_tid ), ARRAY_A ) : null;

    if ( $open ) {
        $wpdb->update( $tickets_t, array( 'admin_unread' => 0 ), array( 'id' => (int) $open['id'] ) );
    }
    $thread = $open ? telad_ticket_thread( (int) $open['id'] ) : array();
    ?>
    <div class="telad-admin-tickets">
        <div class="telad-adm-card telad-ticket-list-card">
            <div class="telad-adm-card-head" style="flex-direction:column;align-items:stretch;gap:8px;">
                <h2>لیست تیکت‌ها (<?php echo esc_html( telad_fa_digits( count( $tickets ) ) ); ?>)</h2>
                <div class="telad-ticket-filters">
                    <?php foreach ( array( 'all' => 'همه', 'pending' => 'در انتظار پاسخ', 'answered' => 'پاسخ داده شده', 'closed' => 'بسته' ) as $k => $lbl ) : ?>
                        <a class="<?php echo $filter === $k ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'telad-admin-tickets', 'tstatus' => $k ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $lbl ); ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if ( empty( $tickets ) ) : ?>
                <p class="telad-adm-muted">تیکتی ثبت نشده است.</p>
            <?php else : ?>
                <div class="telad-ticket-items">
                    <?php foreach ( $tickets as $t ) :
                        $fmt = telad_ticket_format( $t );
                        $u   = get_userdata( (int) $t['user_id'] );
                        ?>
                        <a class="telad-ticket-item <?php echo (int) $t['id'] === $open_tid ? 'is-active' : ''; ?> <?php echo (int) $t['admin_unread'] > 0 ? 'has-unread' : ''; ?>"
                           href="<?php echo esc_url( add_query_arg( array( 'page' => 'telad-admin-tickets', 'tstatus' => $filter, 'ticket_id' => (int) $t['id'] ), admin_url( 'admin.php' ) ) ); ?>">
                            <div class="telad-ticket-item-top">
                                <strong><?php echo esc_html( $t['subject'] ); ?></strong>
                                <span class="telad-adm-pill telad-adm-pill-<?php echo 'pending' === $t['status'] || 'open' === $t['status'] ? 'amber' : ( 'closed' === $t['status'] ? 'muted' : 'green' ); ?>"><?php echo esc_html( $fmt['status_label'] ); ?></span>
                            </div>
                            <div class="telad-ticket-item-meta">
                                <span><?php echo esc_html( $fmt['code'] ); ?></span>
                                <span><?php echo esc_html( $u ? $u->display_name : 'کاربر' ); ?></span>
                                <span><?php echo esc_html( $fmt['category_label'] ); ?></span>
                                <span><?php echo esc_html( $fmt['updated_jalali'] ); ?></span>
                            </div>
                            <p><?php echo esc_html( $fmt['last_message'] ); ?></p>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="telad-adm-card telad-ticket-thread-card">
            <?php if ( ! $open ) : ?>
                <p class="telad-adm-muted">تیکتی برای نمایش انتخاب کنید.</p>
            <?php else :
                $fmt = telad_ticket_format( $open );
                $u   = get_userdata( (int) $open['user_id'] );
                ?>
                <div class="telad-adm-card-head">
                    <div>
                        <h2><?php echo esc_html( $open['subject'] ); ?></h2>
                        <p class="telad-adm-muted">
                            <?php echo esc_html( $fmt['code'] ); ?> • کاربر: <?php echo esc_html( $u ? $u->display_name . ' — ' . $u->user_email : '#' . $open['user_id'] ); ?> • دسته: <?php echo esc_html( $fmt['category_label'] ); ?> • اولویت: <?php echo esc_html( $fmt['priority_label'] ); ?> • ایجاد: <?php echo esc_html( $fmt['created_jalali'] ); ?>
                        </p>
                    </div>
                    <?php if ( 'closed' !== $open['status'] ) : ?>
                        <form method="post">
                            <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
                            <input type="hidden" name="telad_admin_action" value="close_ticket">
                            <input type="hidden" name="telad_return_page" value="telad-admin-tickets">
                            <input type="hidden" name="ticket_id" value="<?php echo (int) $open['id']; ?>">
                            <button type="submit" class="telad-adm-btn telad-adm-btn-outline telad-adm-btn-sm">بستن تیکت</button>
                        </form>
                    <?php else : ?>
                        <form method="post">
                            <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
                            <input type="hidden" name="telad_admin_action" value="reopen_ticket">
                            <input type="hidden" name="telad_return_page" value="telad-admin-tickets">
                            <input type="hidden" name="ticket_id" value="<?php echo (int) $open['id']; ?>">
                            <button type="submit" class="telad-adm-btn telad-adm-btn-outline telad-adm-btn-sm">بازگشایی</button>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="telad-ticket-thread">
                    <?php foreach ( $thread as $m ) : ?>
                        <div class="telad-ticket-msg <?php echo $m['is_admin'] ? 'is-admin' : 'is-user'; ?>">
                            <div class="telad-ticket-msg-head">
                                <strong><?php echo esc_html( $m['author'] ); ?></strong>
                                <span><?php echo esc_html( $m['created_jalali'] . ' — ' . $m['created_time'] ); ?></span>
                            </div>
                            <div class="telad-ticket-msg-body"><?php echo nl2br( esc_html( $m['message'] ) ); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ( 'closed' !== $open['status'] ) : ?>
                    <form method="post" class="telad-ticket-reply-form">
                        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
                        <input type="hidden" name="telad_admin_action" value="reply_ticket">
                        <input type="hidden" name="telad_return_page" value="telad-admin-tickets">
                        <input type="hidden" name="ticket_id" value="<?php echo (int) $open['id']; ?>">
                        <textarea name="ticket_message" rows="4" placeholder="پاسخ خود را بنویسید..." required></textarea>
                        <button type="submit" class="telad-adm-btn telad-adm-btn-primary">ارسال پاسخ به کاربر</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

/**
 * TAB 7: Pricing & Speed Plans.
 */
/**
 * TAB: User wallets — list, search, view and manually credit/debit balance.
 */
function telad_admin_tab_wallets() {
    global $wpdb;
    $q     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
    $paged = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
    $per   = 25;
    $off   = ( $paged - 1 ) * $per;

    $t_wallets = $wpdb->prefix . 'telad_wallets';
    $t_camps   = $wpdb->prefix . 'telad_campaigns';

    $where  = '1=1';
    $params = array();
    if ( '' !== $q ) {
        $like   = '%' . $wpdb->esc_like( $q ) . '%';
        $where .= ' AND (u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s)';
        $params = array( $like, $like, $like );
    }

    $total   = (int) $wpdb->get_var( $params ? $wpdb->prepare( "SELECT COUNT(*) FROM {$t_wallets} w JOIN {$wpdb->users} u ON u.ID = w.user_id WHERE {$where}", $params ) : "SELECT COUNT(*) FROM {$t_wallets} w JOIN {$wpdb->users} u ON u.ID = w.user_id WHERE {$where}" ); // phpcs:ignore
    $sql     = "SELECT w.*, u.display_name, u.user_login, u.user_email,
                (SELECT COUNT(*) FROM {$t_camps} c WHERE c.user_id = w.user_id) AS campaigns
                FROM {$t_wallets} w JOIN {$wpdb->users} u ON u.ID = w.user_id
                WHERE {$where} ORDER BY w.balance DESC, w.updated_at DESC LIMIT {$per} OFFSET {$off}";
    $rows    = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore
    $sum_bal = (int) $wpdb->get_var( "SELECT COALESCE(SUM(balance), 0) FROM {$t_wallets}" );
    $sum_dep = (int) $wpdb->get_var( "SELECT COALESCE(SUM(total_deposited), 0) FROM {$t_wallets}" );
    $n_users = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_wallets}" );
    $pages   = max( 1, (int) ceil( $total / $per ) );

    $missing = array();
    if ( '' !== $q ) {
        $found_ids = wp_list_pluck( $rows, 'user_id' );
        $users     = get_users( array( 'search' => '*' . $q . '*', 'search_columns' => array( 'user_login', 'user_email', 'display_name' ), 'number' => 8 ) );
        foreach ( $users as $u ) {
            if ( ! in_array( (int) $u->ID, array_map( 'intval', $found_ids ), true ) ) {
                $missing[] = $u;
            }
        }
    }

    $return_url = add_query_arg( array_filter( array( 'page' => 'telad-admin-wallets', 'q' => $q, 'paged' => $paged > 1 ? $paged : null ) ), admin_url( 'admin.php' ) );
    ?>
    <div class="telad-status-grid" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr));margin-top:0;">
        <div class="telad-status-box"><h3>کل موجودی کاربران</h3><strong style="font-size:20px;"><?php echo esc_html( telad_format_toman( $sum_bal ) ); ?></strong></div>
        <div class="telad-status-box"><h3>مجموع شارژها</h3><strong style="font-size:20px;"><?php echo esc_html( telad_format_toman( $sum_dep ) ); ?></strong></div>
        <div class="telad-status-box"><h3>تعداد کیف پول‌ها</h3><strong style="font-size:20px;"><?php echo esc_html( telad_fa_digits( $n_users ) . ' کاربر' ); ?></strong></div>
    </div>

    <div class="telad-adm-card" style="margin-top:16px;">
        <div class="telad-adm-card-head telad-adm-card-head-wrap">
            <div>
                <h2>کیف پول کاربران</h2>
                <p class="telad-adm-muted">موجودی هر کاربر را ببینید و در صورت نیاز دستی افزایش یا کاهش دهید. هر تغییر به‌صورت تراکنش «مدیر» ثبت می‌شود.</p>
            </div>
            <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="telad-adm-search-form">
                <input type="hidden" name="page" value="telad-admin-wallets">
                <input type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="جستجوی نام، ایمیل یا نام کاربری...">
                <button type="submit" class="telad-adm-btn telad-adm-btn-outline telad-adm-btn-sm">جستجو</button>
            </form>
        </div>

        <div class="telad-wallet-table-wrap">
            <table class="widefat striped telad-adm-table telad-wallet-table">
                <thead>
                    <tr>
                        <th>کاربر</th>
                        <th>موجودی</th>
                        <th>مجموع شارژ</th>
                        <th>مجموع مصرف</th>
                        <th>کمپین‌ها</th>
                        <th>آخرین به‌روزرسانی</th>
                        <th>تنظیم دستی موجودی</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ( empty( $rows ) ) : ?>
                    <tr><td colspan="7">کیف پولی یافت نشد.</td></tr>
                <?php else : foreach ( $rows as $w ) : ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html( $w['display_name'] ); ?></strong><br>
                            <small><?php echo esc_html( $w['user_email'] ); ?> — <code>@<?php echo esc_html( $w['user_login'] ); ?></code></small>
                        </td>
                        <td><strong style="color:#15803d;"><?php echo esc_html( telad_format_toman( (int) $w['balance'] ) ); ?></strong></td>
                        <td><?php echo esc_html( telad_format_toman( (int) $w['total_deposited'] ) ); ?></td>
                        <td><?php echo esc_html( telad_format_toman( (int) $w['total_spent'] ) ); ?></td>
                        <td><?php echo esc_html( telad_fa_digits( (int) $w['campaigns'] ) ); ?></td>
                        <td><?php echo esc_html( telad_format_jalali_datetime( $w['updated_at'] ) ); ?></td>
                        <td><?php telad_admin_wallet_adjust_form( (int) $w['user_id'], $return_url ); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ( $pages > 1 ) : ?>
            <div class="telad-adm-pagination">
                <?php for ( $i = 1; $i <= $pages; $i++ ) :
                    $url = add_query_arg( array_filter( array( 'page' => 'telad-admin-wallets', 'q' => $q ? $q : null, 'paged' => $i > 1 ? $i : null ) ), admin_url( 'admin.php' ) );
                    ?>
                    <a class="<?php echo $i === $paged ? 'is-active' : ''; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( telad_fa_digits( $i ) ); ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>

        <?php if ( ! empty( $missing ) ) : ?>
            <h3 style="margin-top:22px;">کاربران بدون کیف پول (شارژ اولیه)</h3>
            <table class="widefat striped telad-adm-table telad-wallet-table">
                <tbody>
                <?php foreach ( $missing as $u ) : ?>
                    <tr>
                        <td><strong><?php echo esc_html( $u->display_name ); ?></strong><br><small><?php echo esc_html( $u->user_email ); ?></small></td>
                        <td><?php telad_admin_wallet_adjust_form( (int) $u->ID, $return_url ); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Inline credit/debit form for a single user's wallet.
 */
function telad_admin_wallet_adjust_form( $user_id, $return_url ) {
    ?>
    <form method="post" class="telad-wallet-adjust-form">
        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
        <input type="hidden" name="telad_admin_action" value="manual_wallet_adjust">
        <input type="hidden" name="telad_return_page" value="telad-admin-wallets">
        <input type="hidden" name="target_user_id" value="<?php echo (int) $user_id; ?>">
        <select name="adjust_dir">
            <option value="credit">+ افزایش</option>
            <option value="debit">− کاهش</option>
        </select>
        <input type="number" name="adjust_amount" min="1000" step="1000" placeholder="مبلغ (تومان)" required>
        <input type="text" name="adjust_note" placeholder="دلیل (اختیاری)">
        <button type="submit" class="telad-adm-btn telad-adm-btn-primary telad-adm-btn-sm">اعمال</button>
    </form>
    <?php
}

function telad_admin_tab_pricing( $settings ) {
    $plans = telad_get_speed_plans();
    ?>
    <form method="post" class="telad-adm-form">
        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
        <input type="hidden" name="telad_admin_action" value="save_pricing">
        <input type="hidden" name="telad_return_page" value="telad-admin-pricing">

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>تعرفه‌ها و پلن‌های سرعت (CPM)</h2>
                    <p class="telad-adm-muted">تغییرات بلافاصله در «ساخت تبلیغ جدید» و «محاسبه‌گر شفاف بازدید» کاربران اعمال می‌شود.</p>
                </div>
            </div>

            <?php foreach ( $plans as $i => $p ) : ?>
                <div class="telad-ai-model-card">
                    <input type="hidden" name="plans[<?php echo (int) $i; ?>][slug]" value="<?php echo esc_attr( $p['slug'] ); ?>">
                    <div class="telad-ai-model-top">
                        <strong>پلن: <?php echo esc_html( $p['name'] ); ?> (<code><?php echo esc_html( $p['slug'] ); ?></code>)</strong>
                        <label class="telad-radio-default">
                            <input type="radio" name="recommended_plan" value="<?php echo esc_attr( $p['slug'] ); ?>" <?php checked( ! empty( $p['recommended'] ) ); ?>>
                            <span>نشان «پیشنهادی»</span>
                        </label>
                    </div>
                    <div class="telad-adm-fields-4">
                        <div class="telad-field">
                            <label>نام پلن</label>
                            <input type="text" name="plans[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( $p['name'] ); ?>">
                        </div>
                        <div class="telad-field">
                            <label>قیمت هر ۱۰ هزار بازدید (تومان)</label>
                            <input type="number" step="10000" name="plans[<?php echo (int) $i; ?>][price_per_10k]" value="<?php echo (int) $p['price_per_10k']; ?>">
                        </div>
                        <div class="telad-field">
                            <label>CPM ارسالی به تلگرام (TON)</label>
                            <input type="number" step="0.01" min="0.01" name="plans[<?php echo (int) $i; ?>][cpm_ton]" value="<?php echo esc_attr( $p['cpm_ton'] ); ?>">
                        </div>
                        <div class="telad-field">
                            <label>زمان شروع تخمینی</label>
                            <input type="text" name="plans[<?php echo (int) $i; ?>][start_time]" value="<?php echo esc_attr( $p['start_time'] ); ?>">
                        </div>
                    </div>
                    <div class="telad-adm-fields-2">
                        <div class="telad-field">
                            <label>زیرعنوان کارت پلن</label>
                            <input type="text" name="plans[<?php echo (int) $i; ?>][subtitle]" value="<?php echo esc_attr( $p['subtitle'] ); ?>">
                        </div>
                        <div class="telad-field">
                            <label>برچسب اولویت نمایش</label>
                            <input type="text" name="plans[<?php echo (int) $i; ?>][priority_label]" value="<?php echo esc_attr( $p['priority_label'] ); ?>">
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="telad-adm-fields-3" style="margin-top:16px;">
                <div class="telad-field">
                    <label>حداقل بودجه هر کمپین (تومان)</label>
                    <input type="number" step="100000" name="min_budget" value="<?php echo (int) $settings['min_budget']; ?>">
                </div>
                <div class="telad-field">
                    <label>حداکثر بودجه هر کمپین (تومان)</label>
                    <input type="number" step="1000000" name="max_budget" value="<?php echo (int) $settings['max_budget']; ?>">
                </div>
                <div class="telad-field">
                    <label>درصد مالیات بر ارزش افزوده (٪)</label>
                    <input type="number" step="0.5" min="0" max="30" name="vat_percent" value="<?php echo esc_attr( $settings['vat_percent'] ); ?>">
                </div>
            </div>

            <div class="telad-adm-submit-row">
                <button type="submit" class="telad-adm-btn telad-adm-btn-primary">ذخیره تعرفه‌ها</button>
            </div>
        </div>
    </form>
    <?php
}

/**
 * TAB 8: Iranian Target Channel Bank CRUD.
 */
function telad_admin_tab_channels() {
    global $wpdb;
    $channels = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_channels ORDER BY members_count DESC", ARRAY_A );
    ?>
    <div class="telad-adm-grid-2">
        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <h2>افزودن کانال جدید به بانک کانال‌ها</h2>
            </div>
            <form method="post" class="telad-adm-form">
                <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
                <input type="hidden" name="telad_admin_action" value="add_channel">
                <input type="hidden" name="telad_return_page" value="telad-admin-channels">
                <div class="telad-field">
                    <label>آیدی عمومی کانال (با @)</label>
                    <input type="text" dir="ltr" name="ch_handle" placeholder="@channel_username" required>
                </div>
                <div class="telad-field">
                    <label>عنوان فارسی کانال</label>
                    <input type="text" name="ch_title" placeholder="مثلاً: آکادمی فناوری و وب" required>
                </div>
                <div class="telad-field">
                    <label>دسته‌بندی موضوعی</label>
                    <select name="ch_category">
                        <option value="آموزشی">آموزشی</option>
                        <option value="تکنولوژی">تکنولوژی</option>
                        <option value="کسب‌وکار">کسب‌وکار</option>
                        <option value="مالی و اقتصاد">مالی و اقتصاد</option>
                        <option value="فروشگاهی">فروشگاهی</option>
                        <option value="ورزشی">ورزشی</option>
                        <option value="خبری">خبری</option>
                        <option value="عمومی">عمومی</option>
                    </select>
                </div>
                <div class="telad-adm-fields-2">
                    <div class="telad-field">
                        <label>تعداد اعضا (حداقل ۱۰۰۰)</label>
                        <input type="number" name="ch_members" value="45000" min="1000">
                    </div>
                    <div class="telad-field">
                        <label>میانگین بازدید هر پست</label>
                        <input type="number" name="ch_views" value="9500" min="100">
                    </div>
                </div>
                <button type="submit" class="telad-adm-btn telad-adm-btn-primary">افزودن کانال</button>
            </form>
        </div>

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <h2>لیست کانال‌های فعال (<?php echo esc_html( telad_fa_digits( count( $channels ) ) ); ?> کانال)</h2>
            </div>
            <table class="telad-adm-table">
                <thead>
                    <tr><th>کانال</th><th>دسته</th><th>اعضا / بازدید</th><th>عملیات</th></tr>
                </thead>
                <tbody>
                    <?php foreach ( $channels as $ch ) : ?>
                        <tr>
                            <td><strong><?php echo esc_html( $ch['title'] ); ?></strong><br><code dir="ltr"><?php echo esc_html( $ch['handle'] ); ?></code></td>
                            <td><?php echo esc_html( $ch['category'] ); ?></td>
                            <td><?php echo esc_html( telad_fa_digits( number_format( (int) $ch['members_count'] ) ) ); ?> عضو<br><small><?php echo esc_html( telad_fa_digits( number_format( (int) $ch['avg_views'] ) ) ); ?> بازدید</small></td>
                            <td>
                                <form method="post" onsubmit="return confirm('کانال حذف شود؟');">
                                    <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
                                    <input type="hidden" name="telad_admin_action" value="delete_channel">
                                    <input type="hidden" name="telad_return_page" value="telad-admin-channels">
                                    <input type="hidden" name="channel_id" value="<?php echo (int) $ch['id']; ?>">
                                    <button type="submit" class="telad-adm-btn telad-adm-btn-danger telad-adm-btn-sm">حذف</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

/* ==================================================================
 * WordPress Dashboard widget — quick site & API status.
 * ================================================================== */
function telad_register_wp_dashboard_widget() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    wp_add_dashboard_widget( 'telad_wp_status', 'تل‌اد — وضعیت اتصال API تلگرام', function () {
        $st  = telad_get_site_status();
        $rs  = $st['relay_status'];
        $acc = $st['account'];
        $mode_lbl = array( 'demo' => 'دمو', 'relay' => 'پل سرور خارج', 'live' => 'مستقیم Live' );
        ?>
        <div dir="rtl" style="font-family:TelAdBody,Tahoma,sans-serif;line-height:2;">
            <p style="margin-top:0;">
                حالت اجرا: <strong><?php echo esc_html( $mode_lbl[ $st['api_mode'] ] ?? $st['api_mode'] ); ?></strong><br>
                Relay: <?php echo ! empty( $rs['ok'] ) && ! empty( $rs['telegram_ok'] ) ? '<span style="color:#059669;font-weight:700;">متصل ✓</span>' : ( empty( $rs ) ? '<span style="color:#b45309;">تست نشده</span>' : '<span style="color:#dc2626;">خطا</span>' ); ?><br>
                <?php if ( ! empty( $acc['account_id'] ) ) : ?>
                    اکانت تلگرام: <strong><?php echo esc_html( $acc['title'] . ' (' . $acc['account_id'] . ')' ); ?></strong><br>
                    موجودی اکانت: <strong dir="ltr"><?php echo esc_html( number_format( (float) ( $acc['remaining_budget'] ?? 0 ), 2 ) . ' ' . ( $acc['currency'] ?? 'TON' ) ); ?></strong><br>
                <?php endif; ?>
                درگاه پرداخت: <strong><?php echo esc_html( $st['gateway'] ); ?></strong> <?php echo $st['gateway_ready'] ? '(آماده)' : '(مرچند کد وارد نشده)'; ?><br>
                پرداخت‌های در انتظار: <strong><?php echo esc_html( telad_fa_digits( $st['pending_deposits'] ) ); ?></strong> • تیکت‌های باز: <strong><?php echo esc_html( telad_fa_digits( $st['open_tickets'] ) ); ?></strong><br>
                آخرین همگام‌سازی: <strong><?php echo esc_html( $st['last_sync'] ? telad_format_jalali_datetime( $st['last_sync'] ) : 'هنوز' ); ?></strong>
            </p>
            <p style="margin-bottom:0;">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=telad-admin' ) ); ?>">پنل مدیریت تل‌اد ←</a>
            </p>
        </div>
        <?php
    } );
}
add_action( 'wp_dashboard_setup', 'telad_register_wp_dashboard_widget' );
