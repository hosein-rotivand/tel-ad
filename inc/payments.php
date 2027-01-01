<?php
/**
 * TelAd Payments — Iranian Rial gateways (ZarinPal, Zibal, IDPay) + Crypto (TON/Gram & USDT).
 *
 * All gateway amounts are sent in RIAL (Toman x 10).
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Gateway callback (verify) URL.
 */
function telad_payment_callback_url( $gateway ) {
    return rest_url( 'telad/v1/payment/callback/' . sanitize_key( $gateway ) );
}

/**
 * Create a payment request on the selected gateway.
 * Returns array( 'redirect_url' => ..., 'tx_id' => ..., 'reference_code' => ... ) or WP_Error.
 */
function telad_gateway_create_payment( $amount_toman, $gateway, $merchant, $description, $order_code ) {
    $rial = (int) $amount_toman * 10;
    $cb   = telad_payment_callback_url( $gateway );

    if ( 'zarinpal' === $gateway ) {
        $res = wp_remote_post( 'https://payment.zarinpal.com/pg/v4/payment/request.json', array(
            'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'merchant_id'  => $merchant,
                'amount'       => $rial,
                'callback_url' => $cb,
                'description'  => $description,
                'metadata'     => array( 'order_id' => $order_code ),
            ) ),
            'timeout' => 25,
        ) );
        $json = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
        if ( ! is_array( $json ) || empty( $json['data'] ) || (int) $json['data']['code'] !== 100 || empty( $json['data']['authority'] ) ) {
            $msg = is_array( $json ) && ! empty( $json['errors']['message'] ) ? $json['errors']['message'] : ( is_wp_error( $res ) ? $res->get_error_message() : 'پاسخ نامعتبر از زرین‌پال' );
            return new WP_Error( 'gateway_error', 'خطای ایجاد پرداخت زرین‌پال: ' . $msg );
        }
        return array(
            'redirect_url'   => 'https://payment.zarinpal.com/pg/StartPay/' . $json['data']['authority'],
            'gateway_ref'    => $json['data']['authority'],
            'reference_code' => $json['data']['authority'],
        );
    }

    if ( 'zibal' === $gateway ) {
        $res = wp_remote_post( 'https://gateway.zibal.ir/v1/request', array(
            'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'merchant'    => $merchant ? $merchant : 'zibal',
                'amount'      => $rial,
                'callbackUrl' => $cb,
                'description' => $description,
                'orderId'     => $order_code,
            ) ),
            'timeout' => 25,
        ) );
        $json = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
        if ( ! is_array( $json ) || (int) ( $json['result'] ?? 0 ) !== 100 || empty( $json['trackId'] ) ) {
            $msg = is_array( $json ) ? ( $json['message'] ?? 'UNKNOWN' ) : ( is_wp_error( $res ) ? $res->get_error_message() : 'پاسخ نامعتبر' );
            return new WP_Error( 'gateway_error', 'خطای ایجاد پرداخت زیبال: ' . $msg );
        }
        return array(
            'redirect_url'   => 'https://gateway.zibal.ir/start/' . $json['trackId'],
            'gateway_ref'    => (string) $json['trackId'],
            'reference_code' => (string) $json['trackId'],
        );
    }

    if ( 'idpay' === $gateway ) {
        $res = wp_remote_post( 'https://api.idpay.ir/v1.1/payment', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
                'X-API-KEY'    => $merchant,
                'X-SANDBOX'    => '0',
            ),
            'body'    => wp_json_encode( array(
                'order_id' => $order_code,
                'amount'   => $rial,
                'desc'     => $description,
                'callback' => $cb,
            ) ),
            'timeout' => 25,
        ) );
        $json = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
        if ( ! is_array( $json ) || empty( $json['id'] ) || empty( $json['link'] ) ) {
            $msg = is_array( $json ) ? ( $json['error_message'] ?? $json['error_code'] ?? 'UNKNOWN' ) : ( is_wp_error( $res ) ? $res->get_error_message() : 'پاسخ نامعتبر' );
            return new WP_Error( 'gateway_error', 'خطای ایجاد پرداخت آیدی‌پی: ' . $msg );
        }
        return array(
            'redirect_url'   => $json['link'],
            'gateway_ref'    => (string) $json['id'],
            'reference_code' => (string) $json['id'],
        );
    }

    return new WP_Error( 'invalid_gateway', 'درگاه پرداخت نامعتبر است.' );
}

/**
 * Verify a gateway payment after callback.
 * Returns array( 'ok' => bool, 'ref_id' => ..., 'message' => ... ).
 */
function telad_gateway_verify_payment( $gateway, $merchant, $amount_toman, $params, $gateway_ref ) {
    $rial = (int) $amount_toman * 10;

    if ( 'zarinpal' === $gateway ) {
        $res = wp_remote_post( 'https://payment.zarinpal.com/pg/v4/payment/verify.json', array(
            'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'merchant_id' => $merchant,
                'amount'      => $rial,
                'authority'   => $gateway_ref,
            ) ),
            'timeout' => 25,
        ) );
        $json = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
        $code = is_array( $json ) && isset( $json['data']['code'] ) ? (int) $json['data']['code'] : 0;
        if ( 100 === $code || 101 === $code ) {
            return array( 'ok' => true, 'ref_id' => (string) ( $json['data']['ref_id'] ?? '' ), 'message' => 'پرداخت با موفقیت تأیید شد.' );
        }
        $msg = is_array( $json ) && ! empty( $json['errors']['message'] ) ? $json['errors']['message'] : 'تأیید پرداخت ناموفق بود.';
        return array( 'ok' => false, 'message' => 'زرین‌پال: ' . $msg );
    }

    if ( 'zibal' === $gateway ) {
        $res = wp_remote_post( 'https://gateway.zibal.ir/v1/verify', array(
            'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'merchant' => $merchant ? $merchant : 'zibal',
                'trackId'  => (int) $gateway_ref,
            ) ),
            'timeout' => 25,
        ) );
        $json = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
        $code = is_array( $json ) ? (int) ( $json['result'] ?? 0 ) : 0;
        if ( 100 === $code || 201 === $code ) {
            return array( 'ok' => true, 'ref_id' => (string) ( $json['refNumber'] ?? $json['cardNumber'] ?? '' ), 'message' => 'پرداخت با موفقیت تأیید شد.' );
        }
        $msg = is_array( $json ) ? ( $json['message'] ?? 'UNKNOWN' ) : 'پاسخ نامعتبر';
        return array( 'ok' => false, 'message' => 'زیبال: ' . $msg );
    }

    if ( 'idpay' === $gateway ) {
        $status = (int) ( $params['status'] ?? 0 );
        if ( 100 !== $status && 101 !== $status ) {
            return array( 'ok' => false, 'message' => 'تراکنش توسط درگاه یا کاربر لغو/ناموفق شد (کد ' . $status . ').' );
        }
        $res = wp_remote_post( 'https://api.idpay.ir/v1.1/payment/verify', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
                'X-API-KEY'    => $merchant,
                'X-SANDBOX'    => '0',
            ),
            'body'    => wp_json_encode( array(
                'id'       => $gateway_ref,
                'order_id' => $params['order_id'] ?? '',
            ) ),
            'timeout' => 25,
        ) );
        $json = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
        $vstatus = is_array( $json ) ? (int) ( $json['status'] ?? 0 ) : 0;
        if ( 100 === $vstatus || 101 === $vstatus ) {
            return array( 'ok' => true, 'ref_id' => (string) ( $json['track_id'] ?? '' ), 'message' => 'پرداخت با موفقیت تأیید شد.' );
        }
        $msg = is_array( $json ) ? ( $json['error_message'] ?? 'UNKNOWN' ) : 'پاسخ نامعتبر';
        return array( 'ok' => false, 'message' => 'آیدی‌پی: ' . $msg );
    }

    return array( 'ok' => false, 'message' => 'درگاه نامعتبر' );
}

/**
 * Handle gateway callback (GET for ZarinPal/Zibal, POST form for IDPay).
 * Registered as REST route: /telad/v1/payment/callback/{gw}
 */
function telad_rest_payment_callback( WP_REST_Request $request ) {
    global $wpdb;

    $gw     = sanitize_key( $request['gw'] );
    $params = 'POST' === strtoupper( $request->get_method() ) ? (array) $request->get_body_params() : (array) $request->get_query_params();
    $s      = telad_get_settings();

    $gateway_ref = '';
    $status_ok   = true;

    if ( 'zarinpal' === $gw ) {
        $gateway_ref = sanitize_text_field( (string) ( $params['Authority'] ?? '' ) );
        $status_ok   = 'OK' === ( $params['Status'] ?? '' );
    } elseif ( 'zibal' === $gw ) {
        $gateway_ref = sanitize_text_field( (string) ( $params['trackId'] ?? '' ) );
        $status_ok   = '1' === (string) ( $params['success'] ?? '' );
    } elseif ( 'idpay' === $gw ) {
        $gateway_ref = sanitize_text_field( (string) ( $params['id'] ?? '' ) );
        $status_ok   = in_array( (int) ( $params['status'] ?? 0 ), array( 100, 101 ), true );
    } else {
        return wp_safe_redirect( add_query_arg( 'telad_pay', 'invalid', telad_get_dashboard_url() ) );
    }

    $table = $wpdb->prefix . 'telad_transactions';
    $tx    = $gateway_ref ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE gateway_ref = %s AND gateway = %s AND type = 'deposit'", $gateway_ref, $gw ), ARRAY_A ) : null;

    if ( ! $tx ) {
        return wp_safe_redirect( add_query_arg( 'telad_pay', 'notfound', telad_get_dashboard_url() ) );
    }

    if ( 'success' === $tx['status'] ) {
        return wp_safe_redirect( add_query_arg( array( 'telad_pay' => 'ok', 'order' => $tx['reference_code'] ), telad_get_dashboard_url() ) );
    }

    if ( ! $status_ok ) {
        telad_reject_deposit( (int) $tx['id'], 'پرداخت توسط کاربر لغو شد یا ناموفق بود.', 'failed' );
        return wp_safe_redirect( add_query_arg( array( 'telad_pay' => 'failed', 'order' => $tx['reference_code'] ), telad_get_dashboard_url() ) );
    }

    $verify = telad_gateway_verify_payment( $gw, $s['pay_merchant'] ?? '', (int) $tx['amount'], $params, $gateway_ref );

    if ( empty( $verify['ok'] ) ) {
        telad_reject_deposit( (int) $tx['id'], $verify['message'], 'failed' );
        return wp_safe_redirect( add_query_arg( array( 'telad_pay' => 'failed', 'order' => $tx['reference_code'] ), telad_get_dashboard_url() ) );
    }

    $done = telad_complete_deposit( (int) $tx['id'], $verify['ref_id'] );

    if ( is_wp_error( $done ) ) {
        return wp_safe_redirect( add_query_arg( array( 'telad_pay' => 'failed', 'order' => $tx['reference_code'] ), telad_get_dashboard_url() ) );
    }

    return wp_safe_redirect( add_query_arg( array( 'telad_pay' => 'ok', 'order' => $tx['reference_code'] ), telad_get_dashboard_url() ) );
}
