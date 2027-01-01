<?php
/**
 * ============================================================
 *  TelAd — Foreign Relay (پل ارتباطی سرور خارج)
 * ============================================================
 *  یک فایل مستقل PHP بدون هیچ وابستگی، برای آپلود روی «هاست دوم خارج از کشور» (cPanel / LiteSpeed / Apache / Nginx).
 *
 *  کاربرد: سایت وردپرس روی هاست ایران (که به تلگرام دسترسی ندارد) تمام درخواست‌های
 *  API رسمی تلگرام ادز (https://promoteapi.telegram.org) و آپلود تصویر/ویدیو را به این فایل می‌فرستد
 *  و این فایل به‌صورت امن آن‌ها را به تلگرام منتقل می‌کند.
 *
 *  نحوه استفاده:
 *   ۱. این فایل را در پوشه‌ای مثل https://relay.yourdomain.com/telad-relay.php آپلود کنید.
 *   ۲. آدرس را در مرورگر باز کنید تا فرم راه‌اندازی نمایش داده شود.
 *   ۳. یک «کلید امنیتی» (Secret) بسازید و «توکن API تلگرام ادز» را وارد کنید.
 *   ۴. در پنل مدیریت وردپرس (تل‌اد ← API تلگرام ادز ← پل سرور خارج):
 *      - آدرس Relay: آدرس همین فایل
 *      - کلید امنیتی: همان Secret
 *      - حالت اجرا را روی «پل سرور خارج» قرار دهید.
 *
 *  نیازمندی‌ها: PHP 7.0+ با افزونه cURL (در تمام هاست‌های cPanel فعال است).
 *
 *  @version 1.2.0
 */

header( 'X-Robots-Tag: noindex, nofollow', true );
header( 'X-Content-Type-Options: nosniff', true );

define( 'TELAD_RELAY_VERSION', '1.2.0' );
define( 'TELAD_TG_BASE', 'https://promoteapi.telegram.org/' );
define( 'TELAD_BOT_BASE', 'https://api.telegram.org/bot' );

/* ------------------------------------------------------------------
 * Whitelisted Telegram Ads API methods (prevents arbitrary proxying).
 * ------------------------------------------------------------------ */
function telad_relay_allowed_methods() {
    return array(
        'getCurrentAccount', 'getAccountInfo', 'getAccountsById', 'getRelatedAccountsList',
        'getAccountTransactionsList', 'getAccountStats', 'getAccountReport', 'getTransactionStatus',
        'increaseAccountBudget', 'decreaseAccountBudget',
        'uploadAdPhoto', 'uploadAdVideo', 'uploadWebsitePhoto',
        'createAd', 'editAd', 'increaseAdBudget', 'decreaseAdBudget', 'submitAdForReview', 'deleteAd',
        'getAdsById', 'getAdsList', 'getAdTransactionsList', 'getAdStats',
        'createAudience', 'editAudience', 'deleteAudience', 'getAudiencesById', 'getAudiencesList',
        'createPixel', 'getPixel', 'createPixelEvent', 'editPixelEvent', 'deletePixelEvent',
        'getPixelEventsById', 'getPixelEventsList',
        'getTargetLanguagesList', 'getTargetTopicsList', 'getTargetCountriesList',
        'getTargetLocationsById', 'getTargetLocationsList', 'getTargetChannel', 'getTargetBot',
    );
}

function telad_relay_upload_methods() {
    return array( 'uploadAdPhoto', 'uploadAdVideo', 'uploadWebsitePhoto' );
}

/* ------------------------------------------------------------------
 * Private storage directory (outside web root when possible).
 * ------------------------------------------------------------------ */
function telad_relay_storage_dir() {
    $candidates = array(
        dirname( __DIR__ ) . '/.telad-relay-private',   // e.g. /home/account/.telad-relay-private (outside public_html)
        dirname( dirname( __DIR__ ) ) . '/.telad-relay-private',
        __DIR__ . '/.telad-relay-private',
    );

    foreach ( $candidates as $dir ) {
        if ( ! is_dir( $dir ) ) {
            @mkdir( $dir, 0700, true );
        }
        if ( is_dir( $dir ) && is_writable( $dir ) ) {
            $ht = $dir . '/.htaccess';
            if ( ! file_exists( $ht ) ) {
                @file_put_contents( $ht, "Require all denied\nDeny from all\n" );
            }
            $idx = $dir . '/index.php';
            if ( ! file_exists( $idx ) ) {
                @file_put_contents( $idx, "<?php http_response_code(403);" );
            }
            return $dir;
        }
    }
    return false;
}

function telad_relay_config_path() {
    $dir = telad_relay_storage_dir();
    return $dir ? $dir . '/relay-config.php' : false;
}

function telad_relay_load_config() {
    $path = telad_relay_config_path();
    if ( ! $path || ! file_exists( $path ) ) {
        return array();
    }
    $data = include $path;
    return is_array( $data ) ? $data : array();
}

function telad_relay_save_config( $secret, $token ) {
    $path = telad_relay_config_path();
    if ( ! $path ) {
        return false;
    }
    $key    = hash( 'sha256', 'telad-relay-key|' . $secret, true );
    $iv     = random_bytes( 16 );
    $cipher = openssl_encrypt( $token, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

    $config = array(
        'secret_hash' => hash( 'sha256', $secret ),
        'token_enc'   => base64_encode( $iv . $cipher ),
        'created_at'  => gmdate( 'c' ),
        'version'     => TELAD_RELAY_VERSION,
    );

    $php = "<?php\n// TelAd Relay private config — DO NOT expose this file.\nreturn " . var_export( $config, true ) . ";\n";
    return false !== @file_put_contents( $path, $php, LOCK_EX );
}

function telad_relay_decrypt_token( $config, $secret ) {
    if ( empty( $config['token_enc'] ) ) {
        return '';
    }
    $raw = base64_decode( (string) $config['token_enc'] );
    if ( strlen( $raw ) < 17 ) {
        return '';
    }
    $iv    = substr( $raw, 0, 16 );
    $data  = substr( $raw, 16 );
    $key   = hash( 'sha256', 'telad-relay-key|' . $secret, true );
    $token = openssl_decrypt( $data, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
    return $token ? $token : '';
}

function telad_relay_verify_secret( $config ) {
    if ( empty( $config['secret_hash'] ) ) {
        return false;
    }
    $provided = isset( $_SERVER['HTTP_X_TELAD_SECRET'] ) ? trim( (string) $_SERVER['HTTP_X_TELAD_SECRET'] ) : '';
    if ( '' === $provided ) {
        return false;
    }
    return hash_equals( (string) $config['secret_hash'], hash( 'sha256', $provided ) );
}

/* ------------------------------------------------------------------
 * Logging
 * ------------------------------------------------------------------ */
function telad_relay_log( $line ) {
    $dir = telad_relay_storage_dir();
    if ( ! $dir ) {
        return;
    }
    $file = $dir . '/relay.log';
    if ( file_exists( $file ) && filesize( $file ) > 1048576 ) { // 1MB rotate
        @rename( $file, $dir . '/relay-old.log' );
    }
    @file_put_contents( $file, gmdate( 'Y-m-d H:i:s' ) . ' | ' . $line . "\n", FILE_APPEND | LOCK_EX );
}

/* ------------------------------------------------------------------
 * HTTP helpers
 * ------------------------------------------------------------------ */
function telad_relay_json( $data, $code = 200 ) {
    http_response_code( $code );
    header( 'Content-Type: application/json; charset=utf-8' );
    echo json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    exit;
}

function telad_relay_error( $code, $detail = '', $http = 200 ) {
    telad_relay_log( 'ERROR ' . $code . ( $detail ? ' | ' . $detail : '' ) );
    telad_relay_json( array(
        'ok'          => false,
        'relay_error' => true,
        'error'       => $code,
        'detail'      => (string) $detail,
    ), $http );
}

function telad_relay_has_curl() {
    return function_exists( 'curl_init' );
}

function esc_url_raw_relay( $url ) {
    $url = trim( (string) $url );
    return preg_replace( '/[\x00-\x20\x7F]/', '', $url );
}

function telad_relay_client_ip() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return preg_replace( '/[^0-9a-fA-F:.]/', '', (string) $ip );
}

/* ------------------------------------------------------------------
 * Telegram Ads API proxy
 * ------------------------------------------------------------------ */
function telad_relay_call_telegram( $method, $params, $token, $idempotency_key = '' ) {
    $method_lower = strtolower( $method );
    foreach ( telad_relay_allowed_methods() as $allowed ) {
        if ( strtolower( $allowed ) === $method_lower ) {
            $method = $allowed;
            break;
        }
    }

    $headers = array(
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json; charset=utf-8',
        'Accept: application/json',
    );
    if ( $idempotency_key ) {
        $headers[] = 'Idempotency-Key: ' . substr( preg_replace( '/[^a-zA-Z0-9\-_]/', '', (string) $idempotency_key ), 0, 128 );
    }

    $ch = curl_init( TELAD_TG_BASE . $method );
    curl_setopt_array( $ch, array(
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode( empty( $params ) ? new stdClass() : $params, JSON_UNESCAPED_UNICODE ),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 45,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => true,
    ) );
    $body = curl_exec( $ch );
    $err  = curl_error( $ch );
    $code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
    curl_close( $ch );

    if ( false === $body ) {
        telad_relay_log( 'CURL FAIL ' . $method . ' | ' . $err );
        telad_relay_json( array(
            'ok'          => false,
            'relay_error' => true,
            'error'       => 'RELAY_NO_CONNECTION',
            'detail'      => $err,
        ) );
    }

    $json = json_decode( $body, true );
    if ( ! is_array( $json ) ) {
        telad_relay_log( 'BAD JSON ' . $method . ' | HTTP ' . $code );
        telad_relay_json( array(
            'ok'          => false,
            'relay_error' => true,
            'error'       => 'RELAY_BAD_TELEGRAM_RESPONSE',
            'detail'      => 'HTTP ' . $code,
        ) );
    }

    telad_relay_log( $method . ' | ok=' . ( ! empty( $json['ok'] ) ? 'true' : 'false' ) . ( empty( $json['ok'] ) && isset( $json['error'] ) ? ' | ' . $json['error'] : '' ) );
    telad_relay_json( $json );
}

/* ------------------------------------------------------------------
 * Bot API (official TelAd Telegram bot) helpers
 * ------------------------------------------------------------------ */
function telad_relay_allowed_bot_methods() {
    return array(
        'getMe', 'getWebhookInfo', 'setWebhook', 'deleteWebhook', 'setMyCommands', 'getMyCommands',
        'setMyDescription', 'setChatMenuButton', 'getChatMenuButton',
        'sendMessage', 'editMessageText', 'answerCallbackQuery', 'deleteMessage',
        'getChat', 'getChatMember', 'getChatMemberCount', 'getUserProfilePhotos', 'getFile',
        'sendChatAction', 'setMyShortDescription',
    );
}

/** Merge extra keys into the config file without losing the encrypted tokens. */
function telad_relay_patch_config( $patch ) {
    $config = telad_relay_load_config();
    if ( ! is_array( $patch ) || ! $config ) {
        return false;
    }
    $config = array_merge( $config, $patch );
    $path   = telad_relay_config_path();
    if ( ! $path ) {
        return false;
    }
    $php = "<?php\n// TelAd Relay private config — DO NOT expose this file.\nreturn " . var_export( $config, true ) . ";\n";
    return false !== @file_put_contents( $path, $php, LOCK_EX );
}

function telad_relay_encrypt( $value, $secret ) {
    $key    = hash( 'sha256', 'telad-relay-key|' . $secret, true );
    $iv     = random_bytes( 16 );
    $cipher = openssl_encrypt( $value, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
    return $cipher ? base64_encode( $iv . $cipher ) : '';
}

function telad_relay_decrypt( $blob, $secret ) {
    $raw = base64_decode( (string) $blob );
    if ( strlen( $raw ) < 17 ) {
        return '';
    }
    $key  = hash( 'sha256', 'telad-relay-key|' . $secret, true );
    $out  = openssl_decrypt( substr( $raw, 16 ), 'AES-256-CBC', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
    return $out ? $out : '';
}

/** POST JSON to https://api.telegram.org/bot<token>/<method>. Returns decoded array or false. */
function telad_relay_call_bot( $method, $params, $token, $timeout = 30 ) {
    $ch = curl_init( TELAD_BOT_BASE . $token . '/' . $method );
    curl_setopt_array( $ch, array(
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode( empty( $params ) ? new stdClass() : $params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
        CURLOPT_HTTPHEADER     => array( 'Content-Type: application/json; charset=utf-8', 'Accept: application/json' ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => true,
    ) );
    $body = curl_exec( $ch );
    $err  = curl_error( $ch );
    curl_close( $ch );
    if ( false === $body ) {
        telad_relay_log( 'BOT CURL FAIL ' . $method . ' | ' . $err );
        return false;
    }
    $json = json_decode( $body, true );
    return is_array( $json ) ? $json : false;
}

function telad_relay_upload_telegram( $method, $token, $file ) {
    if ( empty( $file ) || ! is_array( $file ) || ! isset( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
        telad_relay_error( 'RELAY_UPLOAD_FAILED', 'فایل دریافتی نامعتبر است.' );
    }
    if ( ! empty( $file['error'] ) ) {
        telad_relay_error( 'RELAY_UPLOAD_FAILED', 'کد خطای آپلود: ' . (int) $file['error'] );
    }

    $headers = array(
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
    );
    $idem = isset( $_POST['idempotency_key'] ) ? preg_replace( '/[^a-zA-Z0-9\-_]/', '', (string) $_POST['idempotency_key'] ) : '';
    if ( $idem ) {
        $headers[] = 'Idempotency-Key: ' . substr( $idem, 0, 128 );
    }

    $mime = 'application/octet-stream';
    if ( class_exists( 'finfo' ) ) {
        $fi   = new finfo( FILEINFO_MIME_TYPE );
        $mime = $fi->file( $file['tmp_name'] ) ?: $mime;
    }

    $ch = curl_init( TELAD_TG_BASE . $method );
    curl_setopt_array( $ch, array(
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => array( 'file' => new CURLFile( $file['tmp_name'], $mime, $file['name'] ) ),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => true,
    ) );
    $body = curl_exec( $ch );
    $err  = curl_error( $ch );
    curl_close( $ch );

    if ( false === $body ) {
        telad_relay_log( 'UPLOAD CURL FAIL ' . $method . ' | ' . $err );
        telad_relay_error( 'RELAY_NO_CONNECTION', $err );
    }
    $json = json_decode( $body, true );
    if ( ! is_array( $json ) ) {
        telad_relay_error( 'RELAY_UPLOAD_FAILED', 'پاسخ نامعتبر از تلگرام.' );
    }
    telad_relay_log( 'UPLOAD ' . $method . ' | ok=' . ( ! empty( $json['ok'] ) ? 'true' : 'false' ) );
    telad_relay_json( $json );
}

/* ------------------------------------------------------------------
 * Setup page (HTML) — shown only when relay is NOT configured yet.
 * ------------------------------------------------------------------ */
function telad_relay_render_setup( $message = '', $is_error = false ) {
    header( 'Content-Type: text/html; charset=utf-8' );
    $msg_html = $message ? '<div style="padding:12px 14px;border-radius:10px;margin-bottom:16px;font-size:14px;' . ( $is_error ? 'background:#fef2f2;border:1px solid #fecaca;color:#991b1b;' : 'background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;' ) . '">' . htmlspecialchars( $message, ENT_QUOTES, 'UTF-8' ) . '</div>' : '';
    $csrf = bin2hex( random_bytes( 16 ) );
    @session_start();
    $_SESSION['telad_relay_csrf'] = $csrf;
    ?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>TelAd Relay — راه‌اندازی پل ارتباطی تل‌اد</title>
<style>
body{font-family:Vazirmatn,Tahoma,sans-serif;background:#f1f5f9;margin:0;padding:32px 14px;color:#0f172a}
.box{max-width:520px;margin:0 auto;background:#fff;border-radius:18px;box-shadow:0 10px 40px rgba(15,23,42,.08);padding:28px}
h1{font-size:20px;margin:0 0 6px}p.sub{color:#64748b;font-size:13px;margin:0 0 20px;line-height:1.9}
label{display:block;font-size:13px;font-weight:700;margin:14px 0 6px}
input{width:100%;box-sizing:border-box;padding:12px 14px;border:1.5px solid #cbd5e1;border-radius:10px;font-family:inherit;font-size:14px;direction:ltr;text-align:left}
button{margin-top:20px;width:100%;padding:13px;border:0;border-radius:10px;background:#229ed9;color:#fff;font-family:inherit;font-size:15px;font-weight:700;cursor:pointer}
ol{color:#475569;font-size:13px;line-height:2.2;padding-right:18px}
code{background:#f1f5f9;padding:2px 6px;border-radius:6px;direction:ltr;display:inline-block}
</style>
</head>
<body>
<div class="box">
    <h1>⚡ راه‌اندازی TelAd Relay</h1>
    <p class="sub">پل امن بین سایت وردپرس تل‌اد (هاست ایران) و API رسمی تلگرام ادز. توکن تلگرام با AES-256 رمزنگاری و در مسیری خارج از دسترس عمومی ذخیره می‌شود.</p>
    <?php echo $msg_html; ?>
    <form method="post" action="">
        <input type="hidden" name="telad_relay_setup" value="1">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars( $csrf, ENT_QUOTES ); ?>">
        <label>کلید امنیتی (Secret) — همان مقدار در پنل وردپرس</label>
        <input type="text" name="secret" value="telad_sec_<?php echo htmlspecialchars( bin2hex( random_bytes( 16 ) ) ); ?>" required minlength="16">
        <label>توکن API تلگرام ادز (ads.telegram.org/account/api)</label>
        <input type="password" name="token" placeholder="tgads_..." required autocomplete="off">
        <button type="submit">ذخیره و فعال‌سازی Relay</button>
    </form>
    <ol>
        <li>این کلید امنیتی را کپی کرده و در وردپرس وارد کنید.</li>
        <li>در وردپرس: تل‌اد ← API تلگرام ادز ← پل سرور خارج.</li>
        <li>آدرس همین صفحه را به‌عنوان «آدرس Relay» وارد کنید.</li>
        <li>روی «تست اتصال زنده» بزنید.</li>
    </ol>
</div>
</body>
</html>
    <?php
    exit;
}

/* ==================================================================
 * MAIN ROUTER
 * ================================================================== */

if ( ! telad_relay_has_curl() ) {
    telad_relay_json( array( 'ok' => false, 'relay_error' => true, 'error' => 'RELAY_NO_CURL', 'detail' => 'افزونه cURL در PHP فعال نیست.' ), 500 );
}

$method_http = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// 1) Simple browser health check (no data exposed).
if ( 'GET' === $method_http ) {
    $cfg = telad_relay_load_config();
    if ( empty( $cfg ) ) {
        telad_relay_render_setup();
    }
    header( 'Content-Type: application/json; charset=utf-8' );
    echo json_encode( array( 'ok' => true, 'relay' => true, 'name' => 'TelAd Relay', 'version' => TELAD_RELAY_VERSION, 'configured' => true ), JSON_UNESCAPED_UNICODE );
    exit;
}

if ( 'POST' !== $method_http ) {
    telad_relay_error( 'RELAY_INVALID_ACTION', 'Only POST is supported.' );
}

$config = telad_relay_load_config();

// 1.5) Incoming Telegram bot webhook (pushed by Telegram itself).
$tg_secret_header = (string) ( $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '' );
if ( $tg_secret_header && ! empty( $config['webhook_secret'] ) && hash_equals( (string) $config['webhook_secret'], $tg_secret_header ) ) {
    $raw_update = file_get_contents( 'php://input' );
    $target     = (string) ( $config['webhook_url'] ?? '' );
    if ( $target && telad_relay_has_curl() ) {
        $ch = curl_init( $target );
        curl_setopt_array( $ch, array(
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $raw_update,
            CURLOPT_HTTPHEADER     => array(
                'Content-Type: application/json; charset=utf-8',
                'X-TelAd-Webhook-Key: ' . (string) $config['webhook_secret'],
            ),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
        ) );
        $fw   = curl_exec( $ch );
        $code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
        curl_close( $ch );
        telad_relay_log( 'BOT WEBHOOK forwarded to site | HTTP ' . $code . ( false === $fw ? ' | forward failed' : '' ) );
    } else {
        telad_relay_log( 'BOT WEBHOOK received but webhook_url is empty' );
    }
    header( 'Content-Type: application/json; charset=utf-8' );
    echo '{"ok":true}';
    exit;
}

// 2) First-time setup form (HTML POST) — only when not configured.
if ( ! empty( $_POST['telad_relay_setup'] ) ) {
    if ( ! empty( $config ) ) {
        telad_relay_render_setup( 'این Relay قبلاً پیکربندی شده است.', true );
    }
    @session_start();
    if ( empty( $_SESSION['telad_relay_csrf'] ) || ! hash_equals( (string) $_SESSION['telad_relay_csrf'], (string) ( $_POST['csrf'] ?? '' ) ) ) {
        telad_relay_render_setup( 'نشست نامعتبر است؛ لطفاً صفحه را رفرش کنید.', true );
    }
    $secret = trim( (string) ( $_POST['secret'] ?? '' ) );
    $token  = trim( (string) ( $_POST['token'] ?? '' ) );
    if ( strlen( $secret ) < 16 || strlen( $token ) < 8 ) {
        telad_relay_render_setup( 'کلید امنیتی باید حداقل ۱۶ کاراکتر و توکن معتبر باشد.', true );
    }
    if ( ! telad_relay_save_config( $secret, $token ) ) {
        telad_relay_render_setup( 'امکان نوشتن فایل پیکربندی وجود ندارد. دسترسی نوشتن (755) پوشه را بررسی کنید.', true );
    }
    telad_relay_log( 'SETUP completed from ' . telad_relay_client_ip() );
    telad_relay_render_setup( 'Relay با موفقیت فعال شد! حالا آدرس این فایل را در پنل وردپرس وارد کنید.', false );
}

// 3) JSON / multipart API requests from WordPress.
$raw  = file_get_contents( 'php://input' );
$body = json_decode( (string) $raw, true );

// Allow `setup` action over JSON only when not configured yet.
if ( empty( $config ) ) {
    if ( is_array( $body ) && ( $body['action'] ?? '' ) === 'setup' ) {
        $secret = trim( (string) ( $body['secret'] ?? '' ) );
        $token  = trim( (string) ( $body['token'] ?? '' ) );
        if ( strlen( $secret ) < 16 || strlen( $token ) < 8 ) {
            telad_relay_error( 'RELAY_SETUP_INVALID', 'Secret must be >=16 chars and token >=8 chars.' );
        }
        if ( ! telad_relay_save_config( $secret, $token ) ) {
            telad_relay_error( 'RELAY_SETUP_WRITE_FAILED', 'Cannot write config file.' );
        }
        telad_relay_log( 'SETUP completed (JSON) from ' . telad_relay_client_ip() );
        telad_relay_json( array( 'ok' => true, 'configured' => true, 'message' => 'Relay configured.' ) );
    }
    telad_relay_error( 'RELAY_NOT_CONFIGURED', 'Relay is not configured yet. Open it in a browser to run setup.' );
}

if ( ! telad_relay_verify_secret( $config ) ) {
    telad_relay_error( 'RELAY_SECRET_INVALID', 'Invalid X-TelAd-Secret from ' . telad_relay_client_ip() );
}

$provided_secret = trim( (string) ( $_SERVER['HTTP_X_TELAD_SECRET'] ?? '' ) );
$token           = telad_relay_decrypt_token( $config, $provided_secret );

$action = '';
if ( is_array( $body ) && ! empty( $body['action'] ) ) {
    $action = (string) $body['action'];
} elseif ( ! empty( $_POST['action'] ) ) {
    $action = (string) $_POST['action'];
}

switch ( $action ) {
    case 'ping':
        $resp = array(
            'ok'                => true,
            'relay'             => true,
            'name'              => 'TelAd Relay',
            'version'           => TELAD_RELAY_VERSION,
            'php_version'       => PHP_VERSION,
            'curl'              => true,
            'openssl'           => function_exists( 'openssl_encrypt' ),
            'configured'        => true,
            'token_configured'  => ! empty( $token ),
            'server_time'       => gmdate( 'c' ),
            'latency_test'      => microtime( true ),
        );

        if ( ! empty( $token ) ) {
            // Verify Telegram connectivity by fetching the current account.
            $headers = array(
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
                'Accept: application/json',
            );
            $ch = curl_init( TELAD_TG_BASE . 'getCurrentAccount' );
            curl_setopt_array( $ch, array(
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => '{}',
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
            ) );
            $tg   = curl_exec( $ch );
            $err  = curl_error( $ch );
            curl_close( $ch );
            $json = json_decode( (string) $tg, true );

            if ( false === $tg ) {
                $resp['telegram_ok']      = false;
                $resp['telegram_error']   = 'اتصال Relay به تلگرام برقرار نشد: ' . $err;
            } elseif ( ! is_array( $json ) ) {
                $resp['telegram_ok']    = false;
                $resp['telegram_error'] = 'پاسخ نامعتبر از تلگرام.';
            } elseif ( empty( $json['ok'] ) ) {
                $resp['telegram_ok']    = false;
                $resp['telegram_error'] = 'توکن تلگرام نامعتبر است: ' . ( $json['error'] ?? 'UNKNOWN' );
            } else {
                $acc = $json['result'] ?? array();
                $resp['telegram_ok'] = true;
                $resp['telegram']    = array(
                    'account_id'       => $acc['account_id'] ?? '',
                    'title'            => $acc['title'] ?? '',
                    'currency'         => $acc['currency'] ?? 'TON',
                    'spent_budget'     => $acc['spent_budget'] ?? 0,
                    'remaining_budget' => $acc['remaining_budget'] ?? 0,
                    'ads_budget'       => $acc['ads_budget'] ?? 0,
                );
            }
        }
        telad_relay_json( $resp );
        break;

    case 'api':
        $tg_method = (string) ( $body['method'] ?? '' );
        if ( ! in_array( $tg_method, telad_relay_allowed_methods(), true ) ) {
            telad_relay_error( 'RELAY_METHOD_NOT_ALLOWED', $tg_method );
        }
        if ( in_array( $tg_method, telad_relay_upload_methods(), true ) ) {
            telad_relay_error( 'RELAY_METHOD_NOT_ALLOWED', 'Use multipart upload action for ' . $tg_method );
        }
        if ( empty( $token ) ) {
            telad_relay_error( 'RELAY_TOKEN_MISSING' );
        }
        $params = isset( $body['params'] ) && is_array( $body['params'] ) ? $body['params'] : array();
        $idem   = (string) ( $body['idempotency_key'] ?? '' );
        telad_relay_call_telegram( $tg_method, $params, $token, $idem );
        break;

    case 'upload':
        $tg_method = (string) ( $_POST['method'] ?? '' );
        if ( ! in_array( $tg_method, telad_relay_upload_methods(), true ) ) {
            telad_relay_error( 'RELAY_METHOD_NOT_ALLOWED', $tg_method );
        }
        if ( empty( $token ) ) {
            telad_relay_error( 'RELAY_TOKEN_MISSING' );
        }
        telad_relay_upload_telegram( $tg_method, $token, $_FILES['file'] ?? null );
        break;

    case 'update_token':
        $new_token = trim( (string) ( $body['token'] ?? '' ) );
        if ( strlen( $new_token ) < 8 ) {
            telad_relay_error( 'RELAY_TOKEN_INVALID' );
        }
        $bot_backup = array_intersect_key( $config, array_flip( array( 'bot_token_enc', 'webhook_url', 'webhook_secret', 'bot_updated_at' ) ) );
        if ( ! telad_relay_save_config( $provided_secret, $new_token ) ) {
            telad_relay_error( 'RELAY_SETUP_WRITE_FAILED' );
        }
        if ( $bot_backup ) {
            telad_relay_patch_config( $bot_backup );
        }
        telad_relay_log( 'TOKEN updated from ' . telad_relay_client_ip() );
        telad_relay_json( array( 'ok' => true, 'message' => 'Token updated.' ) );
        break;

    case 'set_bot':
        $bot_token   = trim( (string) ( $body['token'] ?? '' ) );
        $webhook_url = esc_url_raw_relay( (string) ( $body['webhook_url'] ?? '' ) );
        $bot_secret  = (string) ( $body['secret'] ?? '' );
        $commands    = isset( $body['commands'] ) && is_array( $body['commands'] ) ? $body['commands'] : array();

        if ( ! preg_match( '/^\d{6,14}:[A-Za-z0-9_-]{30,40}$/', $bot_token ) ) {
            telad_relay_error( 'RELAY_BOT_TOKEN_INVALID', 'Bot token format is invalid.' );
        }
        if ( ! preg_match( '#^https://#i', $webhook_url ) || strlen( $bot_secret ) < 16 ) {
            telad_relay_error( 'RELAY_BOT_WEBHOOK_INVALID', 'Webhook URL must be https and secret >= 16 chars.' );
        }
        if ( ! telad_relay_has_curl() ) {
            telad_relay_error( 'RELAY_NO_CURL' );
        }

        $me = telad_relay_call_bot( 'getMe', array(), $bot_token );
        if ( ! $me || empty( $me['ok'] ) ) {
            telad_relay_error( 'RELAY_BOT_TOKEN_INVALID', $me ? (string) ( $me['description'] ?? '' ) : 'getMe failed' );
        }

        $enc = telad_relay_encrypt( $bot_token, $provided_secret );
        if ( ! $enc || ! telad_relay_patch_config( array( 'bot_token_enc' => $enc, 'webhook_url' => $webhook_url, 'webhook_secret' => $bot_secret, 'bot_updated_at' => gmdate( 'c' ) ) ) ) {
            telad_relay_error( 'RELAY_SETUP_WRITE_FAILED' );
        }

        $wh = telad_relay_call_bot( 'setWebhook', array(
            'url'                   => $webhook_url,
            'secret_token'          => $bot_secret,
            'allowed_updates'       => array( 'message', 'callback_query' ),
            'drop_pending_updates'  => true,
            'max_connections'       => 40,
        ), $bot_token );
        if ( ! $wh || empty( $wh['ok'] ) ) {
            telad_relay_error( 'RELAY_BOT_WEBHOOK_FAILED', $wh ? (string) ( $wh['description'] ?? '' ) : 'setWebhook failed' );
        }
        if ( $commands ) {
            telad_relay_call_bot( 'setMyCommands', array( 'commands' => $commands ), $bot_token, 15 );
        }
        telad_relay_log( 'BOT configured: @' . ( $me['result']['username'] ?? '?' ) );
        telad_relay_json( array( 'ok' => true, 'me' => $me['result'] ?? array(), 'webhook' => array( 'url' => $webhook_url ) ) );
        break;

    case 'bot':
        $bot_method = (string) ( $body['method'] ?? '' );
        if ( ! in_array( $bot_method, telad_relay_allowed_bot_methods(), true ) ) {
            telad_relay_error( 'RELAY_METHOD_NOT_ALLOWED', $bot_method );
        }
        $bot_token = telad_relay_decrypt( (string) ( $config['bot_token_enc'] ?? '' ), $provided_secret );
        if ( empty( $bot_token ) ) {
            telad_relay_error( 'RELAY_BOT_TOKEN_MISSING', 'Bot token is not configured on this relay yet.' );
        }
        $bot_params = isset( $body['params'] ) && is_array( $body['params'] ) ? $body['params'] : array();
        $res        = telad_relay_call_bot( $bot_method, $bot_params, $bot_token );
        if ( false === $res ) {
            telad_relay_json( array( 'ok' => false, 'relay_error' => true, 'error' => 'RELAY_NO_CONNECTION', 'detail' => 'api.telegram.org unreachable' ) );
        }
        telad_relay_log( 'BOT ' . $bot_method . ' | ok=' . ( ! empty( $res['ok'] ) ? 'true' : 'false' ) );
        telad_relay_json( $res );
        break;

    case 'logs':
        $dir  = telad_relay_storage_dir();
        $file = $dir ? $dir . '/relay.log' : '';
        $text = ( $file && file_exists( $file ) ) ? (string) file_get_contents( $file ) : '';
        $lines = array_slice( array_filter( explode( "\n", $text ) ), -200 );
        telad_relay_json( array( 'ok' => true, 'logs' => implode( "\n", $lines ) ) );
        break;

    case 'clear_logs':
        $dir = telad_relay_storage_dir();
        if ( $dir && file_exists( $dir . '/relay.log' ) ) {
            @unlink( $dir . '/relay.log' );
        }
        telad_relay_json( array( 'ok' => true ) );
        break;

    default:
        telad_relay_error( 'RELAY_INVALID_ACTION', $action );
}
