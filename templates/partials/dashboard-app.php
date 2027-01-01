<?php
/**
 * TelAd User Dashboard Application Shell (RTL)
 * Views: Dashboard, Create Ad (5 placements + targeting + media), Campaigns, Channel Bank, Wallet (Rial + Crypto),
 * Orders (سفارشات), Support Tickets (تیکت), Settings. Mobile / Telegram Mini App ready.
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$settings    = telad_get_settings();
$brand_name  = ! empty( $settings['brand_name'] ) ? $settings['brand_name'] : 'تل‌اد';
$brand_badge = ! empty( $settings['brand_badge'] ) ? $settings['brand_badge'] : 'نسخه رسمی';
$logo_url    = telad_get_logo_url();
$initial_tab = isset( $telad_initial_tab ) ? $telad_initial_tab : 'dashboard';
$today_fa    = telad_today_jalali();
$plans       = telad_get_speed_plans();
$placements  = telad_placements();
$buttons     = telad_ad_buttons();
$lists       = TelAd_Telegram_Ads_API::get_targeting_lists();
$api_mode    = TelAd_Telegram_Ads_API::get_mode();
$support_tg  = (string) ( $settings['support_telegram'] ?? '' );
$max_upload  = size_format( wp_max_upload_size() );
?>
<div class="telad-app" id="telad-app" dir="rtl" data-initial-tab="<?php echo esc_attr( $initial_tab ); ?>" data-api-mode="<?php echo esc_attr( $api_mode ); ?>">

    <!-- Mobile / Telegram Mini App Top Bar -->
    <header class="telad-mobile-topbar">
        <div class="telad-mobile-brand">
            <img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $brand_name ); ?>" class="telad-logo-img-sm">
            <span class="telad-mobile-brand-name"><?php echo esc_html( $brand_name ); ?></span>
        </div>
        <button type="button" class="telad-mobile-wallet-pill js-nav-trigger" data-tab="wallet">
            <span class="js-wallet-balance-text">۰ تومان</span>
            <span class="telad-mini-plus">+ شارژ</span>
        </button>
    </header>

    <!-- Fixed Right Sidebar (Desktop) -->
    <aside class="telad-sidebar" aria-label="منوی پنل کاربری">
        <div class="telad-sidebar-top">
            <a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="telad-sidebar-brand">
                <img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $brand_name ); ?>" class="telad-sidebar-logo">
                <span class="telad-sidebar-title"><?php echo esc_html( $brand_name ); ?></span>
                <span class="telad-sidebar-badge"><?php echo esc_html( $brand_badge ); ?></span>
            </a>

            <nav class="telad-sidebar-nav">
                <button type="button" class="telad-nav-item" data-tab="dashboard">
                    <svg class="telad-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5"/><path d="M9 21v-6h6v6"/></svg>
                    <span>داشبورد</span>
                </button>

                <button type="button" class="telad-nav-item" data-tab="create">
                    <svg class="telad-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                    <span>ساخت تبلیغ جدید</span>
                </button>

                <button type="button" class="telad-nav-item" data-tab="campaigns">
                    <svg class="telad-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>
                    <span>کمپین‌های من</span>
                </button>

                <button type="button" class="telad-nav-item" data-tab="channels">
                    <svg class="telad-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                    <span>بانک کانال‌ها</span>
                </button>

                <button type="button" class="telad-nav-item" data-tab="wallet">
                    <svg class="telad-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-2"/><path d="M3 7h16a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2h-4a2 2 0 0 1-2-2v-2a2 2 0 0 1 2-2h6"/></svg>
                    <span>کیف‌پول ریالی</span>
                </button>

                <button type="button" class="telad-nav-item" data-tab="orders">
                    <svg class="telad-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                    <span>سفارشات</span>
                </button>

                <button type="button" class="telad-nav-item" data-tab="tickets">
                    <svg class="telad-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z"/><path d="M8 9h8M8 13h5"/></svg>
                    <span>پشتیبانی (تیکت)</span>
                    <span class="telad-nav-badge" id="telad-nav-ticket-badge" style="display:none;">۰</span>
                </button>

                <button type="button" class="telad-nav-item" data-tab="settings">
                    <svg class="telad-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.01a1.65 1.65 0 0 0 .99-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.01a1.65 1.65 0 0 0 1.51.99H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg>
                    <span>تنظیمات</span>
                </button>
            </nav>
        </div>

        <div class="telad-sidebar-bottom">
            <div class="telad-wallet-widget">
                <div class="telad-wallet-widget-head">
                    <span>موجودی کیف‌پول:</span>
                    <svg class="telad-ico-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.66 3.13 3 7 3s7-1.34 7-3V6"/><path d="M5 12v6c0 1.66 3.13 3 7 3s7-1.34 7-3v-6"/></svg>
                </div>
                <div class="telad-wallet-widget-val js-wallet-balance-text">۰ تومان</div>
                <button type="button" class="telad-btn telad-btn-primary telad-btn-block js-nav-trigger" data-tab="wallet">+ شارژ حساب</button>
            </div>

            <?php if ( current_user_can( 'manage_options' ) ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=telad-admin' ) ); ?>" class="telad-admin-shortcut">
                    تنظیمات مدیریت و مدل‌های AI ↗
                </a>
            <?php elseif ( ! is_user_logged_in() ) : ?>
                <a href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>" class="telad-admin-shortcut">
                    ورود به حساب کاربری واقعی ↗
                </a>
            <?php endif; ?>
        </div>
    </aside>

    <!-- Main Workspace -->
    <main class="telad-main">

        <!-- Guest Demo Banner -->
        <div class="telad-demo-banner" id="telad-demo-banner" style="display:none;">
            <span>حالت پیش‌نمایش تعاملی فعال است — برای ثبت واقعی کمپین و شارژ کیف‌پول وارد حساب کاربری خود شوید.</span>
            <a href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>" class="telad-btn telad-btn-primary telad-btn-xs">ورود / ثبت‌نام</a>
        </div>

        <?php if ( 'demo' === $api_mode ) : ?>
            <div class="telad-mode-note" title="برای ارسال واقعی، مدیر باید حالت «پل سرور خارج» را فعال کند.">
                <span class="telad-mode-note-dot"></span>
                حالت آزمایشی (دمو): تبلیغ‌ها ثبت می‌شوند ولی هنوز به Telegram Ads ارسال نمی‌شوند.
            </div>
        <?php endif; ?>

        <!-- ==========================================================
             VIEW 1: MAIN DASHBOARD
        ========================================================== -->
        <section class="telad-view is-active" data-view="dashboard">
            <div class="telad-page-header">
                <div class="telad-page-heading">
                    <h1>داشبورد عملکرد کمپین‌ها</h1>
                    <p class="telad-page-sub">امروز: <?php echo esc_html( $today_fa ); ?></p>
                </div>
                <div class="telad-header-controls">
                    <select class="telad-select-pill" id="telad-chart-range" aria-label="بازه زمانی">
                        <option value="7d">۷ روز گذشته</option>
                        <option value="30d">۳۰ روز گذشته</option>
                    </select>
                    <button type="button" class="telad-btn telad-btn-primary js-nav-trigger" data-tab="create">+ ساخت تبلیغ جدید</button>
                </div>
            </div>

            <div class="telad-kpi-grid">
                <div class="telad-card telad-kpi-card">
                    <div class="telad-kpi-top">
                        <span class="telad-kpi-title">موجودی کیف‌پول</span>
                        <button type="button" class="telad-link-sm js-nav-trigger" data-tab="wallet">+ شارژ سریع</button>
                    </div>
                    <div class="telad-kpi-value js-wallet-balance-text">۰ تومان</div>
                </div>

                <div class="telad-card telad-kpi-card">
                    <div class="telad-kpi-top">
                        <span class="telad-kpi-title">کمپین‌های فعال</span>
                        <span class="telad-dot-green"></span>
                    </div>
                    <div class="telad-kpi-value" id="kpi-active-campaigns">۰ کمپین</div>
                </div>

                <div class="telad-card telad-kpi-card">
                    <div class="telad-kpi-top">
                        <span class="telad-kpi-title">بازدید کل</span>
                        <span class="telad-ico-circle">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                        </span>
                    </div>
                    <div class="telad-kpi-value-row">
                        <span class="telad-kpi-value" id="kpi-weekly-views">۰</span>
                        <span class="telad-trend-pill" id="kpi-views-trend">۰٪</span>
                    </div>
                </div>

                <div class="telad-card telad-kpi-card">
                    <div class="telad-kpi-top">
                        <span class="telad-kpi-title">کلیک / عضویت / اقدام</span>
                        <span class="telad-ico-circle telad-ico-blue">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </span>
                    </div>
                    <div class="telad-kpi-value-row">
                        <span class="telad-kpi-value" id="kpi-conversions">۰</span>
                        <span class="telad-trend-pill" id="kpi-conversions-trend">۰٪</span>
                    </div>
                </div>
            </div>

            <div class="telad-card telad-chart-card">
                <div class="telad-card-head">
                    <h2>نمودار بازدید و مصرف بودجه</h2>
                    <div class="telad-mini-segment" id="telad-chart-metric-switch">
                        <button type="button" class="is-active" data-metric="views">بازدید</button>
                        <button type="button" data-metric="spend">هزینه</button>
                    </div>
                </div>
                <div class="telad-chart-wrap" id="telad-chart-container"></div>
            </div>

            <div class="telad-card">
                <div class="telad-card-head telad-card-head-wrap">
                    <h2>کمپین‌های اخیر</h2>
                    <div class="telad-filter-pills" id="dashboard-campaign-filters">
                        <button type="button" class="telad-filter-pill is-active" data-status="all">همه</button>
                        <button type="button" class="telad-filter-pill" data-status="active">در حال اجرا</button>
                        <button type="button" class="telad-filter-pill" data-status="in_review">در صف بررسی</button>
                        <button type="button" class="telad-filter-pill" data-status="declined">رد شده</button>
                    </div>
                </div>
                <div class="telad-table-responsive">
                    <table class="telad-table">
                        <thead>
                            <tr>
                                <th>نام کمپین و مقصد</th>
                                <th>جایگاه</th>
                                <th>وضعیت</th>
                                <th>بازدید</th>
                                <th>پیشرفت بودجه</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody id="dashboard-campaigns-tbody"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- ==========================================================
             VIEW 2: CREATE NEW AD
        ========================================================== -->
        <section class="telad-view" data-view="create">
            <div class="telad-page-header telad-create-header">
                <div class="telad-page-heading">
                    <h1>ساخت تبلیغ جدید</h1>
                    <p class="telad-page-sub">هدف یا زمینه کاری را بنویسید؛ هوش مصنوعی متن و کانال‌ها را آماده می‌کند — یا خودتان دستی بسازید</p>
                </div>
                <div class="telad-mode-switcher" id="telad-mode-switcher">
                    <button type="button" class="telad-mode-btn is-active" data-mode="ai">
                        <svg class="telad-ico-spark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9Z"/><path d="M19 3l.7 1.8L21.5 5.5l-1.8.7L19 8l-.7-1.8-1.8-.7 1.8-.7Z"/></svg>
                        هوشمند
                    </button>
                    <button type="button" class="telad-mode-btn" data-mode="manual">
                        <svg class="telad-ico-spark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                        دستی
                    </button>
                </div>
            </div>

            <!-- Shared: placement pills -->
            <div class="telad-place-pills" id="placement-grid" role="tablist" aria-label="جایگاه نمایش تبلیغ">
                <?php $first = true; foreach ( $placements as $pid => $pl ) : ?>
                    <button type="button" class="telad-place-pill <?php echo $first ? 'is-selected' : ''; ?>"
                        data-placement="<?php echo esc_attr( $pid ); ?>"
                        data-target="<?php echo esc_attr( $pl['target'] ); ?>"
                        title="<?php echo esc_attr( $pl['desc'] ); ?>">
                        <span class="telad-place-ico"><?php echo esc_html( $pl['icon'] ); ?></span>
                        <strong><?php echo esc_html( $pl['short'] ); ?></strong>
                    </button>
                <?php $first = false; endforeach; ?>
                <span class="telad-target-tag" id="target-type-tag"></span>
            </div>

            <div class="telad-create-grid">
                <div class="telad-create-form-col">

                    <!-- ============ AI MODE (default) — step-by-step wizard ============ -->
                    <div class="telad-create-panel is-active" id="telad-ai-panel">
                        <div class="telad-wizard" id="ai-wizard" data-step="1">
                            <div class="telad-stepper" id="ai-stepper" role="tablist">
                                <button type="button" class="telad-stepper-item is-active" data-step="1"><span class="telad-stepper-dot">۱</span><span class="telad-stepper-label">مقصد</span></button>
                                <span class="telad-stepper-line"></span>
                                <button type="button" class="telad-stepper-item" data-step="2"><span class="telad-stepper-dot">۲</span><span class="telad-stepper-label">بودجه و هدف</span></button>
                                <span class="telad-stepper-line"></span>
                                <button type="button" class="telad-stepper-item" data-step="3"><span class="telad-stepper-dot">۳</span><span class="telad-stepper-label">متن تبلیغ</span></button>
                                <span class="telad-stepper-line"></span>
                                <button type="button" class="telad-stepper-item" data-step="4"><span class="telad-stepper-dot">۴</span><span class="telad-stepper-label">بازبینی و پرداخت</span></button>
                            </div>

                            <!-- Step 1: destination -->
                            <div class="telad-card telad-step telad-wizard-panel is-active" data-wstep="1">
                                <div class="telad-step-head">
                                    <span class="telad-step-ico">🎯</span>
                                    <div>
                                        <h3>آیدی کانال یا ربات مقصد</h3>
                                        <p>کاربر پس از کلیک روی تبلیغ کجا می‌رود؟ آیدی کانال یا ربات خود را وارد کنید (آیدی رقیب هم برای مشاهده کار می‌کند)</p>
                                    </div>
                                </div>
                                <div class="telad-handle-field">
                                    <span class="telad-handle-prefix">t.me/</span>
                                    <input type="text" id="ai-target-handle" dir="ltr" autocomplete="off" placeholder="your_channel" data-handle-for="ai">
                                </div>
                                <div class="telad-handle-card" id="ai-handle-card"></div>
                                <div class="telad-wizard-tip" id="ai-step1-tip">
                                    <strong>نکته:</strong> طبق قوانین Telegram Ads کانال مقصد باید عمومی و دارای حداقل <span class="js-min-subs"><?php echo esc_html( telad_fa_digits( number_format( (int) ( $settings['min_channel_subs'] ?? 1000 ) ) ) ); ?></span> عضو باشد.
                                </div>
                                <div class="telad-wizard-nav">
                                    <span class="telad-wizard-counter">مرحله ۱ از ۴</span>
                                    <button type="button" class="telad-btn telad-btn-primary telad-btn-lg" data-wdir="next">ادامه: بودجه و هدف</button>
                                </div>
                            </div>

                            <!-- Step 2: budget, speed & goal -->
                            <div class="telad-card telad-step telad-wizard-panel" data-wstep="2">
                                <div class="telad-step-head">
                                    <span class="telad-step-ico">💰</span>
                                    <div>
                                        <h3>بودجه، سرعت نمایش و هدف تبلیغ</h3>
                                        <p>مبلغ کمپین و نوع هدف را مشخص کنید؛ هوش مصنوعی متن‌های مناسب می‌سازد</p>
                                    </div>
                                </div>
                                <label for="ai-budget" class="telad-mt">بودجه کمپین (تومان)</label>
                                <div class="telad-input-with-unit">
                                    <input type="number" id="ai-budget" step="100000" min="<?php echo (int) ( $settings['min_budget'] ?? 500000 ); ?>" value="4000000">
                                    <span class="telad-unit-label">تومان</span>
                                </div>
                                <div class="telad-preset-pills" id="ai-budget-presets">
                                    <button type="button" data-amount="2000000">۲ میلیون</button>
                                    <button type="button" class="is-active" data-amount="4000000">۴ میلیون</button>
                                    <button type="button" data-amount="10000000">۱۰ میلیون</button>
                                </div>
                                <label class="telad-mt">سرعت نمایش</label>
                                <div class="telad-speed-grid" id="ai-speed-grid">
                                    <?php foreach ( $plans as $plan ) :
                                        $is_rec = ! empty( $plan['recommended'] );
                                        ?>
                                        <button type="button" class="telad-speed-card <?php echo $is_rec ? 'is-selected' : ''; ?>" data-slug="<?php echo esc_attr( $plan['slug'] ); ?>" data-price10k="<?php echo (int) $plan['price_per_10k']; ?>">
                                            <div class="telad-speed-head">
                                                <strong><?php echo esc_html( $plan['name'] ); ?></strong>
                                                <?php if ( $is_rec ) : ?><span class="telad-rec-badge">✓ پیشنهادی</span><?php endif; ?>
                                            </div>
                                            <span class="telad-speed-sub"><?php echo esc_html( $plan['subtitle'] ); ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                                <label for="ai-goal" class="telad-mt">هدف یا زمینه کاری تبلیغ</label>
                                <textarea id="ai-goal" rows="3" class="telad-input telad-goal-textarea" maxlength="400" placeholder="مثلاً: فروش دوره‌های آنلاین زبان انگلیسی برای نوجوانان، جذب عضو واقعی برای کانال اخبار ورزشی، معرفی ربات رصد بازار بورس..."></textarea>
                                <div class="telad-goal-chips" id="ai-goal-chips">
                                    <button type="button" data-goal="جذب عضو واقعی برای کانال">جذب عضو</button>
                                    <button type="button" data-goal="افزایش فروش محصولات فروشگاه آنلاین">افزایش فروش</button>
                                    <button type="button" data-goal="معرفی و استارت ربات تلگرام">استارت ربات</button>
                                    <button type="button" data-goal="برندینگ و افزایش بازدید کانال">برندینگ</button>
                                    <button type="button" data-goal="فروش دوره آموزشی آنلاین">دوره آموزشی</button>
                                </div>
                                <div class="telad-wizard-nav">
                                    <button type="button" class="telad-btn telad-btn-outline telad-btn-lg" data-wdir="prev">بازگشت</button>
                                    <span class="telad-wizard-counter">مرحله ۲ از ۴</span>
                                    <button type="button" class="telad-btn telad-btn-primary telad-btn-lg telad-btn-ai" data-wdir="generate" id="btn-generate-ai-campaign">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;vertical-align:-3px;margin-left:6px;"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9Z"/></svg>
                                        ساخت متن تبلیغ و ادامه
                                    </button>
                                </div>
                            </div>

                            <!-- Step 3: copy & channels -->
                            <div class="telad-card telad-step telad-wizard-panel" data-wstep="3">
                                <div class="telad-step-head">
                                    <span class="telad-step-ico">✍️</span>
                                    <div>
                                        <h3>انتخاب متن تبلیغ و کانال‌های هدف</h3>
                                        <p>روی هر متن کلیک کنید تا پیش‌نمایش زنده کنار صفحه به‌روز شود</p>
                                    </div>
                                </div>
                                <div class="telad-ai-variants-list" id="ai-variants-list"></div>
                                <details class="telad-advanced">
                                    <summary>کانال‌های هدف پیشنهادی — <span id="ai-selected-channels-count">۰ کانال منتخب</span></summary>
                                    <div class="telad-ai-channels-list" id="ai-channels-list"></div>
                                </details>
                                <div class="telad-wizard-nav">
                                    <button type="button" class="telad-btn telad-btn-outline telad-btn-lg" data-wdir="prev">بازگشت</button>
                                    <span class="telad-wizard-counter">مرحله ۳ از ۴</span>
                                    <button type="button" class="telad-btn telad-btn-primary telad-btn-lg" data-wdir="next">ادامه: بازبینی سفارش</button>
                                </div>
                            </div>

                            <!-- Step 4: review & pay -->
                            <div class="telad-card telad-step telad-wizard-panel" data-wstep="4">
                                <div class="telad-step-head">
                                    <span class="telad-step-ico">🧾</span>
                                    <div>
                                        <h3>بازبینی و پرداخت</h3>
                                        <p>پیش از پرداخت، خلاصه‌ی سفارش را بررسی کنید</p>
                                    </div>
                                </div>
                                <div class="telad-review-list">
                                    <div class="telad-review-row"><span>مقصد تبلیغ</span><strong id="ai-review-handle" dir="auto">—</strong></div>
                                    <div class="telad-review-row"><span>جایگاه نمایش</span><strong id="ai-review-placement">—</strong></div>
                                    <div class="telad-review-row"><span>سرعت نمایش</span><strong id="ai-review-speed">—</strong></div>
                                    <div class="telad-review-row"><span>بودجه کمپین</span><strong id="ai-review-budget">—</strong></div>
                                    <div class="telad-review-row"><span>تخمین نمایش</span><strong id="ai-review-views">—</strong></div>
                                    <div class="telad-review-row"><span>کانال‌های هدف</span><strong id="ai-review-channels">—</strong></div>
                                    <div class="telad-review-row telad-review-text"><span>متن تبلیغ</span><p id="ai-review-text">—</p></div>
                                </div>
                                <div class="telad-wizard-nav">
                                    <button type="button" class="telad-btn telad-btn-outline telad-btn-lg" data-wdir="prev">بازگشت</button>
                                    <span class="telad-wizard-counter">مرحله ۴ از ۴</span>
                                    <button type="button" class="telad-btn telad-btn-primary telad-btn-lg telad-btn-pay" id="btn-submit-ai-campaign">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;vertical-align:-3px;margin-left:6px;"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M16 12h4"/></svg>
                                        پرداخت و ارسال خودکار
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ============ MANUAL MODE ============ -->
                    <div class="telad-create-panel" id="telad-manual-panel">
                        <div class="telad-card telad-step">
                            <div class="telad-step-head">
                                <span class="telad-step-num">۱</span>
                                <div>
                                    <h3>مقصد تبلیغ</h3>
                                    <p>کاربر پس از کلیک روی تبلیغ به کجا می‌رود؟</p>
                                </div>
                            </div>
                            <div class="telad-seg telad-seg-sm" id="promote-type-seg">
                                <button type="button" class="is-active" data-type="channel">کانال / ربات / کاربر تلگرام</button>
                                <button type="button" data-type="website">وب‌سایت (لینک خارجی)</button>
                            </div>

                            <div id="promote-channel-box">
                                <div class="telad-handle-field">
                                    <span class="telad-handle-prefix">t.me/</span>
                                    <input type="text" id="manual-target-handle" dir="ltr" autocomplete="off" placeholder="your_channel" data-handle-for="manual">
                                </div>
                                <div class="telad-handle-card" id="manual-handle-card"></div>
                            </div>

                            <div id="promote-website-box" style="display:none;">
                                <div class="telad-field-inline-grid">
                                    <div>
                                        <label for="manual-promote-url">آدرس وب‌سایت مقصد</label>
                                        <input type="url" id="manual-promote-url" dir="ltr" class="telad-input" placeholder="https://example.com/shop">
                                    </div>
                                    <div>
                                        <label for="manual-website-name">نام نمایشی سایت (حداکثر ۴۰ کاراکتر)</label>
                                        <input type="text" id="manual-website-name" class="telad-input" maxlength="40" placeholder="مثلاً: فروشگاه مای‌شاپ">
                                    </div>
                                    <div>
                                        <label for="manual-website-button">دکمه اقدام (CTA)</label>
                                        <select id="manual-website-button" class="telad-input">
                                            <?php foreach ( $buttons as $bk => $bl ) : ?>
                                                <option value="<?php echo esc_attr( $bk ); ?>"><?php echo esc_html( $bl ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="telad-card telad-step">
                            <div class="telad-step-head">
                                <span class="telad-step-num">۲</span>
                                <div>
                                    <h3>متن تبلیغ</h3>
                                    <p>حداکثر ۱۶۰ کاراکتر، بدون خط اضافه</p>
                                </div>
                            </div>
                            <div class="telad-label-row">
                                <label for="manual-campaign-title">نام کمپین (داخلی)</label>
                                <button type="button" class="telad-ai-inline-btn" id="btn-suggest-names">✨ پیشنهاد نام</button>
                            </div>
                            <input type="text" id="manual-campaign-title" class="telad-input" value="تخفیف ویژه فروشگاه" placeholder="مثلاً: کمپین جذب عضو بهاره">
                            <div class="telad-name-suggestions" id="manual-name-suggestions" style="display:none;"></div>
                            <div class="telad-textarea-wrap">
                                <textarea id="manual-ad-text" rows="3" maxlength="180" placeholder="متن کوتاه و جذاب تبلیغ خود را وارد کنید...">بزرگ‌ترین تخفیف فصل فروشگاه آنلاین مای‌شاپ شروع شد! تا ۵۰٪ تخفیف روی تمامی محصولات دیجیتال و پوشاک. برای مشاهده کلیک کنید</textarea>
                                <span class="telad-char-counter" id="manual-char-counter">۰ / ۱۶۰ کاراکتر</span>
                            </div>
                            <div class="telad-policy-pills">
                                <span class="telad-policy-pill is-ok" id="check-no-nl">✓ بدون خط اضافه</span>
                                <span class="telad-policy-pill is-ok" id="check-lang">✓ زبان هماهنگ</span>
                                <span class="telad-policy-pill is-ok" id="check-rules">✓ تأیید قوانین تلگرام</span>
                            </div>
                        </div>

                        <div class="telad-card telad-step">
                            <div class="telad-step-head">
                                <span class="telad-step-num">۳</span>
                                <div>
                                    <h3>هدف‌گیری مخاطب</h3>
                                    <p>تبلیغ در چه کانال‌ها، ربات‌ها یا برای چه کاربرانی نمایش داده شود؟</p>
                                </div>
                            </div>
                            <div class="telad-target-panel" id="manual-targeting-panel"></div>
                        </div>

                        <div class="telad-card telad-step">
                            <div class="telad-step-head">
                                <span class="telad-step-num">۴</span>
                                <div>
                                    <h3>سرعت نمایش و بودجه</h3>
                                    <p>اولویت مزایده و مبلغ کمپین</p>
                                </div>
                            </div>
                            <div class="telad-speed-grid" id="manual-speed-grid">
                                <?php foreach ( $plans as $plan ) :
                                    $is_rec = ! empty( $plan['recommended'] );
                                    ?>
                                    <button type="button"
                                        class="telad-speed-card <?php echo $is_rec ? 'is-selected' : ''; ?>"
                                        data-slug="<?php echo esc_attr( $plan['slug'] ); ?>"
                                        data-price10k="<?php echo (int) $plan['price_per_10k']; ?>">
                                        <div class="telad-speed-head">
                                            <strong><?php echo esc_html( $plan['name'] ); ?></strong>
                                            <?php if ( $is_rec ) : ?>
                                                <span class="telad-rec-badge">✓ پیشنهادی</span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="telad-speed-sub"><?php echo esc_html( $plan['subtitle'] ); ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                            <label for="manual-budget" class="telad-mt">بودجه کمپین (تومان)</label>
                            <div class="telad-input-with-unit">
                                <input type="number" id="manual-budget" step="100000" min="<?php echo (int) ( $settings['min_budget'] ?? 500000 ); ?>" value="5000000">
                                <span class="telad-unit-label">تومان</span>
                            </div>
                            <div class="telad-preset-pills" id="manual-budget-presets">
                                <button type="button" data-amount="2000000">۲ میلیون</button>
                                <button type="button" class="is-active" data-amount="5000000">۵ میلیون</button>
                                <button type="button" data-amount="10000000">۱۰ میلیون</button>
                            </div>
                        </div>

                        <div class="telad-card telad-step">
                            <details class="telad-advanced telad-advanced-flat">
                                <summary>تنظیمات پیشرفته Telegram Ads (اختیاری)</summary>
                                <div class="telad-field-inline-grid">
                                    <div>
                                        <label for="manual-frequency">تعداد نمایش به هر کاربر (۱ تا ۴)</label>
                                        <input type="number" id="manual-frequency" min="1" max="4" value="1" class="telad-input">
                                    </div>
                                    <div>
                                        <label for="manual-daily-limit">سقف هزینه روزانه (۰ = نامحدود)</label>
                                        <input type="number" id="manual-daily-limit" min="0" step="100000" value="0" class="telad-input">
                                    </div>
                                    <div>
                                        <label for="manual-activate-date">تاریخ شروع (شمسی YYYY/MM/DD)</label>
                                        <input type="text" id="manual-activate-date" dir="ltr" class="telad-input" placeholder="1405/10/15">
                                    </div>
                                    <div>
                                        <label for="manual-activate-time">ساعت شروع</label>
                                        <input type="time" id="manual-activate-time" value="00:00" class="telad-input">
                                    </div>
                                    <div>
                                        <label for="manual-deactivate-date">تاریخ پایان (شمسی)</label>
                                        <input type="text" id="manual-deactivate-date" dir="ltr" class="telad-input" placeholder="اختیاری">
                                    </div>
                                    <div class="telad-check-inline">
                                        <label><input type="checkbox" id="manual-show-userpic"> نمایش تصویر پروفایل در تبلیغ</label>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>

                <!-- Preview column (shared, live) -->
                <aside class="telad-preview-col">
                    <div class="telad-card telad-preview-card">
                        <div class="telad-preview-tabs" id="preview-tabs">
                            <button type="button" class="is-active" data-ptab="live">تبلیغ شما · زنده</button>
                            <button type="button" data-ptab="sample">نمونه واقعی تلگرام</button>
                        </div>
                        <div class="telad-preview-stage" id="telad-mock"></div>
                        <p class="telad-preview-label" id="preview-placement-label"></p>
                    </div>

                    <div class="telad-card telad-summary-card" id="manual-summary-card">
                        <h2 class="telad-card-title-sm">خلاصه سفارش</h2>
                        <div class="telad-summary-rows">
                            <div class="telad-summary-row">
                                <span>جایگاه:</span>
                                <strong id="summary-placement">پست کانال‌ها</strong>
                            </div>
                            <div class="telad-summary-row">
                                <span>تخمین نمایش:</span>
                                <strong id="summary-est-views">~۰ نمایش</strong>
                            </div>
                            <div class="telad-summary-row">
                                <span>هزینه هر ۱۰۰۰ نمایش:</span>
                                <strong id="summary-cpm">۰ تومان</strong>
                            </div>
                            <div class="telad-summary-row">
                                <span>وضعیت ارسال:</span>
                                <strong id="summary-send-mode">ثبت خودکار با API</strong>
                            </div>
                        </div>
                        <div class="telad-summary-divider"></div>
                        <div class="telad-summary-total">
                            <span>مبلغ قابل پرداخت:</span>
                            <strong id="summary-total-toman">۰ تومان</strong>
                        </div>
                        <button type="button" class="telad-btn telad-btn-primary telad-btn-lg telad-btn-block" id="btn-submit-manual-campaign">
                            پرداخت و اجرای خودکار تبلیغ
                        </button>
                    </div>
                </aside>
            </div>
        </section>

        <!-- ==========================================================
             VIEW 3: MY CAMPAIGNS
        ========================================================== -->
        <section class="telad-view" data-view="campaigns">
            <div class="telad-page-header">
                <div class="telad-page-heading">
                    <h1>کمپین‌های من</h1>
                    <p class="telad-page-sub">داشبورد / مدیریت کامل کمپین‌ها</p>
                </div>
                <div class="telad-header-controls">
                    <input type="search" id="campaigns-search-input" class="telad-search-input" placeholder="جست‌وجو در کمپین‌ها یا آیدی...">
                    <button type="button" class="telad-btn telad-btn-primary js-nav-trigger" data-tab="create">+ کمپین جدید</button>
                </div>
            </div>

            <div class="telad-card">
                <div class="telad-card-head telad-card-head-wrap">
                    <div class="telad-filter-pills" id="all-campaigns-filters">
                        <button type="button" class="telad-filter-pill is-active" data-status="all">همه</button>
                        <button type="button" class="telad-filter-pill" data-status="active">در حال اجرا</button>
                        <button type="button" class="telad-filter-pill" data-status="in_review">در صف بررسی</button>
                        <button type="button" class="telad-filter-pill" data-status="paused">متوقف</button>
                        <button type="button" class="telad-filter-pill" data-status="declined">رد شده</button>
                        <button type="button" class="telad-filter-pill" data-status="completed">تکمیل شده</button>
                    </div>
                </div>
                <div class="telad-table-responsive">
                    <table class="telad-table">
                        <thead>
                            <tr>
                                <th>نام کمپین و مقصد</th>
                                <th>حالت / جایگاه</th>
                                <th>وضعیت</th>
                                <th>بازدید</th>
                                <th>پیشرفت بودجه</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody id="all-campaigns-tbody"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- ==========================================================
             VIEW 4: CHANNEL BANK
        ========================================================== -->
        <section class="telad-view" data-view="channels">
            <div class="telad-page-header">
                <div class="telad-page-heading">
                    <h1>بانک کانال‌های هدفمند فارسی</h1>
                    <p class="telad-page-sub">کانال‌های پربازدید آماده هدف‌گیری در جایگاه «پست کانال‌ها»</p>
                </div>
                <div class="telad-header-controls">
                    <input type="search" id="channel-bank-search" class="telad-search-input" placeholder="جست‌وجوی نام یا @آیدی کانال...">
                </div>
            </div>

            <div class="telad-filter-pills telad-mb-16" id="channel-bank-categories">
                <button type="button" class="telad-filter-pill is-active" data-cat="all">همه دسته‌ها</button>
                <button type="button" class="telad-filter-pill" data-cat="آموزشی">آموزشی</button>
                <button type="button" class="telad-filter-pill" data-cat="تکنولوژی">تکنولوژی</button>
                <button type="button" class="telad-filter-pill" data-cat="کسب‌وکار">کسب‌وکار</button>
                <button type="button" class="telad-filter-pill" data-cat="مالی و اقتصاد">مالی و اقتصاد</button>
                <button type="button" class="telad-filter-pill" data-cat="فروشگاهی">فروشگاهی</button>
                <button type="button" class="telad-filter-pill" data-cat="ورزشی">ورزشی</button>
            </div>

            <div class="telad-channel-bank-grid" id="channel-bank-grid"></div>
        </section>

        <!-- ==========================================================
             VIEW 5: WALLET (Rial gateway + Crypto)
        ========================================================== -->
        <section class="telad-view" data-view="wallet">
            <div class="telad-page-header">
                <div class="telad-page-heading">
                    <h1>کیف‌پول ریالی</h1>
                    <p class="telad-page-sub">امروز: <?php echo esc_html( $today_fa ); ?> / شارژ با درگاه بانکی یا رمزارز</p>
                </div>
                <div class="telad-header-controls">
                    <button type="button" class="telad-btn telad-btn-ghost-sm js-nav-trigger" data-tab="orders">سفارشات من</button>
                    <button type="button" class="telad-btn telad-btn-primary js-nav-trigger" data-tab="create">+ ساخت تبلیغ جدید</button>
                </div>
            </div>

            <div class="telad-wallet-top-grid">
                <div class="telad-card">
                    <h2 class="telad-card-title-md">افزایش موجودی کیف‌پول</h2>

                    <div class="telad-wallet-balance-hero">
                        <div class="telad-wallet-ico-box">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M16 12h4"/></svg>
                        </div>
                        <div>
                            <div class="telad-wallet-hero-val">موجودی فعلی: <strong class="js-wallet-balance-text">۰ تومان</strong></div>
                            <p class="telad-wallet-hero-note">بودجه تبلیغات ردشده یا متوقف‌شده به‌صورت خودکار به کیف‌پول برمی‌گردد</p>
                        </div>
                    </div>

                    <div class="telad-amount-presets" id="wallet-amount-presets">
                        <button type="button" class="telad-amount-btn" data-amount="2000000">۲,۰۰۰,۰۰۰ تومان</button>
                        <button type="button" class="telad-amount-btn is-selected" data-amount="5000000"><span class="check-dot">✓</span> ۵,۰۰۰,۰۰۰ تومان</button>
                        <button type="button" class="telad-amount-btn" data-amount="10000000">۱۰,۰۰۰,۰۰۰ تومان</button>
                        <button type="button" class="telad-amount-btn" data-amount="20000000">۲۰,۰۰۰,۰۰۰ تومان</button>
                    </div>

                    <div class="telad-form-group">
                        <label for="wallet-custom-amount">مبلغ دلخواه (تومان)</label>
                        <div class="telad-input-with-unit">
                            <input type="number" id="wallet-custom-amount" step="100000" min="200000" value="5000000">
                            <span class="telad-unit-label">تومان</span>
                        </div>
                    </div>

                    <div class="telad-form-group">
                        <label>روش پرداخت</label>
                        <div class="telad-payment-methods" id="wallet-payment-methods"></div>
                        <div class="telad-payment-empty" id="wallet-payment-empty" style="display:none;">
                            روش پرداخت فعالی توسط مدیر تنظیم نشده است. لطفاً با پشتیبانی در تماس باشید.
                        </div>
                    </div>

                    <!-- Crypto deposit flow (shown only for crypto methods) -->
                    <div class="telad-crypto-box" id="wallet-crypto-box" style="display:none;">
                        <div class="telad-crypto-head">
                            <strong id="crypto-label">Gram (TON)</strong>
                            <span class="telad-cat-pill" id="crypto-network">شبکه TON</span>
                        </div>
                        <div class="telad-crypto-amount">
                            <span>مبلغ دقیق قابل واریز:</span>
                            <strong dir="ltr" id="crypto-amount">۰</strong>
                            <span class="telad-muted-sm" id="crypto-rate"></span>
                        </div>
                        <div class="telad-label-row"><label>آدرس کیف‌پول مقصد</label></div>
                        <div class="telad-addr-row">
                            <code dir="ltr" id="crypto-address"></code>
                            <button type="button" class="telad-btn-ghost-sm" id="btn-copy-crypto-address">کپی آدرس</button>
                        </div>
                        <p class="telad-crypto-warn">مبلغ را <strong>دقیقاً برابر مقدار بالا</strong> و روی <strong>همین شبکه</strong> واریز کنید. ارسال روی شبکه اشتباه باعث از دست رفتن وجه می‌شود.</p>
                        <div class="telad-form-group" style="margin-bottom:10px;">
                            <label for="crypto-txhash">هش تراکنش (TxID) پس از واریز</label>
                            <input type="text" id="crypto-txhash" dir="ltr" class="telad-input" placeholder="هش تراکنش را از کیف پول یا صرافی کپی کنید">
                        </div>
                    </div>

                    <button type="button" class="telad-btn telad-btn-primary telad-btn-lg telad-btn-block" id="btn-wallet-topup">
                        پرداخت آنلاین و شارژ آنی
                    </button>
                </div>

                <div class="telad-card">
                    <h2 class="telad-card-title-md">محاسبه‌گر شفاف بازدید</h2>
                    <div class="telad-calc-box">
                        <p class="telad-calc-sub" id="calc-budget-label">برآورد بازدید برای ۵,۰۰۰,۰۰۰ تومان</p>
                        <div class="telad-calc-big" id="calc-views-big">۰ بازدید</div>
                        <p class="telad-calc-plan">در پلن نرمال</p>

                        <input type="range" id="wallet-calc-slider" class="telad-range-slider" min="500000" max="50000000" step="500000" value="5000000">

                        <p class="telad-calc-fee">بدون کارمزد مخفی</p>

                        <ul class="telad-calc-specs">
                            <li>اولویت نمایش: متوسط</li>
                            <li id="calc-cpv-line">میانگین هزینه هر بازدید: ۰ تومان</li>
                            <li>حداقل زمان شروع: کمتر از ۳۰ دقیقه</li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="telad-card">
                <div class="telad-card-head telad-card-head-wrap">
                    <h2>تاریخچه تراکنش‌ها</h2>
                    <div class="telad-filter-pills" id="wallet-tx-filters">
                        <button type="button" class="telad-filter-pill is-active" data-type="all">همه تراکنش‌ها</button>
                        <button type="button" class="telad-filter-pill" data-type="deposit">واریزها</button>
                        <button type="button" class="telad-filter-pill" data-type="spend">برداشت‌ها</button>
                        <button type="button" class="telad-filter-pill" data-type="refund">بازگشت بودجه</button>
                    </div>
                </div>
                <div class="telad-table-responsive">
                    <table class="telad-table">
                        <thead>
                            <tr>
                                <th>تاریخ</th>
                                <th>شرح تراکنش</th>
                                <th>مبلغ (تومان)</th>
                                <th>وضعیت</th>
                                <th>رسید</th>
                            </tr>
                        </thead>
                        <tbody id="wallet-tx-tbody"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- ==========================================================
             VIEW 6: ORDERS (سفارشات)
        ========================================================== -->
        <section class="telad-view" data-view="orders">
            <div class="telad-page-header">
                <div class="telad-page-heading">
                    <h1>سفارشات من</h1>
                    <p class="telad-page-sub">تمام سفارشات شارژ کیف‌پول (درگاه بانکی و رمزارز)</p>
                </div>
                <div class="telad-header-controls">
                    <button type="button" class="telad-btn telad-btn-primary js-nav-trigger" data-tab="wallet">+ شارژ جدید</button>
                </div>
            </div>

            <div class="telad-order-stats" id="order-stats"></div>

            <div class="telad-card">
                <div class="telad-card-head telad-card-head-wrap">
                    <h2>لیست سفارشات</h2>
                    <div class="telad-filter-pills" id="orders-filters">
                        <button type="button" class="telad-filter-pill is-active" data-status="all">همه</button>
                        <button type="button" class="telad-filter-pill" data-status="pending">در انتظار تأیید</button>
                        <button type="button" class="telad-filter-pill" data-status="success">تأیید شده</button>
                        <button type="button" class="telad-filter-pill" data-status="rejected">رد شده</button>
                    </div>
                </div>
                <div class="telad-table-responsive">
                    <table class="telad-table">
                        <thead>
                            <tr>
                                <th>کد سفارش</th>
                                <th>تاریخ</th>
                                <th>روش پرداخت</th>
                                <th>مبلغ</th>
                                <th>شناسه پرداخت / هش</th>
                                <th>وضعیت</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="orders-tbody"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- ==========================================================
             VIEW 7: SUPPORT TICKETS (پشتیبانی)
        ========================================================== -->
        <section class="telad-view" data-view="tickets">
            <div class="telad-page-header">
                <div class="telad-page-heading">
                    <h1>پشتیبانی و تیکت‌ها</h1>
                    <p class="telad-page-sub">سوال، مشکل یا پیشنهاد خود را مطرح کنید — پاسخ کارشناسان در همین صفحه</p>
                </div>
                <div class="telad-header-controls">
                    <?php if ( $support_tg ) : ?>
                        <a href="https://t.me/<?php echo esc_attr( ltrim( $support_tg, '@' ) ); ?>" target="_blank" rel="noopener" class="telad-btn telad-btn-ghost-sm">پشتیبانی تلگرام: <?php echo esc_html( $support_tg ); ?></a>
                    <?php endif; ?>
                    <button type="button" class="telad-btn telad-btn-primary" id="btn-new-ticket">+ تیکت جدید</button>
                </div>
            </div>

            <div class="telad-tickets-layout">
                <div class="telad-card telad-ticket-list-card">
                    <div class="telad-card-head">
                        <h2>تیکت‌های من</h2>
                        <span class="telad-count-pill" id="ticket-count-pill">۰</span>
                    </div>
                    <div class="telad-ticket-list" id="ticket-list"></div>
                </div>

                <div class="telad-card telad-ticket-main-card" id="ticket-main-card">
                    <!-- Thread -->
                    <div id="ticket-thread-wrap" style="display:none;">
                        <div class="telad-ticket-thread-head">
                            <div>
                                <h2 id="ticket-thread-subject">موضوع تیکت</h2>
                                <p class="telad-muted-sm" id="ticket-thread-meta"></p>
                            </div>
                            <button type="button" class="telad-btn-ghost-sm" id="btn-ticket-back">← لیست تیکت‌ها</button>
                        </div>
                        <div class="telad-ticket-thread" id="ticket-thread"></div>
                        <div class="telad-ticket-composer">
                            <textarea id="ticket-reply-text" rows="3" placeholder="پاسخ خود را بنویسید..."></textarea>
                            <button type="button" class="telad-btn telad-btn-primary" id="btn-ticket-reply">ارسال پاسخ</button>
                        </div>
                    </div>

                    <!-- New ticket form -->
                    <form id="ticket-new-form" class="telad-ticket-new-form">
                        <h2>ثبت تیکت جدید</h2>
                        <div class="telad-field-inline-grid">
                            <div class="telad-col-span-2">
                                <label for="ticket-subject">موضوع</label>
                                <input type="text" id="ticket-subject" class="telad-input" maxlength="180" placeholder="مثلاً: کمپین من بعد از ثبت هنوز اجرا نشده است" required>
                            </div>
                            <div>
                                <label for="ticket-category">دسته‌بندی</label>
                                <select id="ticket-category" class="telad-input">
                                    <?php foreach ( telad_ticket_categories() as $k => $lbl ) : ?>
                                        <option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $lbl ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="ticket-priority">اولویت</label>
                                <select id="ticket-priority" class="telad-input">
                                    <?php foreach ( telad_ticket_priorities() as $k => $lbl ) : ?>
                                        <option value="<?php echo esc_attr( $k ); ?>" <?php selected( $k, 'normal' ); ?>><?php echo esc_html( $lbl ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="telad-form-group">
                            <label for="ticket-message">توضیحات کامل</label>
                            <textarea id="ticket-message" rows="6" class="telad-textarea-plain" placeholder="مشکل یا سوال خود را با جزئیات بنویسید (کد سفارش یا شناسه کمپین را ذکر کنید)..." required></textarea>
                        </div>
                        <button type="submit" class="telad-btn telad-btn-primary telad-btn-lg">ارسال تیکت</button>
                        <?php if ( ! is_user_logged_in() ) : ?>
                            <p class="telad-muted-sm" style="margin-top:10px;">برای ثبت تیکت واقعی وارد حساب کاربری شوید. در حالت دمو، ثبت تیکت فعال نیست.</p>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </section>

        <!-- ==========================================================
             VIEW 8: USER SETTINGS
        ========================================================== -->
        <section class="telad-view" data-view="settings">
            <div class="telad-page-header">
                <div class="telad-page-heading">
                    <h1>تنظیمات حساب کاربری</h1>
                    <p class="telad-page-sub">مدیریت اطلاعات فاکتور و اعلان‌های خودکار تلگرام</p>
                </div>
            </div>

            <div class="telad-card telad-tg-link-card" id="tg-link-card">
                <div class="telad-tg-link-ico">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m21.7 2.3-9.9 19.6a.5.5 0 0 1-.9 0l-2.6-8.1-8.1-2.6a.5.5 0 0 1 0-.9L19.8.4a1.4 1.4 0 0 1 1.9 1.9Z"/><path d="m9 12 4-4"/></svg>
                </div>
                <div class="telad-tg-link-body">
                    <h3>ربات رسمی تلگرام تلاد</h3>
                    <p id="tg-link-text">در حال بررسی وضعیت اتصال...</p>
                    <div class="telad-tg-link-actions" id="tg-link-actions"></div>
                </div>
            </div>

            <div class="telad-card telad-settings-card">
                <div class="telad-settings-grid">
                    <div class="telad-form-group">
                        <label for="set-display-name">نام و نام خانوادگی</label>
                        <input type="text" id="set-display-name" class="telad-input" placeholder="نام شما">
                    </div>
                    <div class="telad-form-group">
                        <label for="set-company-name">نام برند یا شرکت (برای درج در فاکتور)</label>
                        <input type="text" id="set-company-name" class="telad-input" placeholder="اختیاری">
                    </div>
                    <div class="telad-form-group">
                        <label for="set-tg-chat">آیدی تلگرام برای دریافت اعلان زنده کمپین‌ها</label>
                        <input type="text" id="set-tg-chat" dir="ltr" class="telad-input" placeholder="@username">
                    </div>
                </div>

                <div class="telad-settings-toggles">
                    <label class="telad-toggle-row">
                        <input type="checkbox" id="set-notify-approved" checked>
                        <span>ارسال اعلان تلگرامی در لحظه تأیید و شروع نمایش تبلیغ</span>
                    </label>
                    <label class="telad-toggle-row">
                        <input type="checkbox" id="set-notify-declined" checked>
                        <span>ارسال اعلان فوری همراه با دلیل فارسی در صورت رد شدن تبلیغ</span>
                    </label>
                    <label class="telad-toggle-row">
                        <input type="checkbox" id="set-notify-low" checked>
                        <span>هشدار هنگام رسیدن بودجه کمپین به زیر ۱۵ درصد</span>
                    </label>
                </div>

                <button type="button" class="telad-btn telad-btn-primary" id="btn-save-user-settings">ذخیره تنظیمات</button>
            </div>
        </section>

    </main>

    <!-- Mobile / Telegram Mini App Bottom Tab Bar -->
    <nav class="telad-mobile-bottom-nav" aria-label="ناوبری موبایل">
        <button type="button" class="telad-mnav-item" data-tab="dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
            <span>داشبورد</span>
        </button>
        <button type="button" class="telad-mnav-item" data-tab="create">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
            <span>تبلیغ</span>
        </button>
        <button type="button" class="telad-mnav-item" data-tab="orders">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
            <span>سفارشات</span>
        </button>
        <button type="button" class="telad-mnav-item" data-tab="wallet">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M16 12h4"/></svg>
            <span>کیف‌پول</span>
        </button>
        <button type="button" class="telad-mnav-item" data-tab="tickets">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z"/><path d="M8 9h8M8 13h5"/></svg>
            <span>پشتیبانی</span>
        </button>
    </nav>

    <!-- Reusable Modal -->
    <div class="telad-modal-backdrop" id="telad-modal-backdrop" style="display:none;">
        <div class="telad-modal" role="dialog" aria-modal="true">
            <div class="telad-modal-head">
                <h3 id="telad-modal-title">عنوان</h3>
                <button type="button" class="telad-modal-close" id="telad-modal-close">&times;</button>
            </div>
            <div class="telad-modal-body" id="telad-modal-body"></div>
        </div>
    </div>

    <div class="telad-toast-stack" id="telad-toast-stack"></div>
</div>
