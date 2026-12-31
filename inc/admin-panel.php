<?php
/**
 * TelAd WordPress Admin Dashboard (پنل مدیریت تل‌اد)
 *
 * Includes Overview KPIs, Campaign Moderation, Unlimited Custom AI Models Manager + System Prompts,
 * Official Telegram Ads API & FX Treasury, Speed Plans, Iranian Channel Bank CRUD, Payments & Manual Wallet Credit.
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
        'telad-admin'           => 'داشبورد مدیریت',
        'telad-admin-campaigns' => 'مدیریت کمپین‌ها',
        'telad-admin-ai'        => 'مدل‌های هوش مصنوعی (AI)',
        'telad-admin-telegram'  => 'API تلگرام ادز و خزانه',
        'telad-admin-pricing'   => 'تعرفه‌ها و پلن‌ها',
        'telad-admin-channels'  => 'بانک کانال‌های هدف',
        'telad-admin-payments'  => 'درگاه پرداخت و برندینگ',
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
        'telad-vazirmatn-admin',
        'https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800&display=swap',
        array(),
        null
    );
    wp_enqueue_style(
        'telad-admin-css',
        TELAD_URI . '/assets/css/telad-admin.css',
        array( 'telad-vazirmatn-admin' ),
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

    // 1. Save Custom AI Models & System Prompts.
    if ( $action === 'save_ai_models' ) {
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
                'label'       => $label ?: $model_id,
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
        $notice = 'تنظیمات مدل‌های سفارشی هوش مصنوعی و پرامپت‌ها با موفقیت ذخیره شد.';
    }

    // 2. Save Telegram Ads API & FX Treasury settings.
    if ( $action === 'save_telegram_api' ) {
        $raw_mode                         = sanitize_key( $_POST['tg_api_mode'] ?? 'demo' );
        $settings['tg_api_mode']          = in_array( $raw_mode, array( 'demo', 'n8n', 'live' ), true ) ? $raw_mode : 'demo';
        $settings['tg_api_token']         = sanitize_text_field( trim( wp_unslash( $_POST['tg_api_token'] ?? '' ) ) );
        $settings['tg_account_currency']  = in_array( $_POST['tg_account_currency'] ?? 'TON', array( 'TON', 'EUR', 'XTR' ), true ) ? $_POST['tg_account_currency'] : 'TON';
        $settings['n8n_webhook_url']      = esc_url_raw( trim( wp_unslash( $_POST['n8n_webhook_url'] ?? '' ) ) );
        $settings['n8n_secret_token']     = sanitize_text_field( trim( wp_unslash( $_POST['n8n_secret_token'] ?? '' ) ) );
        $settings['n8n_sync_mode']        = ( ( $_POST['n8n_sync_mode'] ?? 'sync' ) === 'async' ) ? 'async' : 'sync';
        $settings['n8n_timeout']          = max( 5, min( 60, (int) ( $_POST['n8n_timeout'] ?? 25 ) ) );
        $settings['ton_usd_rate']         = max( 0.01, (float) ( $_POST['ton_usd_rate'] ?? 0.68 ) );
        $settings['usd_toman_rate']       = max( 1000, (float) ( $_POST['usd_toman_rate'] ?? 294000 ) );
        $settings['fx_buffer_percent']    = max( 0, min( 50, (float) ( $_POST['fx_buffer_percent'] ?? 3 ) ) );
        $settings['auto_submit_to_tg']    = ! empty( $_POST['auto_submit_to_tg'] ) ? 1 : 0;
        $settings['auto_refund_declined'] = ! empty( $_POST['auto_refund_declined'] ) ? 1 : 0;
        update_option( 'telad_settings', $settings );
        $notice = 'تنظیمات API تلگرام ادز، پل واسط n8n و نرخ خزانه ذخیره شد.';
    }

    // 3. Save Pricing & Speed Plans.
    if ( $action === 'save_pricing' ) {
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
                'cpm_ton'        => max( 0.10, (float) ( $p['cpm_ton'] ?? 0.12 ) ),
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
        $notice = 'تعرفه‌ها و پلن‌های سرعت با موفقیت به‌روزرسانی شد.';
    }

    // 4. Add / Delete Channel in Channel Bank.
    if ( $action === 'add_channel' ) {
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

    if ( $action === 'delete_channel' ) {
        $ch_id = (int) ( $_POST['channel_id'] ?? 0 );
        if ( $ch_id > 0 ) {
            $wpdb->delete( $wpdb->prefix . 'telad_channels', array( 'id' => $ch_id ), array( '%d' ) );
            $notice = 'کانال مورد نظر حذف شد.';
        }
    }

    // 5. Update Campaign Status (Admin Moderation + Optional Auto-Refund).
    if ( $action === 'update_campaign' ) {
        $cid     = (int) ( $_POST['campaign_id'] ?? 0 );
        $status  = sanitize_key( $_POST['status'] ?? 'in_review' );
        $reason  = sanitize_textarea_field( wp_unslash( $_POST['decline_reason'] ?? '' ) );
        $views   = max( 0, (int) ( $_POST['views'] ?? 0 ) );
        $convs   = max( 0, (int) ( $_POST['conversions'] ?? 0 ) );
        $spent   = max( 0, (int) ( $_POST['spent_toman'] ?? 0 ) );
        $refund  = ! empty( $_POST['refund_remaining'] );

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
                    telad_wallet_transact(
                        (int) $row['user_id'],
                        $remaining,
                        'refund',
                        'بازگشت خودکار بودجه کمپین ردشده #' . $cid,
                        'wallet',
                        $cid
                    );
                }
            }
            $notice = 'وضعیت کمپین #' . $cid . ' به‌روزرسانی شد.';
        }
    }

    // 6. Save Payment Gateways & Branding.
    if ( $action === 'save_payments_branding' ) {
        $settings['brand_name']            = sanitize_text_field( wp_unslash( $_POST['brand_name'] ?? 'تل‌اد' ) );
        $settings['brand_badge']           = sanitize_text_field( wp_unslash( $_POST['brand_badge'] ?? 'نسخه رسمی' ) );
        $settings['custom_logo_url']       = esc_url_raw( trim( wp_unslash( $_POST['custom_logo_url'] ?? '' ) ) );
        $settings['allow_guest_demo']      = ! empty( $_POST['allow_guest_demo'] ) ? 1 : 0;
        $settings['enable_mini_app']       = ! empty( $_POST['enable_mini_app'] ) ? 1 : 0;
        $settings['telegram_bot_username'] = sanitize_text_field( wp_unslash( $_POST['telegram_bot_username'] ?? '@telad_ir_bot' ) );
        $settings['support_telegram']      = sanitize_text_field( wp_unslash( $_POST['support_telegram'] ?? '@telad_support' ) );

        $settings['pay_shetab_enabled']  = ! empty( $_POST['pay_shetab_enabled'] ) ? 1 : 0;
        $settings['pay_shetab_gateway']  = sanitize_key( $_POST['pay_shetab_gateway'] ?? 'zarinpal' );
        $settings['pay_shetab_merchant'] = sanitize_text_field( trim( wp_unslash( $_POST['pay_shetab_merchant'] ?? '' ) ) );
        $settings['pay_shetab_sandbox']  = ! empty( $_POST['pay_shetab_sandbox'] ) ? 1 : 0;
        $settings['pay_iban_enabled']    = ! empty( $_POST['pay_iban_enabled'] ) ? 1 : 0;
        $settings['pay_iban_number']     = sanitize_text_field( trim( wp_unslash( $_POST['pay_iban_number'] ?? '' ) ) );
        $settings['pay_iban_owner']      = sanitize_text_field( wp_unslash( $_POST['pay_iban_owner'] ?? '' ) );
        $settings['pay_crypto_enabled']  = ! empty( $_POST['pay_crypto_enabled'] ) ? 1 : 0;
        $settings['pay_crypto_wallet']   = sanitize_text_field( trim( wp_unslash( $_POST['pay_crypto_wallet'] ?? '' ) ) );

        update_option( 'telad_settings', $settings );
        $notice = 'تنظیمات درگاه پرداخت و برندینگ با موفقیت ذخیره شد.';
    }

    // 7. Manual User Wallet Credit / Debit.
    if ( $action === 'manual_wallet_adjust' ) {
        $uid  = (int) ( $_POST['target_user_id'] ?? 0 );
        $amt  = (int) ( $_POST['adjust_amount'] ?? 0 );
        $dir  = ( ( $_POST['adjust_dir'] ?? 'credit' ) === 'debit' ) ? -1 : 1;
        $note = sanitize_text_field( wp_unslash( $_POST['adjust_note'] ?? 'تنظیم دستی موجودی توسط مدیریت' ) );

        if ( $uid > 0 && $amt > 0 ) {
            $res = telad_wallet_transact( $uid, $amt * $dir, $dir > 0 ? 'deposit' : 'spend', $note, 'admin' );
            if ( is_wp_error( $res ) ) {
                set_transient( 'telad_admin_error', $res->get_error_message(), 30 );
            } else {
                $notice = 'موجودی کیف‌پول کاربر با موفقیت به‌روزرسانی شد. موجودی جدید: ' . telad_format_toman( $res['balance'] );
            }
        }
    }

    if ( $notice ) {
        set_transient( 'telad_admin_notice', $notice, 30 );
    }

    $redirect_page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'telad-admin';
    wp_safe_redirect( admin_url( 'admin.php?page=' . $redirect_page ) );
    exit;
}
add_action( 'admin_init', 'telad_handle_admin_actions' );

/**
 * Render the active TelAd Admin Page.
 */
function telad_render_admin_page() {
    global $wpdb;

    $page     = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'telad-admin';
    $settings = telad_get_settings();
    $notice   = get_transient( 'telad_admin_notice' );
    $error    = get_transient( 'telad_admin_error' );
    delete_transient( 'telad_admin_notice' );
    delete_transient( 'telad_admin_error' );

    $nav_items = array(
        'telad-admin'           => 'داشبورد مدیریت',
        'telad-admin-campaigns' => 'کمپین‌ها',
        'telad-admin-ai'        => 'مدل‌های هوش مصنوعی (AI)',
        'telad-admin-telegram'  => 'API تلگرام ادز و خزانه',
        'telad-admin-pricing'   => 'تعرفه‌ها و پلن‌ها',
        'telad-admin-channels'  => 'بانک کانال‌ها',
        'telad-admin-payments'  => 'پرداخت، کیف‌پول و برندینگ',
    );
    ?>
    <div class="wrap telad-admin-wrap" dir="rtl">
        <div class="telad-admin-header">
            <div class="telad-admin-brand">
                <img src="<?php echo esc_url( telad_get_logo_url() ); ?>" alt="TelAd" class="telad-admin-logo">
                <div>
                    <h1>پنل مدیریت <?php echo esc_html( $settings['brand_name'] ); ?> <span class="telad-ver-badge">v<?php echo esc_html( TELAD_VERSION ); ?></span></h1>
                    <p>مدیریت هوشمند تبلیغات رسمی تلگرام، مدل‌های سفارشی هوش مصنوعی، خزانه ریالی و بانک کانال‌ها</p>
                </div>
            </div>
            <div class="telad-admin-header-actions">
                <a href="<?php echo esc_url( telad_get_dashboard_url() ); ?>" target="_blank" class="telad-adm-btn telad-adm-btn-primary">مشاهده پنل کاربری ↗</a>
            </div>
        </div>

        <nav class="telad-admin-tabs">
            <?php foreach ( $nav_items as $slug => $title ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="telad-admin-tab <?php echo $page === $slug ? 'is-active' : ''; ?>">
                    <?php echo esc_html( $title ); ?>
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
                case 'telad-admin-pricing':
                    telad_admin_tab_pricing( $settings );
                    break;
                case 'telad-admin-channels':
                    telad_admin_tab_channels();
                    break;
                case 'telad-admin-payments':
                    telad_admin_tab_payments( $settings );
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
 * TAB 1: Overview Dashboard.
 */
function telad_admin_tab_overview( $settings ) {
    global $wpdb;
    $total_deposits   = (int) $wpdb->get_var( "SELECT COALESCE(SUM(total_deposited), 0) FROM {$wpdb->prefix}telad_wallets" );
    $total_balances   = (int) $wpdb->get_var( "SELECT COALESCE(SUM(balance), 0) FROM {$wpdb->prefix}telad_wallets" );
    $total_campaigns  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}telad_campaigns" );
    $review_campaigns = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}telad_campaigns WHERE status = 'in_review'" );
    $active_channels  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}telad_channels WHERE is_active = 1" );
    $active_ai_count  = count( telad_get_active_ai_models() );
    $recent_campaigns = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_campaigns ORDER BY id DESC LIMIT 8", ARRAY_A );
    $default_ai       = telad_get_ai_model_by_id();
    ?>
    <div class="telad-adm-kpi-grid">
        <div class="telad-adm-kpi">
            <span class="kpi-label">کل واریزی ریالی کاربران</span>
            <strong class="kpi-val"><?php echo esc_html( telad_format_toman( $total_deposits ) ); ?></strong>
            <span class="kpi-sub">موجودی فعلی کیف‌پول‌ها: <?php echo esc_html( telad_format_toman( $total_balances ) ); ?></span>
        </div>
        <div class="telad-adm-kpi">
            <span class="kpi-label">کمپین‌های ثبت‌شده</span>
            <strong class="kpi-val"><?php echo esc_html( telad_fa_digits( $total_campaigns ) ); ?> کمپین</strong>
            <span class="kpi-sub"><?php echo esc_html( telad_fa_digits( $review_campaigns ) ); ?> کمپین در صف بررسی</span>
        </div>
        <div class="telad-adm-kpi">
            <span class="kpi-label">مدل هوش مصنوعی فعال</span>
            <strong class="kpi-val"><?php echo esc_html( telad_fa_digits( $active_ai_count ) ); ?> مدل</strong>
            <span class="kpi-sub">پیش‌فرض: <?php echo esc_html( $default_ai ? $default_ai['model_id'] : 'تنظیم نشده' ); ?></span>
        </div>
        <div class="telad-adm-kpi">
            <span class="kpi-label">وضعیت API تلگرام ادز</span>
            <strong class="kpi-val"><?php echo ( $settings['tg_api_mode'] === 'live' && ! empty( $settings['tg_api_token'] ) ) ? 'متصل (Live)' : 'حالت دمو / تست'; ?></strong>
            <span class="kpi-sub"><?php echo esc_html( telad_fa_digits( $active_channels ) ); ?> کانال در بانک کانال‌ها</span>
        </div>
    </div>

    <div class="telad-adm-grid-2">
        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <h2>آخرین کمپین‌های ثبت‌شده</h2>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=telad-admin-campaigns' ) ); ?>" class="telad-adm-link">مشاهده همه ←</a>
            </div>
            <?php if ( empty( $recent_campaigns ) ) : ?>
                <p class="telad-adm-muted">هنوز کمپین واقعی توسط کاربران ثبت نشده است. می‌توانید همین حالا از صفحه <a href="<?php echo esc_url( telad_get_dashboard_url() ); ?>" target="_blank">پنل کاربری</a> یک کمپین تست ایجاد کنید.</p>
            <?php else : ?>
                <table class="telad-adm-table">
                    <thead>
                        <tr><th>#</th><th>عنوان / مقصد</th><th>بودجه</th><th>حالت</th><th>وضعیت</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $recent_campaigns as $c ) : ?>
                            <tr>
                                <td>#<?php echo (int) $c['id']; ?></td>
                                <td><strong><?php echo esc_html( $c['title'] ); ?></strong><br><small><?php echo esc_html( $c['target_handle'] ); ?></small></td>
                                <td><?php echo esc_html( telad_format_toman( $c['budget_toman'] ) ); ?></td>
                                <td><?php echo $c['mode'] === 'ai' ? 'هوشمند AI' : 'دستی'; ?></td>
                                <td><span class="telad-pill pill-<?php echo esc_attr( $c['status'] ); ?>"><?php echo esc_html( $c['status'] ); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <h2>راه‌اندازی سریع و سازگاری المنتور</h2>
            </div>
            <ul class="telad-adm-checklist">
                <li><strong>صفحه پنل کاربری:</strong> به‌صورت خودکار ساخته شده است — <a href="<?php echo esc_url( telad_get_dashboard_url() ); ?>" target="_blank"><?php echo esc_html( telad_get_dashboard_url() ); ?></a></li>
                <li><strong>شورت‌کد المنتور:</strong> می‌توانید با ویجت اختصاصی <code>پنل کاربری تل‌اد</code> در المنتور یا شورت‌کد <code>[telad_dashboard]</code> پنل را در هر برگه‌ای قرار دهید.</li>
                <li><strong>مدل هوش مصنوعی سفارشی:</strong> از تب <a href="<?php echo esc_url( admin_url( 'admin.php?page=telad-admin-ai' ) ); ?>">مدل‌های هوش مصنوعی</a> هر مدل OpenAI-Compatible (مثل AvalAI، OpenRouter، GPT، Gemini، DeepSeek یا Ollama) را اضافه و تست کنید.</li>
                <li><strong>اتصال خزانه تلگرام:</strong> کلید API خود را از <code>ads.telegram.org/account/api</code> در تب <a href="<?php echo esc_url( admin_url( 'admin.php?page=telad-admin-telegram' ) ); ?>">API تلگرام ادز</a> وارد کنید.</li>
            </ul>
        </div>
    </div>
    <?php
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

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>مدیریت مدل‌های سفارشی هوش مصنوعی (Custom AI Models)</h2>
                    <p class="telad-adm-muted">هر تعداد مدل هوش مصنوعی دلخواه (OpenAI، OpenRouter، AvalAI، GapGPT، DeepSeek، Gemini یا سرور شخصی Ollama) اضافه کنید و مدل پیش‌فرض را انتخاب نمایید.</p>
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
                                <input type="text" dir="ltr" class="js-model-id" name="ai_models[<?php echo (int) $idx; ?>][model_id]" value="<?php echo esc_attr( $m['model_id'] ); ?>" placeholder="gpt-4o-mini / anthropic/claude-3.5-sonnet" required>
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
                    <h2>پرامپت‌های اختصاصی سیستم (پیشنهاد متن، نام کمپین و بررسی قوانین)</h2>
                    <p class="telad-adm-muted">رفتار مدل‌های هوش مصنوعی در بخش «پیشنهاد متن تبلیغ»، «پیشنهاد اسم کمپین» و «بررسی خودکار قوانین تلگرام» را دقیقاً شخصی‌سازی کنید.</p>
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
    $rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_campaigns ORDER BY id DESC LIMIT 100", ARRAY_A );
    ?>
    <div class="telad-adm-card">
        <div class="telad-adm-card-head">
            <div>
                <h2>مدیریت و نظارت بر کمپین‌های کاربران</h2>
                <p class="telad-adm-muted">تأیید، رد (همراه با بازگشت خودکار بودجه به کیف‌پول کاربر)، ثبت دلیل رد شدن و به‌روزرسانی آمار بازدید.</p>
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
                            <th>عنوان، مقصد و متن تبلیغ</th>
                            <th>بودجه و پلن</th>
                            <th>به‌روزرسانی وضعیت و آمار</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $rows as $c ) :
                            $u = get_userdata( (int) $c['user_id'] );
                        ?>
                            <tr>
                                <td>
                                    <strong>#<?php echo (int) $c['id']; ?></strong><br>
                                    <small><?php echo esc_html( $u ? $u->display_name : 'کاربر #' . $c['user_id'] ); ?></small><br>
                                    <small class="telad-adm-muted"><?php echo esc_html( telad_format_jalali( $c['created_at'] ) ); ?></small>
                                </td>
                                <td style="max-width:340px;">
                                    <strong><?php echo esc_html( $c['title'] ); ?></strong> — <code dir="ltr"><?php echo esc_html( $c['target_handle'] ); ?></code>
                                    <p style="margin:6px 0 4px;font-size:12px;color:#475569;"><?php echo esc_html( $c['ad_text'] ); ?></p>
                                    <?php if ( ! empty( $c['telegram_ad_id'] ) ) : ?>
                                        <small>TG Ad ID: <code dir="ltr"><?php echo esc_html( $c['telegram_ad_id'] ); ?></code></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo esc_html( telad_format_toman( $c['budget_toman'] ) ); ?></strong><br>
                                    <small>پلن: <?php echo esc_html( $c['plan_slug'] ); ?> | حالت: <?php echo $c['mode'] === 'ai' ? 'AI' : 'دستی'; ?></small>
                                </td>
                                <td>
                                    <form method="post" class="telad-inline-campaign-form">
                                        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
                                        <input type="hidden" name="telad_admin_action" value="update_campaign">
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
                                            <input type="number" name="conversions" value="<?php echo (int) $c['conversions']; ?>" placeholder="عضویت" title="عضویت">
                                            <input type="number" name="spent_toman" value="<?php echo (int) $c['spent_toman']; ?>" placeholder="مصرف (تومان)" title="مصرف‌شده (تومان)">
                                        </div>
                                        <input type="text" name="decline_reason" value="<?php echo esc_attr( $c['decline_reason'] ); ?>" placeholder="دلیل رد شدن (در صورت رد شدن نمایش داده می‌شود)..." style="width:100%;margin:6px 0;">
                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                                            <label style="font-size:12px;"><input type="checkbox" name="refund_remaining" value="1"> بازگشت خودکار باقی‌مانده بودجه (در حالت رد شده)</label>
                                            <button type="submit" class="telad-adm-btn telad-adm-btn-primary telad-adm-btn-sm">ذخیره</button>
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
    <?php
}

/**
 * TAB 4: Official Telegram Ads API & FX Treasury.
 */
function telad_admin_tab_telegram( $settings ) {
    $ton_toman = round( (float) $settings['ton_usd_rate'] * (float) $settings['usd_toman_rate'] * ( 1 + ( (float) $settings['fx_buffer_percent'] / 100 ) ) );
    $callback_url  = rest_url( 'telad/v1/n8n/callback' );
    $sync_list_url = rest_url( 'telad/v1/n8n/active-campaigns' );
    ?>
    <form method="post" class="telad-adm-form">
        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
        <input type="hidden" name="telad_admin_action" value="save_telegram_api">

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>اتصال به تلگرام ادز (از طریق پل n8n یا مستقیم)</h2>
                    <p class="telad-adm-muted">برای هاست‌های داخل ایران، حالت <strong>«پل واسط n8n»</strong> را انتخاب کنید تا تمام درخواست‌ها به‌صورت امن از طریق سرور n8n خارج به <code dir="ltr">promoteapi.telegram.org</code> ارسال شوند.</p>
                </div>
                <button type="button" class="telad-adm-btn telad-adm-btn-outline" id="telad-test-tg-btn">تست اتصال مستقیم تلگرام</button>
            </div>

            <div id="telad-tg-test-result" class="telad-test-result" style="margin-bottom:14px;"></div>

            <div class="telad-adm-fields-3">
                <div class="telad-field">
                    <label>حالت اجرا</label>
                    <select name="tg_api_mode" id="telad-tg-mode-select">
                        <option value="demo" <?php selected( $settings['tg_api_mode'], 'demo' ); ?>>حالت دمو / تست (بدون ارسال به تلگرام)</option>
                        <option value="n8n" <?php selected( $settings['tg_api_mode'], 'n8n' ); ?>>پل واسط n8n (پیشنهادی برای هاست ایران)</option>
                        <option value="live" <?php selected( $settings['tg_api_mode'], 'live' ); ?>>اتصال مستقیم Live (مخصوص هاست خارج)</option>
                    </select>
                </div>
                <div class="telad-field">
                    <label>واحد ارز اکانت اصلی</label>
                    <select name="tg_account_currency">
                        <option value="TON" <?php selected( $settings['tg_account_currency'], 'TON' ); ?>>TON / Gram (اکانت شخصی)</option>
                        <option value="EUR" <?php selected( $settings['tg_account_currency'], 'EUR' ); ?>>EUR (اکانت آژانسی)</option>
                        <option value="XTR" <?php selected( $settings['tg_account_currency'], 'XTR' ); ?>>XTR (Telegram Stars)</option>
                    </select>
                </div>
                <div class="telad-field">
                    <label>کلید API تلگرام ادز (فقط برای حالت مستقیم Live)</label>
                    <input type="password" dir="ltr" id="telad-tg-token-input" name="tg_api_token" value="<?php echo esc_attr( $settings['tg_api_token'] ); ?>" placeholder="tgads_..." autocomplete="off">
                </div>
            </div>
        </div>

        <div class="telad-adm-card" id="telad-n8n-settings-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>تنظیمات پل واسط n8n (مخصوص هاست ایران ↔ سرور خارج)</h2>
                    <p class="telad-adm-muted">در این حالت، کلید API تلگرام ادز امن درون n8n نگهداری می‌شود و وردپرس تمام رویدادهای ساخت، توقف، ادامه و افزایش بودجه کمپین را با هدر امنیتی <code dir="ltr">X-TelAd-Secret</code> به n8n می‌فرستد.</p>
                </div>
                <button type="button" class="telad-adm-btn telad-adm-btn-outline" id="telad-test-n8n-btn">تست اتصال زنده به n8n</button>
            </div>

            <div id="telad-n8n-test-result" class="telad-test-result" style="margin-bottom:14px;"></div>

            <div class="telad-adm-fields-4">
                <div class="telad-field telad-col-span-2">
                    <label>آدرس Webhook اصلی n8n (Production Webhook URL)</label>
                    <input type="url" dir="ltr" id="telad-n8n-url-input" name="n8n_webhook_url" value="<?php echo esc_attr( $settings['n8n_webhook_url'] ?? '' ); ?>" placeholder="https://n8n.yourdomain.com/webhook/telad-bridge">
                </div>
                <div class="telad-field telad-col-span-2">
                    <label>کلید امنیتی مشترک (هدر <code>X-TelAd-Secret</code>)</label>
                    <div style="display:flex;gap:8px;">
                        <input type="text" dir="ltr" id="telad-n8n-secret-input" name="n8n_secret_token" value="<?php echo esc_attr( $settings['n8n_secret_token'] ?? '' ); ?>" placeholder="telad_sec_..." style="flex:1;">
                        <button type="button" class="telad-adm-btn telad-adm-btn-outline" id="telad-gen-secret-btn">تولید کلید امن</button>
                    </div>
                </div>
            </div>

            <div class="telad-adm-fields-3">
                <div class="telad-field">
                    <label>حالت پاسخ‌دهی وب‌هوک n8n</label>
                    <select name="n8n_sync_mode">
                        <option value="sync" <?php selected( $settings['n8n_sync_mode'] ?? 'sync', 'sync' ); ?>>همزمان Sync (با نود Respond to Webhook — پیشنهادی)</option>
                        <option value="async" <?php selected( $settings['n8n_sync_mode'] ?? 'sync', 'async' ); ?>>صف غیرهمزمان Async (پاسخ فوری + ارسال نتیجه از Callback)</option>
                    </select>
                </div>
                <div class="telad-field">
                    <label>حداکثر زمان انتظار (Timeout به ثانیه)</label>
                    <input type="number" min="5" max="60" name="n8n_timeout" value="<?php echo (int) ( $settings['n8n_timeout'] ?? 25 ); ?>">
                </div>
                <div class="telad-field">
                    <label>فایل‌های Workflow آماده ایمپورت در n8n</label>
                    <div style="font-size:12px;color:#475569;padding-top:8px;">پوشه <code dir="ltr">n8n/</code> درون مخزن قالب شامل دو فلو آماده (<code dir="ltr">telad-main-bridge-workflow.json</code> و <code dir="ltr">telad-stats-sync-cron-workflow.json</code>) است.</div>
                </div>
            </div>

            <div class="telad-fx-preview-box" style="margin-top:12px;line-height:2;">
                <div><strong>آدرس‌های ورودی وردپرس برای تنظیم درون n8n (ارسال همراه با هدر <code dir="ltr">X-TelAd-Secret</code>):</strong></div>
                <div>۱. به‌روزرسانی وضعیت و آمار کمپین (POST): <code dir="ltr" id="telad-cb-url"><?php echo esc_html( $callback_url ); ?></code> <button type="button" class="telad-adm-btn telad-adm-btn-outline telad-adm-btn-sm telad-copy-btn" data-copy="<?php echo esc_attr( $callback_url ); ?>">کپی</button></div>
                <div>۲. دریافت لیست کمپین‌های فعال برای سینک دوره‌ای (GET): <code dir="ltr" id="telad-sync-url"><?php echo esc_html( $sync_list_url ); ?></code> <button type="button" class="telad-adm-btn telad-adm-btn-outline telad-adm-btn-sm telad-copy-btn" data-copy="<?php echo esc_attr( $sync_list_url ); ?>">کپی</button></div>
            </div>
        </div>

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>نرخ خزانه TON و قوانین خودکارسازی</h2>
                    <p class="telad-adm-muted">تبدیل خودکار بودجه تومانی کاربران به TON برای ارسال به n8n و تلگرام ادز.</p>
                </div>
            </div>

            <div class="telad-adm-fields-3">
                <div class="telad-field">
                    <label>نرخ لحظه‌ای TON به دلار (USD)</label>
                    <input type="number" step="0.01" name="ton_usd_rate" value="<?php echo esc_attr( $settings['ton_usd_rate'] ); ?>">
                </div>
                <div class="telad-field">
                    <label>نرخ دلار آزاد به تومان</label>
                    <input type="number" step="100" name="usd_toman_rate" value="<?php echo esc_attr( $settings['usd_toman_rate'] ); ?>">
                </div>
                <div class="telad-field">
                    <label>حاشیه امن نوسان ارز (درصد)</label>
                    <input type="number" step="0.5" min="0" max="50" name="fx_buffer_percent" value="<?php echo esc_attr( $settings['fx_buffer_percent'] ); ?>">
                </div>
            </div>

            <div class="telad-fx-preview-box">
                نرخ محاسبه‌شده فعلی خزانه: <strong>هر ۱ TON = <?php echo esc_html( telad_format_toman( $ton_toman ) ); ?></strong> | کف هزینه خام هر ۱۰,۰۰۰ بازدید (۰.۱ TON CPM): <strong><?php echo esc_html( telad_format_toman( $ton_toman ) ); ?></strong>
            </div>

            <div class="telad-adm-checks">
                <label><input type="checkbox" name="auto_submit_to_tg" value="1" <?php checked( ! empty( $settings['auto_submit_to_tg'] ) ); ?>> ارسال خودکار آگهی برای بررسی تلگرام بلافاصله پس از ساخت (submitAdForReview)</label>
                <label><input type="checkbox" name="auto_refund_declined" value="1" <?php checked( ! empty( $settings['auto_refund_declined'] ) ); ?>> بازگشت خودکار بودجه به کیف‌پول ریالی در صورت خطای ارسال یا رد شدن آگهی</label>
            </div>

            <div class="telad-adm-submit-row">
                <button type="submit" class="telad-adm-btn telad-adm-btn-primary">ذخیره تنظیمات API و خزانه</button>
            </div>
        </div>
    </form>
    <?php
}

/**
 * TAB 5: Pricing & Speed Plans.
 */
function telad_admin_tab_pricing( $settings ) {
    $plans = telad_get_speed_plans();
    ?>
    <form method="post" class="telad-adm-form">
        <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
        <input type="hidden" name="telad_admin_action" value="save_pricing">

        <div class="telad-adm-card">
            <div class="telad-adm-card-head">
                <div>
                    <h2>تعرفه‌ها و پلن‌های سرعت مزایده (CPM)</h2>
                    <p class="telad-adm-muted">تغییرات اینجا بلافاصله در صفحه «ساخت تبلیغ جدید» و «محاسبه‌گر شفاف بازدید» کاربران اعمال می‌شود.</p>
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
                            <input type="number" step="0.01" min="0.10" name="plans[<?php echo (int) $i; ?>][cpm_ton]" value="<?php echo esc_attr( $p['cpm_ton'] ); ?>">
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
 * TAB 6: Iranian Target Channel Bank CRUD.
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

/**
 * TAB 7: Payment Gateways, Manual User Wallet Adjust & Branding.
 */
function telad_admin_tab_payments( $settings ) {
    $users = get_users( array( 'number' => 100, 'fields' => array( 'ID', 'display_name', 'user_email' ) ) );
    ?>
    <div class="telad-adm-grid-2">
        <form method="post" class="telad-adm-card telad-adm-form">
            <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
            <input type="hidden" name="telad_admin_action" value="save_payments_branding">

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

            <div class="telad-adm-checks">
                <label><input type="checkbox" name="allow_guest_demo" value="1" <?php checked( ! empty( $settings['allow_guest_demo'] ) ); ?>> فعال‌سازی حالت پیش‌نمایش دمو برای کاربران مهمان (لاگین‌نشده)</label>
                <label><input type="checkbox" name="enable_mini_app" value="1" <?php checked( ! empty( $settings['enable_mini_app'] ) ); ?>> پشتیبانی خودکار از مینی‌اپ تلگرام (Telegram WebApp SDK)</label>
            </div>

            <hr class="telad-adm-hr">
            <h3>روش‌های پرداخت ریالی و رمزارزی</h3>

            <label class="telad-check-head"><input type="checkbox" name="pay_shetab_enabled" value="1" <?php checked( ! empty( $settings['pay_shetab_enabled'] ) ); ?>> فعال‌سازی درگاه پرداخت ریالی (شتاب)</label>
            <div class="telad-adm-fields-2">
                <div class="telad-field">
                    <label>درگاه متصل</label>
                    <select name="pay_shetab_gateway">
                        <option value="zarinpal" <?php selected( $settings['pay_shetab_gateway'], 'zarinpal' ); ?>>زرین‌پال (ZarinPal)</option>
                        <option value="zibal" <?php selected( $settings['pay_shetab_gateway'], 'zibal' ); ?>>زیبال (Zibal)</option>
                        <option value="vandar" <?php selected( $settings['pay_shetab_gateway'], 'vandar' ); ?>>وندار (Vandar)</option>
                        <option value="idpay" <?php selected( $settings['pay_shetab_gateway'], 'idpay' ); ?>>آیدی‌پی (IDPay)</option>
                    </select>
                </div>
                <div class="telad-field">
                    <label>مرچنت کد (Merchant ID)</label>
                    <input type="text" dir="ltr" name="pay_shetab_merchant" value="<?php echo esc_attr( $settings['pay_shetab_merchant'] ); ?>" placeholder="xxxxxxxx-xxxx-...">
                </div>
            </div>
            <label style="display:block;margin-bottom:12px;"><input type="checkbox" name="pay_shetab_sandbox" value="1" <?php checked( ! empty( $settings['pay_shetab_sandbox'] ) ); ?>> حالت تست / شارژ آنی آزمایشی (Sandbox)</label>

            <label class="telad-check-head"><input type="checkbox" name="pay_iban_enabled" value="1" <?php checked( ! empty( $settings['pay_iban_enabled'] ) ); ?>> فعال‌سازی واریز شناسه‌دار بانکی</label>
            <div class="telad-adm-fields-2">
                <div class="telad-field">
                    <label>شماره شبا (IBAN)</label>
                    <input type="text" dir="ltr" name="pay_iban_number" value="<?php echo esc_attr( $settings['pay_iban_number'] ); ?>">
                </div>
                <div class="telad-field">
                    <label>نام صاحب حساب</label>
                    <input type="text" name="pay_iban_owner" value="<?php echo esc_attr( $settings['pay_iban_owner'] ); ?>">
                </div>
            </div>

            <label class="telad-check-head"><input type="checkbox" name="pay_crypto_enabled" value="1" <?php checked( ! empty( $settings['pay_crypto_enabled'] ) ); ?>> فعال‌سازی پرداخت با تتر (USDT) / تون (TON)</label>
            <div class="telad-field">
                <label>آدرس کیف‌پول TON / USDT</label>
                <input type="text" dir="ltr" name="pay_crypto_wallet" value="<?php echo esc_attr( $settings['pay_crypto_wallet'] ); ?>" placeholder="UQ... / T...">
            </div>

            <div class="telad-adm-submit-row">
                <button type="submit" class="telad-adm-btn telad-adm-btn-primary">ذخیره تنظیمات پرداخت و برند</button>
            </div>
        </form>

        <form method="post" class="telad-adm-card telad-adm-form">
            <?php wp_nonce_field( 'telad_admin_save', 'telad_admin_nonce' ); ?>
            <input type="hidden" name="telad_admin_action" value="manual_wallet_adjust">

            <div class="telad-adm-card-head">
                <h2>شارژ یا کسر دستی کیف‌پول کاربران</h2>
            </div>
            <p class="telad-adm-muted">برای تأیید واریزهای شناسه‌دار بانکی یا اعطای اعتبار هدیه به کاربران، از این فرم استفاده کنید.</p>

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
                <input type="text" name="adjust_note" value="شارژ کیف‌پول از طریق واریز بانکی (تأیید مدیریت)">
            </div>

            <button type="submit" class="telad-adm-btn telad-adm-btn-primary">اعمال تغییر در کیف‌پول کاربر</button>
        </form>
    </div>
    <?php
}
