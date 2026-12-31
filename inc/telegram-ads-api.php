<?php
/**
 * Official Telegram Ads API Client (promoteapi.telegram.org) + n8n Bridge Dispatcher
 *
 * Supports three execution modes:
 * 1. demo  — Local simulation without external HTTP requests.
 * 2. n8n   — Sends authenticated webhook events to a foreign n8n server (ideal for Iran cPanel hosts).
 * 3. live  — Direct HTTPS calls to https://promoteapi.telegram.org/ (for foreign WordPress hosts).
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TelAd_Telegram_Ads_API {

    const BASE_URL = 'https://promoteapi.telegram.org/';

    /**
     * Execute a direct API call against promoteapi.telegram.org.
     */
    public static function request( $method, $params = array(), $idempotent = false, $override_token = '' ) {
        $settings = telad_get_settings();
        $token    = $override_token ? $override_token : ( $settings['tg_api_token'] ?? '' );

        if ( empty( $token ) ) {
            return new WP_Error( 'missing_token', 'کلید API تلگرام ادز (ads.telegram.org/account/api) در تنظیمات وارد نشده است.' );
        }

        $headers = array(
            'Authorization' => 'Bearer ' . trim( $token ),
            'Content-Type'  => 'application/json; charset=utf-8',
            'Accept'        => 'application/json',
        );

        if ( $idempotent ) {
            $headers['Idempotency-Key'] = telad_uuid_v4();
        }

        $response = wp_remote_post(
            self::BASE_URL . ltrim( $method, '/' ),
            array(
                'headers' => $headers,
                'body'    => wp_json_encode( $params ),
                'timeout' => 20,
            )
        );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $raw  = wp_remote_retrieve_body( $response );
        $data = json_decode( $raw, true );

        if ( ! is_array( $data ) ) {
            return new WP_Error( 'invalid_json', 'پاسخ نامعتبر از سرور promoteapi.telegram.org دریافت شد.' );
        }

        // Note: promoteapi.telegram.org returns HTTP 200 even on auth/validation failure.
        if ( empty( $data['ok'] ) ) {
            $err_code = isset( $data['error'] ) ? (string) $data['error'] : 'UNKNOWN_TELEGRAM_ADS_ERROR';
            return new WP_Error( 'tg_api_error', 'خطای API تلگرام ادز: ' . $err_code, $data );
        }

        return isset( $data['result'] ) ? $data['result'] : $data;
    }

    /**
     * Dispatch a structured, secret-authenticated event to the external n8n Webhook bridge.
     */
    public static function dispatch_to_n8n( $event, $data = array(), $idempotent = true, $override_url = '', $override_secret = '' ) {
        $settings    = telad_get_settings();
        $webhook_url = trim( $override_url ? $override_url : ( $settings['n8n_webhook_url'] ?? '' ) );
        $secret      = trim( $override_secret ? $override_secret : ( $settings['n8n_secret_token'] ?? '' ) );
        $timeout     = max( 5, min( 60, (int) ( $settings['n8n_timeout'] ?? 25 ) ) );

        if ( empty( $webhook_url ) ) {
            return new WP_Error( 'missing_n8n_url', 'آدرس Webhook سرور n8n در تنظیمات وارد نشده است.' );
        }

        $idem_key = telad_uuid_v4();

        $headers = array(
            'Content-Type'    => 'application/json; charset=utf-8',
            'Accept'          => 'application/json',
            'X-TelAd-Event'   => sanitize_text_field( $event ),
            'X-TelAd-Version' => TELAD_VERSION,
        );

        if ( ! empty( $secret ) ) {
            $headers['X-TelAd-Secret'] = $secret;
        }
        if ( $idempotent ) {
            $headers['Idempotency-Key'] = $idem_key;
        }

        $envelope = array(
            'event'           => $event,
            'idempotency_key' => $idem_key,
            'site_url'        => home_url( '/' ),
            'callback_url'    => rest_url( 'telad/v1/n8n/callback' ),
            'sync_mode'       => ( $settings['n8n_sync_mode'] ?? 'sync' ) === 'async' ? 'async' : 'sync',
            'sent_at'         => gmdate( 'c' ),
            'telegram_config' => array(
                'currency'    => $settings['tg_account_currency'] ?? 'TON',
                'auto_submit' => ! empty( $settings['auto_submit_to_tg'] ),
            ),
            'data'            => $data,
        );

        $response = wp_remote_post(
            $webhook_url,
            array(
                'headers' => $headers,
                'body'    => wp_json_encode( $envelope ),
                'timeout' => $timeout,
            )
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'n8n_http_error', 'خطا در اتصال به سرور n8n: ' . $response->get_error_message() );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $raw  = trim( (string) wp_remote_retrieve_body( $response ) );
        $json = json_decode( $raw, true );

        if ( $code < 200 || $code >= 300 ) {
            $err_msg = is_array( $json ) && ! empty( $json['error'] )
                ? (string) $json['error']
                : ( is_array( $json ) && ! empty( $json['message'] ) ? (string) $json['message'] : 'HTTP ' . $code );
            return new WP_Error( 'n8n_status_error', 'سرور n8n خطا برگرداند: ' . $err_msg );
        }

        // Standard n8n "Immediately" webhook response returns {"message":"Workflow was started"}
        if ( is_array( $json ) && isset( $json['ok'] ) && ! $json['ok'] ) {
            $err_msg = isset( $json['error'] ) ? (string) $json['error'] : 'خطای نامشخص از جریان کاری n8n';
            return new WP_Error( 'n8n_workflow_error', $err_msg, $json );
        }

        return is_array( $json ) ? $json : array( 'ok' => true, 'raw' => $raw );
    }

    /**
     * Test n8n Webhook bridge connectivity (optionally verifying Telegram Ads account via n8n).
     */
    public static function test_n8n_connection( $override_url = '', $override_secret = '' ) {
        $t0  = microtime( true );
        $res = self::dispatch_to_n8n(
            'system.test',
            array(
                'check' => 'getCurrentAccount',
                'ping'  => true,
            ),
            false,
            $override_url,
            $override_secret
        );

        if ( is_wp_error( $res ) ) {
            return $res;
        }

        $res['latency_ms'] = (int) round( ( microtime( true ) - $t0 ) * 1000 );
        return $res;
    }

    /**
     * Test current Telegram Ads account connection (Direct Live).
     */
    public static function get_current_account( $override_token = '' ) {
        return self::request( 'getCurrentAccount', array(), false, $override_token );
    }

    /**
     * Get calculated Toman per 1 TON rate (with configured FX safety buffer).
     */
    public static function get_ton_toman_rate() {
        $s         = telad_get_settings();
        $ton_usd   = max( 0.01, (float) ( $s['ton_usd_rate'] ?? 0.68 ) );
        $usd_toman = max( 1000, (float) ( $s['usd_toman_rate'] ?? 294000 ) );
        $buffer    = 1 + ( max( 0, (float) ( $s['fx_buffer_percent'] ?? 3 ) ) / 100 );
        return $ton_usd * $usd_toman * $buffer;
    }

    /**
     * Convert Toman budget to TON (Gram) amount using configured FX rates & safety buffer.
     */
    public static function toman_to_ton( $toman ) {
        return round( ( (float) $toman ) / self::get_ton_toman_rate(), 2 );
    }

    /**
     * Convert TON spent amount back to Toman.
     */
    public static function ton_to_toman( $ton ) {
        return (int) round( (float) $ton * self::get_ton_toman_rate() );
    }

    /**
     * Helper to fetch user's optional Telegram handle/chat_id for n8n notifications.
     */
    protected static function get_user_telegram_contact( $user_id ) {
        $user_id = (int) $user_id;
        if ( $user_id <= 0 ) {
            return array( 'user_name' => '', 'telegram_chat_id' => '' );
        }
        $u    = get_userdata( $user_id );
        $meta = get_user_meta( $user_id, 'telad_user_settings', true );
        return array(
            'user_name'        => $u ? $u->display_name : 'کاربر #' . $user_id,
            'telegram_chat_id' => is_array( $meta ) ? (string) ( $meta['telegram_chat_id'] ?? '' ) : '',
        );
    }

    /**
     * Create and optionally submit an ad via n8n Bridge, Direct Live API, or Demo simulation.
     */
    public static function submit_campaign( $campaign ) {
        $settings = telad_get_settings();
        $mode     = $settings['tg_api_mode'] ?? 'demo';

        $plan        = telad_get_plan_by_slug( $campaign['plan_slug'] ?? 'fast' );
        $cpm_ton     = round( max( 0.10, (float) ( $plan['cpm_ton'] ?? 0.15 ) ), 2 );
        $budget_ton  = max( 0.50, self::toman_to_ton( (int) $campaign['budget_toman'] ) );
        $target_url  = 'https://t.me/' . ltrim( sanitize_text_field( $campaign['target_handle'] ), '@' );
        $channels    = is_array( $campaign['target_channels'] ) ? array_values( $campaign['target_channels'] ) : array();
        $campaign_id = (int) ( $campaign['campaign_id'] ?? 0 );
        $user_id     = (int) ( $campaign['user_id'] ?? get_current_user_id() );

        // 1. n8n Bridge Mode (Recommended for Iran hosts).
        if ( $mode === 'n8n' ) {
            $contact = self::get_user_telegram_contact( $user_id );
            $payload = array(
                'campaign_id'           => $campaign_id,
                'user_id'               => $user_id,
                'user_name'             => $contact['user_name'],
                'user_telegram_chat_id' => $contact['telegram_chat_id'],
                'title'                 => mb_substr( sanitize_text_field( $campaign['title'] ), 0, 60, 'UTF-8' ),
                'ad_text'               => mb_substr( sanitize_text_field( $campaign['ad_text'] ), 0, 160, 'UTF-8' ),
                'target_handle'         => sanitize_text_field( $campaign['target_handle'] ),
                'promote_url'           => $target_url,
                'target_channels'       => $channels,
                'placement'             => 'channels',
                'plan_slug'             => $plan['slug'],
                'cpm_ton'               => $cpm_ton,
                'budget_toman'          => (int) $campaign['budget_toman'],
                'budget_ton'            => $budget_ton,
                'auto_submit'           => ! empty( $settings['auto_submit_to_tg'] ),
            );

            $res = self::dispatch_to_n8n( 'campaign.create', $payload, true );
            if ( is_wp_error( $res ) ) {
                return $res;
            }

            $tg_ad_id = '';
            if ( ! empty( $res['telegram_ad_id'] ) ) {
                $tg_ad_id = sanitize_text_field( (string) $res['telegram_ad_id'] );
            } elseif ( ! empty( $res['ad_id'] ) ) {
                $tg_ad_id = sanitize_text_field( (string) $res['ad_id'] );
            } elseif ( ! empty( $res['queued'] ) || ! empty( $res['message'] ) ) {
                $tg_ad_id = 'N8N-QUEUE-' . $campaign_id;
            }

            return array(
                'mode'           => 'n8n',
                'telegram_ad_id' => $tg_ad_id,
                'status'         => ! empty( $res['status'] ) ? sanitize_key( $res['status'] ) : 'in_review',
                'message'        => ! empty( $res['user_message'] )
                    ? sanitize_text_field( $res['user_message'] )
                    : 'کمپین با موفقیت به سرور اتوماسیون n8n ارسال شد و در صف ثبت تلگرام قرار گرفت.',
            );
        }

        // 2. Demo Mode (or Live without token).
        if ( $mode !== 'live' || empty( $settings['tg_api_token'] ) ) {
            return array(
                'mode'           => 'demo',
                'telegram_ad_id' => 'DEMO-' . wp_rand( 100000, 999999 ),
                'status'         => 'in_review',
                'message'        => 'کمپین در حالت دمو ثبت شد (برای ارسال واقعی، حالت پل n8n یا Live API را در پنل ادمین فعال کنید).',
            );
        }

        // 3. Direct Live API Mode (Foreign WordPress hosts).
        $channel_ids = array();
        foreach ( $channels as $h ) {
            $clean = ltrim( trim( $h ), '@' );
            if ( empty( $clean ) ) {
                continue;
            }
            $resolved = self::request( 'getTargetChannel', array( 'username' => $clean ) );
            if ( ! is_wp_error( $resolved ) && ! empty( $resolved['channel_id'] ) ) {
                $channel_ids[] = $resolved['channel_id'];
            }
        }

        $payload = array(
            'title'          => mb_substr( sanitize_text_field( $campaign['title'] ), 0, 60, 'UTF-8' ),
            'text'           => mb_substr( sanitize_text_field( $campaign['ad_text'] ), 0, 160, 'UTF-8' ),
            'promote_url'    => $target_url,
            'placement'      => 'channels',
            'cpm'            => $cpm_ton,
            'initial_budget' => $budget_ton,
            'target'         => array(
                'type'        => 'channels',
                'channel_ids' => $channel_ids,
            ),
        );

        $created = self::request( 'createAd', $payload, true );
        if ( is_wp_error( $created ) ) {
            return $created;
        }

        $ad_id = isset( $created['ad_id'] ) ? (string) $created['ad_id'] : '';
        if ( $ad_id && ! empty( $settings['auto_submit_to_tg'] ) ) {
            self::request( 'submitAdForReview', array( 'ad_id' => $ad_id ) );
        }

        return array(
            'mode'           => 'live',
            'telegram_ad_id' => $ad_id,
            'status'         => 'in_review',
            'message'        => 'کمپین با موفقیت به API رسمی تلگرام ادز ارسال شد.',
        );
    }

    /**
     * Pause or resume an ad via n8n Bridge or Direct Live editAd.
     */
    public static function set_pause_state( $telegram_ad_id, $paused = true, $campaign_id = 0, $user_id = 0 ) {
        $settings = telad_get_settings();
        $mode     = $settings['tg_api_mode'] ?? 'demo';

        if ( $mode === 'n8n' ) {
            $contact = self::get_user_telegram_contact( $user_id );
            return self::dispatch_to_n8n(
                $paused ? 'campaign.pause' : 'campaign.resume',
                array(
                    'campaign_id'           => (int) $campaign_id,
                    'telegram_ad_id'        => (string) $telegram_ad_id,
                    'is_paused'             => (bool) $paused,
                    'user_telegram_chat_id' => $contact['telegram_chat_id'],
                ),
                true
            );
        }

        if ( $mode !== 'live' || empty( $settings['tg_api_token'] ) || empty( $telegram_ad_id ) || strpos( $telegram_ad_id, 'DEMO-' ) === 0 ) {
            return array( 'ok' => true, 'mode' => 'demo' );
        }

        return self::request( 'editAd', array(
            'ad_id'     => $telegram_ad_id,
            'is_paused' => (bool) $paused,
        ) );
    }

    /**
     * Increase ad budget via n8n Bridge or Direct Live increaseAdBudget (idempotent).
     */
    public static function increase_budget( $telegram_ad_id, $additional_toman, $campaign_id = 0, $user_id = 0 ) {
        $settings = telad_get_settings();
        $mode     = $settings['tg_api_mode'] ?? 'demo';

        if ( $mode === 'n8n' ) {
            $contact = self::get_user_telegram_contact( $user_id );
            return self::dispatch_to_n8n(
                'campaign.topup',
                array(
                    'campaign_id'           => (int) $campaign_id,
                    'telegram_ad_id'        => (string) $telegram_ad_id,
                    'additional_toman'      => (int) $additional_toman,
                    'additional_ton'        => self::toman_to_ton( $additional_toman ),
                    'user_telegram_chat_id' => $contact['telegram_chat_id'],
                ),
                true
            );
        }

        if ( $mode !== 'live' || empty( $settings['tg_api_token'] ) || empty( $telegram_ad_id ) || strpos( $telegram_ad_id, 'DEMO-' ) === 0 ) {
            return array( 'ok' => true, 'mode' => 'demo' );
        }

        return self::request( 'increaseAdBudget', array(
            'ad_id'  => $telegram_ad_id,
            'amount' => self::toman_to_ton( $additional_toman ),
        ), true );
    }
}
