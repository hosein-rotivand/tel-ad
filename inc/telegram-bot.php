<?php
/**
 * TelAd — Official Telegram Bot
 *
 * The WordPress host (Iran) cannot reach api.telegram.org, so every Bot API call
 * is tunnelled through the foreign PHP relay (foreign-relay/telad-relay.php).
 * Telegram pushes updates to the relay, the relay forwards them to the REST
 * webhook (telad/v1/telegram/webhook) and this file answers them.
 *
 * Features
 *  - Link a WordPress account with Telegram (/start link_<code>)
 *  - Telegram Mini App auto-login (WebApp initData signature check)
 *  - /balance, /campaigns, /new, /wallet, /support commands
 *  - Admin notifications (new ticket / new campaign)
 *  - User notifications (charge, campaign status) sent by other modules
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* -------------------------------------------------------------------------
 * Settings & transport
 * ---------------------------------------------------------------------- */

/**
 * Bot settings (stored inside telad_settings).
 */
function telad_bot_settings() {
    $s = telad_get_settings();

    $cfg = array(
        'enabled'       => ! empty( $s['bot_enabled'] ),
        'username'      => ltrim( trim( (string) ( $s['bot_username'] ?? '' ) ), '@' ),
        'token'         => trim( (string) ( $s['bot_token'] ?? '' ) ),
        'notify_users'  => ! isset( $s['bot_notify_users'] ) || ! empty( $s['bot_notify_users'] ),
        'notify_admins' => ! isset( $s['bot_notify_admins'] ) || ! empty( $s['bot_notify_admins'] ),
        'dashboard_url' => telad_get_dashboard_url(),
    );

    return apply_filters( 'telad_bot_settings', $cfg );
}

/**
 * Random key used both as Telegram webhook secret_token and to verify relay forwards.
 */
function telad_bot_webhook_key() {
    $key = (string) get_option( 'telad_bot_webhook_key', '' );
    if ( strlen( $key ) < 24 ) {
        $key = wp_generate_password( 40, false, false );
        update_option( 'telad_bot_webhook_key', $key, false );
    }
    return $key;
}

function telad_bot_webhook_url() {
    return add_query_arg( 'telad_bot_key', telad_bot_webhook_key(), rest_url( 'telad/v1/telegram/webhook' ) );
}

function telad_bot_relay_ready() {
    $s = telad_get_settings();
    return ! empty( $s['relay_url'] ) && ! empty( $s['relay_secret'] );
}

/**
 * Low-level Bot API call. Returns the `result` field or WP_Error.
 *
 * @param string $method Bot API method.
 * @param array  $params Method params.
 * @return mixed|WP_Error
 */
function telad_bot_api( $method, $params = array() ) {
    $bot = telad_bot_settings();

    if ( '' === $bot['token'] ) {
        return new WP_Error( 'bot_token_missing', 'توکن ربات تلگرام در پنل مدیریت وارد نشده است.' );
    }
    if ( ! telad_bot_relay_ready() ) {
        return new WP_Error( 'bot_relay_missing', 'برای استفاده از ربات، ابتدا «پل سرور خارج (Relay)» را در تنظیمات API تلگرام پیکربندی کنید.' );
    }

    $params = array_filter( $params, function ( $v ) {
        return null !== $v;
    } );

    $json = TelAd_Telegram_Ads_API::relay_request( array(
        'action' => 'bot',
        'method' => $method,
        'params' => (object) $params,
    ) );

    if ( is_wp_error( $json ) ) {
        return $json;
    }
    if ( ! is_array( $json ) ) {
        return new WP_Error( 'bot_bad_response', 'پاسخ نامعتبر از سرور Relay ربات دریافت شد.' );
    }
    if ( ! empty( $json['relay_error'] ) ) {
        return new WP_Error( 'bot_relay_error', 'سرور Relay به ربات دسترسی ندارد: ' . ( $json['detail'] ?? ( $json['error'] ?? '' ) ) );
    }
    if ( empty( $json['ok'] ) ) {
        $desc = (string) ( $json['description'] ?? 'UNKNOWN' );
        return new WP_Error( 'bot_api_error', telad_bot_friendly_error( $desc ), $json );
    }

    return $json['result'] ?? true;
}

function telad_bot_friendly_error( $desc ) {
    $map = array(
        'Unauthorized'       => 'توکن ربات نامعتبر است.',
        'Not Found'          => 'متد ربات یافت نشد یا توکن اشتباه است.',
        'Forbidden: bot was blocked by the user' => 'کاربر ربات را بلاک کرده است.',
        'Forbidden: user is deactivated' => 'این حساب تلگرام حذف شده است.',
        'Bad Request: chat not found'    => 'چت تلگرام پیدا نشد.',
        'Webhook URL must use HTTPS'     => 'آدرس وبهوک باید HTTPS باشد.',
    );
    foreach ( $map as $needle => $msg ) {
        if ( false !== stripos( $desc, $needle ) ) {
            return $msg;
        }
    }
    return 'خطای ربات تلگرام: ' . $desc;
}

/**
 * Register webhook + bot commands on Telegram through the relay.
 *
 * @return array|WP_Error
 */
function telad_bot_sync_webhook() {
    $bot = telad_bot_settings();
    if ( '' === $bot['token'] ) {
        return new WP_Error( 'bot_token_missing', 'ابتدا توکن ربات را وارد کنید.' );
    }
    if ( ! telad_bot_relay_ready() ) {
        return new WP_Error( 'bot_relay_missing', 'برای ثبت وبهوک، ابتدا «پل سرور خارج (Relay)» را پیکربندی کنید.' );
    }

    $json = TelAd_Telegram_Ads_API::relay_request( array(
        'action'      => 'set_bot',
        'token'       => $bot['token'],
        'webhook_url' => telad_bot_webhook_url(),
        'secret'      => telad_bot_webhook_key(),
        'commands'    => array(
            array( 'command' => 'start', 'description' => 'شروع و اتصال حساب' ),
            array( 'command' => 'balance', 'description' => 'موجودی کیف پول' ),
            array( 'command' => 'campaigns', 'description' => 'کمپین‌های من' ),
            array( 'command' => 'new', 'description' => 'ساخت تبلیغ جدید' ),
            array( 'command' => 'wallet', 'description' => 'شارژ کیف پول' ),
            array( 'command' => 'support', 'description' => 'پشتیبانی و تیکت' ),
            array( 'command' => 'unlink', 'description' => 'قطع اتصال حساب' ),
        ),
    ) );

    if ( is_wp_error( $json ) ) {
        return $json;
    }
    if ( ! is_array( $json ) || empty( $json['ok'] ) ) {
        return new WP_Error( 'bot_webhook_failed', (string) ( $json['detail'] ?? $json['error'] ?? 'ثبت وبهوک ناموفق بود.' ) );
    }

    update_option( 'telad_bot_webhook_status', array(
        'at'      => time(),
        'webhook' => $json['webhook'] ?? array(),
        'me'      => $json['me'] ?? array(),
    ), false );

    return $json;
}

function telad_bot_webhook_info() {
    if ( '' === telad_bot_settings()['token'] || ! telad_bot_relay_ready() ) {
        return new WP_Error( 'bot_not_ready', 'ربات هنوز پیکربندی نشده است.' );
    }
    $json = TelAd_Telegram_Ads_API::relay_request( array(
        'action' => 'bot',
        'method' => 'getWebhookInfo',
        'params' => (object) array(),
    ) );
    if ( is_wp_error( $json ) ) {
        return $json;
    }
    return ( is_array( $json ) && ! empty( $json['ok'] ) ) ? ( $json['result'] ?? array() ) : new WP_Error( 'bot_webhook_info', (string) ( $json['description'] ?? 'UNKNOWN' ) );
}

/* -------------------------------------------------------------------------
 * Account linking
 * ---------------------------------------------------------------------- */

function telad_bot_link_code( $user_id ) {
    $code = strtoupper( wp_generate_password( 8, false, false ) );
    set_transient( 'telad_tglink_' . $code, (int) $user_id, 15 * MINUTE_IN_SECONDS );
    return $code;
}

function telad_bot_user_link( $user_id ) {
    $tg_id = (int) get_user_meta( (int) $user_id, 'telad_tg_id', true );
    if ( ! $tg_id ) {
        return null;
    }
    return array(
        'tg_id'    => $tg_id,
        'username' => (string) get_user_meta( (int) $user_id, 'telad_tg_username', true ),
        'name'     => (string) get_user_meta( (int) $user_id, 'telad_tg_name', true ),
        'at'       => (string) get_user_meta( (int) $user_id, 'telad_tg_linked_at', true ),
    );
}

function telad_bot_link_by_tg( $tg_id ) {
    $uid = (int) get_transient( 'telad_tg2uid_' . (int) $tg_id );
    if ( $uid && get_userdata( $uid ) ) {
        return $uid;
    }
    return 0;
}

/**
 * Link a WP user to a Telegram account.
 *
 * @return true|WP_Error
 */
function telad_bot_link_account( $user_id, $tg_id, $username = '', $name = '' ) {
    $user_id = (int) $user_id;
    $tg_id   = (int) $tg_id;
    if ( ! $user_id || ! $tg_id || ! get_userdata( $user_id ) ) {
        return new WP_Error( 'bad_link', 'اطلاعات اتصال نامعتبر است.' );
    }
    $owner = telad_bot_link_by_tg( $tg_id );
    if ( $owner && $owner !== $user_id ) {
        return new WP_Error( 'tg_already_linked', 'این حساب تلگرام قبلاً به کاربر دیگری متصل شده است.' );
    }

    update_user_meta( $user_id, 'telad_tg_id', $tg_id );
    update_user_meta( $user_id, 'telad_tg_username', sanitize_text_field( ltrim( (string) $username, '@' ) ) );
    update_user_meta( $user_id, 'telad_tg_name', sanitize_text_field( (string) $name ) );
    update_user_meta( $user_id, 'telad_tg_linked_at', current_time( 'mysql' ) );
    set_transient( 'telad_tg2uid_' . $tg_id, $user_id, YEAR_IN_SECONDS );

    do_action( 'telad_telegram_linked', $user_id, $tg_id );

    return true;
}

function telad_bot_unlink_account( $user_id ) {
    $tg_id = (int) get_user_meta( (int) $user_id, 'telad_tg_id', true );
    delete_user_meta( (int) $user_id, 'telad_tg_id' );
    delete_user_meta( (int) $user_id, 'telad_tg_username' );
    delete_user_meta( (int) $user_id, 'telad_tg_name' );
    delete_user_meta( (int) $user_id, 'telad_tg_linked_at' );
    if ( $tg_id ) {
        delete_transient( 'telad_tg2uid_' . $tg_id );
    }
}

/**
 * Verify Telegram Mini App initData signature (HMAC-SHA256 with bot token).
 *
 * @return array|WP_Error Decoded user + auth_date.
 */
function telad_bot_verify_init_data( $init_data ) {
    $bot = telad_bot_settings();
    if ( '' === $bot['token'] ) {
        return new WP_Error( 'bot_token_missing', 'توکن ربات تنظیم نشده است.' );
    }
    parse_str( (string) $init_data, $data );
    if ( empty( $data['hash'] ) || empty( $data['user'] ) || empty( $data['auth_date'] ) ) {
        return new WP_Error( 'bad_init_data', 'داده‌ی تلگرام ناقص است.' );
    }
    if ( ( time() - (int) $data['auth_date'] ) > DAY_IN_SECONDS ) {
        return new WP_Error( 'expired_init_data', 'نشست تلگرام منقضی شده است؛ ربات را دوباره باز کنید.' );
    }

    $hash    = (string) $data['hash'];
    unset( $data['hash'] );
    ksort( $data );
    $pairs = array();
    foreach ( $data as $k => $v ) {
        $pairs[] = $k . '=' . $v;
    }
    $check   = implode( "\n", $pairs );
    $secret  = hash_hmac( 'sha256', $bot['token'], 'WebAppData', true );
    $calc    = hash_hmac( 'sha256', $check, $secret );

    if ( ! hash_equals( $calc, $hash ) ) {
        return new WP_Error( 'invalid_init_data', 'امضای تلگرام معتبر نیست.' );
    }

    $user = json_decode( (string) wp_unslash( $data['user'] ), true );
    if ( ! is_array( $user ) || empty( $user['id'] ) ) {
        return new WP_Error( 'bad_init_user', 'اطلاعات کاربر تلگرام خوانده نشد.' );
    }

    return $user;
}

/* -------------------------------------------------------------------------
 * Sending messages
 * ---------------------------------------------------------------------- */

function telad_bot_button( $label, $url ) {
    return array( 'text' => $label, 'url' => $url );
}

function telad_bot_webapp_button( $label ) {
    return array( 'text' => $label, 'web_app' => array( 'url' => telad_bot_settings()['dashboard_url'] ) );
}

function telad_bot_url( $tab ) {
    return add_query_arg( 'telad_tab', $tab, telad_bot_settings()['dashboard_url'] );
}

/**
 * Send an HTML message to a chat.
 *
 * @param int|string $chat_id   Chat id.
 * @param string     $text      HTML text.
 * @param array|null $keyboard  Inline keyboard rows.
 * @param array      $extra     Extra sendMessage params.
 * @return mixed|WP_Error
 */
function telad_bot_send( $chat_id, $text, $keyboard = null, $extra = array() ) {
    $params = array_merge( array(
        'chat_id'                  => $chat_id,
        'text'                     => $text,
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => true,
        'reply_markup'             => $keyboard ? wp_json_encode( array( 'inline_keyboard' => $keyboard ) ) : null,
    ), $extra );

    return telad_bot_api( 'sendMessage', $params );
}

function telad_bot_main_keyboard() {
    $bot = telad_bot_settings();
    $rows = array();
    if ( $bot['dashboard_url'] ) {
        $rows[] = array( telad_bot_webapp_button( '🚀 باز کردن تل‌اد' ) );
    }
    $rows[] = array(
        telad_bot_button( '💰 موجودی', 'tg://resolve?domain=' . $bot['username'] . '&start=balance' ),
        telad_bot_button( '📊 کمپین‌ها', 'tg://resolve?domain=' . $bot['username'] . '&start=campaigns' ),
    );
    $rows[] = array(
        telad_bot_button( '➕ ساخت تبلیغ', telad_bot_url( 'create' ) ),
        telad_bot_button( '💳 شارژ کیف پول', telad_bot_url( 'wallet' ) ),
    );
    return $rows;
}

/**
 * Notify a user about wallet / campaign events (if linked & enabled).
 */
function telad_notify_user( $user_id, $text, $tab = '', $btn = 'باز کردن تل‌اد' ) {
    $bot = telad_bot_settings();
    if ( ! $bot['enabled'] || ! $bot['notify_users'] ) {
        return false;
    }
    $link = telad_bot_user_link( $user_id );
    if ( ! $link ) {
        return false;
    }
    $kb = array();
    if ( $tab ) {
        $kb[] = array( telad_bot_button( '🔗 ' . $btn, telad_bot_url( $tab ) ) );
    }
    $res = telad_bot_send( $link['tg_id'], $text, $kb ? $kb : null );
    return ! is_wp_error( $res );
}

/**
 * Notify site administrators (linked Telegram accounts) about new events.
 */
function telad_notify_admins( $text, $tab = 'telad-admin' ) {
    $bot = telad_bot_settings();
    if ( ! $bot['enabled'] || ! $bot['notify_admins'] ) {
        return 0;
    }
    $admins = get_users( array(
        'role'       => 'administrator',
        'meta_key'   => 'telad_tg_id',
        'meta_compare' => '>',
        'meta_value' => '0',
        'number'     => 20,
        'fields'     => 'ID',
    ) );
    $sent = 0;
    foreach ( $admins as $uid ) {
        $tg_id = (int) get_user_meta( (int) $uid, 'telad_tg_id', true );
        if ( $tg_id && ! is_wp_error( telad_bot_send( $tg_id, $text, array( array( telad_bot_button( 'مدیریت در سایت', admin_url( 'admin.php?page=' . $tab ) ) ) ) ) ) ) {
            $sent++;
        }
    }
    return $sent;
}

/* -------------------------------------------------------------------------
 * Webhook update processing
 * ---------------------------------------------------------------------- */

function telad_bot_money( $amount ) {
    return telad_fa_digits( number_format( (float) $amount ) ) . ' تومان';
}

function telad_bot_help_text() {
    return "🤖 <b>راهنمای ربات تلاد</b>\n\n"
        . "/balance — موجودی کیف پول\n"
        . "/campaigns — آخرین کمپین‌ها\n"
        . "/new — ساخت تبلیغ جدید\n"
        . "/wallet — شارژ کیف پول\n"
        . "/support — پشتیبانی و تیکت\n"
        . "/unlink — قطع اتصال حساب\n\n"
        . "برای اتصال حساب: وارد داشبورد تلاد شوید ← تنظیمات ← «اتصال به ربات تلگرام» و لینک دریافتی را باز کنید.";
}

function telad_bot_balance_text( $user_id ) {
    $wallet = telad_get_user_wallet( $user_id );
    $user   = get_userdata( $user_id );
    $text   = "👋 سلام <b>" . esc_html( $user ? $user->display_name : 'کاربر' ) . "</b>\n\n"
        . "💰 موجودی کیف پول: <b>" . telad_bot_money( $wallet['balance'] ?? 0 ) . "</b>\n"
        . "📥 مجموع شارژ: " . telad_bot_money( $wallet['total_deposited'] ?? 0 ) . "\n"
        . "📤 مجموع مصرف: " . telad_bot_money( $wallet['total_spent'] ?? 0 );
    return $text;
}

function telad_bot_campaigns_text( $user_id ) {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, title, status, budget_toman, spent_toman, views, target_handle FROM {$wpdb->prefix}telad_campaigns WHERE user_id = %d ORDER BY id DESC LIMIT 5",
        $user_id
    ), ARRAY_A );

    if ( ! $rows ) {
        return "📊 هنوز هیچ کمپینی ثبت نکرده‌اید.\nبا دکمه «➕ ساخت تبلیغ» اولین کمپین خود را بسازید.";
    }

    $labels = array(
        'draft' => 'پیش‌نویس', 'pending_payment' => 'در انتظار پرداخت', 'in_review' => 'در حال بازبینی', 'active' => 'فعال',
        'paused' => 'متوقف', 'completed' => 'تکمیل‌شده', 'declined' => 'رد شده', 'stopped' => 'متوقف', 'running' => 'در حال نمایش',
    );
    $out = "📊 <b>آخرین کمپین‌های شما</b>\n\n";
    foreach ( $rows as $r ) {
        $st  = $labels[ $r['status'] ] ?? $r['status'];
        $out .= '• <b>' . esc_html( mb_substr( (string) $r['title'], 0, 32 ) ) . "</b>\n"
            . '   ' . esc_html( $r['target_handle'] ) . ' — ' . esc_html( $st ) . "\n"
            . '   بودجه: ' . telad_bot_money( $r['budget_toman'] ) . ' | نمایش: ' . telad_fa_digits( number_format( (float) $r['views'] ) ) . "\n\n";
    }
    return trim( $out );
}

function telad_bot_start( $chat_id, $tg_user, $payload ) {
    $tg_id = (int) $tg_user['id'];
    $name  = trim( ( $tg_user['first_name'] ?? '' ) . ' ' . ( $tg_user['last_name'] ?? '' ) );
    $uname = (string) ( $tg_user['username'] ?? '' );

    if ( 0 === strpos( $payload, 'link_' ) ) {
        $code = substr( $payload, 5 );
        $uid  = (int) get_transient( 'telad_tglink_' . $code );
        if ( ! $uid || ! get_userdata( $uid ) ) {
            telad_bot_send( $chat_id, "⛔️ کد اتصال نامعتبر یا منقضی شده است.\nلطفاً از داشبورد تلاد یک لینک جدید دریافت کنید." );
            return;
        }
        $res = telad_bot_link_account( $uid, $tg_id, $uname, $name );
        if ( is_wp_error( $res ) ) {
            telad_bot_send( $chat_id, '⛔️ ' . esc_html( $res->get_error_message() ) );
            return;
        }
        delete_transient( 'telad_tglink_' . $code );
        telad_bot_send( $chat_id, "✅ حساب تلگرام شما با موفقیت به تلاد متصل شد.\nاز این پس اعلان کمپین‌ها و شارژ کیف پول را همین‌جا دریافت می‌کنید.", telad_bot_main_keyboard() );
        telad_bot_send( $chat_id, telad_bot_balance_text( $uid ) );
        return;
    }

    $uid = telad_bot_link_by_tg( $tg_id );
    if ( $uid ) {
        telad_bot_send( $chat_id, "👋 سلام <b>" . esc_html( $name ? $name : 'کاربر' ) . "</b>، خوش آمدید!", telad_bot_main_keyboard() );
        return;
    }

    $bot_name = telad_bot_settings()['username'] ?: 'bot';
    telad_bot_send( $chat_id,
        "👋 سلام <b>" . esc_html( $name ? $name : 'کاربر' ) . "</b>\n\n"
        . "به <b>ربات رسمی تلاد</b> خوش آمدید — پلتفرم خودکار تبلیغات تلگرام.\n\n"
        . "🔗 <b>برای اتصال حساب:</b>\n"
        . "۱. وارد داشبورد تلاد شوید\n۲. بخش «تنظیمات» ← «اتصال به ربات تلگرام»\n۳. روی «اتصال حساب» بزنید و لینک باز شده را تأیید کنید\n\n"
        . telad_bot_help_text(),
        telad_bot_main_keyboard()
    );
}

/**
 * Process one Telegram update (forwarded by the relay).
 */
function telad_bot_handle_update( $update ) {
    if ( ! is_array( $update ) ) {
        return false;
    }

    if ( isset( $update['callback_query'] ) ) {
        telad_bot_api( 'answerCallbackQuery', array( 'callback_query_id' => $update['callback_query']['id'] ?? '' ) );
        return true;
    }

    $msg = $update['message'] ?? null;
    if ( ! is_array( $msg ) || empty( $msg['chat']['id'] ) ) {
        return false;
    }

    $chat_id = $msg['chat']['id'];
    $from    = $msg['from'] ?? array();
    $tg_id   = (int) ( $from['id'] ?? 0 );
    $text    = trim( (string) ( $msg['text'] ?? '' ) );

    // /start with deep-link payload
    if ( preg_match( '#^/start(?:@\w+)?(?:\s+(.+))?$#u', $text, $m ) ) {
        $payload = trim( (string) ( $m[1] ?? '' ) );
        if ( '' === $payload || 0 === strpos( $payload, 'link_' ) ) {
            telad_bot_start( $chat_id, $from, $payload );
            return true;
        }
        // tg:// deep-link buttons (balance / campaigns / ...) continue as normal commands.
        $text = '/' . $payload;
    }

    $uid = telad_bot_link_by_tg( $tg_id );

    // Commands may arrive via deep links: /start balance|campaigns — handled here too.
    if ( preg_match( '#^/(balance|campaigns|new|wallet|support|help|unlink)(?:@\w+)?$#i', $text, $m ) ) {
        $cmd = strtolower( $m[1] );
    } elseif ( '' !== $text ) {
        $aliases = array( 'موجودی' => 'balance', 'کمپین' => 'campaigns', 'کمپین‌ها' => 'campaigns', 'تبلیغ' => 'new', 'تبلیغ جدید' => 'new', 'کیف پول' => 'wallet', 'شارژ' => 'wallet', 'پشتیبانی' => 'support', 'راهنما' => 'help' );
        $cmd = $aliases[ $text ] ?? '';
        if ( ! $cmd ) {
            telad_bot_send( $chat_id, telad_bot_help_text(), telad_bot_main_keyboard() );
            return true;
        }
    } else {
        return true;
    }

    if ( in_array( $cmd, array( 'help' ), true ) ) {
        telad_bot_send( $chat_id, telad_bot_help_text(), telad_bot_main_keyboard() );
        return true;
    }

    if ( 'unlink' === $cmd ) {
        if ( $uid ) {
            telad_bot_unlink_account( $uid );
            telad_bot_send( $chat_id, '🔌 اتصال حساب شما قطع شد.' );
        } else {
            telad_bot_send( $chat_id, 'حساب شما به هیچ کاربری متصل نیست.' );
        }
        return true;
    }

    if ( ! $uid ) {
        telad_bot_send( $chat_id, "🔗 برای استفاده از این قابلیت ابتدا حساب خود را متصل کنید.\nداشبورد تلاد ← تنظیمات ← «اتصال به ربات تلگرام»." );
        return true;
    }

    switch ( $cmd ) {
        case 'balance':
            telad_bot_send( $chat_id, telad_bot_balance_text( $uid ), array( array( telad_bot_button( '💳 شارژ کیف پول', telad_bot_url( 'wallet' ) ) ) ) );
            break;
        case 'campaigns':
            telad_bot_send( $chat_id, telad_bot_campaigns_text( $uid ), array( array( telad_bot_button( '📋 همه کمپین‌ها', telad_bot_url( 'campaigns' ) ) ) ) );
            break;
        case 'new':
            telad_bot_send( $chat_id, "➕ <b>ساخت تبلیغ جدید</b>\nآیدی کانال یا ربات، بودجه و هدف تبلیغ را در داشبورد تلاد وارد کنید؛ هوش مصنوعی متن را آماده می‌کند.", array( array( telad_bot_webapp_button( '🚀 شروع ساخت تبلیغ' ) ) ) );
            break;
        case 'wallet':
            telad_bot_send( $chat_id, "💳 <b>شارژ کیف پول</b>\nپرداخت ریالی (درگاه) یا رمزارزی (گرام / USDT) از داخل داشبورد انجام می‌شود.", array( array( telad_bot_button( '💳 صفحه کیف پول', telad_bot_url( 'wallet' ) ) ) ) );
            break;
        case 'support':
            telad_bot_send( $chat_id, "🎧 <b>پشتیبانی تلاد</b>\nبرای ثبت تیکت جدید، وارد بخش پشتیبانی داشبورد شوید.", array( array( telad_bot_button( '🎧 ثبت / مشاهده تیکت', telad_bot_url( 'tickets' ) ) ) ) );
            break;
    }

    return true;
}

/* -------------------------------------------------------------------------
 * REST endpoints
 * ---------------------------------------------------------------------- */

/**
 * Only the relay (which knows the webhook key) may push updates.
 */
function telad_rest_verify_bot_webhook( WP_REST_Request $request ) {
    $key = telad_bot_webhook_key();
    $got = (string) $request->get_header( 'x-telad-webhook-key' );
    if ( '' === $got ) {
        $got = (string) $request->get_param( 'telad_bot_key' );
    }
    return '' !== $got && hash_equals( $key, $got );
}

function telad_rest_telegram_webhook( WP_REST_Request $request ) {
    $update = $request->get_json_params();
    if ( ! is_array( $update ) ) {
        $update = json_decode( (string) $request->get_body(), true );
    }

    if ( ! telad_bot_settings()['enabled'] ) {
        return rest_ensure_response( array( 'ok' => true, 'skipped' => 'bot_disabled' ) );
    }

    $ok  = telad_bot_handle_update( $update );
    return rest_ensure_response( array( 'ok' => true, 'handled' => (bool) $ok ) );
}

/**
 * Telegram Mini App auto-login.
 *  - Logged-in users: the Telegram account is linked to the current user.
 *  - Guests: if the Telegram account is linked, the WP session is created.
 */
function telad_rest_telegram_webapp_auth( WP_REST_Request $request ) {
    $p        = $request->get_json_params();
    $init     = is_array( $p ) ? (string) ( $p['init_data'] ?? '' ) : '';
    $tg_user  = telad_bot_verify_init_data( $init );
    if ( is_wp_error( $tg_user ) ) {
        return new WP_Error( 'webapp_auth_failed', $tg_user->get_error_message(), array( 'status' => 401 ) );
    }

    $tg_id   = (int) $tg_user['id'];
    $uname   = (string) ( $tg_user['username'] ?? '' );
    $name    = trim( ( $tg_user['first_name'] ?? '' ) . ' ' . ( $tg_user['last_name'] ?? '' ) );
    $current = get_current_user_id();

    if ( $current ) {
        $existing = telad_bot_user_link( $current );
        if ( $existing && (int) $existing['tg_id'] === $tg_id ) {
            return rest_ensure_response( array( 'ok' => true, 'linked' => true, 'logged_in' => true, 'user_id' => $current ) );
        }
        $res = telad_bot_link_account( $current, $tg_id, $uname, $name );
        if ( is_wp_error( $res ) ) {
            return new WP_Error( 'webapp_link_failed', $res->get_error_message(), array( 'status' => 409 ) );
        }
        return rest_ensure_response( array( 'ok' => true, 'linked' => true, 'logged_in' => true, 'user_id' => $current ) );
    }

    $uid = telad_bot_link_by_tg( $tg_id );
    if ( ! $uid || ! get_userdata( $uid ) ) {
        return rest_ensure_response( array(
            'ok'        => true,
            'linked'    => false,
            'logged_in' => false,
            'message'   => 'این حساب تلگرام به هیچ کاربری متصل نیست. ابتدا از سایت وارد شوید و حساب را در «تنظیمات» متصل کنید.',
        ) );
    }

    // Log the user in (persistent cookie so the Mini App stays logged in).
    wp_set_auth_cookie( $uid, true, is_ssl() );
    wp_set_current_user( $uid );

    return rest_ensure_response( array( 'ok' => true, 'linked' => true, 'logged_in' => true, 'user_id' => $uid ) );
}

function telad_rest_telegram_status() {
    return rest_ensure_response( array(
        'ok'       => true,
        'telegram' => telad_rest_telegram_status_data( get_current_user_id() ),
    ) );
}

function telad_rest_telegram_link_code() {
    $bot = telad_bot_settings();
    if ( ! $bot['enabled'] || '' === $bot['username'] ) {
        return new WP_Error( 'bot_disabled', 'ربات تلگرام تلاد هنوز فعال نشده است.', array( 'status' => 409 ) );
    }
    if ( telad_bot_user_link( get_current_user_id() ) ) {
        return new WP_Error( 'already_linked', 'حساب شما قبلاً به تلگرام متصل است.', array( 'status' => 409 ) );
    }

    $code = telad_bot_link_code( get_current_user_id() );

    return rest_ensure_response( array(
        'ok'    => true,
        'code'  => $code,
        'link'  => 'https://t.me/' . $bot['username'] . '?start=link_' . $code,
        'username' => $bot['username'],
        'expires_in' => 15 * MINUTE_IN_SECONDS,
    ) );
}

function telad_rest_telegram_unlink() {
    telad_bot_unlink_account( get_current_user_id() );
    return rest_ensure_response( array( 'ok' => true, 'message' => 'اتصال حساب تلگرام قطع شد.' ) );
}

/* -------------------------------------------------------------------------
 * Notifications (queued so Telegram latency never slows the site)
 * ---------------------------------------------------------------------- */

function telad_bot_queue_notice( $kind, $args ) {
    $bot = telad_bot_settings();
    if ( ! $bot['enabled'] || ! telad_bot_relay_ready() ) {
        return;
    }
    wp_schedule_single_event( time() + 20, 'telad_bot_notice_event', array( $kind, $args ) );
}
add_action( 'telad_deposit_completed', function ( $tx_id, $tx, $res ) {
    if ( ! empty( $res['already'] ) ) {
        return;
    }
    telad_bot_queue_notice( 'deposit', array( 'user_id' => (int) $tx['user_id'], 'amount' => abs( (int) $tx['amount'] ), 'balance' => (int) ( $res['new_balance'] ?? 0 ), 'ref' => (string) $tx['reference_code'] ) );
}, 10, 3 );

add_action( 'telad_campaign_created', function ( $campaign_id, $row, $result ) {
    telad_bot_queue_notice( 'campaign', array( 'user_id' => (int) $row['user_id'], 'id' => (int) $campaign_id, 'title' => (string) $row['title'], 'budget' => (int) $row['budget_toman'], 'handle' => (string) $row['target_handle'] ) );
}, 10, 3 );

add_action( 'telad_campaign_failed', function ( $campaign_id, $row, $err ) {
    telad_bot_queue_notice( 'campaign_failed', array( 'user_id' => (int) $row['user_id'], 'id' => (int) $campaign_id, 'title' => (string) $row['title'], 'reason' => $err->get_error_message() ) );
}, 10, 3 );

add_action( 'telad_ticket_created', function ( $tid, $user_id, $subject ) {
    $u = get_userdata( $user_id );
    telad_bot_queue_notice( 'ticket_new', array( 'user_id' => $user_id, 'tid' => (int) $tid, 'subject' => (string) $subject, 'name' => $u ? $u->display_name : 'کاربر' ) );
}, 10, 3 );

add_action( 'telad_ticket_replied', function ( $tid, $is_admin, $user_id, $message ) {
    if ( $is_admin ) {
        telad_bot_queue_notice( 'ticket_reply', array( 'user_id' => (int) $user_id, 'tid' => (int) $tid, 'message' => mb_substr( (string) $message, 0, 180 ) ) );
    } else {
        $u = get_userdata( $user_id );
        telad_bot_queue_notice( 'ticket_user_reply', array( 'user_id' => (int) $user_id, 'tid' => (int) $tid, 'name' => $u ? $u->display_name : 'کاربر' ) );
    }
}, 10, 4 );

add_action( 'telad_bot_notice_event', 'telad_bot_run_notice', 10, 2 );

function telad_bot_run_notice( $kind, $a ) {
    switch ( $kind ) {
        case 'deposit':
            telad_notify_user(
                $a['user_id'],
                "✅ <b>شارژ موفق کیف پول</b>\n\n" . telad_bot_money( $a['amount'] ) . " به کیف پول شما اضافه شد.\nموجودی جدید: <b>" . telad_bot_money( $a['balance'] ) . "</b>\nکد سفارش: <code>" . esc_html( $a['ref'] ) . '</code>',
                'wallet',
                'مشاهده کیف پول'
            );
            break;

        case 'campaign':
            telad_notify_user(
                $a['user_id'],
                "🚀 <b>کمپین شما ثبت شد</b>\n\n" . esc_html( mb_substr( $a['title'], 0, 60 ) ) . "\nمقصد: " . esc_html( $a['handle'] ) . "\nبودجه: " . telad_bot_money( $a['budget'] ) . "\nوضعیت: در حال بازبینی توسط Telegram Ads",
                'campaigns',
                'مشاهده کمپین‌ها'
            );
            telad_notify_admins( "📣 <b>کمپین جدید</b> #" . telad_fa_digits( $a['id'] ) . "\n" . esc_html( mb_substr( $a['title'], 0, 60 ) ) . "\nبودجه: " . telad_bot_money( $a['budget'] ), 'telad-admin-campaigns' );
            break;

        case 'campaign_failed':
            telad_notify_user(
                $a['user_id'],
                "⚠️ <b>ارسال کمپین ناموفق بود</b>\n\n" . esc_html( mb_substr( $a['title'], 0, 60 ) ) . "\nدلیل: " . esc_html( $a['reason'] ) . "\n💰 بودجه به کیف پول شما بازگشت.",
                'campaigns',
                'مشاهده کمپین‌ها'
            );
            break;

        case 'ticket_new':
            telad_notify_admins( "🎧 <b>تیکت جدید</b> از " . esc_html( $a['name'] ) . "\nموضوع: " . esc_html( mb_substr( $a['subject'], 0, 80 ) ), 'telad-admin-tickets' );
            break;

        case 'ticket_reply':
            telad_notify_user(
                $a['user_id'],
                "🎧 <b>پاسخ پشتیبانی</b> به تیکت TKT-" . telad_fa_digits( 1000 + $a['tid'] ) . "\n\n" . esc_html( $a['message'] ),
                'tickets',
                'مشاهده تیکت'
            );
            break;

        case 'ticket_user_reply':
            telad_notify_admins( "🎧 <b>پاسخ جدید کاربر</b> " . esc_html( $a['name'] ) . " در تیکت TKT-" . telad_fa_digits( 1000 + $a['tid'] ), 'telad-admin-tickets' );
            break;
    }
}

/* -------------------------------------------------------------------------
 * Helpers used by the Ads API client
 * ---------------------------------------------------------------------- */

/**
 * Subscriber count of a public channel / bot via Bot API getChatMemberCount.
 * Returns 0 when unknown (bot not configured, private invite link, ...).
 */
function telad_bot_channel_members( $handle ) {
    $handle = trim( (string) $handle );
    if ( '' === $handle || 0 === strpos( $handle, 'https://' ) ) {
        return 0;
    }
    $bot = telad_bot_settings();
    if ( '' === $bot['token'] || ! telad_bot_relay_ready() ) {
        return 0;
    }

    $key    = 'telad_chsubs_' . md5( strtolower( $handle ) );
    $cached = get_transient( $key );
    if ( false !== $cached ) {
        return (int) $cached;
    }

    $res = telad_bot_api( 'getChatMemberCount', array( 'chat_id' => $handle ) );
    $n   = is_wp_error( $res ) ? 0 : (int) $res;
    set_transient( $key, $n, 30 * MINUTE_IN_SECONDS );

    return $n;
}
