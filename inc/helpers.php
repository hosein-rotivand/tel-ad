<?php
/**
 * TelAd Helper Functions (Jalali Date, Persian Formatting, Policy Checker, Settings)
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Convert English digits to Persian digits.
 */
function telad_fa_digits( $str ) {
    $en = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
    $fa = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
    return str_replace( $en, $fa, (string) $str );
}

/**
 * Format Toman integer cleanly with Persian digits.
 */
function telad_format_toman( $amount, $with_unit = true ) {
    $formatted = telad_fa_digits( number_format( (int) $amount ) );
    return $with_unit ? $formatted . ' تومان' : $formatted;
}

/**
 * Pure-PHP Gregorian to Jalali (Shamsi) conversion.
 */
function telad_gregorian_to_jalali( $gy, $gm, $gd ) {
    $g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
    $gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
    $days  = 355666 + ( 365 * $gy ) + (int) ( ( $gy2 + 3 ) / 4 ) - (int) ( ( $gy2 + 99 ) / 100 ) + (int) ( ( $gy2 + 399 ) / 400 ) + $gd + $g_d_m[ $gm - 1 ];
    $jy    = -1595 + ( 33 * (int) ( $days / 12053 ) );
    $days %= 12053;
    $jy   += 4 * (int) ( $days / 1461 );
    $days %= 1461;
    if ( $days > 365 ) {
        $jy   += (int) ( ( $days - 1 ) / 365 );
        $days  = ( $days - 1 ) % 365;
    }
    if ( $days < 186 ) {
        $jm = 1 + (int) ( $days / 31 );
        $jd = 1 + ( $days % 31 );
    } else {
        $jm = 7 + (int) ( ( $days - 186 ) / 30 );
        $jd = 1 + ( ( $days - 186 ) % 30 );
    }
    return array( $jy, $jm, $jd );
}

/**
 * Format timestamp / MySQL datetime to Persian Jalali date string.
 */
function telad_format_jalali( $datetime = null ) {
    $months = array(
        1  => 'فروردین',
        2  => 'اردیبهشت',
        3  => 'خرداد',
        4  => 'تیر',
        5  => 'مرداد',
        6  => 'شهریور',
        7  => 'مهر',
        8  => 'آبان',
        9  => 'آذر',
        10 => 'دی',
        11 => 'بهمن',
        12 => 'اسفند',
    );
    $ts = $datetime ? strtotime( $datetime ) : current_time( 'timestamp' );
    if ( ! $ts ) {
        $ts = time();
    }
    list( $jy, $jm, $jd ) = telad_gregorian_to_jalali( (int) gmdate( 'Y', $ts ), (int) gmdate( 'n', $ts ), (int) gmdate( 'j', $ts ) );
    $month_name = isset( $months[ $jm ] ) ? $months[ $jm ] : '';
    return telad_fa_digits( $jd . ' ' . $month_name . ' ' . $jy );
}

/**
 * Return today's formatted Jalali date string.
 */
function telad_today_jalali() {
    return telad_format_jalali( current_time( 'mysql' ) );
}

/**
 * Get Dashboard URL.
 */
function telad_get_dashboard_url() {
    $page_id = (int) get_option( 'telad_dashboard_page_id', 0 );
    if ( $page_id && get_post_status( $page_id ) === 'publish' ) {
        return get_permalink( $page_id );
    }
    return home_url( '/panel/' );
}

/**
 * Get Logo URL (Admin custom logo > WP custom logo > bundled TelAd logo-icon.png).
 */
function telad_get_logo_url() {
    $settings = telad_get_settings();
    if ( ! empty( $settings['custom_logo_url'] ) ) {
        return esc_url( $settings['custom_logo_url'] );
    }
    $custom_logo_id = get_theme_mod( 'custom_logo' );
    if ( $custom_logo_id ) {
        $src = wp_get_attachment_image_url( $custom_logo_id, 'full' );
        if ( $src ) {
            return esc_url( $src );
        }
    }
    return TELAD_URI . '/assets/images/logo-icon.png';
}

/**
 * Default Theme & SaaS Settings.
 */
function telad_default_settings() {
    return array(
        'brand_name'             => 'تل‌اد',
        'brand_badge'            => 'نسخه رسمی',
        'custom_logo_url'        => '',
        'allow_guest_demo'       => 1,
        'enable_mini_app'        => 1,
        'telegram_bot_username'  => '@telad_ir_bot',
        'support_telegram'       => '@telad_support',
        // Telegram Ads API & Treasury
        'tg_api_mode'            => 'demo', // demo | n8n | live
        'tg_api_token'           => '',
        'tg_account_currency'    => 'TON',
        // n8n Bridge (Iran Host -> Foreign n8n Server -> Telegram Ads API)
        'n8n_webhook_url'        => '',
        'n8n_secret_token'       => '',
        'n8n_sync_mode'          => 'sync', // sync | async
        'n8n_timeout'            => 25,
        'ton_usd_rate'           => 0.68,
        'usd_toman_rate'         => 294000,
        'fx_buffer_percent'      => 3,
        'auto_submit_to_tg'      => 1,
        'auto_refund_declined'   => 1,
        // Pricing & Limits
        'min_budget'             => 500000,
        'max_budget'             => 500000000,
        'vat_percent'            => 0,
        // Payment Gateways
        'pay_shetab_enabled'     => 1,
        'pay_shetab_gateway'     => 'zarinpal',
        'pay_shetab_merchant'    => '',
        'pay_shetab_sandbox'     => 1,
        'pay_iban_enabled'       => 1,
        'pay_iban_number'        => 'IR000000000000000000000000',
        'pay_iban_owner'         => 'مجموعه تبلیغاتی تل‌اد',
        'pay_crypto_enabled'     => 1,
        'pay_crypto_wallet'      => '',
        // AI System Prompts
        'ai_default_model_id'    => 'default-gpt4o-mini',
        'ai_prompt_ad_copy'      => "شما متخصص حرفه‌ای تبلیغات رسمی تلگرام (Telegram Ads) هستید. برای کانال یا ربات داده‌شده، دقیقاً ۳ متن تبلیغاتی فارسی کوتاه، جذاب و ۱۰۰٪ سازگار با قوانین تلگرام بنویسید.\nقوانین سخت‌گیرانه:\n- هر متن حداکثر ۱۵۵ کاراکتر (با احتساب فاصله) باشد.\n- بدون خط جدید (Enter)، بدون بولت‌پوینت، بدون کلمات فریبنده و بدون لینک کوتاه‌کننده.\n- خروجی را فقط به صورت آرایه JSON با کلیدهای text و score (عدد بین ۹۰ تا ۹۹) برگردانید.",
        'ai_prompt_campaign_name'=> "شما متخصص برندینگ و کمپین‌های دیجیتال فارسی هستید. بر اساس آیدی و موضوع کانال یا ربات، ۵ نام کوتاه، حرفه‌ای و جذاب برای کمپین یا تیتر تبلیغاتی به زبان فارسی پیشنهاد دهید. خروجی را به صورت آرایه JSON از رشته‌ها برگردانید.",
        'ai_prompt_moderation'   => "شما ناظر قوانین Telegram Ads هستید. متن تبلیغ فارسی کاربر را از نظر طول (حداکثر ۱۶۰ کاراکتر)، نبود خط اضافه، نبود حوزه‌های ممنوعه (شرط‌بندی، وعده مالی دروغین، کلاهبرداری) و همخوانی زبان بررسی کنید و نسخه اصلاح‌شده پیشنهاد دهید.",
    );
}

/**
 * Retrieve merged theme settings.
 */
function telad_get_settings() {
    $saved = get_option( 'telad_settings', array() );
    if ( ! is_array( $saved ) ) {
        $saved = array();
    }
    return wp_parse_args( $saved, telad_default_settings() );
}

/**
 * Default Speed / CPM Plans.
 */
function telad_default_speed_plans() {
    return array(
        array(
            'slug'           => 'normal',
            'name'           => 'نرمال',
            'price_per_10k'  => 400000,
            'cpm_ton'        => 0.12,
            'priority_label' => 'متوسط',
            'subtitle'       => '۴۰۰ هزار تومان / ۱۰ هزار بازدید',
            'start_time'     => 'کمتر از ۳۰ دقیقه',
            'recommended'    => 0,
        ),
        array(
            'slug'           => 'fast',
            'name'           => 'سریع',
            'price_per_10k'  => 800000,
            'cpm_ton'        => 0.24,
            'priority_label' => 'بالا (پیشنهادی)',
            'subtitle'       => '۸۰۰ هزار تومان / ۱۰ هزار بازدید',
            'start_time'     => 'کمتر از ۱۵ دقیقه',
            'recommended'    => 1,
        ),
        array(
            'slug'           => 'instant',
            'name'           => 'فوری',
            'price_per_10k'  => 1200000,
            'cpm_ton'        => 0.36,
            'priority_label' => 'حداکثری',
            'subtitle'       => '۱.۲ میلیون تومان / اولویت حداکثری',
            'start_time'     => 'فوری (اولویت صف)',
            'recommended'    => 0,
        ),
    );
}

/**
 * Get Speed Plans.
 */
function telad_get_speed_plans() {
    $plans = get_option( 'telad_speed_plans', array() );
    if ( empty( $plans ) || ! is_array( $plans ) ) {
        return telad_default_speed_plans();
    }
    return array_values( $plans );
}

/**
 * Find single speed plan by slug.
 */
function telad_get_plan_by_slug( $slug ) {
    foreach ( telad_get_speed_plans() as $plan ) {
        if ( isset( $plan['slug'] ) && $plan['slug'] === $slug ) {
            return $plan;
        }
    }
    $plans = telad_get_speed_plans();
    return $plans[0];
}

/**
 * Default Custom AI Models Registry.
 */
function telad_default_ai_models() {
    return array(
        array(
            'id'          => 'default-gpt4o-mini',
            'label'       => 'GPT-4o Mini (پیشنهادی سریع)',
            'provider'    => 'OpenAI Compatible',
            'base_url'    => 'https://api.openai.com/v1',
            'model_id'    => 'gpt-4o-mini',
            'api_key'     => '',
            'temperature' => 0.7,
            'max_tokens'  => 700,
            'enabled'     => 1,
            'use_for'     => array( 'ad_copy', 'campaign_name', 'moderation' ),
        ),
        array(
            'id'          => 'custom-avalai-gemini',
            'label'       => 'AvalAI / OpenRouter (مدل سفارشی)',
            'provider'    => 'Custom Endpoint',
            'base_url'    => 'https://api.avalai.ir/v1',
            'model_id'    => 'gemini-2.5-flash',
            'api_key'     => '',
            'temperature' => 0.65,
            'max_tokens'  => 800,
            'enabled'     => 0,
            'use_for'     => array( 'ad_copy', 'campaign_name', 'moderation' ),
        ),
    );
}

/**
 * Retrieve all configured custom AI models.
 */
function telad_get_ai_models() {
    $models = get_option( 'telad_ai_models', array() );
    if ( empty( $models ) || ! is_array( $models ) ) {
        return telad_default_ai_models();
    }
    return array_values( $models );
}

/**
 * Retrieve active/enabled custom AI models.
 */
function telad_get_active_ai_models() {
    return array_values( array_filter( telad_get_ai_models(), function ( $m ) {
        return ! empty( $m['enabled'] );
    } ) );
}

/**
 * Retrieve the default active AI model (or specific model by ID).
 */
function telad_get_ai_model_by_id( $model_id = '' ) {
    $settings = telad_get_settings();
    $models   = telad_get_ai_models();
    $target   = $model_id ? $model_id : ( $settings['ai_default_model_id'] ?? '' );

    foreach ( $models as $m ) {
        if ( ! empty( $m['id'] ) && $m['id'] === $target && ! empty( $m['enabled'] ) ) {
            return $m;
        }
    }
    foreach ( $models as $m ) {
        if ( ! empty( $m['enabled'] ) ) {
            return $m;
        }
    }
    return ! empty( $models[0] ) ? $models[0] : null;
}

/**
 * Get enabled payment methods for frontend display.
 */
function telad_get_enabled_payment_methods() {
    $s = telad_get_settings();
    $methods = array();

    if ( ! empty( $s['pay_shetab_enabled'] ) ) {
        $methods[] = array(
            'id'          => 'shetab',
            'label'       => 'درگاه پرداخت ریالی (شتاب)',
            'badge'       => 'پیشنهادی',
            'description' => ! empty( $s['pay_shetab_sandbox'] ) ? 'حالت تست/شارژ آنی فعال است' : 'پرداخت آنلاین با کلیه کارت‌های عضو شتاب',
        );
    }
    if ( ! empty( $s['pay_iban_enabled'] ) ) {
        $methods[] = array(
            'id'          => 'iban',
            'label'       => 'واریز شناسه‌دار بانکی',
            'badge'       => '',
            'description' => 'شبا: ' . ( $s['pay_iban_number'] ?? '' ) . ' — ' . ( $s['pay_iban_owner'] ?? '' ),
        );
    }
    if ( ! empty( $s['pay_crypto_enabled'] ) ) {
        $methods[] = array(
            'id'          => 'crypto',
            'label'       => 'پرداخت با تتر (USDT) / تون',
            'badge'       => '',
            'description' => ! empty( $s['pay_crypto_wallet'] ) ? 'آدرس کیف‌پول: ' . $s['pay_crypto_wallet'] : 'تسویه آنی با رمزارز TON یا USDT (شبکه TON/TRC20)',
        );
    }

    return $methods;
}

/**
 * Validate Telegram Ad copy against official Telegram Ads rules.
 */
function telad_validate_ad_copy( $text ) {
    $text    = trim( (string) $text );
    $length  = mb_strlen( $text, 'UTF-8' );
    $has_nl  = ( strpos( $text, "\n" ) !== false || strpos( $text, "\r" ) !== false );
    $has_fa  = (bool) preg_match( '/[\x{0600}-\x{06FF}]/u', $text );
    $banned  = preg_match( '/(bit\.ly|tinyurl\.com|b2n\.ir|yun\.ir|شرط\s*بندی|قمار|کازینو|سود\s*تضمینی\s*روزانه)/iu', $text );

    $checks = array(
        'length_ok'     => ( $length > 0 && $length <= 160 ),
        'no_linebreaks' => ! $has_nl,
        'language_ok'   => $has_fa,
        'policy_ok'     => ( ! $banned && $length <= 160 && ! $has_nl ),
        'length'        => $length,
    );

    $errors = array();
    if ( $length === 0 ) {
        $errors[] = 'متن تبلیغ نمی‌تواند خالی باشد.';
    } elseif ( $length > 160 ) {
        $errors[] = 'طول متن تبلیغ بیش از ۱۶۰ کاراکتر مجاز تلگرام است.';
    }
    if ( $has_nl ) {
        $errors[] = 'استفاده از خط جدید (Enter) در تبلیغات تلگرام مجاز نیست.';
    }
    if ( $banned ) {
        $errors[] = 'متن شامل لینک کوتاه‌کننده یا عبارات ممنوعه در قوانین تلگرام است.';
    }

    return array(
        'valid'  => empty( $errors ),
        'checks' => $checks,
        'errors' => $errors,
    );
}

/**
 * Generate RFC4122 UUID v4 (used for Telegram Ads API Idempotency-Key).
 */
function telad_uuid_v4() {
    $data = random_bytes( 16 );
    $data[6] = chr( ( ord( $data[6] ) & 0x0f ) | 0x40 );
    $data[8] = chr( ( ord( $data[8] ) & 0x3f ) | 0x80 );
    return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $data ), 4 ) );
}
