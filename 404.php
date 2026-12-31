<?php
/**
 * 404 Template
 *
 * @package TelAd
 */

get_header();
?>
<main id="primary" class="telad-site-main">
    <div class="telad-container telad-content-area">
        <div class="telad-empty-box">
            <h1>۴۰۴ — صفحه مورد نظر پیدا نشد</h1>
            <p>آدرس واردشده وجود ندارد یا جابه‌جا شده است.</p>
            <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;margin-top:20px;">
                <a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="telad-btn-outline">بازگشت به صفحه اصلی</a>
                <a href="<?php echo esc_url( telad_get_dashboard_url() ); ?>" class="telad-btn-primary">ورود به پنل تل‌اد</a>
            </div>
        </div>
    </div>
</main>
<?php
get_footer();
