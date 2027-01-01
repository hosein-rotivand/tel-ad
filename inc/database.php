<?php
/**
 * TelAd Database Schema, Migration & Seed Data
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'TELAD_DB_VERSION' ) ) {
    define( 'TELAD_DB_VERSION', '1.1.0' );
}

/**
 * Create & migrate custom WordPress tables safely using dbDelta.
 */
function telad_install_tables() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset_collate = $wpdb->get_charset_collate();

    $t_wallets      = $wpdb->prefix . 'telad_wallets';
    $t_campaigns    = $wpdb->prefix . 'telad_campaigns';
    $t_transactions = $wpdb->prefix . 'telad_transactions';
    $t_channels     = $wpdb->prefix . 'telad_channels';
    $t_tickets      = $wpdb->prefix . 'telad_tickets';
    $t_messages     = $wpdb->prefix . 'telad_ticket_messages';

    $sql_wallets = "CREATE TABLE {$t_wallets} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT(20) UNSIGNED NOT NULL,
        balance BIGINT(20) NOT NULL DEFAULT 0,
        total_deposited BIGINT(20) NOT NULL DEFAULT 0,
        total_spent BIGINT(20) NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY user_id (user_id)
    ) {$charset_collate};";

    $sql_campaigns = "CREATE TABLE {$t_campaigns} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT(20) UNSIGNED NOT NULL,
        title VARCHAR(190) NOT NULL,
        target_handle VARCHAR(120) NOT NULL,
        ad_text TEXT NOT NULL,
        target_channels LONGTEXT NULL,
        mode VARCHAR(20) NOT NULL DEFAULT 'manual',
        plan_slug VARCHAR(40) NOT NULL DEFAULT 'fast',
        cpm_toman BIGINT(20) NOT NULL DEFAULT 80000,
        budget_toman BIGINT(20) NOT NULL DEFAULT 0,
        spent_toman BIGINT(20) NOT NULL DEFAULT 0,
        views BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        conversions BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'in_review',
        decline_reason TEXT NULL,
        telegram_ad_id VARCHAR(120) NULL,
        ai_model_used VARCHAR(120) NULL,
        placement VARCHAR(30) NOT NULL DEFAULT 'channel_post',
        target_type VARCHAR(20) NOT NULL DEFAULT 'channels',
        target_config LONGTEXT NULL,
        promote_url VARCHAR(300) NULL,
        promote_type VARCHAR(20) NOT NULL DEFAULT 'channel',
        website_name VARCHAR(60) NULL,
        button VARCHAR(30) NULL,
        media_type VARCHAR(20) NULL,
        media_url TEXT NULL,
        media_file VARCHAR(255) NULL,
        telegram_media_id VARCHAR(120) NULL,
        show_userpic TINYINT(1) NOT NULL DEFAULT 0,
        impression_frequency TINYINT(3) NOT NULL DEFAULT 1,
        daily_budget_limit_toman BIGINT(20) NOT NULL DEFAULT 0,
        activate_at DATETIME NULL,
        deactivate_at DATETIME NULL,
        clicks BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        opens BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        actions BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        telegram_status VARCHAR(30) NULL,
        refunded TINYINT(1) NOT NULL DEFAULT 0,
        last_sync_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_id (user_id),
        KEY status (status),
        KEY telegram_ad_id (telegram_ad_id)
    ) {$charset_collate};";

    $sql_transactions = "CREATE TABLE {$t_transactions} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT(20) UNSIGNED NOT NULL,
        campaign_id BIGINT(20) UNSIGNED NULL,
        type VARCHAR(30) NOT NULL DEFAULT 'deposit',
        amount BIGINT(20) NOT NULL DEFAULT 0,
        payment_method VARCHAR(50) NOT NULL DEFAULT 'gateway',
        description VARCHAR(255) NOT NULL DEFAULT '',
        status VARCHAR(20) NOT NULL DEFAULT 'success',
        reference_code VARCHAR(80) NULL,
        gateway VARCHAR(30) NULL,
        gateway_ref VARCHAR(160) NULL,
        gateway_ref_id VARCHAR(160) NULL,
        crypto_currency VARCHAR(20) NULL,
        crypto_amount VARCHAR(40) NULL,
        tx_hash VARCHAR(160) NULL,
        sender_wallet VARCHAR(160) NULL,
        admin_note VARCHAR(255) NULL,
        completed_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_id (user_id),
        KEY type (type),
        KEY status (status),
        KEY gateway_ref (gateway_ref)
    ) {$charset_collate};";

    $sql_channels = "CREATE TABLE {$t_channels} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        handle VARCHAR(120) NOT NULL,
        title VARCHAR(190) NOT NULL,
        category VARCHAR(80) NOT NULL DEFAULT 'عمومی',
        members_count INT(11) UNSIGNED NOT NULL DEFAULT 0,
        avg_views INT(11) UNSIGNED NOT NULL DEFAULT 0,
        avatar_letter VARCHAR(10) NOT NULL DEFAULT 'ت',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY handle (handle)
    ) {$charset_collate};";

    $sql_tickets = "CREATE TABLE {$t_tickets} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT(20) UNSIGNED NOT NULL,
        subject VARCHAR(190) NOT NULL,
        category VARCHAR(60) NOT NULL DEFAULT 'general',
        priority VARCHAR(20) NOT NULL DEFAULT 'normal',
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        last_reply_by VARCHAR(10) NOT NULL DEFAULT 'user',
        user_unread INT(11) NOT NULL DEFAULT 0,
        admin_unread INT(11) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_id (user_id),
        KEY status (status)
    ) {$charset_collate};";

    $sql_messages = "CREATE TABLE {$t_messages} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        ticket_id BIGINT(20) UNSIGNED NOT NULL,
        user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        is_admin TINYINT(1) NOT NULL DEFAULT 0,
        message TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY ticket_id (ticket_id)
    ) {$charset_collate};";

    dbDelta( $sql_wallets );
    dbDelta( $sql_campaigns );
    dbDelta( $sql_transactions );
    dbDelta( $sql_channels );
    dbDelta( $sql_tickets );
    dbDelta( $sql_messages );

    update_option( 'telad_db_version', TELAD_DB_VERSION );

    telad_seed_channels();
}

/**
 * Seed default theme options on first install.
 */
function telad_seed_default_options() {
    if ( false === get_option( 'telad_settings' ) ) {
        add_option( 'telad_settings', telad_default_settings() );
    }
    if ( false === get_option( 'telad_speed_plans' ) ) {
        add_option( 'telad_speed_plans', telad_default_speed_plans() );
    }
    if ( false === get_option( 'telad_ai_models' ) ) {
        add_option( 'telad_ai_models', telad_default_ai_models() );
    }
}

/**
 * Seed curated Iranian Telegram Channel Bank if table is empty.
 */
function telad_seed_channels() {
    global $wpdb;
    $table = $wpdb->prefix . 'telad_channels';
    $count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
    if ( $count > 0 ) {
        return;
    }

    $defaults = array(
        array( '@tech_farsi', 'آکادمی فناوری و وب', 'آموزشی', 72000, 12000, 'ت' ),
        array( '@biz_farsi', 'کسب‌وکار دیجیتال', 'کسب‌وکار', 48000, 9000, 'ک' ),
        array( '@code_tricks', 'برنامه‌نویسی و ترفند', 'آموزشی', 65000, 15000, 'ب' ),
        array( '@danesh_maharat', 'دانش و مهارت', 'آموزشی', 34000, 6000, 'د' ),
        array( '@tech_daily', 'فناوری روز', 'تکنولوژی', 52000, 10000, 'ف' ),
        array( '@digiato', 'دیجیاتو', 'تکنولوژی', 195000, 38000, 'د' ),
        array( '@varzesh3', 'کانال رسمی خبر ورزشی', 'ورزشی', 204000, 42000, 'و' ),
        array( '@tech_iran', 'تک ایران', 'تکنولوژی', 89000, 17500, 'ت' ),
        array( '@zoomit_ir', 'زومیت رسمی', 'تکنولوژی', 168000, 31000, 'ز' ),
        array( '@econ_farsi', 'نبض اقتصاد و بورس', 'مالی و اقتصاد', 112000, 24000, 'ن' ),
        array( '@shop_deals_ir', 'تخفیفان و خرید هوشمند', 'فروشگاهی', 78000, 14000, 'خ' ),
        array( '@ai_persian', 'هوش مصنوعی فارسی', 'تکنولوژی', 94000, 21000, 'ه' ),
    );

    foreach ( $defaults as $ch ) {
        $wpdb->insert(
            $table,
            array(
                'handle'        => $ch[0],
                'title'         => $ch[1],
                'category'      => $ch[2],
                'members_count' => $ch[3],
                'avg_views'     => $ch[4],
                'avatar_letter' => $ch[5],
                'is_active'     => 1,
            ),
            array( '%s', '%s', '%s', '%d', '%d', '%s', '%d' )
        );
    }
}

/**
 * Get or initialize a user's wallet row.
 */
function telad_get_user_wallet( $user_id ) {
    global $wpdb;
    $user_id = (int) $user_id;
    if ( $user_id <= 0 ) {
        return array(
            'user_id'         => 0,
            'balance'         => 12500000,
            'total_deposited' => 16200000,
            'total_spent'     => 3700000,
        );
    }

    $table  = $wpdb->prefix . 'telad_wallets';
    $wallet = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d", $user_id ), ARRAY_A );

    if ( ! $wallet ) {
        $wpdb->insert(
            $table,
            array(
                'user_id'         => $user_id,
                'balance'         => 0,
                'total_deposited' => 0,
                'total_spent'     => 0,
                'updated_at'      => current_time( 'mysql' ),
            ),
            array( '%d', '%d', '%d', '%d', '%s' )
        );
        $wallet = array(
            'user_id'         => $user_id,
            'balance'         => 0,
            'total_deposited' => 0,
            'total_spent'     => 0,
        );
    }

    return $wallet;
}

/**
 * Adjust user wallet balance and log a transaction.
 */
function telad_wallet_transact( $user_id, $amount, $type, $description, $payment_method = 'wallet', $campaign_id = null ) {
    global $wpdb;
    $user_id = (int) $user_id;
    $amount  = (int) $amount; // Positive for credit, negative for debit.

    $wallet      = telad_get_user_wallet( $user_id );
    $new_balance = (int) $wallet['balance'] + $amount;

    if ( $amount < 0 && $new_balance < 0 ) {
        return new WP_Error( 'insufficient_balance', 'موجودی کیف‌پول شما برای این عملیات کافی نیست.' );
    }

    $t_wallets      = $wpdb->prefix . 'telad_wallets';
    $t_transactions = $wpdb->prefix . 'telad_transactions';

    $total_deposited = (int) $wallet['total_deposited'] + ( $type === 'deposit' && $amount > 0 ? $amount : 0 );
    $total_spent     = (int) $wallet['total_spent'] + ( $type === 'spend' && $amount < 0 ? abs( $amount ) : 0 );

    $wpdb->update(
        $t_wallets,
        array(
            'balance'         => $new_balance,
            'total_deposited' => $total_deposited,
            'total_spent'     => $total_spent,
            'updated_at'      => current_time( 'mysql' ),
        ),
        array( 'user_id' => $user_id ),
        array( '%d', '%d', '%d', '%s' ),
        array( '%d' )
    );

    $ref = telad_generate_order_code();

    $wpdb->insert(
        $t_transactions,
        array(
            'user_id'        => $user_id,
            'campaign_id'    => $campaign_id ? (int) $campaign_id : null,
            'type'           => sanitize_key( $type ),
            'amount'         => $amount,
            'payment_method' => sanitize_key( $payment_method ),
            'description'    => sanitize_text_field( $description ),
            'status'         => 'success',
            'reference_code' => $ref,
            'completed_at'   => current_time( 'mysql' ),
            'created_at'     => current_time( 'mysql' ),
        ),
        array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
    );

    return array(
        'balance'        => $new_balance,
        'transaction_id' => (int) $wpdb->insert_id,
        'reference_code' => $ref,
    );
}

/**
 * Generate unique TelAd order code.
 */
function telad_generate_order_code() {
    return 'TA-' . gmdate( 'ymd' ) . '-' . strtoupper( wp_generate_password( 5, false, false ) );
}

/**
 * Create a PENDING deposit order (Rial gateway or crypto).
 */
function telad_create_pending_deposit( $user_id, $amount_toman, $payment_method, $extra = array() ) {
    global $wpdb;
    $ref = telad_generate_order_code();

    $row = array(
        'user_id'        => (int) $user_id,
        'type'           => 'deposit',
        'amount'         => (int) $amount_toman,
        'payment_method' => sanitize_key( $payment_method ),
        'description'    => sanitize_text_field( $extra['description'] ?? 'شارژ کیف‌پول' ),
        'status'         => 'pending',
        'reference_code' => $ref,
        'gateway'        => sanitize_key( $extra['gateway'] ?? '' ),
        'gateway_ref'    => sanitize_text_field( $extra['gateway_ref'] ?? '' ),
        'crypto_currency'=> sanitize_text_field( $extra['crypto_currency'] ?? '' ),
        'crypto_amount'  => sanitize_text_field( $extra['crypto_amount'] ?? '' ),
        'tx_hash'        => sanitize_text_field( $extra['tx_hash'] ?? '' ),
        'created_at'     => current_time( 'mysql' ),
    );

    $wpdb->insert( $wpdb->prefix . 'telad_transactions', $row );

    $row['id'] = (int) $wpdb->insert_id;
    return $row;
}

/**
 * Complete a pending deposit: credit wallet + mark order as success (idempotent).
 */
function telad_complete_deposit( $tx_id, $gateway_ref_id = '' ) {
    global $wpdb;
    $table = $wpdb->prefix . 'telad_transactions';
    $tx    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $tx_id ), ARRAY_A );

    if ( ! $tx ) {
        return new WP_Error( 'tx_not_found', 'سفارش پرداخت پیدا نشد.' );
    }
    if ( $tx['status'] === 'success' ) {
        return array( 'already' => true, 'reference_code' => $tx['reference_code'] );
    }
    if ( $tx['status'] === 'rejected' ) {
        return new WP_Error( 'tx_rejected', 'این سفارش پرداخت قبلاً رد شده است.' );
    }

    $amount = abs( (int) $tx['amount'] );
    $res    = telad_wallet_transact( (int) $tx['user_id'], $amount, 'deposit', $tx['description'] . ' — سفارش ' . $tx['reference_code'], $tx['payment_method'] );

    if ( is_wp_error( $res ) ) {
        return $res;
    }

    $wpdb->update(
        $table,
        array(
            'status'         => 'success',
            'gateway_ref_id' => sanitize_text_field( $gateway_ref_id ),
            'completed_at'   => current_time( 'mysql' ),
        ),
        array( 'id' => (int) $tx_id )
    );

    do_action( 'telad_deposit_completed', (int) $tx_id, $tx, $res );

    return array(
        'already'        => false,
        'reference_code' => $tx['reference_code'],
        'new_balance'    => $res['balance'],
        'amount'         => $amount,
    );
}

/**
 * Fail / reject a pending deposit.
 */
function telad_reject_deposit( $tx_id, $note = '', $status = 'rejected' ) {
    global $wpdb;
    $wpdb->update(
        $wpdb->prefix . 'telad_transactions',
        array(
            'status'     => sanitize_key( $status ),
            'admin_note' => sanitize_text_field( $note ),
        ),
        array( 'id' => (int) $tx_id )
    );
}

/**
 * Return rich demo payload for logged-out visitors when Guest Demo Mode is enabled in Admin.
 */
function telad_get_demo_dashboard_payload() {
    global $wpdb;
    $channels = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_channels WHERE is_active = 1 ORDER BY members_count DESC", ARRAY_A );

    $camp = function ( $data ) {
        return wp_parse_args( $data, array(
            'id'                   => 0,
            'title'                => '',
            'target_handle'        => '',
            'ad_text'              => '',
            'target_channels'      => array(),
            'mode'                 => 'manual',
            'plan_slug'            => 'fast',
            'budget_toman'         => 0,
            'spent_toman'          => 0,
            'views'                => 0,
            'conversions'          => 0,
            'status'               => 'in_review',
            'decline_reason'       => '',
            'placement'            => 'channel_post',
            'target_type'          => 'channels',
            'target_config'        => array(),
            'promote_url'          => 'https://t.me/' . ltrim( $data['target_handle'] ?? '', '@' ),
            'promote_type'         => 'channel',
            'website_name'         => '',
            'button'               => '',
            'media_type'           => null,
            'media_url'            => '',
            'telegram_media_id'    => '',
            'show_userpic'         => 0,
            'impression_frequency' => 1,
            'daily_budget_limit_toman' => 0,
            'activate_at'          => null,
            'deactivate_at'        => null,
            'activate_jalali'      => '',
            'deactivate_jalali'    => '',
            'clicks'               => 0,
            'opens'                => 0,
            'actions'              => 0,
            'telegram_ad_id'       => '',
            'telegram_status'      => '',
            'refunded'             => 0,
            'created_jalali'       => '۲۶ دی ۱۴۰۵',
        ) );
    };

    return array(
        'is_demo'   => true,
        'is_admin'  => current_user_can( 'manage_options' ),
        'wallet'    => array(
            'balance'         => 12500000,
            'total_deposited' => 16200000,
            'total_spent'     => 3700000,
        ),
        'kpis'      => array(
            'active_campaigns'  => 4,
            'weekly_views'      => 348200,
            'views_trend'       => '+۱۸٪',
            'conversions'       => 2840,
            'conversions_trend' => '+۱۲٪',
        ),
        'chart'     => array(
            'labels' => array( 'شنبه ۲۲', 'یکشنبه ۲۳', 'دوشنبه ۲۴', 'سه‌شنبه ۲۵', 'چهارشنبه ۲۶', 'پنج‌شنبه ۲۷', 'جمعه ۲۸' ),
            'views'  => array( 48000, 162000, 91000, 236000, 149000, 228000, 324000 ),
            'spend'  => array( 1920000, 6480000, 3640000, 9440000, 5960000, 9120000, 12960000 ),
        ),
        'campaigns' => array(
            $camp( array(
                'id'              => 11042,
                'title'           => 'کمپین آموزش برنامه‌نویسی',
                'target_handle'   => '@academy_farsi',
                'ad_text'         => 'جامع‌ترین آموزش‌های برنامه‌نویسی و طراحی وب در آکادمی فارسی! از صفر تا ورود به بازار کار با پروژه‌های واقعی. هم‌اکنون عضو شوید',
                'target_channels' => array( '@tech_farsi', '@code_tricks', '@danesh_maharat' ),
                'mode'            => 'ai',
                'budget_toman'    => 5000000,
                'spent_toman'     => 3100000,
                'views'           => 124600,
                'conversions'     => 1120,
                'clicks'          => 3410,
                'status'          => 'active',
                'created_jalali'  => '۲۶ دی ۱۴۰۵',
            ) ),
            $camp( array(
                'id'              => 11039,
                'title'           => 'تخفیف ویژه فروشگاه',
                'target_handle'   => '@myshop_channel',
                'ad_text'         => 'بزرگ‌ترین تخفیف فصل فروشگاه آنلاین مای‌شاپ شروع شد! تا ۵۰٪ تخفیف روی تمامی محصولات دیجیتال و پوشاک. برای مشاهده کلیک کنید',
                'target_channels' => array( '@varzesh3', '@digiato', '@tech_iran' ),
                'budget_toman'    => 2000000,
                'status'          => 'in_review',
                'created_jalali'  => '۲۸ دی ۱۴۰۵',
            ) ),
            $camp( array(
                'id'              => 11025,
                'title'           => 'معرفی ابزار هوش مصنوعی',
                'target_handle'   => '@tech_daily',
                'ad_text'         => 'ابزار هوشمند ساخت محتوا و مدیریت خودکار کانال تلگرام با دقت بالا. همین حالا رایگان امتحان کنید.',
                'placement'       => 'news_feed',
                'target_type'     => 'users',
                'target_config'   => array( 'countries' => array( 'IR' ), 'languages' => array( 'fa' ) ),
                'target_channels' => array(),
                'budget_toman'    => 1500000,
                'spent_toman'     => 100000,
                'views'           => 1200,
                'conversions'     => 45,
                'status'          => 'declined',
                'decline_reason'  => 'کانال مقصد در ۱۴ روز گذشته پست فعال منتشر نکرده یا توضیح کانال کامل نیست. پس از انتشار یک پست جدید، کمپین را مجدداً ارسال کنید. باقی‌مانده بودجه به کیف‌پول بازگشت.',
                'refunded'        => 1,
                'created_jalali'  => '۲۵ دی ۱۴۰۵',
            ) ),
            $camp( array(
                'id'              => 11018,
                'title'           => 'جذب مخاطب بیزینس',
                'target_handle'   => '@biz_farsi',
                'ad_text'         => 'استراتژی‌های واقعی رشد فروش، مارکتینگ و مدیریت کسب‌وکار آنلاین در کانال کسب‌وکار دیجیتال. عضویت رایگان!',
                'target_channels' => array( '@econ_farsi', '@biz_farsi', '@tech_farsi' ),
                'mode'            => 'ai',
                'budget_toman'    => 4000000,
                'spent_toman'     => 4000000,
                'views'           => 222400,
                'conversions'     => 1675,
                'status'          => 'completed',
                'created_jalali'  => '۱۹ دی ۱۴۰۵',
            ) ),
        ),
        'transactions' => array(
            array(
                'id'             => 501,
                'type'           => 'deposit',
                'amount'         => 5000000,
                'description'    => 'شارژ کیف‌پول — سفارش TA-260128-8F2A1',
                'payment_method' => 'gateway',
                'gateway'        => 'zarinpal',
                'gateway_ref_id' => '201',
                'crypto_currency'=> '',
                'crypto_amount'  => '',
                'tx_hash'        => '',
                'status'         => 'success',
                'reference_code' => 'TA-260128-8F2A1',
                'date_jalali'    => '۲۸ دی ۱۴۰۵',
            ),
            array(
                'id'             => 502,
                'type'           => 'deposit',
                'amount'         => 8000000,
                'description'    => 'شارژ کیف‌پول با Gram (TON)',
                'payment_method' => 'crypto_ton',
                'gateway'        => '',
                'gateway_ref_id' => '',
                'crypto_currency'=> 'TON',
                'crypto_amount'  => '34.1250',
                'tx_hash'        => 'a3f9c1e2b7d4...9e2f',
                'status'         => 'pending',
                'reference_code' => 'TA-260129-K7M3Q',
                'date_jalali'    => '۲۹ دی ۱۴۰۵',
            ),
            array(
                'id'             => 500,
                'type'           => 'spend',
                'amount'         => -3400000,
                'description'    => 'کسر بودجه کمپین #11042',
                'payment_method' => 'wallet',
                'status'         => 'success',
                'reference_code' => 'TA-984190BC',
                'date_jalali'    => '۲۶ دی ۱۴۰۵',
            ),
            array(
                'id'             => 499,
                'type'           => 'refund',
                'amount'         => 1200000,
                'description'    => 'بازگشت خودکار بودجه تبلیغ ردشده #11025',
                'payment_method' => 'wallet',
                'status'         => 'success',
                'reference_code' => 'TA-984152RF',
                'date_jalali'    => '۲۵ دی ۱۴۰۵',
            ),
        ),
        'tickets'  => array(
            array(
                'id'              => 1003,
                'subject'         => 'کمپین من پس از ۲ ساعت هنوز در حال بررسی است',
                'category'        => 'campaigns',
                'category_label'  => 'کمپین و تبلیغات',
                'priority'        => 'high',
                'status'          => 'answered',
                'status_label'    => 'پاسخ داده شده',
                'user_unread'     => 1,
                'last_reply_by'   => 'admin',
                'created_jalali'  => '۲۸ دی ۱۴۰۵',
                'updated_jalali'  => '۲۹ دی ۱۴۰۵',
                'last_message'    => 'سلام، بررسی کمپین‌ها در تلگرام معمولاً بین ۱ تا ۲۴ ساعت طول می‌کشد. کمپین شما در اولویت قرار گرفت.',
            ),
            array(
                'id'              => 1001,
                'subject'         => 'شارژ کیف‌پول با رمزارز TON',
                'category'        => 'payments',
                'category_label'  => 'مالی و پرداخت',
                'priority'        => 'normal',
                'status'          => 'pending',
                'status_label'    => 'در انتظار پاسخ مدیر',
                'user_unread'     => 0,
                'last_reply_by'   => 'user',
                'created_jalali'  => '۲۹ دی ۱۴۰۵',
                'updated_jaladi'  => '۲۹ دی ۱۴۰۵',
                'updated_jalali'  => '۲۹ دی ۱۴۰۵',
                'last_message'    => 'تراکنش TON را از صرافی فرستادم، لطفاً موجودی را تأیید کنید.',
            ),
        ),
        'channels' => $channels ? $channels : array(),
    );
}
