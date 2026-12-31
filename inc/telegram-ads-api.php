<?php
/**
 * Official Telegram Ads API Client (promoteapi.telegram.org)
 *
 * Implements the documented HTTP API methods with Bearer Auth,
 * HTTP 200 {ok: false, error: ...} handling, and Idempotency-Key protection.
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TelAd_Telegram_Ads_API {

    const BASE_URL = 'https://promoteapi.telegram.org/';

    /**
     * Execute an API call against promoteapi.telegram.org.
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

        // Note: promoteapi.telegram.org returns HTTP 200 even on auth/validation failure!
        if ( empty( $data['ok'] ) ) {
            $err_code = isset( $data['error'] ) ? (string) $data['error'] : 'UNKNOWN_TELEGRAM_ADS_ERROR';
            return new WP_Error( 'tg_api_error', 'خطای API تلگرام ادز: ' . $err_code, $data );
        }

        return isset( $data['result'] ) ? $data['result'] : $data;
    }

    /**
     * Test current Telegram Ads account connection.
     */
    public static function get_current_account( $override_token = '' ) {
        return self::request( 'getCurrentAccount', array(), false, $override_token );
    }

    /**
     * Convert Toman budget to TON (Gram) amount using configured FX rates & safety buffer.
     */
    public static function toman_to_ton( $toman ) {
        $s          = telad_get_settings();
        $ton_usd    = max( 0.01, (float) ( $s['ton_usd_rate'] ?? 0.68 ) );
        $usd_toman  = max( 1000, (float) ( $s['usd_toman_rate'] ?? 294000 ) );
        $buffer     = 1 + ( max( 0, (float) ( $s['fx_buffer_percent'] ?? 3 ) ) / 100 );
        $ton_toman  = $ton_usd * $usd_toman * $buffer;
        return round( ( (float) $toman ) / $ton_toman, 2 );
    }

    /**
     * Create and optionally submit an ad via official Telegram Ads API (or cleanly simulate in Demo mode).
     */
    public static function submit_campaign( $campaign ) {
        $settings = telad_get_settings();
        $is_live  = ( ( $settings['tg_api_mode'] ?? 'demo' ) === 'live' && ! empty( $settings['tg_api_token'] ) );

        if ( ! $is_live ) {
            return array(
                'mode'           => 'demo',
                'telegram_ad_id' => 'DEMO-' . wp_rand( 100000, 999999 ),
                'status'         => 'in_review',
                'message'        => 'کمپین در حالت دمو ثبت شد (برای ارسال واقعی، حالت Live API را در پنل ادمین فعال کنید).',
            );
        }

        $plan        = telad_get_plan_by_slug( $campaign['plan_slug'] ?? 'fast' );
        $cpm_ton     = round( max( 0.10, (float) ( $plan['cpm_ton'] ?? 0.15 ) ), 2 );
        $budget_ton  = max( 0.50, self::toman_to_ton( (int) $campaign['budget_toman'] ) );
        $target_url  = 'https://t.me/' . ltrim( sanitize_text_field( $campaign['target_handle'] ), '@' );

        $channel_handles = is_array( $campaign['target_channels'] ) ? $campaign['target_channels'] : array();
        $channel_ids     = array();

        foreach ( $channel_handles as $h ) {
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
     * Pause or resume an ad via editAd (is_paused flag).
     */
    public static function set_pause_state( $telegram_ad_id, $paused = true ) {
        $settings = telad_get_settings();
        if ( ( $settings['tg_api_mode'] ?? 'demo' ) !== 'live' || empty( $settings['tg_api_token'] ) || empty( $telegram_ad_id ) || strpos( $telegram_ad_id, 'DEMO-' ) === 0 ) {
            return array( 'ok' => true, 'mode' => 'demo' );
        }

        return self::request( 'editAd', array(
            'ad_id'     => $telegram_ad_id,
            'is_paused' => (bool) $paused,
        ) );
    }

    /**
     * Increase ad budget via increaseAdBudget (idempotent).
     */
    public static function increase_budget( $telegram_ad_id, $additional_toman ) {
        $settings = telad_get_settings();
        if ( ( $settings['tg_api_mode'] ?? 'demo' ) !== 'live' || empty( $settings['tg_api_token'] ) || empty( $telegram_ad_id ) || strpos( $telegram_ad_id, 'DEMO-' ) === 0 ) {
            return array( 'ok' => true, 'mode' => 'demo' );
        }

        return self::request( 'increaseAdBudget', array(
            'ad_id'  => $telegram_ad_id,
            'amount' => self::toman_to_ton( $additional_toman ),
        ), true );
    }
}
