<?php
/**
 * TelAd User Dashboard Application Shell (RTL)
 * Pixel-accurate implementation of all 5 TelAd UI screens + responsive Mobile / Telegram Mini App bar.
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
?>

<div class="telad-app" id="telad-app" dir="rtl" data-initial-tab="<?php echo esc_attr( $initial_tab ); ?>">

    <!-- Mobile / Telegram Mini App Top Bar -->
    <header class="telad-mobile-topbar">
        <div class="telad-mobile-brand">
            <img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $brand_name ); ?>" class="telad-logo-img-sm">
            <span class="telad-mobile-brand-name"><?php echo esc_html( $brand_name ); ?></span>
        </div>
        <button type="button" class="telad-mobile-wallet-pill js-nav-trigger" data-tab="wallet">
            <span class="js-wallet-balance-text">۱۲,۵۰۰,۰۰۰ تومان</span>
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
                <button type="button" class="telad-nav-item is-active" data-tab="dashboard">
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
                <div class="telad-wallet-widget-val js-wallet-balance-text">۱۲,۵۰۰,۰۰۰ تومان</div>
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

        <!-- Guest Demo Banner (shown automatically only when viewing in demo mode) -->
        <div class="telad-demo-banner" id="telad-demo-banner" style="display:none;">
            <span>حالت پیش‌نمایش تعاملی فعال است — برای ثبت واقعی کمپین و شارژ کیف‌پول وارد حساب کاربری خود شوید.</span>
            <a href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>" class="telad-btn telad-btn-primary telad-btn-xs">ورود / ثبت‌نام</a>
        </div>

        <!-- ==========================================================
             VIEW 1: MAIN DASHBOARD (داشبورد عملکرد کمپین‌ها)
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

            <!-- 4 KPI Cards -->
            <div class="telad-kpi-grid">
                <div class="telad-card telad-kpi-card">
                    <div class="telad-kpi-top">
                        <span class="telad-kpi-title">موجودی کیف‌پول</span>
                        <button type="button" class="telad-link-sm js-nav-trigger" data-tab="wallet">+ شارژ سریع</button>
                    </div>
                    <div class="telad-kpi-value js-wallet-balance-text">۱۲,۵۰۰,۰۰۰ تومان</div>
                </div>

                <div class="telad-card telad-kpi-card">
                    <div class="telad-kpi-top">
                        <span class="telad-kpi-title">کمپین‌های فعال</span>
                        <span class="telad-dot-green"></span>
                    </div>
                    <div class="telad-kpi-value" id="kpi-active-campaigns">۴ کمپین</div>
                </div>

                <div class="telad-card telad-kpi-card">
                    <div class="telad-kpi-top">
                        <span class="telad-kpi-title">بازدید کل هفته</span>
                        <span class="telad-ico-circle">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                        </span>
                    </div>
                    <div class="telad-kpi-value-row">
                        <span class="telad-kpi-value" id="kpi-weekly-views">۳۴۸,۲۰۰</span>
                        <span class="telad-trend-pill" id="kpi-views-trend">+۱۸٪</span>
                    </div>
                </div>

                <div class="telad-card telad-kpi-card">
                    <div class="telad-kpi-top">
                        <span class="telad-kpi-title">عضویت / استارت ربات</span>
                        <span class="telad-ico-circle telad-ico-blue">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </span>
                    </div>
                    <div class="telad-kpi-value-row">
                        <span class="telad-kpi-value" id="kpi-conversions">۲,۸۴۰</span>
                        <span class="telad-trend-pill" id="kpi-conversions-trend">+۱۲٪</span>
                    </div>
                </div>
            </div>

            <!-- Interactive Area Chart -->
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

            <!-- Recent Campaigns Table -->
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
                                <th>وضعیت</th>
                                <th>بازدید ثبت‌شده</th>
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
             VIEW 2: CREATE NEW AD (حالت دستی + حالت هوشمند AI)
        ========================================================== -->
        <section class="telad-view" data-view="create">
            <div class="telad-page-header telad-create-header">
                <div class="telad-page-heading">
                    <h1>ساخت تبلیغ جدید</h1>
                    <p class="telad-page-sub">داشبورد / ساخت تبلیغ جدید</p>
                </div>

                <!-- Segmented Mode Switcher: Manual vs AI -->
                <div class="telad-mode-switcher" id="telad-mode-switcher">
                    <button type="button" class="telad-mode-btn is-active" data-mode="manual">حالت دستی</button>
                    <button type="button" class="telad-mode-btn" data-mode="ai">
                        <svg class="telad-ico-spark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9Z"/><path d="M19 3l.7 1.8L21.5 5.5l-1.8.7L19 8l-.7-1.8-1.8-.7 1.8-.7Z"/></svg>
                        <span>حالت هوشمند (AI)</span>
                    </button>
                </div>
            </div>

            <!-- 2A: MANUAL MODE -->
            <div class="telad-create-panel is-active" id="telad-manual-panel">
                <div class="telad-create-grid">
                    <!-- Main Form Column (Right in RTL) -->
                    <div class="telad-card telad-form-card">
                        <div class="telad-form-group">
                            <div class="telad-label-row">
                                <label for="manual-target-handle">آیدی کانال یا ربات مقصد</label>
                                <span class="telad-inline-valid-pill" id="manual-handle-status">✓ کانال فعال و معتبر</span>
                            </div>
                            <div class="telad-input-with-icon">
                                <input type="text" id="manual-target-handle" dir="ltr" value="@myshop_channel" placeholder="@myshop_channel">
                                <span class="telad-input-icon">@</span>
                            </div>
                        </div>

                        <div class="telad-form-group">
                            <div class="telad-label-row">
                                <label for="manual-campaign-title">نام کمپین (داخلی)</label>
                                <button type="button" class="telad-ai-inline-btn" id="btn-suggest-names">✨ پیشنهاد نام با AI</button>
                            </div>
                            <input type="text" id="manual-campaign-title" class="telad-input" value="تخفیف ویژه فروشگاه" placeholder="مثلاً: کمپین جذب عضو بهاره">
                            <div class="telad-name-suggestions" id="manual-name-suggestions" style="display:none;"></div>
                        </div>

                        <div class="telad-form-group">
                            <label for="manual-ad-text">متن تبلیغ</label>
                            <div class="telad-textarea-wrap">
                                <textarea id="manual-ad-text" rows="3" maxlength="180" placeholder="متن کوتاه و جذاب تبلیغ خود را وارد کنید (حداکثر ۱۶۰ کاراکتر)...">بزرگ‌ترین تخفیف فصل فروشگاه آنلاین مای‌شاپ شروع شد! تا ۵۰٪ تخفیف روی تمامی محصولات دیجیتال و پوشاک. برای مشاهده کلیک کنید</textarea>
                                <span class="telad-char-counter" id="manual-char-counter">۱۱۸ / ۱۶۰ کاراکتر</span>
                            </div>
                            <div class="telad-policy-pills">
                                <span class="telad-policy-pill is-ok" id="check-no-nl">✓ بدون خط اضافه</span>
                                <span class="telad-policy-pill is-ok" id="check-lang">✓ زبان هماهنگ</span>
                                <span class="telad-policy-pill is-ok" id="check-rules">✓ تأیید قوانین تلگرام</span>
                            </div>
                        </div>

                        <div class="telad-form-group">
                            <label>کانال‌های هدف نمایش تبلیغ</label>
                            <div class="telad-chips-box">
                                <div class="telad-chips-list" id="manual-target-chips"></div>
                                <div class="telad-chips-actions">
                                    <input type="text" id="manual-add-channel-input" dir="ltr" placeholder="@channel + Enter" class="telad-chip-input">
                                    <button type="button" class="telad-btn-ghost-sm" id="btn-open-channel-picker">+ انتخاب از بانک کانال‌ها</button>
                                </div>
                            </div>
                        </div>

                        <div class="telad-form-group">
                            <label>سرعت نمایش و اولویت مزایده</label>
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
                        </div>

                        <div class="telad-form-group">
                            <label for="manual-budget">بودجه کمپین (تومان)</label>
                            <div class="telad-input-with-unit">
                                <input type="number" id="manual-budget" step="100000" min="500000" value="5000000">
                                <span class="telad-unit-label">تومان</span>
                            </div>
                            <div class="telad-preset-pills" id="manual-budget-presets">
                                <button type="button" data-amount="2000000">۲ میلیون</button>
                                <button type="button" class="is-active" data-amount="5000000">۵ میلیون</button>
                                <button type="button" data-amount="10000000">۱۰ میلیون</button>
                            </div>
                        </div>
                    </div>

                    <!-- Sticky Left Preview & Checkout Column -->
                    <div class="telad-preview-col">
                        <!-- Authentic Live Telegram Channel Ad Preview -->
                        <div class="telad-card telad-tg-preview-card">
                            <h2 class="telad-card-title-sm">پیش‌نمایش زنده در تلگرام</h2>
                            <div class="telad-tg-mock">
                                <div class="telad-tg-mock-head">
                                    <div class="telad-tg-avatar">و</div>
                                    <div class="telad-tg-meta">
                                        <strong id="preview-host-channel">کانال رسمی خبر ورزشی</strong>
                                        <span>۲۰۴K members</span>
                                    </div>
                                </div>
                                <div class="telad-tg-chat-body">
                                    <div class="telad-tg-bubble-normal">
                                        <p>نتایج زنده و مهم‌ترین اخبار امروز در کانال رسمی خبر ورزشی منتشر شد. برای مشاهده گزارش کامل وارد لینک خبر شوید.</p>
                                        <span class="telad-tg-time">9:43 AM</span>
                                    </div>
                                    <div class="telad-tg-bubble-ad">
                                        <div class="telad-tg-ad-head">
                                            <strong dir="ltr" id="preview-ad-handle">@myshop_channel</strong>
                                            <span class="telad-tg-ad-tag">Ad</span>
                                        </div>
                                        <p id="preview-ad-text">بزرگ‌ترین تخفیف فصل فروشگاه آنلاین مای‌شاپ شروع شد! تا ۵۰٪ تخفیف روی تمامی محصولات دیجیتال و پوشاک. برای مشاهده کلیک کنید</p>
                                        <div class="telad-tg-ad-btn">مشاهده کانال</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Order Summary Card -->
                        <div class="telad-card telad-summary-card">
                            <h2 class="telad-card-title-sm">خلاصه سفارش</h2>
                            <div class="telad-summary-rows">
                                <div class="telad-summary-row">
                                    <span>تخمین بازدید:</span>
                                    <strong id="summary-est-views">~۶۲,۵۰۰ نمایش</strong>
                                </div>
                                <div class="telad-summary-row">
                                    <span>وضعیت ارسال:</span>
                                    <strong>ثبت خودکار با API</strong>
                                </div>
                                <div class="telad-summary-row">
                                    <span>هزینه هر ۱۰۰۰ نمایش:</span>
                                    <strong id="summary-cpm">۸۰,۰۰۰ تومان</strong>
                                </div>
                            </div>
                            <div class="telad-summary-divider"></div>
                            <div class="telad-summary-total">
                                <span>مبلغ قابل پرداخت:</span>
                                <strong id="summary-total-toman">۵,۰۰۰,۰۰۰ تومان</strong>
                            </div>
                            <button type="button" class="telad-btn telad-btn-primary telad-btn-lg telad-btn-block" id="btn-submit-manual-campaign">
                                پرداخت و اجرای خودکار تبلیغ
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2B: AI AUTOMATIC MODE -->
            <div class="telad-create-panel" id="telad-ai-panel">
                <div class="telad-card telad-ai-top-bar">
                    <div class="telad-ai-bar-title">
                        <span>✨ شروع خودکار کمپین در ۳۰ ثانیه</span>
                        <select id="ai-model-selector" class="telad-ai-model-select" title="انتخاب مدل هوش مصنوعی"></select>
                    </div>
                    <div class="telad-ai-bar-inputs">
                        <div class="telad-field-inline">
                            <label for="ai-target-handle">آیدی کانال یا ربات شما</label>
                            <div class="telad-ai-handle-wrap">
                                <input type="text" id="ai-target-handle" dir="ltr" value="@academy_farsi" placeholder="@academy_farsi">
                                <span class="telad-verified-mini">✓ تأیید شده</span>
                            </div>
                        </div>
                        <div class="telad-field-inline">
                            <label for="ai-goal">هدف کمپین</label>
                            <select id="ai-goal">
                                <option value="جذب عضو واقعی">جذب عضو واقعی</option>
                                <option value="شروع و استارت ربات">شروع و استارت ربات</option>
                                <option value="افزایش فروش و معرفی محصول">افزایش فروش و معرفی محصول</option>
                                <option value="برندینگ و افزایش بازدید پست">برندینگ و افزایش بازدید پست</option>
                            </select>
                        </div>
                        <div class="telad-field-inline">
                            <label for="ai-budget">بودجه (تومان)</label>
                            <div class="telad-input-with-unit">
                                <input type="number" id="ai-budget" step="100000" min="500000" value="4000000">
                                <span class="telad-unit-label">تومان</span>
                            </div>
                        </div>
                        <div class="telad-field-inline telad-field-btn">
                            <button type="button" class="telad-btn telad-btn-primary telad-btn-lg" id="btn-generate-ai-campaign">
                                ✨ تولید هوشمند کمپین
                            </button>
                        </div>
                    </div>
                </div>

                <div class="telad-ai-results-grid">
                    <!-- 3 AI Generated Ad Copy Cards -->
                    <div class="telad-card">
                        <div class="telad-card-head">
                            <h2>۳ متن پیشنهادی سازگار با قوانین تلگرام</h2>
                            <span class="telad-ai-badge" id="ai-model-used-badge">تولید شده توسط هوش مصنوعی</span>
                        </div>
                        <div class="telad-ai-variants-list" id="ai-variants-list"></div>
                    </div>

                    <!-- 5 AI Recommended Channels -->
                    <div class="telad-card">
                        <div class="telad-card-head">
                            <h2>کانال‌های هدف پیشنهادی هوش مصنوعی</h2>
                            <span class="telad-count-pill" id="ai-selected-channels-count">۵ کانال منتخب</span>
                        </div>
                        <div class="telad-ai-channels-list" id="ai-channels-list"></div>
                    </div>
                </div>

                <!-- Sticky Bottom AI Action Bar -->
                <div class="telad-card telad-ai-bottom-bar">
                    <div class="telad-ai-bottom-stats">
                        <span>بودجه کل: <strong id="ai-summary-budget">۴,۰۰۰,۰۰۰ تومان</strong></span>
                        <span class="telad-sep">|</span>
                        <span>تخمین بازدید: <strong id="ai-summary-views">۱۰۰,۰۰۰ نمایش</strong></span>
                        <span class="telad-sep">|</span>
                        <span>تعداد کانال‌ها: <strong id="ai-summary-ch-count">۵ کانال</strong></span>
                    </div>
                    <button type="button" class="telad-btn telad-btn-primary telad-btn-lg" id="btn-submit-ai-campaign">
                        تأیید و ارسال خودکار به تلگرام ادز
                    </button>
                </div>
            </div>
        </section>

        <!-- ==========================================================
             VIEW 3: MY CAMPAIGNS (کمپین‌های من)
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
                                <th>حالت</th>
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
             VIEW 4: CHANNEL BANK (بانک کانال‌ها)
        ========================================================== -->
        <section class="telad-view" data-view="channels">
            <div class="telad-page-header">
                <div class="telad-page-heading">
                    <h1>بانک کانال‌های هدفمند فارسی</h1>
                    <p class="telad-page-sub">کانال‌های پربازدید بالای ۱,۰۰۰ عضو آماده هدف‌گیری در تلگرام ادز</p>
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
             VIEW 5: RIAL WALLET (کیف‌پول ریالی)
        ========================================================== -->
        <section class="telad-view" data-view="wallet">
            <div class="telad-page-header">
                <div class="telad-page-heading">
                    <h1>کیف‌پول ریالی</h1>
                    <p class="telad-page-sub">امروز: <?php echo esc_html( $today_fa ); ?> / داشبورد / کیف‌پول ریالی</p>
                </div>
                <div class="telad-header-controls">
                    <button type="button" class="telad-btn telad-btn-primary js-nav-trigger" data-tab="create">+ ساخت تبلیغ جدید</button>
                </div>
            </div>

            <div class="telad-wallet-top-grid">
                <!-- Right: Top-Up Card -->
                <div class="telad-card">
                    <h2 class="telad-card-title-md">افزایش موجودی کیف‌پول</h2>

                    <div class="telad-wallet-balance-hero">
                        <div class="telad-wallet-ico-box">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M16 12h4"/></svg>
                        </div>
                        <div>
                            <div class="telad-wallet-hero-val">موجودی فعلی: <strong class="js-wallet-balance-text">۱۲,۵۰۰,۰۰۰ تومان</strong></div>
                            <p class="telad-wallet-hero-note">بودجه تبلیغات رد یا متوقف‌شده به‌صورت خودکار به کیف‌پول برمی‌گردد</p>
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
                    </div>

                    <button type="button" class="telad-btn telad-btn-primary telad-btn-lg telad-btn-block" id="btn-wallet-topup">
                        پرداخت آنلاین و شارژ آنی
                    </button>
                </div>

                <!-- Left: Transparent View Calculator -->
                <div class="telad-card">
                    <h2 class="telad-card-title-md">محاسبه‌گر شفاف بازدید</h2>
                    <div class="telad-calc-box">
                        <p class="telad-calc-sub" id="calc-budget-label">برآورد بازدید برای ۵,۰۰۰,۰۰۰ تومان</p>
                        <div class="telad-calc-big" id="calc-views-big">۱۲۵,۰۰۰ بازدید</div>
                        <p class="telad-calc-plan">در پلن نرمال</p>

                        <input type="range" id="wallet-calc-slider" class="telad-range-slider" min="500000" max="50000000" step="500000" value="5000000">

                        <p class="telad-calc-fee">بدون کارمزد مخفی | مالیات بر ارزش افزوده ۰٪</p>
                        <div class="telad-auto-rate-pill">نرخ به‌روزرسانی خودکار •</div>

                        <ul class="telad-calc-specs">
                            <li>اولویت نمایش: متوسط</li>
                            <li id="calc-cpv-line">میانگین هزینه هر بازدید: ۴۰ تومان</li>
                            <li>حداقل زمان شروع: کمتر از ۳۰ دقیقه</li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Transaction History & Invoices -->
            <div class="telad-card">
                <div class="telad-card-head telad-card-head-wrap">
                    <h2>تاریخچه تراکنش‌ها و فاکتورها</h2>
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
             VIEW 6: USER SETTINGS (تنظیمات حساب و اعلان‌ها)
        ========================================================== -->
        <section class="telad-view" data-view="settings">
            <div class="telad-page-header">
                <div class="telad-page-heading">
                    <h1>تنظیمات حساب کاربری</h1>
                    <p class="telad-page-sub">مدیریت اطلاعات فاکتور و اعلان‌های خودکار تلگرام</p>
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

    <!-- Mobile / Telegram Mini App Bottom 4-Tab Bar -->
    <nav class="telad-mobile-bottom-nav" aria-label="ناوبری موبایل">
        <button type="button" class="telad-mnav-item is-active" data-tab="dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
            <span>داشبورد</span>
        </button>
        <button type="button" class="telad-mnav-item" data-tab="create">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
            <span>ساخت تبلیغ</span>
        </button>
        <button type="button" class="telad-mnav-item" data-tab="channels">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 11l18-5v12L3 14v-3Z"/><path d="M11 15v5"/></svg>
            <span>کانال‌ها</span>
        </button>
        <button type="button" class="telad-mnav-item" data-tab="wallet">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M16 12h4"/></svg>
            <span>کیف‌پول</span>
        </button>
    </nav>

    <!-- Reusable Modal Container -->
    <div class="telad-modal-backdrop" id="telad-modal-backdrop" style="display:none;">
        <div class="telad-modal" role="dialog" aria-modal="true">
            <div class="telad-modal-head">
                <h3 id="telad-modal-title">عنوان</h3>
                <button type="button" class="telad-modal-close" id="telad-modal-close">&times;</button>
            </div>
            <div class="telad-modal-body" id="telad-modal-body"></div>
        </div>
    </div>

    <!-- Toast Notifications -->
    <div class="telad-toast-stack" id="telad-toast-stack"></div>
</div>
