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
        'tg_api_mode'            => 'demo', // demo | relay | live
        'tg_api_token'           => '',
        'tg_account_currency'    => 'TON',
        // Foreign Relay Bridge (Iran Host -> Foreign PHP Relay -> Telegram Ads API)
        'relay_url'              => '',
        'relay_secret'           => '',
        'relay_timeout'          => 40,
        // Official TelAd Telegram bot (calls go through the relay)
        'bot_enabled'            => 0,
        'bot_username'           => '',
        'bot_token'              => '',
        'bot_notify_users'       => 1,
        'bot_notify_admins'      => 1,
        // Destination channel minimum subscribers (Telegram Ads rule)
        'min_channel_subs'       => 1000,
        'auto_sync_stats'        => 1,
        'sync_interval'          => 15,
        'ton_usd_rate'           => 0.68,
        'usd_toman_rate'         => 294000,
        'fx_buffer_percent'      => 3,
        'auto_submit_to_tg'      => 1,
        'auto_refund_declined'   => 1,
        // Pricing & Limits
        'min_budget'             => 500000,
        'max_budget'             => 500000000,
        'vat_percent'            => 0,
        // Rial Payment Gateway (only gateway + merchant ID)
        'pay_gateway_enabled'    => 1,
        'pay_gateway'            => 'zarinpal',
        'pay_merchant'           => '',
        // Crypto (TON/Gram & USDT) wallets — option is shown to users only when an address is entered
        'pay_crypto_enabled'          => 1,
        'pay_crypto_ton_address'      => '',
        'pay_crypto_usdt_trc20_address' => '',
        'pay_crypto_usdt_ton_address' => '',
        'usdt_usd_rate'          => 1.0,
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
    $settings = wp_parse_args( $saved, telad_default_settings() );

    // Backward compatibility: migrate legacy gateway/merchant settings.
    if ( empty( $settings['pay_merchant'] ) && ! empty( $saved['pay_shetab_merchant'] ) ) {
        $settings['pay_merchant'] = $saved['pay_shetab_merchant'];
    }
    if ( empty( $saved['pay_gateway'] ) && ! empty( $saved['pay_shetab_gateway'] ) ) {
        $settings['pay_gateway'] = $saved['pay_shetab_gateway'];
    }
    return $settings;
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
 * Supported Iranian Rial payment gateways.
 */
function telad_gateways() {
    return array(
        'zarinpal' => array( 'label' => 'زرین‌پال (ZarinPal)', 'placeholder' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx' ),
        'zibal'    => array( 'label' => 'زیبال (Zibal)', 'placeholder' => 'zibal' ),
        'idpay'    => array( 'label' => 'آیدی‌پی (IDPay)', 'placeholder' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx' ),
    );
}

/**
 * Supported crypto assets (Gram/TON & USDT networks).
 */
function telad_crypto_assets() {
    $s = telad_get_settings();
    return array(
        'TON' => array(
            'id'          => 'TON',
            'label'       => 'Gram (TON)',
            'network'     => 'TON',
            'method'      => 'crypto_ton',
            'address'     => trim( (string) ( $s['pay_crypto_ton_address'] ?? '' ) ),
            'usd_rate'    => max( 0.01, (float) ( $s['ton_usd_rate'] ?? 0.68 ) ),
            'precision'   => 4,
            'placeholder' => 'UQ... / EQ... / T...',
        ),
        'USDT_TRC20' => array(
            'id'          => 'USDT_TRC20',
            'label'       => 'USDT (شبکه TRC20)',
            'network'     => 'TRON (TRC20)',
            'method'      => 'crypto_usdt_trc20',
            'address'     => trim( (string) ( $s['pay_crypto_usdt_trc20_address'] ?? '' ) ),
            'usd_rate'    => max( 0.1, (float) ( $s['usdt_usd_rate'] ?? 1.0 ) ),
            'precision'   => 2,
            'placeholder' => 'T... (TRC20)',
        ),
        'USDT_TON' => array(
            'id'          => 'USDT_TON',
            'label'       => 'USDT (شبکه TON)',
            'network'     => 'TON (Jetton)',
            'method'      => 'crypto_usdt_ton',
            'address'     => trim( (string) ( $s['pay_crypto_usdt_ton_address'] ?? '' ) ),
            'usd_rate'    => max( 0.1, (float) ( $s['usdt_usd_rate'] ?? 1.0 ) ),
            'precision'   => 2,
            'placeholder' => 'UQ... / EQ...',
        ),
    );
}

/**
 * Convert Toman amount to crypto asset amount (uses FX safety buffer).
 */
function telad_toman_to_crypto( $toman, $asset_id ) {
    $s     = telad_get_settings();
    $asset = telad_crypto_assets();
    if ( empty( $asset[ $asset_id ] ) ) {
        return 0;
    }
    $usd_toman = max( 1000, (float) ( $s['usd_toman_rate'] ?? 294000 ) );
    $buffer    = 1 + ( max( 0, (float) ( $s['fx_buffer_percent'] ?? 3 ) ) / 100 );
    $rate      = $asset[ $asset_id ]['usd_rate'] * $usd_toman * $buffer;
    return round( ( (float) $toman ) / $rate, (int) $asset[ $asset_id ]['precision'] );
}

/**
 * Get enabled payment methods for frontend display (Rial gateway + crypto wallets that have an address).
 */
function telad_get_enabled_payment_methods() {
    $s       = telad_get_settings();
    $methods = array();

    if ( ! empty( $s['pay_gateway_enabled'] ) ) {
        $gws = telad_gateways();
        $gw  = $s['pay_gateway'] ?? 'zarinpal';
        $methods[] = array(
            'id'          => 'gateway',
            'label'       => 'پرداخت ریالی با درگاه ' . ( $gws[ $gw ]['label'] ?? 'بانکی' ),
            'badge'       => 'پیشنهادی',
            'description' => ! empty( $s['pay_merchant'] ) ? 'پرداخت امن آنلاین با کلیه کارت‌های عضو شتاب' : 'درگاه هنوز توسط مدیر تنظیم نشده است',
        );
    }

    if ( ! empty( $s['pay_crypto_enabled'] ) ) {
        foreach ( telad_crypto_assets() as $a ) {
            if ( empty( $a['address'] ) ) {
                continue;
            }
            $methods[] = array(
                'id'          => $a['method'],
                'label'       => 'پرداخت با ' . $a['label'],
                'badge'       => '',
                'description' => 'شبکه: ' . $a['network'] . ' — شارژ پس از تأیید تراکنش',
                'asset'       => $a['id'],
                'address'     => $a['address'],
                'network'     => $a['network'],
                'precision'   => $a['precision'],
            );
        }
    }

    return $methods;
}

/**
 * Telegram Ads placements (official Telegram Ads API values).
 */
function telad_placements() {
    return array(
        'channel_post'  => array( 'label' => 'پست کانال‌ها', 'short' => 'کانال', 'desc' => 'نمایش تبلیغ بین پست‌های کانال‌های تلگرام (پربازده‌ترین جایگاه)', 'target' => 'channels', 'icon' => '📢' ),
        'news_feed'     => array( 'label' => 'فید خبری تلگرام', 'short' => 'فید خبری', 'desc' => 'نمایش در فید اخبار و کانال‌های پیشنهادی کاربران بر اساس علایق', 'target' => 'users', 'icon' => '📰' ),
        'bot_banner'    => array( 'label' => 'بنر ربات‌ها', 'short' => 'ربات', 'desc' => 'نمایش بنر تبلیغاتی درون چت ربات‌های تلگرام', 'target' => 'bots', 'icon' => '🤖' ),
        'search_result' => array( 'label' => 'نتایج جستجو', 'short' => 'جستجو', 'desc' => 'نمایش با جستجوی کلمات کلیدی خاص در تلگرام', 'target' => 'search', 'icon' => '🔍' ),
        'video_banner'  => array( 'label' => 'بنر ویدیویی', 'short' => 'ویدیو', 'desc' => 'نمایش بنر در پخش‌کننده ویدیوی تلگرام', 'target' => 'users', 'icon' => '🎬' ),
    );
}

/**
 * Telegram Ads CTA button types (for external links).
 */
function telad_ad_buttons() {
    return array(
        'open'          => 'باز کردن (پیش‌فرض)',
        'subscribe'     => 'عضویت',
        'view'          => 'مشاهده',
        'read'          => 'خواندن',
        'learn_more'    => 'بیشتر بدانید',
        'download'      => 'دانلود',
        'sign_up'       => 'ثبت‌نام',
        'buy'           => 'خرید',
        'order'         => 'سفارش',
        'play'          => 'پخش',
        'try'           => 'امتحان کنید',
        'leave_request' => 'ارسال درخواست',
    );
}

/**
 * Campaign status labels (Persian).
 */
function telad_status_labels() {
    return array(
        'active'     => 'در حال اجرا',
        'in_review'  => 'در صف بررسی تلگرام',
        'paused'     => 'متوقف شده',
        'declined'   => 'رد شده',
        'completed'  => 'تکمیل شده',
    );
}

/**
 * Ticket status labels (Persian).
 */
function telad_ticket_status_labels() {
    return array(
        'open'     => 'باز',
        'answered' => 'پاسخ داده شده',
        'pending'  => 'در انتظار پاسخ مدیر',
        'closed'   => 'بسته شده',
    );
}

/**
 * Jalali (Shamsi) to Gregorian conversion.
 */
function telad_jalali_to_gregorian( $jy, $jm, $jd ) {
    $jy2   = (int) $jy;
    $jm    = (int) $jm;
    $jd    = (int) $jd;
    $jy2  += 1595;
    $days  = -355668 + ( 365 * $jy2 ) + ( (int) ( $jy2 / 33 ) ) * 8 + ( (int) ( ( $jy2 % 33 + 3 ) / 4 ) ) + $jd + ( ( $jm < 7 ) ? ( $jm - 1 ) * 31 : ( ( $jm - 7 ) * 30 + 186 ) );
    $gy    = 400 * ( (int) ( $days / 146097 ) );
    $days %= 146097;
    if ( $days > 36524 ) {
        $days--;
        $gy   += 100 * ( (int) ( $days / 36524 ) );
        $days %= 36524;
        if ( $days >= 365 ) {
            $days++;
        }
    }
    $gy   += 4 * ( (int) ( $days / 1461 ) );
    $days %= 1461;
    if ( $days > 365 ) {
        $gy  += (int) ( ( $days - 1 ) / 365 );
        $days = ( $days - 1 ) % 365;
    }
    $gd    = $days + 1;
    $sal_a = array( 0, 31, ( ( $gy % 4 === 0 && $gy % 100 !== 0 ) || ( $gy % 400 === 0 ) ) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );
    $gm    = 1;
    while ( $gm < 13 && $gd > $sal_a[ $gm ] ) {
        $gd -= $sal_a[ $gm ];
        $gm++;
    }
    return array( (int) $gy, (int) $gm, (int) $gd );
}

/**
 * Parse "1405/10/12" + hour/minute (Tehran time, UTC+03:30) to Unix timestamp. Returns 0 if invalid.
 */
function telad_parse_jalali_datetime( $jalali_date, $hour = 0, $minute = 0 ) {
    if ( empty( $jalali_date ) ) {
        return 0;
    }
    $jalali_date = str_replace( array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ), (string) $jalali_date );
    $parts = preg_split( '#[/\-]#', trim( $jalali_date ) );
    if ( count( $parts ) !== 3 ) {
        return 0;
    }
    list( $jy, $jm, $jd ) = array_map( 'intval', $parts );
    if ( $jy < 1390 || $jy > 1450 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31 ) {
        return 0;
    }
    list( $gy, $gm, $gd ) = telad_jalali_to_gregorian( $jy, $jm, $jd );
    $hour   = max( 0, min( 23, (int) $hour ) );
    $minute = max( 0, min( 59, (int) $minute ) );
    // Tehran is UTC+03:30 (no DST since 2022).
    return (int) ( gmmktime( $hour, $minute, 0, $gm, $gd, $gy ) - 12600 );
}

/**
 * Convert MySQL datetime (site timezone) to Jalali date + time (Tehran).
 */
function telad_format_jalali_datetime( $datetime ) {
    if ( empty( $datetime ) ) {
        return '';
    }
    $ts = strtotime( $datetime );
    if ( ! $ts ) {
        return '';
    }
    $ts = $ts + 12600; // convert site time (UTC+3:30 assumed) to Jalali safely
    list( $jy, $jm, $jd ) = telad_gregorian_to_jalali( (int) gmdate( 'Y', $ts ), (int) gmdate( 'n', $ts ), (int) gmdate( 'j', $ts ) );
    $months = array( '', 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند' );
    return telad_fa_digits( $jd . ' ' . $months[ $jm ] . ' ' . $jy . ' - ساعت ' . gmdate( 'H:i', $ts ) );
}

/**
 * Validate uploaded ad media (photo / video / website photo) per Telegram Ads API rules.
 */
function telad_validate_ad_media( $tmp_file, $kind ) {
    $max_map = array( 'photo' => 5 * 1024 * 1024, 'video' => 20 * 1024 * 1024, 'website_photo' => 1 * 1024 * 1024 );
    $max     = $max_map[ $kind ] ?? ( 5 * 1024 * 1024 );

    if ( ! is_file( $tmp_file ) ) {
        return array( 'ok' => false, 'error' => 'فایل آپلود شده پیدا نشد.' );
    }
    if ( filesize( $tmp_file ) > $max ) {
        return array( 'ok' => false, 'error' => 'حجم فایل بیش از حد مجاز (' . telad_fa_digits( round( $max / 1024 / 1024 ) ) . ' مگابایت) است.' );
    }

    if ( $kind === 'video' ) {
        return array( 'ok' => true, 'mime' => 'video/mp4' );
    }

    $info = @getimagesize( $tmp_file );
    if ( ! $info || ! in_array( $info[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG ), true ) ) {
        return array( 'ok' => false, 'error' => 'تصویر باید در قالب JPEG یا PNG باشد.' );
    }

    $w = (int) $info[0];
    $h = (int) $info[1];

    if ( $kind === 'website_photo' ) {
        if ( $w < 150 || $h < 150 ) {
            return array( 'ok' => false, 'error' => 'تصویر وب‌سایت باید حداقل ۱۵۰×۱۵۰ پیکسل باشد.' );
        }
    } else {
        if ( $w < 640 ) {
            return array( 'ok' => false, 'error' => 'عرض تصویر تبلیغ باید حداقل ۶۴۰ پیکسل باشد.' );
        }
        $ratio = $w / max( 1, $h );
        if ( abs( $ratio - ( 16 / 9 ) ) > 0.05 ) {
            return array( 'ok' => false, 'error' => 'نسبت تصویر تبلیغ باید ۱۶:۹ باشد (مثلاً ۱۲۸۰×۷۲۰).' );
        }
    }

    return array( 'ok' => true, 'mime' => $info['mime'], 'width' => $w, 'height' => $h );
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
