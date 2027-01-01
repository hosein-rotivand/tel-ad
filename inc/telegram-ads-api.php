<?php
/**
 * Official Telegram Ads API Client (promoteapi.telegram.org)
 *
 * Modes:
 *  - demo  : local simulation, no external requests.
 *  - relay : forwards every request to a standalone PHP relay file installed on a FOREIGN host
 *            (the WordPress site on an Iran host only needs the Relay URL + Secret in Admin).
 *  - live  : direct HTTPS calls to promoteapi.telegram.org (for foreign WordPress hosts).
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TelAd_Telegram_Ads_API {

    const BASE_URL = 'https://promoteapi.telegram.org/';

    /* -----------------------------------------------------------------
     * Mode helpers
     * ----------------------------------------------------------------- */

    public static function get_mode() {
        $s    = telad_get_settings();
        $mode = $s['tg_api_mode'] ?? 'demo';
        if ( ! in_array( $mode, array( 'demo', 'relay', 'live' ), true ) ) {
            $mode = 'demo';
        }
        if ( $mode === 'relay' && empty( $s['relay_url'] ) ) {
            return 'demo';
        }
        return $mode;
    }

    public static function is_live() {
        return in_array( self::get_mode(), array( 'relay', 'live' ), true );
    }

    /* -----------------------------------------------------------------
     * Low-level transport
     * ----------------------------------------------------------------- */

    private static function relay_error_to_wp( $code, $extra = '' ) {
        $map = array(
            'RELAY_SECRET_INVALID'     => 'کلید امنیتی Relay با سرور خارج مطابقت ندارد (X-TelAd-Secret).',
            'RELAY_TOKEN_MISSING'      => 'توکن API تلگرام ادز هنوز روی فایل Relay سرور خارج تنظیم نشده است.',
            'RELAY_METHOD_NOT_ALLOWED' => 'متد درخواستی توسط Relay مجاز نیست.',
            'RELAY_NO_CONNECTION'      => 'سرور خارج (Relay) نتوانست به promoteapi.telegram.org متصل شود.',
            'RELAY_NOT_CONFIGURED'     => 'فایل Relay هنوز پیکربندی نشده است.',
            'RELAY_INVALID_ACTION'     => 'درخواست نامعتبر به Relay.',
            'RELAY_UPLOAD_FAILED'      => 'آپلود فایل به تلگرام از طریق Relay ناموفق بود.',
            'RELAY_BOT_TOKEN_MISSING'  => 'توکن ربات هنوز روی سرور خارج (Relay) ثبت نشده است؛ از پنل مدیریت «ثبت وبهوک ربات» را بزنید.',
            'RELAY_BOT_TOKEN_INVALID'  => 'توکن ربات تلگرام نامعتبر است. آن را از @BotFather دوباره بگیرید.',
            'RELAY_BOT_WEBHOOK_FAILED' => 'ثبت وبهوک ربات در تلگرام ناموفق بود.',
            'RELAY_BOT_WEBHOOK_INVALID'=> 'آدرس وبهوک باید HTTPS باشد.',
        );
        $msg = $map[ $code ] ?? ( 'خطای Relay: ' . $code );
        if ( $extra ) {
            $msg .= ' (' . $extra . ')';
        }
        return new WP_Error( 'relay_error', $msg );
    }

    /**
     * Translate Telegram Ads API error codes to friendly Persian messages.
     */
    public static function friendly_tg_error( $code ) {
        $code = strtoupper( trim( (string) $code ) );
        $s    = telad_get_settings();
        $min  = (int) ( $s['min_channel_subs'] ?? 1000 );

        $map = array(
            'CHANNEL_TOO_SMALL'          => 'کانال مقصد هنوز به حداقل اعضای لازم برای Telegram Ads نرسیده است (حداقل ' . telad_fa_digits( number_format( $min ) ) . ' عضو). ابتدا اعضای کانال را افزایش دهید و دوباره تلاش کنید.',
            'TARGET_CHANNEL_TOO_SMALL'   => 'کانال مقصد هنوز به حداقل اعضای لازم برای Telegram Ads نرسیده است. ابتدا اعضای کانال را افزایش دهید.',
            'CHANNEL_NOT_FOUND'          => 'کانال مقصد در تلگرام پیدا نشد. آیدی کانال را بررسی کنید.',
            'TARGET_CHANNEL_NOT_FOUND'   => 'کانال مقصد در تلگرام پیدا نشد. آیدی کانال را بررسی کنید.',
            'CHANNEL_PRIVATE'            => 'کانال مقصد خصوصی است؛ برای Telegram Ads کانال باید عمومی و دارای یوزرنیم باشد.',
            'CHANNEL_NOT_PUBLIC'         => 'کانال مقصد عمومی نیست؛ ابتدا یک لینک عمومی (یوزرنیم) برای کانال بسازید.',
            'AD_TOO_LONG'                => 'متن تبلیغ از حد مجاز (۱۶۰ کاراکتر) بلندتر است.',
            'AD_TEXT_TOO_LONG'           => 'متن تبلیغ از حد مجاز (۱۶۰ کاراکتر) بلندتر است.',
            'BUDGET_TOO_SMALL'           => 'بودجه‌ی ثبت‌شده برای این کمپین در Telegram Ads کمتر از حد مجاز است.',
            'CPM_TOO_LOW'                => 'قیمت هر هزار نمایش از حداقل مجاز Telegram Ads کمتر است.',
            'CPM_TOO_SMALL'              => 'قیمت هر هزار نمایش از حداقل مجاز Telegram Ads کمتر است.',
            'ACCOUNT_NOT_READY'          => 'حساب Telegram Ads هنوز تأیید نشده یا بودجه‌ی آن کافی نیست.',
            'ACCOUNT_BUDGET_TOO_SMALL'   => 'بودجه‌ی حساب Telegram Ads شما کافی نیست؛ لطفاً حساب تبلیغاتی را شارژ کنید.',
            'NOT_ENOUGH_BUDGET'          => 'بودجه‌ی حساب Telegram Ads شما کافی نیست؛ لطفاً حساب تبلیغاتی را شارژ کنید.',
            'AD_NOT_APPROVED'            => 'این تبلیغ توسط بازبینی Telegram Ads تأیید نشد.',
            'AD_ALREADY_DECLINED'        => 'این تبلیغ قبلاً توسط Telegram Ads رد شده است.',
            'AD_ALREADY_STOPPED'         => 'این تبلیغ قبلاً متوقف شده است.',
            'TOO_MANY_ADS'               => 'تعداد تبلیغات فعال یا در انتظار بازبینی بیش از حد مجاز Telegram Ads است.',
            'WRONG_WEBSITE_URL'          => 'آدرس وب‌سایت مقصد برای Telegram Ads معتبر نیست.',
            'WEBSITE_URL_INVALID'        => 'آدرس وب‌سایت مقصد برای Telegram Ads معتبر نیست.',
            'BAD_AD_TEXT'                => 'متن تبلیغ مورد قبول Telegram Ads نیست؛ لطفاً آن را بازنویسی کنید.',
            'AD_TEXT_INVALID'            => 'متن تبلیغ مورد قبول Telegram Ads نیست؛ لطفاً آن را بازنویسی کنید.',
            'CHANNEL_TOO_MANY'           => 'تعداد کانال‌های هدف بیش از حد مجاز است.',
        );

        if ( isset( $map[ $code ] ) ) {
            return $map[ $code ];
        }
        return 'Telegram Ads این درخواست را نپذیرفت (' . $code . '). لطفاً تنظیمات کمپین را بررسی کنید یا با پشتیبانی تماس بگیرید.';
    }

    /**
     * Public relay transport (used by the Telegram bot module too).
     *
     * @return array|WP_Error
     */
    public static function relay_request( $payload ) {
        return self::relay_json( $payload );
    }

    /**
     * JSON request to the foreign relay.
     */
    private static function relay_json( $payload ) {
        $s       = telad_get_settings();
        $url     = trim( (string) ( $s['relay_url'] ?? '' ) );
        $secret  = trim( (string) ( $s['relay_secret'] ?? '' ) );
        $timeout = max( 10, min( 120, (int) ( $s['relay_timeout'] ?? 40 ) ) );

        if ( empty( $url ) ) {
            return new WP_Error( 'missing_relay_url', 'آدرس Relay سرور خارج در تنظیمات وارد نشده است.' );
        }

        $response = wp_remote_post( $url, array(
            'headers' => array(
                'Content-Type'    => 'application/json; charset=utf-8',
                'Accept'          => 'application/json',
                'X-TelAd-Secret'  => $secret,
                'X-TelAd-Version' => TELAD_VERSION,
            ),
            'body'    => wp_json_encode( $payload ),
            'timeout' => $timeout,
        ) );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'relay_http', 'اتصال به سرور خارج (Relay) برقرار نشد: ' . $response->get_error_message() );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $raw  = (string) wp_remote_retrieve_body( $response );
        $json = json_decode( $raw, true );

        if ( ! is_array( $json ) ) {
            return new WP_Error( 'relay_bad_json', 'پاسخ نامعتبر از سرور Relay دریافت شد (HTTP ' . $code . ').' );
        }
        return $json;
    }

    /**
     * Multipart upload to the foreign relay.
     */
    private static function relay_upload( $method, $file_path, $file_name, $mime ) {
        $s       = telad_get_settings();
        $url     = trim( (string) ( $s['relay_url'] ?? '' ) );
        $secret  = trim( (string) ( $s['relay_secret'] ?? '' ) );
        $timeout = max( 20, min( 180, (int) ( $s['relay_timeout'] ?? 40 ) + 60 ) );

        if ( empty( $url ) ) {
            return new WP_Error( 'missing_relay_url', 'آدرس Relay سرور خارج در تنظیمات وارد نشده است.' );
        }

        $boundary = '----TelAd' . wp_generate_password( 18, false, false );
        $eol      = "\r\n";
        $body     = '';

        $fields = array(
            'action'          => 'upload',
            'method'          => $method,
            'idempotency_key' => telad_uuid_v4(),
        );
        foreach ( $fields as $k => $v ) {
            $body .= '--' . $boundary . $eol;
            $body .= 'Content-Disposition: form-data; name="' . $k . '"' . $eol . $eol . $v . $eol;
        }

        $body .= '--' . $boundary . $eol;
        $body .= 'Content-Disposition: form-data; name="file"; filename="' . $file_name . '"' . $eol;
        $body .= 'Content-Type: ' . $mime . $eol . $eol;
        $body .= file_get_contents( $file_path ) . $eol;
        $body .= '--' . $boundary . '--' . $eol;

        $response = wp_remote_post( $url, array(
            'headers' => array(
                'Content-Type'    => 'multipart/form-data; boundary=' . $boundary,
                'Accept'          => 'application/json',
                'X-TelAd-Secret'  => $secret,
                'X-TelAd-Version' => TELAD_VERSION,
            ),
            'body'    => $body,
            'timeout' => $timeout,
        ) );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'relay_http', 'آپلود فایل به سرور خارج (Relay) برقرار نشد: ' . $response->get_error_message() );
        }

        $json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $json ) ) {
            return new WP_Error( 'relay_bad_json', 'پاسخ نامعتبر از سرور Relay هنگام آپلود فایل.' );
        }
        return $json;
    }

    /**
     * Direct JSON call to Telegram Ads API (Live mode).
     */
    private static function direct_json( $method, $params, $idempotent, $override_token = '' ) {
        $s     = telad_get_settings();
        $token = $override_token ? $override_token : ( $s['tg_api_token'] ?? '' );

        if ( empty( $token ) ) {
            return new WP_Error( 'missing_token', 'کلید API تلگرام ادز در تنظیمات وارد نشده است.' );
        }

        $headers = array(
            'Authorization' => 'Bearer ' . trim( $token ),
            'Content-Type'  => 'application/json; charset=utf-8',
            'Accept'        => 'application/json',
        );
        if ( $idempotent ) {
            $headers['Idempotency-Key'] = telad_uuid_v4();
        }

        $response = wp_remote_post( self::BASE_URL . ltrim( $method, '/' ), array(
            'headers' => $headers,
            'body'    => wp_json_encode( (object) $params ),
            'timeout' => 30,
        ) );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'tg_http', 'اتصال به promoteapi.telegram.org برقرار نشد: ' . $response->get_error_message() );
        }

        $json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $json ) ) {
            return new WP_Error( 'invalid_json', 'پاسخ نامعتبر از سرور promoteapi.telegram.org دریافت شد.' );
        }
        return $json;
    }

    /**
     * Call any Telegram Ads API method using the configured mode.
     * Returns the raw decoded Telegram JSON array on success (ok === true) or WP_Error.
     */
    public static function call( $method, $params = array(), $idempotent = false, $override_token = '' ) {
        $mode = self::get_mode();

        if ( $mode === 'relay' ) {
            $json = self::relay_json( array(
                'action'          => 'api',
                'method'          => $method,
                'params'          => (object) $params,
                'idempotency_key' => $idempotent ? telad_uuid_v4() : '',
            ) );
        } else {
            $json = self::direct_json( $method, $params, $idempotent, $override_token );
        }

        if ( is_wp_error( $json ) ) {
            return $json;
        }

        if ( ! is_array( $json ) ) {
            return new WP_Error( 'bad_response', 'پاسخ نامعتبر دریافت شد.' );
        }

        // Relay-level error.
        if ( ! empty( $json['relay_error'] ) ) {
            return self::relay_error_to_wp( (string) ( $json['error'] ?? 'RELAY_UNKNOWN' ), (string) ( $json['detail'] ?? '' ) );
        }

        // Telegram-level error (HTTP 200 with ok:false).
        if ( empty( $json['ok'] ) ) {
            $err = isset( $json['error'] ) ? (string) $json['error'] : 'UNKNOWN_TELEGRAM_ADS_ERROR';
            return new WP_Error( 'tg_api_error', self::friendly_tg_error( $err ), $json );
        }

        return $json;
    }

    /**
     * Upload a media file (photo / video / website photo) using the configured mode.
     */
    public static function upload_media( $kind, $file_path ) {
        $method_map = array(
            'photo'         => 'uploadAdPhoto',
            'video'         => 'uploadAdVideo',
            'website_photo' => 'uploadWebsitePhoto',
        );
        $method = $method_map[ $kind ] ?? 'uploadAdPhoto';
        $mode   = self::get_mode();

        if ( $mode === 'demo' ) {
            return array(
                'ok'         => true,
                'demo'       => true,
                'media_type' => $kind,
                'photo_id'   => $kind === 'video' ? '' : ( 'DEMO-' . strtoupper( $kind ) . '-' . wp_rand( 1000, 9999 ) ),
                'video_id'   => $kind === 'video' ? ( 'DEMO-VIDEO-' . wp_rand( 1000, 9999 ) ) : '',
            );
        }

        $mime = $kind === 'video' ? 'video/mp4' : 'image/' . ( strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) ) === 'png' ? 'png' : 'jpeg' );
        $name = 'telad-' . $kind . '.' . ( $kind === 'video' ? 'mp4' : ( strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) ) === 'png' ? 'png' : 'jpg' ) );

        if ( $mode === 'relay' ) {
            $json = self::relay_upload( $method, $file_path, $name, $mime );
        } else {
            $json = self::direct_upload( $method, $file_path, $name, $mime );
        }

        if ( is_wp_error( $json ) ) {
            return $json;
        }
        if ( ! empty( $json['relay_error'] ) ) {
            return self::relay_error_to_wp( (string) ( $json['error'] ?? 'RELAY_UPLOAD_FAILED' ), (string) ( $json['detail'] ?? '' ) );
        }
        if ( empty( $json['ok'] ) ) {
            return new WP_Error( 'tg_upload_error', 'خطای آپلود فایل در Telegram Ads: ' . ( $json['error'] ?? 'UNKNOWN' ), $json );
        }

        $res = $json['result'] ?? array();
        return array(
            'ok'         => true,
            'demo'       => false,
            'media_type' => $kind,
            'photo_id'   => isset( $res['photo_id'] ) ? (string) $res['photo_id'] : '',
            'video_id'   => isset( $res['video_id'] ) ? (string) $res['video_id'] : '',
            'url'        => $res['photo_url'] ?? ( $res['video_url'] ?? '' ),
        );
    }

    /**
     * Direct multipart upload to Telegram Ads API (Live mode).
     */
    private static function direct_upload( $method, $file_path, $file_name, $mime ) {
        $s     = telad_get_settings();
        $token = trim( (string) ( $s['tg_api_token'] ?? '' ) );
        if ( empty( $token ) ) {
            return new WP_Error( 'missing_token', 'کلید API تلگرام ادز در تنظیمات وارد نشده است.' );
        }

        $boundary = '----TelAd' . wp_generate_password( 18, false, false );
        $eol      = "\r\n";
        $body     = '';
        $body    .= '--' . $boundary . $eol;
        $body    .= 'Content-Disposition: form-data; name="file"; filename="' . $file_name . '"' . $eol;
        $body    .= 'Content-Type: ' . $mime . $eol . $eol;
        $body    .= file_get_contents( $file_path ) . $eol;
        $body    .= '--' . $boundary . '--' . $eol;

        $response = wp_remote_post( self::BASE_URL . $method, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
                'Accept'        => 'application/json',
            ),
            'body'    => $body,
            'timeout' => 90,
        ) );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'tg_http', 'اتصال به تلگرام برقرار نشد: ' . $response->get_error_message() );
        }
        $json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        return is_array( $json ) ? $json : new WP_Error( 'invalid_json', 'پاسخ نامعتبر از تلگرام.' );
    }

    /**
     * Ping relay server (health check + Telegram account info).
     */
    public static function ping_relay( $url = '', $secret = '' ) {
        $t0 = microtime( true );

        if ( $url ) {
            // Temporary override test.
            $args     = array(
                'headers' => array(
                    'Content-Type'   => 'application/json',
                    'Accept'         => 'application/json',
                    'X-TelAd-Secret' => $secret,
                ),
                'body'    => wp_json_encode( array( 'action' => 'ping' ) ),
                'timeout' => 25,
            );
            $response = wp_remote_post( esc_url_raw( $url ), $args );
            if ( is_wp_error( $response ) ) {
                return new WP_Error( 'relay_http', 'اتصال به سرور خارج (Relay) برقرار نشد: ' . $response->get_error_message() );
            }
            $json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        } else {
            $json = self::relay_json( array( 'action' => 'ping' ) );
        }

        if ( is_wp_error( $json ) ) {
            return $json;
        }
        if ( ! is_array( $json ) ) {
            return new WP_Error( 'relay_bad_json', 'پاسخ نامعتبر از سرور Relay.' );
        }
        if ( ! empty( $json['relay_error'] ) ) {
            return self::relay_error_to_wp( (string) ( $json['error'] ?? 'RELAY_UNKNOWN' ) );
        }

        $json['latency_ms'] = (int) round( ( microtime( true ) - $t0 ) * 1000 );
        return $json;
    }

    /**
     * Securely update the Telegram Ads token stored on the foreign relay (requires relay secret).
     */
    public static function relay_set_token( $token, $url = '', $secret = '' ) {
        $s      = telad_get_settings();
        $url    = $url ? $url : trim( (string) ( $s['relay_url'] ?? '' ) );
        $secret = $secret ? $secret : trim( (string) ( $s['relay_secret'] ?? '' ) );

        if ( empty( $url ) ) {
            return new WP_Error( 'missing_relay_url', 'آدرس Relay سرور خارج را وارد کنید.' );
        }
        if ( strlen( (string) $token ) < 8 ) {
            return new WP_Error( 'invalid_token', 'توکن تلگرام معتبر نیست.' );
        }

        $response = wp_remote_post( esc_url_raw( $url ), array(
            'headers' => array(
                'Content-Type'   => 'application/json',
                'X-TelAd-Secret' => $secret,
            ),
            'body'    => wp_json_encode( array( 'action' => 'update_token', 'token' => $token ) ),
            'timeout' => 25,
        ) );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'relay_http', 'اتصال به Relay برقرار نشد: ' . $response->get_error_message() );
        }
        $json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $json ) ) {
            return new WP_Error( 'relay_bad_json', 'پاسخ نامعتبر از Relay.' );
        }
        if ( ! empty( $json['relay_error'] ) ) {
            return self::relay_error_to_wp( (string) ( $json['error'] ?? 'RELAY_UNKNOWN' ) );
        }
        return $json;
    }

    /**
     * Get current Telegram Ads account (Live / Relay modes).
     */
    public static function get_current_account( $override_token = '' ) {
        $json = self::call( 'getCurrentAccount', array(), false, $override_token );
        if ( is_wp_error( $json ) ) {
            return $json;
        }
        return isset( $json['result'] ) ? $json['result'] : $json;
    }

    /**
     * Normalize a channel / bot handle. Returns '@username', an invite link, or ''.
     */
    public static function normalize_handle( $raw ) {
        $raw = trim( (string) $raw );
        if ( '' === $raw ) {
            return '';
        }
        if ( preg_match( '#t\.me/(\+[\w-]+)$#i', $raw, $m ) ) {
            return 'https://t.me/' . $m[1];
        }
        if ( preg_match( '#t\.me/(?:s/)?([a-zA-Z][a-zA-Z0-9_]{3,31})$#i', $raw, $m ) ) {
            return '@' . $m[1];
        }
        $u = ltrim( $raw, '@' );
        if ( preg_match( '/^[a-zA-Z][a-zA-Z0-9_]{3,31}$/', $u ) ) {
            return '@' . $u;
        }
        return '';
    }

    /**
     * Fetch title / username / photo of a destination channel or bot (getTargetChannel / getTargetBot).
     * Cached for 1 hour. In demo mode returns a sample record.
     *
     * @return array|WP_Error
     */
    public static function get_target_channel( $raw ) {
        $handle = self::normalize_handle( $raw );
        if ( '' === $handle ) {
            return new WP_Error( 'bad_handle', 'آیدی وارد شده معتبر نیست. نمونه: @my_channel یا t.me/+InviteLink' );
        }

        $is_bot = (bool) preg_match( '/bot$/i', $handle );

        if ( ! self::is_live() ) {
            $title = $is_bot ? 'ربات نمونه تل‌اد' : 'کانال نمونه تل‌اد';
            return array(
                'handle'     => $handle,
                'channel_id' => $handle,
                'title'      => $title,
                'username'   => ltrim( $handle, '@' ),
                'photo_url'  => '',
                'is_private' => 0 === strpos( $handle, 'https://' ) ? 1 : 0,
                'is_bot'     => $is_bot,
                'members_count' => $is_bot ? 0 : 12480,
                'min_subs'      => self::min_channel_subs(),
                'is_demo'    => true,
            );
        }

        $cache_key = 'telad_chan_' . md5( strtolower( $handle ) );
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $methods = $is_bot ? array( 'getTargetBot' => 'bot_id', 'getTargetChannel' => 'channel_id' ) : array( 'getTargetChannel' => 'channel_id' );
        $last    = null;
        foreach ( $methods as $method => $field ) {
            $json = self::call( $method, array( $field => $handle ) );
            if ( is_wp_error( $json ) ) {
                $last = $json;
                continue;
            }
            $r = isset( $json['result'] ) && is_array( $json['result'] ) ? $json['result'] : $json;
            $info = array(
                'handle'     => $handle,
                'channel_id' => (string) ( $r['channel_id'] ?? $r['bot_id'] ?? $handle ),
                'title'      => (string) ( $r['title'] ?? $r['name'] ?? $handle ),
                'username'   => (string) ( $r['username'] ?? ltrim( $handle, '@' ) ),
                'photo_url'  => (string) ( $r['photo_url'] ?? '' ),
                'is_private' => ! empty( $r['is_private'] ) ? 1 : 0,
                'is_bot'     => $is_bot,
                'members_count' => (int) ( function_exists( 'telad_bot_channel_members' ) ? telad_bot_channel_members( $handle ) : 0 ) ?: (int) ( $r['participants_count'] ?? $r['subscribers_count'] ?? 0 ),
                'min_subs'      => self::min_channel_subs(),
                'is_demo'    => false,
            );
            set_transient( $cache_key, $info, HOUR_IN_SECONDS );
            return $info;
        }

        return $last ? $last : new WP_Error( 'channel_info_failed', 'دریافت اطلاعات کانال ممکن نشد.' );
    }

    /**
     * Minimum subscribers for the destination channel (Telegram Ads rule), configurable in admin.
     */
    public static function min_channel_subs() {
        $s = telad_get_settings();
        return max( 0, (int) ( $s['min_channel_subs'] ?? 1000 ) );
    }

    /* -----------------------------------------------------------------
     * FX helpers
     * ----------------------------------------------------------------- */

    public static function get_ton_toman_rate() {
        $s         = telad_get_settings();
        $ton_usd   = max( 0.01, (float) ( $s['ton_usd_rate'] ?? 0.68 ) );
        $usd_toman = max( 1000, (float) ( $s['usd_toman_rate'] ?? 294000 ) );
        $buffer    = 1 + ( max( 0, (float) ( $s['fx_buffer_percent'] ?? 3 ) ) / 100 );
        return $ton_usd * $usd_toman * $buffer;
    }

    public static function toman_to_ton( $toman ) {
        return round( ( (float) $toman ) / self::get_ton_toman_rate(), 2 );
    }

    public static function ton_to_toman( $ton ) {
        return (int) round( (float) $ton * self::get_ton_toman_rate() );
    }

    /* -----------------------------------------------------------------
     * Targeting
     * ----------------------------------------------------------------- */

    /**
     * Clean a channel username / invite link / bot username list.
     */
    private static function clean_ids( $list, $is_bot = false ) {
        $out = array();
        foreach ( (array) $list as $v ) {
            $v = trim( (string) $v );
            if ( '' === $v ) {
                continue;
            }
            if ( preg_match( '#^https?://t\.me/(\+|joinchat/)#i', $v ) ) {
                $out[] = $v; // Private channel invite link.
            } else {
                $out[] = '@' . ltrim( $v, '@' );
            }
        }
        return array_values( array_unique( $out ) );
    }

    /**
     * Build the official InputAdTarget object from placement + user settings.
     */
    public static function build_target( $placement, $channels = array(), $config = array() ) {
        $placements  = telad_placements();
        $target_type = isset( $placements[ $placement ] ) ? $placements[ $placement ]['target'] : 'channels';
        if ( ! empty( $config['target_type'] ) && in_array( $config['target_type'], array( 'channels', 'users', 'bots', 'search' ), true ) ) {
            $target_type = $config['target_type'];
        }

        $channels = self::clean_ids( $channels );
        $c        = wp_parse_args( (array) $config, array(
            'exclude_channels'  => array(),
            'topics'            => array(),
            'exclude_topics'    => array(),
            'languages'         => array(),
            'exclude_languages' => array(),
            'countries'         => array( 'IR' ),
            'exclude_countries' => array(),
            'audience_channels' => array(),
            'audience_bots'     => array(),
            'bots'              => array(),
            'search_queries'    => array(),
            'device'            => '',
            'exclude_political_channels' => 0,
        ) );

        if ( $target_type === 'search' ) {
            $queries = array_slice( array_values( array_filter( array_map( 'sanitize_text_field', (array) $c['search_queries'] ) ) ), 0, 10 );
            return array(
                'type'           => 'search',
                'search_queries' => $queries ? $queries : array(),
            );
        }

        if ( $target_type === 'bots' ) {
            return array(
                'type'    => 'bots',
                'bot_ids' => self::clean_ids( $c['bots'], true ),
            );
        }

        if ( $target_type === 'users' ) {
            $target = array( 'type' => 'users' );

            $countries = array_slice( array_values( array_filter( array_map( 'strtoupper', (array) $c['countries'] ) ) ), 0, 8 );
            if ( $countries ) {
                $target['country_codes'] = $countries;
            }
            $ex_countries = array_slice( array_values( array_filter( array_map( 'strtoupper', (array) $c['exclude_countries'] ) ) ), 0, 8 );
            if ( $ex_countries ) {
                $target['exclude_country_codes'] = $ex_countries;
            }

            $langs = array_slice( array_values( array_filter( (array) $c['languages'] ) ), 0, 8 );
            if ( $langs ) {
                $target['language_codes'] = $langs;
            }

            $topics = array_slice( array_map( 'intval', (array) $c['topics'] ), 0, 20 );
            if ( $topics ) {
                $target['topic_ids'] = $topics;
            }
            $ex_topics = array_slice( array_map( 'intval', (array) $c['exclude_topics'] ), 0, 20 );
            if ( $ex_topics ) {
                $target['exclude_topic_ids'] = $ex_topics;
            }

            $aud_channels = array_slice( self::clean_ids( $c['audience_channels'] ), 0, 100 );
            if ( $aud_channels ) {
                $target['channel_ids'] = $aud_channels;
            }
            $aud_bots = array_slice( self::clean_ids( $c['audience_bots'], true ), 0, 100 );
            if ( $aud_bots ) {
                $target['bot_ids'] = $aud_bots;
            }

            if ( in_array( $c['device'], array( 'ios', 'android', 'mobile', 'desktop' ), true ) ) {
                $target['device'] = $c['device'];
            }
            if ( ! empty( $c['exclude_political_channels'] ) ) {
                $target['exclude_political_channels'] = true;
            }

            return $target;
        }

        // Channels placement.
        $target = array( 'type' => 'channels' );

        if ( $channels ) {
            $target['channel_ids'] = array_slice( $channels, 0, 100 );
            $ex_ch = self::clean_ids( $c['exclude_channels'] );
            if ( $ex_ch ) {
                $target['exclude_channel_ids'] = array_slice( $ex_ch, 0, 100 );
            }
        } else {
            $topics = array_slice( array_map( 'intval', (array) $c['topics'] ), 0, 20 );
            $langs  = array_slice( array_values( array_filter( (array) $c['languages'] ) ), 0, 8 );

            if ( $topics ) {
                $target['topic_ids'] = $topics;
                if ( count( $langs ) === 1 ) {
                    $target['language_codes'] = array( $langs[0] );
                }
                $ex_topics = array_slice( array_map( 'intval', (array) $c['exclude_topics'] ), 0, 20 );
                if ( $ex_topics ) {
                    $target['exclude_topic_ids'] = $ex_topics;
                }
            } else {
                $target['language_codes'] = $langs ? $langs : array( 'fa' );
            }
        }

        return $target;
    }

    /* -----------------------------------------------------------------
     * Campaign lifecycle
     * ----------------------------------------------------------------- */

    /**
     * Create & submit an ad for a stored campaign row. Returns array(telegram_ad_id, status, message) or WP_Error.
     */
    public static function create_ad_for_campaign( $campaign ) {
        $mode = self::get_mode();

        if ( $mode === 'demo' ) {
            return array(
                'mode'           => 'demo',
                'telegram_ad_id' => 'DEMO-' . wp_rand( 100000, 999999 ),
                'status'         => 'in_review',
                'message'        => 'کمپین در حالت دمو ثبت شد (برای ارسال واقعی، حالت «پل سرور خارج» را در پنل مدیریت فعال کنید).',
            );
        }

        $settings   = telad_get_settings();
        $plan       = telad_get_plan_by_slug( $campaign['plan_slug'] ?? 'fast' );
        $placement  = $campaign['placement'] ?? 'channel_post';
        $channels   = json_decode( $campaign['target_channels'] ?: '[]', true ) ?: array();
        $config     = json_decode( $campaign['target_config'] ?: '{}', true ) ?: array();
        $target     = self::build_target( $placement, $channels, $config );

        if ( $placement === 'search_result' && empty( $target['search_queries'] ) ) {
            return new WP_Error( 'missing_search_queries', 'برای جایگاه «نتایج جستجو» حداقل یک کلمه کلیدی وارد کنید.', array( 'status' => 400 ) );
        }
        if ( $placement === 'bot_banner' && empty( $target['bot_ids'] ) ) {
            return new WP_Error( 'missing_bots', 'برای جایگاه «بنر ربات‌ها» حداقل یک آیدی ربات وارد کنید.', array( 'status' => 400 ) );
        }

        $cpm_ton     = round( max( 0.10, (float) ( $plan['cpm_ton'] ?? 0.15 ) ), 2 );
        $budget_ton  = max( 0.50, self::toman_to_ton( (int) $campaign['budget_toman'] ) );
        $promote_url = ! empty( $campaign['promote_url'] ) ? $campaign['promote_url'] : ( 'https://t.me/' . ltrim( $campaign['target_handle'], '@' ) );
        $is_external = ( 'website' === ( $campaign['promote_type'] ?? 'channel' ) ) || ( false === strpos( $promote_url, 't.me/' ) && 0 !== strpos( $promote_url, 'https://t.me' ) );

        $payload = array(
            'title'       => mb_substr( sanitize_text_field( $campaign['title'] ), 0, 120, 'UTF-8' ),
            'promote_url' => esc_url_raw( $promote_url ),
            'placement'   => $placement,
            'cpm'         => $cpm_ton,
            'target'      => $target,
        );

        if ( 'search_result' !== $placement || ! empty( $campaign['ad_text'] ) ) {
            $payload['text'] = mb_substr( sanitize_text_field( $campaign['ad_text'] ), 0, 160, 'UTF-8' );
        }

        if ( ! empty( $campaign['telegram_media_id'] ) && ! empty( $campaign['media_type'] ) ) {
            if ( 'video' === $campaign['media_type'] ) {
                $payload['video_id'] = $campaign['telegram_media_id'];
            } elseif ( 'photo' === $campaign['media_type'] ) {
                $payload['photo_id'] = $campaign['telegram_media_id'];
            }
        }

        if ( $budget_ton > 0 ) {
            $payload['initial_budget'] = $budget_ton;
        }

        if ( ! empty( $campaign['daily_budget_limit_toman'] ) ) {
            $payload['daily_budget_limit'] = max( 0.01, self::toman_to_ton( (int) $campaign['daily_budget_limit_toman'] ) );
        }

        if ( ! empty( $campaign['impression_frequency'] ) && (int) $campaign['impression_frequency'] > 1 ) {
            $payload['impression_frequency'] = min( 4, (int) $campaign['impression_frequency'] );
        }

        if ( ! empty( $campaign['show_userpic'] ) ) {
            $payload['show_userpic'] = true;
        }

        if ( $is_external ) {
            if ( ! empty( $campaign['website_name'] ) ) {
                $payload['website_name'] = mb_substr( sanitize_text_field( $campaign['website_name'] ), 0, 40, 'UTF-8' );
            }
            if ( ! empty( $campaign['button'] ) && array_key_exists( $campaign['button'], telad_ad_buttons() ) ) {
                $payload['button'] = $campaign['button'];
            }
            if ( 'website_photo' === ( $campaign['media_type'] ?? '' ) && ! empty( $campaign['telegram_media_id'] ) ) {
                $payload['website_photo_id'] = $campaign['telegram_media_id'];
            }
        }

        if ( ! empty( $campaign['activate_at'] ) ) {
            $payload['activate_date'] = (int) strtotime( $campaign['activate_at'] . ' UTC' );
        }
        if ( ! empty( $campaign['deactivate_at'] ) ) {
            $payload['deactivate_date'] = (int) strtotime( $campaign['deactivate_at'] . ' UTC' );
        }

        $created = self::call( 'createAd', $payload, true );
        if ( is_wp_error( $created ) ) {
            return $created;
        }

        $ad            = $created['result'] ?? array();
        $ad_id         = isset( $ad['ad_id'] ) ? (string) $ad['ad_id'] : '';
        $tg_status     = isset( $ad['status'] ) ? (string) $ad['status'] : 'in_review';
        $user_message  = 'کمپین با موفقیت در API رسمی تلگرام ادز ثبت شد و به صف بررسی ارسال گردید.';

        if ( $ad_id && 'ready_for_review' === $tg_status && ! empty( $settings['auto_submit_to_tg'] ) ) {
            self::call( 'submitAdForReview', array( 'ad_id' => (int) $ad_id ) );
            $tg_status = 'in_review';
        }

        return array(
            'mode'            => $mode,
            'telegram_ad_id'  => $ad_id,
            'telegram_status' => $tg_status,
            'status'          => self::map_telegram_status( $tg_status, 'in_review' ),
            'message'         => $user_message,
        );
    }

    /**
     * Map Telegram ad status to TelAd internal status.
     */
    public static function map_telegram_status( $tg_status, $fallback = 'in_review' ) {
        $map = array(
            'stopped'          => 'paused',
            'ready_for_review' => 'in_review',
            'in_review'        => 'in_review',
            'declined'         => 'declined',
            'active'           => 'active',
            'on_hold'          => 'paused',
        );
        $tg_status = strtolower( (string) $tg_status );
        return $map[ $tg_status ] ?? $fallback;
    }

    /**
     * Pause / resume ad (editAd with is_paused).
     */
    public static function set_pause_state( $telegram_ad_id, $paused = true ) {
        if ( ! self::is_live() || empty( $telegram_ad_id ) || strpos( $telegram_ad_id, 'DEMO-' ) === 0 ) {
            return array( 'ok' => true, 'mode' => self::get_mode() );
        }
        $res = self::call( 'editAd', array(
            'ad_id'     => (int) $telegram_ad_id,
            'is_paused' => (bool) $paused,
        ) );
        if ( is_wp_error( $res ) ) {
            return $res;
        }
        return array( 'ok' => true, 'ad' => $res['result'] ?? array() );
    }

    /**
     * Increase ad budget (amount in TON).
     */
    public static function increase_budget( $telegram_ad_id, $additional_toman ) {
        if ( ! self::is_live() || empty( $telegram_ad_id ) || strpos( $telegram_ad_id, 'DEMO-' ) === 0 ) {
            return array( 'ok' => true, 'mode' => self::get_mode() );
        }
        $res = self::call( 'increaseAdBudget', array(
            'ad_id'  => (int) $telegram_ad_id,
            'amount' => max( 0.01, self::toman_to_ton( $additional_toman ) ),
        ), true );
        if ( is_wp_error( $res ) ) {
            return $res;
        }
        return array( 'ok' => true, 'ad' => $res['result'] ?? array() );
    }

    /**
     * Delete ad from Telegram (must be inactive ≥10 minutes).
     */
    public static function delete_ad( $telegram_ad_id ) {
        if ( ! self::is_live() || empty( $telegram_ad_id ) || strpos( $telegram_ad_id, 'DEMO-' ) === 0 ) {
            return array( 'ok' => true, 'mode' => self::get_mode() );
        }
        $res = self::call( 'deleteAd', array( 'ad_id' => (int) $telegram_ad_id ) );
        return is_wp_error( $res ) ? $res : array( 'ok' => true );
    }

    /* -----------------------------------------------------------------
     * Sync
     * ----------------------------------------------------------------- */

    /**
     * Sync a single campaign's status & stats from Telegram Ads API.
     * Returns array( 'changed' => bool, 'status' => ..., 'refunded' => int ) or WP_Error.
     */
    public static function sync_campaign( $campaign_id ) {
        global $wpdb;

        if ( ! self::is_live() ) {
            return array( 'changed' => false, 'mode' => self::get_mode() );
        }

        $table = $wpdb->prefix . 'telad_campaigns';
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $campaign_id ), ARRAY_A );
        if ( ! $row || empty( $row['telegram_ad_id'] ) || strpos( $row['telegram_ad_id'], 'DEMO-' ) === 0 ) {
            return array( 'changed' => false );
        }

        $res = self::call( 'getAdsById', array(
            'ad_ids'        => array( (int) $row['telegram_ad_id'] ),
            'return_target' => false,
        ) );

        if ( is_wp_error( $res ) ) {
            return $res;
        }

        $ads = $res['result'] ?? array();
        if ( isset( $ads['ads'] ) ) {
            $ads = $ads['ads'];
        }
        $ad = is_array( $ads ) && isset( $ads[0] ) ? $ads[0] : ( is_array( $ads ) && isset( $ads['ad_id'] ) ? $ads : null );
        if ( ! $ad ) {
            return new WP_Error( 'ad_not_found', 'آگهی در اکانت تلگرام یافت نشد.' );
        }

        $tg_status = strtolower( (string) ( $ad['status'] ?? '' ) );
        $status    = self::map_telegram_status( $tg_status, $row['status'] );
        $settings  = telad_get_settings();

        // Auto submit ready_for_review ads.
        if ( 'ready_for_review' === $tg_status && ! empty( $settings['auto_submit_to_tg'] ) ) {
            self::call( 'submitAdForReview', array( 'ad_id' => (int) $row['telegram_ad_id'] ) );
            $status = 'in_review';
        }

        $spent_ton   = isset( $ad['spent_budget'] ) ? (float) $ad['spent_budget'] : null;
        $spent_toman = null !== $spent_ton ? min( (int) $row['budget_toman'], self::ton_to_toman( $spent_ton ) ) : null;

        $decline_text = '';
        if ( isset( $ad['decline_reason'] ) && is_array( $ad['decline_reason'] ) ) {
            $decline_text = wp_strip_all_tags( (string) ( $ad['decline_reason']['text'] ?? '' ) );
            $desc         = wp_strip_all_tags( (string) ( $ad['decline_reason']['description_html'] ?? '' ) );
            if ( $desc ) {
                $decline_text .= ( $decline_text ? ' — ' : '' ) . trim( $desc );
            }
        }

        $update = array(
            'status'          => $status,
            'telegram_status' => $tg_status,
            'views'           => max( 0, (int) ( $ad['views'] ?? $row['views'] ) ),
            'clicks'          => max( 0, (int) ( $ad['clicks'] ?? $row['clicks'] ) ),
            'opens'           => max( 0, (int) ( $ad['opens'] ?? $row['opens'] ) ),
            'actions'         => max( 0, (int) ( $ad['actions'] ?? $row['actions'] ) ),
            'conversions'     => max( 0, (int) ( $ad['actions'] ?? $row['conversions'] ) ),
            'last_sync_at'    => current_time( 'mysql' ),
            'updated_at'      => current_time( 'mysql' ),
        );

        if ( null !== $spent_toman ) {
            $update['spent_toman'] = $spent_toman;
        }
        if ( $decline_text ) {
            $update['decline_reason'] = $decline_text;
        }

        $wpdb->update( $table, $update, array( 'id' => (int) $campaign_id ) );

        $refunded = 0;
        if ( 'declined' === $status && empty( $row['refunded'] ) && ! empty( $settings['auto_refund_declined'] ) ) {
            $spent     = null !== $spent_toman ? $spent_toman : (int) $row['spent_toman'];
            $remaining = max( 0, (int) $row['budget_toman'] - $spent );
            if ( $remaining > 0 ) {
                $ref = telad_wallet_transact( (int) $row['user_id'], $remaining, 'refund', 'بازگشت خودکار بودجه کمپین ردشده #' . $campaign_id . ' (تلگرام ادز)', 'wallet', $campaign_id );
                if ( ! is_wp_error( $ref ) ) {
                    $refunded = $remaining;
                }
            }
            $wpdb->update( $table, array( 'refunded' => 1 ), array( 'id' => (int) $campaign_id ) );
        }

        if ( 'completed' !== $status && null !== $spent_toman && (int) $row['budget_toman'] > 0 && $spent_toman >= (int) $row['budget_toman'] && 'active' === $status ) {
            $wpdb->update( $table, array( 'status' => 'completed' ), array( 'id' => (int) $campaign_id ) );
            $status = 'completed';
        }

        return array(
            'changed'    => ( $row['status'] !== $status ),
            'status'     => $status,
            'tg_status'  => $tg_status,
            'refunded'   => $refunded,
        );
    }

    /**
     * Sync all non-demo campaigns (used by WP-Cron).
     */
    public static function sync_all_campaigns() {
        global $wpdb;
        if ( ! self::is_live() ) {
            return array( 'synced' => 0 );
        }
        $ids = $wpdb->get_col(
            "SELECT id FROM {$wpdb->prefix}telad_campaigns
             WHERE status IN ('in_review','active','paused')
               AND telegram_ad_id <> '' AND telegram_ad_id NOT LIKE 'DEMO-%'
             ORDER BY id DESC LIMIT 100"
        );
        $ok = 0;
        foreach ( (array) $ids as $id ) {
            $r = self::sync_campaign( (int) $id );
            if ( ! is_wp_error( $r ) ) {
                $ok++;
            }
        }
        update_option( 'telad_last_sync', current_time( 'mysql' ) );
        return array( 'synced' => $ok, 'total' => count( (array) $ids ) );
    }

    /* -----------------------------------------------------------------
     * Targeting lists (languages / topics / countries)
     * ----------------------------------------------------------------- */

    public static function get_targeting_lists( $force = false ) {
        $cache = get_transient( 'telad_targeting_lists' );
        if ( $cache && ! $force ) {
            return $cache;
        }

        $lists = array(
            'languages'  => array(
                array( 'code' => 'fa', 'name' => 'فارسی' ),
                array( 'code' => 'en', 'name' => 'English' ),
                array( 'code' => 'ar', 'name' => 'العربية' ),
                array( 'code' => 'az', 'name' => 'Azərbaycanca' ),
                array( 'code' => 'ku', 'name' => 'کوردی' ),
            ),
            'topics'     => array(),
            'countries'  => array(
                array( 'code' => 'IR', 'name' => 'ایران' ),
                array( 'code' => 'AF', 'name' => 'افغانستان' ),
                array( 'code' => 'TJ', 'name' => 'تاجیکستان' ),
                array( 'code' => 'TR', 'name' => 'ترکیه' ),
                array( 'code' => 'DE', 'name' => 'آلمان' ),
                array( 'code' => 'US', 'name' => 'آمریکا' ),
                array( 'code' => 'GB', 'name' => 'بریتانیا' ),
                array( 'code' => 'CA', 'name' => 'کانادا' ),
            ),
            'topics_available' => false,
        );

        if ( self::is_live() ) {
            $langs = self::call( 'getTargetLanguagesList' );
            if ( ! is_wp_error( $langs ) && ! empty( $langs['result'] ) ) {
                $lists['languages'] = array_map( function ( $l ) {
                    return array( 'code' => $l['language_code'] ?? '', 'name' => $l['name'] ?? '' );
                }, (array) $langs['result'] );
            }

            $topics = self::call( 'getTargetTopicsList' );
            if ( ! is_wp_error( $topics ) && ! empty( $topics['result'] ) ) {
                $lists['topics'] = array_map( function ( $t ) {
                    return array( 'id' => (int) ( $t['topic_id'] ?? 0 ), 'name' => $t['name'] ?? '' );
                }, (array) $topics['result'] );
                $lists['topics_available'] = ! empty( $lists['topics'] );
            }

            $countries = self::call( 'getTargetCountriesList' );
            if ( ! is_wp_error( $countries ) && ! empty( $countries['result'] ) ) {
                $lists['countries'] = array_map( function ( $c ) {
                    return array( 'code' => $c['country_code'] ?? '', 'name' => $c['name'] ?? '' );
                }, (array) $countries['result'] );
            }
        }

        set_transient( 'telad_targeting_lists', $lists, 12 * HOUR_IN_SECONDS );
        return $lists;
    }
}
