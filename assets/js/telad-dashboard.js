(function () {
    'use strict';

    const root = document.getElementById('telad-app');
    if (!root || typeof TELAD_CONFIG === 'undefined') {
        return;
    }

    if (window.Telegram && window.Telegram.WebApp) {
        try {
            window.Telegram.WebApp.ready();
            window.Telegram.WebApp.expand();
        } catch (e) {}
    }

    const CFG = TELAD_CONFIG;
    const PLACEMENTS = CFG.placements || {};
    const TARGETING_LISTS = CFG.targeting || { languages: [], topics: [], countries: [] };

    // ---------- State ----------
    const state = {
        activeTab: root.dataset.initialTab || 'dashboard',
        createMode: 'ai',
        previewTab: 'live',
        chartMetric: 'views',
        dashFilter: 'all',
        allCampFilter: 'all',
        allCampSearch: '',
        txFilter: 'all',
        ordersFilter: 'all',
        chBankCat: 'all',
        chBankSearch: '',
        placement: 'channel_post',
        promoteType: 'channel',
        chan: { manual: null, ai: null },
        target: {
            mode: 'channels',
            channels: ['@varzesh3', '@digiato', '@tech_iran'],
            exclude_channels: [],
            topics: [],
            languages: ['fa'],
            countries: ['IR'],
            device: '',
            audience_channels: [],
            bots: [],
            search_queries: [],
        },
        manualPlanSlug: (CFG.plans.find((p) => p.recommended) || CFG.plans[0]).slug,
        aiPlanSlug: (CFG.plans.find((p) => p.recommended) || CFG.plans[0] || { slug: 'normal' }).slug,
        aiStep: 1,
        walletMethod: (CFG.paymentMethods[0] || { id: 'gateway' }).id,
        aiVariants: [],
        aiSelectedVariantIdx: 0,
        aiChannels: [],
        aiSelectedHandles: new Set(),
        tickets: [],
        activeTicketId: null,
        data: {
            is_demo: false,
            wallet: { balance: 0, total_deposited: 0, total_spent: 0 },
            kpis: { active_campaigns: 0, weekly_views: 0, views_trend: '۰٪', conversions: 0, conversions_trend: '۰٪' },
            chart: { labels: [], views: [], spend: [] },
            campaigns: [],
            transactions: [],
            channels: [],
            ai_models: [],
            user_settings: {},
        },
    };

    // ---------- Helpers ----------
    const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    function toFa(val) {
        return String(val ?? '').replace(/\d/g, (d) => FA_DIGITS[Number(d)]);
    }
    function fmtNum(n) {
        return toFa(Math.round(Number(n) || 0).toLocaleString('en-US'));
    }
    function fmtToman(n) {
        return fmtNum(n) + ' تومان';
    }
    function fmtShortToman(n) {
        n = Number(n) || 0;
        if (n >= 1000000) {
            const m = (n / 1000000).toFixed(n % 1000000 === 0 ? 0 : 1);
            return toFa(m) + ' میلیون';
        }
        return fmtNum(n);
    }
    function fmtK(n) {
        n = Number(n) || 0;
        if (n >= 1000) return toFa(Math.round(n / 1000)) + 'K';
        return toFa(n);
    }
    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }
    function fileSize(bytes) {
        const mb = bytes / 1024 / 1024;
        return toFa(mb >= 1 ? mb.toFixed(1) : (bytes / 1024).toFixed(0)) + (mb >= 1 ? ' MB' : ' KB');
    }
    function debounce(fn, ms) {
        let t;
        return function (...args) {
            clearTimeout(t);
            t = setTimeout(() => fn.apply(this, args), ms);
        };
    }

    function toast(msg, type = 'info') {
        const stack = document.getElementById('telad-toast-stack');
        if (!stack) return;
        const el = document.createElement('div');
        el.className = 'telad-toast ' + (type === 'success' ? 'is-success' : type === 'error' ? 'is-error' : '');
        el.textContent = msg;
        stack.appendChild(el);
        setTimeout(() => el.remove(), 4600);
    }

    async function api(path, options = {}) {
        const resp = await fetch(CFG.restUrl + path, {
            method: options.method || 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': CFG.nonce,
            },
            body: options.body ? JSON.stringify(options.body) : undefined,
        });
        const json = await resp.json().catch(() => ({ message: 'پاسخ نامعتبر از سرور' }));
        if (!resp.ok) {
            throw new Error(json.message || 'خطایی در ارتباط با سرور رخ داد.');
        }
        return json;
    }

    // ---------- Modal ----------
    const modalBackdrop = document.getElementById('telad-modal-backdrop');
    const modalTitle = document.getElementById('telad-modal-title');
    const modalBody = document.getElementById('telad-modal-body');
    function openModal(title, html) {
        modalTitle.textContent = title;
        modalBody.innerHTML = html;
        modalBackdrop.style.display = 'flex';
    }
    function closeModal() {
        modalBackdrop.style.display = 'none';
    }
    document.getElementById('telad-modal-close')?.addEventListener('click', closeModal);
    modalBackdrop?.addEventListener('click', (e) => {
        if (e.target === modalBackdrop) closeModal();
    });

    // ---------- Navigation ----------
    function switchTab(tab) {
        state.activeTab = tab;
        root.querySelectorAll('.telad-view').forEach((v) => v.classList.toggle('is-active', v.dataset.view === tab));
        root.querySelectorAll('.telad-nav-item, .telad-mnav-item').forEach((b) => b.classList.toggle('is-active', b.dataset.tab === tab));
        window.scrollTo({ top: 0, behavior: 'smooth' });
        if (tab === 'dashboard') renderAreaChart();
        if (tab === 'orders') renderOrders();
    }
    root.querySelectorAll('.telad-nav-item, .telad-mnav-item, .js-nav-trigger').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (btn.dataset.tab) switchTab(btn.dataset.tab);
        });
    });

    // ---------- Load data ----------
    async function loadDashboard() {
        try {
            const payload = await api('/dashboard');
            state.data = payload;
            state.tickets = payload.tickets || [];

            const demoBanner = document.getElementById('telad-demo-banner');
            if (demoBanner) demoBanner.style.display = payload.is_demo ? 'flex' : 'none';

            syncWalletTexts();
            renderKPIs();
            renderAreaChart();
            renderCampaignTables();
            renderTransactionsTable();
            renderOrders();
            renderChannelBank();
            populateUserSettings();
            renderTicketList();
            updateCryptoAmounts();

            const sendMode = document.getElementById('summary-send-mode');
            if (sendMode) sendMode.textContent = payload.mode && payload.mode !== 'demo' ? 'ثبت خودکار با API' : 'ثبت آزمایشی (دمو)';
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    function syncWalletTexts() {
        const txt = fmtToman(state.data.wallet?.balance || 0);
        root.querySelectorAll('.js-wallet-balance-text').forEach((el) => (el.textContent = txt));
    }

    function renderKPIs() {
        const k = state.data.kpis || {};
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        set('kpi-active-campaigns', toFa(k.active_campaigns || 0) + ' کمپین');
        set('kpi-weekly-views', fmtNum(k.weekly_views || 0));
        set('kpi-views-trend', k.views_trend || '۰٪');
        set('kpi-conversions', fmtNum(k.conversions || 0));
        set('kpi-conversions-trend', k.conversions_trend || '۰٪');
    }

    // ---------- Chart ----------
    function renderAreaChart() {
        const container = document.getElementById('telad-chart-container');
        if (!container) return;
        const chart = state.data.chart || { labels: [], views: [], spend: [] };
        const values = state.chartMetric === 'spend' ? (chart.spend || []) : (chart.views || []);
        const labels = chart.labels || [];
        if (!values.length) {
            container.innerHTML = '<div style="text-align:center;padding:70px 0;color:#64748b;font-size:13px;">داده‌ای برای نمایش نمودار ثبت نشده است.</div>';
            return;
        }
        const W = 820, H = 215, padL = 54, padR = 20, padT = 18, padB = 34;
        const plotW = W - padL - padR, plotH = H - padT - padB;
        const maxVal = Math.max(...values, 10) * 1.15;
        const pts = values.map((v, i) => ({
            x: padL + (i / Math.max(1, values.length - 1)) * plotW,
            y: padT + plotH - (v / maxVal) * plotH,
            v,
            label: labels[i] || '',
        }));
        let lineD = `M ${pts[0].x} ${pts[0].y}`;
        for (let i = 0; i < pts.length - 1; i++) {
            const p0 = pts[i], p1 = pts[i + 1];
            const cx = (p0.x + p1.x) / 2;
            lineD += ` C ${cx} ${p0.y}, ${cx} ${p1.y}, ${p1.x} ${p1.y}`;
        }
        const areaD = `${lineD} L ${pts[pts.length - 1].x} ${padT + plotH} L ${pts[0].x} ${padT + plotH} Z`;
        let gridSvg = '';
        for (let g = 0; g <= 4; g++) {
            const gy = padT + (g / 4) * plotH;
            const gVal = Math.round(maxVal * (1 - g / 4));
            const gLabel = state.chartMetric === 'spend' ? fmtShortToman(gVal) : fmtK(gVal);
            gridSvg += `<line x1="${padL}" y1="${gy}" x2="${W - padR}" y2="${gy}" stroke="#e6ebf1" stroke-dasharray="3 3" stroke-width="1"/>`;
            gridSvg += `<text x="${padL - 8}" y="${gy + 4}" text-anchor="end" font-size="11" fill="#94a3b8">${gLabel}</text>`;
        }
        let xLabelsSvg = '', dotsSvg = '';
        pts.forEach((p, idx) => {
            xLabelsSvg += `<text x="${p.x}" y="${H - 8}" text-anchor="middle" font-size="11" fill="#64748b">${esc(p.label)}</text>`;
            dotsSvg += `<circle class="js-chart-dot" data-idx="${idx}" cx="${p.x}" cy="${p.y}" r="5.5" fill="#229ed9" stroke="#ffffff" stroke-width="2.5" style="cursor:pointer;opacity:${idx === Math.floor(pts.length / 2) ? '1' : '0.01'}"/>`;
        });
        container.innerHTML = `
            <svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" style="width:100%;height:100%;display:block;overflow:visible;">
                <defs>
                    <linearGradient id="teladAreaGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#229ed9" stop-opacity="0.26"/>
                        <stop offset="100%" stop-color="#229ed9" stop-opacity="0.01"/>
                    </linearGradient>
                </defs>
                ${gridSvg}
                <path d="${areaD}" fill="url(#teladAreaGrad)"/>
                <path d="${lineD}" fill="none" stroke="#229ed9" stroke-width="2.6" stroke-linecap="round"/>
                ${xLabelsSvg}
                ${dotsSvg}
            </svg>
            <div class="telad-chart-tooltip" id="telad-chart-tooltip"></div>`;
        const tooltip = container.querySelector('#telad-chart-tooltip');
        container.querySelectorAll('.js-chart-dot').forEach((dot) => {
            dot.addEventListener('mouseenter', () => {
                const p = pts[Number(dot.dataset.idx)];
                container.querySelectorAll('.js-chart-dot').forEach((d) => (d.style.opacity = '0.01'));
                dot.style.opacity = '1';
                tooltip.innerHTML = `<span style="color:#64748b;font-size:11px;">${esc(p.label)}</span><strong>${state.chartMetric === 'spend' ? fmtToman(p.v) : fmtNum(p.v) + ' بازدید'}</strong>`;
                tooltip.style.left = `${(p.x / W) * 100}%`;
                tooltip.style.top = `${(p.y / H) * 100}%`;
                tooltip.style.display = 'block';
            });
            dot.addEventListener('mouseleave', () => { tooltip.style.display = 'none'; });
        });
    }
    document.querySelectorAll('#telad-chart-metric-switch button').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.chartMetric = btn.dataset.metric;
            document.querySelectorAll('#telad-chart-metric-switch button').forEach((b) => b.classList.toggle('is-active', b === btn));
            renderAreaChart();
        });
    });

    // ---------- Campaigns ----------
    const STATUS_LABELS = {
        active: 'در حال اجرا',
        in_review: 'در صف بررسی تلگرام',
        declined: 'رد شده (مشاهده دلیل)',
        completed: 'تکمیل شده',
        paused: 'متوقف شده',
    };
    function placementLabel(c) {
        return (PLACEMENTS[c.placement] && PLACEMENTS[c.placement].short) || 'کانال';
    }

    function buildCampaignRow(c, includeModeCol) {
        const pct = c.budget_toman > 0 ? Math.min(100, Math.round((c.spent_toman / c.budget_toman) * 100)) : 0;
        const stLabel = STATUS_LABELS[c.status] || c.status;
        const canPause = c.status === 'active';
        const canResume = c.status === 'paused';
        const dest = c.promote_type === 'website' ? (c.website_name || 'وب‌سایت') : c.target_handle;
        return `
            <tr>
                <td>
                    <div class="telad-camp-title">${esc(c.title)}</div>
                    <span class="telad-camp-handle">${esc(dest)}</span>
                </td>
                ${includeModeCol ? `<td><span class="telad-cat-pill">${esc(placementLabel(c))}</span> <small>${c.mode === 'ai' ? 'AI' : 'دستی'}</small></td>` : ''}
                <td>
                    <span class="telad-status-pill st-${esc(c.status)} ${c.status === 'declined' ? 'js-show-decline' : ''}" data-id="${c.id}">
                        ${esc(stLabel)}
                    </span>
                </td>
                <td style="font-weight:700;font-variant-numeric:tabular-nums;">${fmtNum(c.views)}</td>
                <td>
                    <div class="telad-progress-cell">
                        <div class="telad-progress-bar"><div class="telad-progress-fill" style="width:${pct}%"></div></div>
                        <span class="telad-progress-text">${toFa(pct)}٪ (${fmtShortToman(c.spent_toman)} از ${fmtShortToman(c.budget_toman)})</span>
                    </div>
                </td>
                <td>
                    <div class="telad-row-actions">
                        ${canPause ? `<button type="button" class="telad-icon-btn js-camp-pause" data-id="${c.id}" title="توقف موقت"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg></button>` : ''}
                        ${canResume ? `<button type="button" class="telad-icon-btn js-camp-resume" data-id="${c.id}" title="ادامه اجرا"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="6 4 20 12 6 20 6 4"/></svg></button>` : ''}
                        <button type="button" class="telad-icon-btn js-camp-topup" data-id="${c.id}" title="افزایش بودجه"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg></button>
                        <button type="button" class="telad-icon-btn js-camp-details" data-id="${c.id}" title="جزئیات کمپین"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg></button>
                    </div>
                </td>
            </tr>`;
    }

    function renderCampaignTables() {
        const list = state.data.campaigns || [];
        const dashBody = document.getElementById('dashboard-campaigns-tbody');
        if (dashBody) {
            const filtered = list.filter((c) => state.dashFilter === 'all' || c.status === state.dashFilter);
            dashBody.innerHTML = filtered.length
                ? filtered.slice(0, 6).map((c) => buildCampaignRow(c, false)).join('')
                : '<tr><td colspan="6" style="text-align:center;color:#64748b;padding:28px;">کمپینی در این وضعیت وجود ندارد.</td></tr>';
        }
        const allBody = document.getElementById('all-campaigns-tbody');
        if (allBody) {
            const q = state.allCampSearch.trim().toLowerCase();
            const filtered = list.filter((c) => {
                const matchStatus = state.allCampFilter === 'all' || c.status === state.allCampFilter;
                const matchSearch = !q || (c.title || '').toLowerCase().includes(q) || (c.target_handle || '').toLowerCase().includes(q);
                return matchStatus && matchSearch;
            });
            allBody.innerHTML = filtered.length
                ? filtered.map((c) => buildCampaignRow(c, true)).join('')
                : '<tr><td colspan="6" style="text-align:center;color:#64748b;padding:28px;">هیچ کمپینی یافت نشد.</td></tr>';
        }
    }

    function summarizeTarget(c) {
        const cfg = c.target_config || {};
        if (c.target_type === 'search') return 'کلمات: ' + ((cfg.search_queries || []).join(', ') || '—');
        if (c.target_type === 'bots') return 'ربات‌ها: ' + ((cfg.bots || []).join(', ') || '—');
        const parts = [];
        if (c.target_channels && c.target_channels.length) parts.push('کانال‌ها: ' + c.target_channels.slice(0, 5).join(', ') + (c.target_channels.length > 5 ? ' …' : ''));
        if (cfg.topics && cfg.topics.length) parts.push('موضوعات: ' + cfg.topics.length);
        if (cfg.languages && cfg.languages.length) parts.push('زبان: ' + cfg.languages.join(', '));
        if (cfg.countries && cfg.countries.length) parts.push('کشور: ' + cfg.countries.join(', '));
        if (cfg.audience_channels && cfg.audience_channels.length) parts.push('مخاطب کانال‌ها: ' + cfg.audience_channels.length);
        if (cfg.device) parts.push('دستگاه: ' + cfg.device);
        return parts.join(' | ') || 'همه مخاطبان';
    }

    root.addEventListener('click', async (e) => {
        const declineEl = e.target.closest('.js-show-decline');
        if (declineEl) {
            const c = state.data.campaigns.find((x) => x.id === Number(declineEl.dataset.id));
            if (c) {
                openModal('دلیل رد شدن تبلیغ توسط تلگرام', `
                    <p style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:12px;border-radius:10px;line-height:1.8;">
                        ${esc(c.decline_reason || 'متن یا مقصد آگهی با یکی از قوانین تلگرام ادز همخوانی نداشته است.')}
                    </p>
                    <p style="color:#64748b;font-size:12.5px;">${Number(c.refunded) ? 'باقی‌مانده بودجه به‌صورت خودکار به کیف‌پول شما برگشت داده شد.' : ''}</p>
                    <button type="button" class="telad-btn telad-btn-primary js-clone-to-editor" data-id="${c.id}">ویرایش و ارسال مجدد</button>
                `);
            }
            return;
        }

        const cloneBtn = e.target.closest('.js-clone-to-editor');
        if (cloneBtn) {
            const c = state.data.campaigns.find((x) => x.id === Number(cloneBtn.dataset.id));
            if (c) {
                document.getElementById('manual-target-handle').value = (c.target_handle || '').replace(/^@/, '');
                document.getElementById('manual-campaign-title').value = c.title;
                document.getElementById('manual-ad-text').value = c.ad_text;
                state.target.channels = Array.isArray(c.target_channels) && c.target_channels.length ? [...c.target_channels] : [];
                state.target.topics = (c.target_config && c.target_config.topics) || [];
                state.target.languages = (c.target_config && c.target_config.languages) || ['fa'];
                setPlacement(c.placement || 'channel_post');
                closeModal();
                switchTab('create');
                setCreateMode('manual');
                lookupHandle('manual');
            }
            return;
        }

        const pauseBtn = e.target.closest('.js-camp-pause');
        const resumeBtn = e.target.closest('.js-camp-resume');
        if (pauseBtn || resumeBtn) {
            const id = Number((pauseBtn || resumeBtn).dataset.id);
            const act = pauseBtn ? 'pause' : 'resume';
            try {
                const res = await api(`/campaigns/${id}/action`, { method: 'POST', body: { action: act } });
                const c = state.data.campaigns.find((x) => x.id === id);
                if (c) c.status = act === 'pause' ? 'paused' : 'active';
                renderCampaignTables();
                toast(res.message || 'وضعیت کمپین تغییر کرد.', 'success');
            } catch (err) {
                toast(err.message, 'error');
            }
            return;
        }

        const topupBtn = e.target.closest('.js-camp-topup');
        if (topupBtn) {
            const c = state.data.campaigns.find((x) => x.id === Number(topupBtn.dataset.id));
            if (c) {
                openModal('افزایش بودجه کمپین — ' + c.title, `
                    <p style="margin-top:0;color:#64748b;">بودجه فعلی: <strong>${fmtToman(c.budget_toman)}</strong></p>
                    <div class="telad-form-group">
                        <label>مبلغ افزایش بودجه (تومان)</label>
                        <input type="number" id="modal-topup-amount" class="telad-input" step="100000" min="200000" value="1000000">
                    </div>
                    <button type="button" class="telad-btn telad-btn-primary telad-btn-block" id="modal-confirm-topup" data-id="${c.id}">تأیید و افزایش بودجه از کیف‌پول</button>
                `);
                document.getElementById('modal-confirm-topup')?.addEventListener('click', async () => {
                    const amount = Number(document.getElementById('modal-topup-amount').value);
                    try {
                        const res = await api(`/campaigns/${c.id}/action`, { method: 'POST', body: { action: 'topup', amount } });
                        c.budget_toman = res.new_budget || (c.budget_toman + amount);
                        c.status = res.status || c.status;
                        if (typeof res.new_balance === 'number') state.data.wallet.balance = res.new_balance;
                        syncWalletTexts();
                        renderCampaignTables();
                        renderTransactionsTable();
                        closeModal();
                        toast(res.message || 'بودجه افزایش یافت.', 'success');
                    } catch (err) {
                        toast(err.message, 'error');
                    }
                });
            }
            return;
        }

        const detBtn = e.target.closest('.js-camp-details');
        if (detBtn) {
            const c = state.data.campaigns.find((x) => x.id === Number(detBtn.dataset.id));
            if (c) {
                const pl = PLACEMENTS[c.placement] || { label: 'پست کانال‌ها' };
                openModal('جزئیات کمپین #' + toFa(c.id), `
                    <div style="display:flex;flex-direction:column;gap:10px;line-height:1.8;">
                        <div><strong>عنوان:</strong> ${esc(c.title)}</div>
                        <div><strong>جایگاه:</strong> ${esc(pl.label)}</div>
                        <div><strong>مقصد:</strong> ${c.promote_type === 'website' ? `<code dir="ltr">${esc(c.promote_url)}</code>` : `<code dir="ltr">${esc(c.target_handle)}</code>`}</div>
                        <div><strong>متن تبلیغ:</strong><div style="background:#f8fafc;border:1px solid #e2e8f0;padding:10px;border-radius:10px;margin-top:4px;">${esc(c.ad_text)}</div></div>
                        <div><strong>هدف‌گیری:</strong> <span dir="auto">${esc(summarizeTarget(c))}</span></div>
                        <div><strong>بازدید:</strong> ${fmtNum(c.views)} | <strong>کلیک:</strong> ${fmtNum(c.clicks)} | <strong>اقدام:</strong> ${fmtNum(c.conversions)}</div>
                        <div><strong>بودجه:</strong> ${fmtToman(c.budget_toman)} (مصرف‌شده: ${fmtToman(c.spent_toman)})</div>
                        ${c.activate_jalali ? `<div><strong>شروع زمان‌بندی‌شده:</strong> ${esc(c.activate_jalali)}</div>` : ''}
                        ${c.deactivate_jalali ? `<div><strong>پایان زمان‌بندی‌شده:</strong> ${esc(c.deactivate_jalali)}</div>` : ''}
                        ${c.telegram_ad_id ? `<div><strong>TG Ad ID:</strong> <code dir="ltr">${esc(c.telegram_ad_id)}</code> (${esc(c.telegram_status || '')})</div>` : ''}
                        ${c.media_url ? `<div><strong>فایل تبلیغ:</strong><br>${c.media_type === 'video' ? `<video src="${esc(c.media_url)}" controls style="max-width:100%;border-radius:10px;margin-top:6px;"></video>` : `<img src="${esc(c.media_url)}" alt="" style="max-width:100%;border-radius:10px;margin-top:6px;">`}</div>` : ''}
                    </div>
                    ${c.telegram_ad_id && CFG.apiMode !== 'demo' ? `<button type="button" class="telad-btn telad-btn-outline telad-btn-block" style="margin-top:12px;" id="modal-sync-camp" data-id="${c.id}">⟳ همگام‌سازی وضعیت با Telegram Ads</button>` : ''}
                `);
                document.getElementById('modal-sync-camp')?.addEventListener('click', async (ev) => {
                    ev.target.disabled = true;
                    try {
                        const res = await api(`/campaigns/${c.id}/action`, { method: 'POST', body: { action: 'sync' } });
                        toast(res.message || 'به‌روزرسانی شد.', res.ok ? 'success' : 'error');
                        await loadDashboard();
                        closeModal();
                    } catch (err) {
                        toast(err.message, 'error');
                    }
                });
            }
        }
    });

    document.querySelectorAll('#dashboard-campaign-filters .telad-filter-pill').forEach((p) => {
        p.addEventListener('click', () => {
            state.dashFilter = p.dataset.status;
            document.querySelectorAll('#dashboard-campaign-filters .telad-filter-pill').forEach((x) => x.classList.toggle('is-active', x === p));
            renderCampaignTables();
        });
    });
    document.querySelectorAll('#all-campaigns-filters .telad-filter-pill').forEach((p) => {
        p.addEventListener('click', () => {
            state.allCampFilter = p.dataset.status;
            document.querySelectorAll('#all-campaigns-filters .telad-filter-pill').forEach((x) => x.classList.toggle('is-active', x === p));
            renderCampaignTables();
        });
    });
    document.getElementById('campaigns-search-input')?.addEventListener('input', (e) => {
        state.allCampSearch = e.target.value;
        renderCampaignTables();
    });

    // ---------- Create Mode ----------
    function setCreateMode(mode) {
        state.createMode = mode === 'manual' ? 'manual' : 'ai';
        document.querySelectorAll('#telad-mode-switcher .telad-mode-btn').forEach((b) => b.classList.toggle('is-active', b.dataset.mode === state.createMode));
        document.getElementById('telad-ai-panel')?.classList.toggle('is-active', state.createMode === 'ai');
        document.getElementById('telad-manual-panel')?.classList.toggle('is-active', state.createMode === 'manual');
        const sum = document.getElementById('manual-summary-card');
        if (sum) sum.style.display = state.createMode === 'manual' ? '' : 'none';
        renderMock();
    }
    document.querySelectorAll('#telad-mode-switcher .telad-mode-btn').forEach((btn) => {
        btn.addEventListener('click', () => setCreateMode(btn.dataset.mode));
    });

    // ---------- Placement (shared pills) ----------
    const TARGET_TAGS = { channels: 'هدف: کانال‌ها', users: 'هدف: کاربران تلگرام', bots: 'هدف: ربات‌ها', search: 'هدف: کلمات جستجو' };
    function setPlacement(pid) {
        state.placement = PLACEMENTS[pid] ? pid : 'channel_post';
        root.querySelectorAll('#placement-grid .telad-place-pill').forEach((c) => {
            const on = c.dataset.placement === state.placement;
            c.classList.toggle('is-selected', on);
            c.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        const tag = document.getElementById('target-type-tag');
        if (tag) tag.textContent = TARGET_TAGS[PLACEMENTS[state.placement].target] || '';
        renderTargetingPanel();
        updateManualPreviewAndSummary();
    }
    root.querySelectorAll('#placement-grid .telad-place-pill').forEach((card) => {
        card.addEventListener('click', () => setPlacement(card.dataset.placement));
    });

    function setPromoteType(type) {
        state.promoteType = type === 'website' ? 'website' : 'channel';
        root.querySelectorAll('#promote-type-seg button').forEach((b) => b.classList.toggle('is-active', b.dataset.type === state.promoteType));
        document.getElementById('promote-channel-box').style.display = state.promoteType === 'channel' ? '' : 'none';
        document.getElementById('promote-website-box').style.display = state.promoteType === 'website' ? '' : 'none';
        updateManualPreviewAndSummary();
    }
    root.querySelectorAll('#promote-type-seg button').forEach((b) => {
        b.addEventListener('click', () => setPromoteType(b.dataset.type));
    });

    // ---------- Destination channel lookup ----------
    function cleanHandleInput(v) {
        return String(v || '').trim().replace(/^https?:\/\//i, '').replace(/^t\.me\//i, '').replace(/^@/, '').replace(/^s\//i, '');
    }

    function renderHandleCard(which) {
        const card = document.getElementById(which + '-handle-card');
        if (!card) return;
        const info = state.chan[which];
        if (!info) { card.innerHTML = ''; card.className = 'telad-handle-card'; return; }
        if (info.loading) {
            card.className = 'telad-handle-card is-loading';
            card.innerHTML = '<span class="telad-handle-spinner"></span><span>در حال دریافت اطلاعات کانال از تلگرام...</span>';
            return;
        }
        if (!info.ok) {
            card.className = 'telad-handle-card is-error';
            card.innerHTML = `<span class="telad-hc-err">⚠ ${esc(info.message || 'اطلاعات کانال پیدا نشد.')}</span>`;
            return;
        }
        const c = info.channel || {};
        const letter = (c.title || 'ت').trim().charAt(0);
        const members = Number(c.members_count) || 0;
        const minSubs = Number(c.min_subs) || 0;
        const tooSmall = !c.is_bot && members > 0 && minSubs > 0 && members < minSubs;
        const isPrivate = Number(c.is_private) > 0;
        card.className = 'telad-handle-card is-ok' + (tooSmall || isPrivate ? ' is-warn' : '');

        let badge = '';
        if (c.is_bot) {
            badge = '<span class="telad-hc-badge">🤖 ربات ✓</span>';
        } else if (members > 0) {
            badge = tooSmall
                ? `<span class="telad-hc-badge is-warn">⚠ ${fmtK(members)} عضو</span>`
                : `<span class="telad-hc-badge">✓ ${fmtK(members)} عضو</span>`;
        } else {
            badge = `<span class="telad-hc-badge ${isPrivate ? 'is-warn' : ''}">${isPrivate ? 'کانال خصوصی' : 'کانال عمومی'}</span>`;
        }

        let note = '';
        if (isPrivate) {
            note = '<p class="telad-hc-note">برای Telegram Ads کانال مقصد باید عمومی و دارای یوزرنیم باشد.</p>';
        } else if (tooSmall) {
            note = `<p class="telad-hc-note">طبق قوانین Telegram Ads، کانال مقصد باید حداقل ${fmtNum(minSubs)} عضو داشته باشد (CHANNEL_TOO_SMALL).</p>`;
        }

        card.innerHTML = `
            <div class="telad-hc-avatar">${c.photo_url ? `<img src="${esc(c.photo_url)}" alt="" referrerpolicy="no-referrer" onerror="this.remove()">` : ''}<span>${esc(letter)}</span></div>
            <div class="telad-hc-meta">
                <strong>${esc(c.title || c.handle)}</strong>
                <span dir="ltr">${esc(c.username ? '@' + c.username : c.channel_id || '')}</span>
            </div>
            ${badge}
            ${note}`;
    }

    async function lookupHandle(which) {
        const input = document.getElementById(which + '-target-handle');
        if (!input) return;
        const raw = cleanHandleInput(input.value);
        if (raw.length < 4) {
            state.chan[which] = null;
            renderHandleCard(which);
            renderMock();
            return;
        }
        const handle = /^\+/.test(raw) ? 'https://t.me/' + raw : '@' + raw;
        state.chan[which] = { loading: true };
        renderHandleCard(which);
        try {
            const res = await api('/targeting/channel-info?handle=' + encodeURIComponent(handle));
            state.chan[which] = res;
        } catch (err) {
            state.chan[which] = { ok: false, message: err.message };
        }
        renderHandleCard(which);
        updateManualPreviewAndSummary();
    }
    const debouncedLookup = debounce((which) => lookupHandle(which), 650);
    ['manual', 'ai'].forEach((which) => {
        const inp = document.getElementById(which + '-target-handle');
        if (!inp) return;
        inp.addEventListener('input', () => debouncedLookup(which));
        inp.addEventListener('blur', () => lookupHandle(which));
    });

    // ---------- Targeting panel (manual) ----------
    function chipsEditor(list, key, placeholder, max) {
        return `
            <div class="telad-chips-box">
                <div class="telad-chips-list" data-chips="${key}">
                    ${list.map((ch) => `<span class="telad-chip">${esc(ch)}<button type="button" data-remove="${esc(ch)}" data-key="${key}">&times;</button></span>`).join('')}
                </div>
                <div class="telad-chips-actions">
                    <input type="text" dir="ltr" data-chip-input="${key}" placeholder="${esc(placeholder)}" class="telad-chip-input" maxlength="${max || 100}">
                    ${key === 'channels' ? '<button type="button" class="telad-btn-ghost-sm" id="btn-open-channel-picker">+ از بانک کانال‌ها</button>' : ''}
                </div>
            </div>`;
    }

    function checkboxTiles(items, selected, key, labelKey, valKey) {
        if (!items || !items.length) return '';
        return `
            <div class="telad-check-grid" data-check="${key}">
                ${items.map((it) => {
                    const v = String(it[valKey]);
                    const on = selected.map(String).includes(v);
                    return `<label class="telad-check-tile ${on ? 'is-on' : ''}"><input type="checkbox" data-key="${key}" value="${esc(v)}" ${on ? 'checked' : ''}><span>${esc(it[labelKey])}</span></label>`;
                }).join('')}
            </div>`;
    }

    function topicsBlock() {
        if (TARGETING_LISTS.topics && TARGETING_LISTS.topics.length) {
            return checkboxTiles(TARGETING_LISTS.topics, state.target.topics, 'topics', 'name', 'id');
        }
        return '<p class="telad-muted-sm">لیست رسمی موضوعات پس از اتصال «پل سرور خارج» خودکار دریافت می‌شود. تا آن زمان از کانال‌های مشخص یا زبان استفاده کنید.</p>';
    }

    function renderTargetingPanel() {
        const panel = document.getElementById('manual-targeting-panel');
        if (!panel) return;
        const t = state.target;
        const tt = PLACEMENTS[state.placement].target;

        if (tt === 'channels') {
            panel.innerHTML = `
                <div class="telad-seg telad-seg-sm" id="target-mode-seg">
                    <button type="button" class="${t.mode === 'channels' ? 'is-active' : ''}" data-mode="channels">کانال‌های مشخص</button>
                    <button type="button" class="${t.mode === 'topics' ? 'is-active' : ''}" data-mode="topics">موضوع</button>
                    <button type="button" class="${t.mode === 'language' ? 'is-active' : ''}" data-mode="language">زبان</button>
                </div>
                ${t.mode === 'channels' ? `
                    <p class="telad-muted-sm">آیدی کانال عمومی یا لینک دعوت کانال خصوصی (t.me/+...) — حداکثر ۱۰۰ کانال</p>
                    ${chipsEditor(t.channels, 'channels', 'username + Enter')}
                    <details class="telad-advanced"><summary>کانال‌های استثنا</summary>${chipsEditor(t.exclude_channels, 'exclude_channels', 'username + Enter')}</details>
                ` : ''}
                ${t.mode === 'topics' ? `<div class="telad-sub-label">موضوعات هدف</div>${topicsBlock()}` : ''}
                ${t.mode === 'language' || t.mode === 'topics' ? `<div class="telad-sub-label">زبان کانال‌ها</div>${checkboxTiles(TARGETING_LISTS.languages || [], t.languages, 'languages', 'name', 'code')}` : ''}
            `;
        } else if (tt === 'users') {
            panel.innerHTML = `
                <p class="telad-muted-sm">نمایش به کاربران تلگرام (نه کانال‌های مشخص)</p>
                <div class="telad-sub-label">کشورها</div>
                ${checkboxTiles((TARGETING_LISTS.countries || []).slice(0, 12), t.countries, 'countries', 'name', 'code')}
                <div class="telad-sub-label">زبان‌ها</div>
                ${checkboxTiles(TARGETING_LISTS.languages || [], t.languages, 'languages', 'name', 'code')}
                <div class="telad-sub-label">موضوعات مورد علاقه</div>
                ${topicsBlock()}
                <div class="telad-field-inline-grid">
                    <div>
                        <label>نوع دستگاه</label>
                        <select id="target-device" class="telad-input">
                            <option value="">همه دستگاه‌ها</option>
                            <option value="mobile" ${t.device === 'mobile' ? 'selected' : ''}>موبایل</option>
                            <option value="ios" ${t.device === 'ios' ? 'selected' : ''}>iOS</option>
                            <option value="android" ${t.device === 'android' ? 'selected' : ''}>Android</option>
                            <option value="desktop" ${t.device === 'desktop' ? 'selected' : ''}>دسکتاپ</option>
                        </select>
                    </div>
                </div>
                <details class="telad-advanced"><summary>مخاطبان شبیه کاربران کانال‌های خاص</summary>
                    ${chipsEditor(t.audience_channels, 'audience_channels', 'username + Enter')}
                </details>
            `;
        } else if (tt === 'bots') {
            panel.innerHTML = `
                <p class="telad-muted-sm">آیدی ربات‌هایی که تبلیغ در چت آن‌ها نمایش داده می‌شود (مثلاً weather_bot)</p>
                ${chipsEditor(t.bots, 'bots', 'bot_username + Enter')}
            `;
        } else if (tt === 'search') {
            panel.innerHTML = `
                <p class="telad-muted-sm">عبارت‌هایی که کاربر در جستجوی تلگرام وارد می‌کند (تا ۱۰ مورد، هر کدام تا ۵۰ کاراکتر)</p>
                ${chipsEditor(t.search_queries, 'search_queries', 'کلمه کلیدی + Enter', 50)}
            `;
        }
        bindTargetingEvents(panel);
    }

    function bindTargetingEvents(panel) {
        panel.querySelectorAll('#target-mode-seg button').forEach((b) => {
            b.addEventListener('click', () => {
                state.target.mode = b.dataset.mode;
                renderTargetingPanel();
                updateManualPreviewAndSummary();
            });
        });
        panel.querySelectorAll('button[data-remove]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const key = btn.dataset.key;
                state.target[key] = (state.target[key] || []).filter((x) => x !== btn.dataset.remove);
                renderTargetingPanel();
                updateManualPreviewAndSummary();
            });
        });
        panel.querySelectorAll('input[data-chip-input]').forEach((inp) => {
            inp.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                let val = e.target.value.trim();
                if (!val) return;
                const key = inp.dataset.chipInput;
                if (key === 'search_queries') {
                    val = val.slice(0, 50);
                } else if (/t\.me\//i.test(val)) {
                    // invite link kept as-is
                } else {
                    val = '@' + val.replace(/^@/, '');
                }
                const arr = state.target[key] || (state.target[key] = []);
                const max = key === 'search_queries' ? 10 : 100;
                if (arr.length >= max) {
                    toast('حداکثر ' + toFa(max) + ' مورد مجاز است.', 'error');
                    return;
                }
                if (!arr.includes(val)) arr.push(val);
                e.target.value = '';
                renderTargetingPanel();
                updateManualPreviewAndSummary();
            });
        });
        panel.querySelectorAll('input[data-key]').forEach((cb) => {
            cb.addEventListener('change', () => {
                const key = cb.dataset.key;
                const arr = state.target[key] || (state.target[key] = []);
                const isInt = key === 'topics';
                const v = isInt ? Number(cb.value) : cb.value;
                if (cb.checked) {
                    if (!arr.includes(v)) arr.push(v);
                } else {
                    state.target[key] = arr.filter((x) => String(x) !== String(v));
                }
                cb.closest('.telad-check-tile')?.classList.toggle('is-on', cb.checked);
                updateManualPreviewAndSummary();
            });
        });
        const dev = panel.querySelector('#target-device');
        if (dev) dev.addEventListener('change', () => { state.target.device = dev.value; });
        const picker = panel.querySelector('#btn-open-channel-picker');
        if (picker) picker.addEventListener('click', openChannelPicker);
    }

    function openChannelPicker() {
        const list = state.data.channels || [];
        const html = list.map((ch) => {
            const checked = state.target.channels.includes(ch.handle) ? 'checked' : '';
            return `
                <label class="telad-ai-ch-row">
                    <div class="telad-ai-ch-right">
                        <input type="checkbox" class="js-modal-ch-check" value="${esc(ch.handle)}" ${checked}>
                        <div class="telad-ch-avatar">${esc(ch.avatar_letter || 'ت')}</div>
                        <div class="telad-ch-meta"><strong>${esc(ch.title)}</strong><span>${esc(ch.handle)}</span></div>
                    </div>
                    <div class="telad-ai-ch-left">
                        <span class="telad-cat-pill">${esc(ch.category)}</span>
                        <span class="telad-ch-stats">${fmtK(ch.members_count)} عضو</span>
                    </div>
                </label>`;
        }).join('') + '<button type="button" class="telad-btn telad-btn-primary telad-btn-block" id="btn-apply-modal-channels" style="margin-top:14px;">افزودن کانال‌های انتخاب‌شده</button>';
        openModal('انتخاب از بانک کانال‌های فارسی', html);
        document.getElementById('btn-apply-modal-channels')?.addEventListener('click', () => {
            const picked = [...modalBody.querySelectorAll('.js-modal-ch-check:checked')].map((x) => x.value);
            state.target.mode = 'channels';
            state.target.channels = picked;
            renderTargetingPanel();
            updateManualPreviewAndSummary();
            closeModal();
        });
    }

    // ---------- Live Telegram preview (shared) ----------
    const PREVIEW_META = {
        channel_post: { host: 'کانال رسمی خبر ورزشی', sub: '۲۰۴K اعضا · ۱٬۲۰۵ آنلاین', normal: 'نتایج زنده و مهم‌ترین اخبار امروز در کانال رسمی خبر ورزشی منتشر شد. برای مشاهده گزارش کامل وارد لینک خبر شوید.', btn: 'مشاهده کانال' },
        news_feed: { host: 'اخبار پیشنهادی تلگرام', sub: 'برای شما', normal: 'اخبار فناوری: معرفی نسل جدید گوشی‌های هوشمند و بررسی کامل دوربین‌ها در این هفته.', btn: 'مشاهده' },
        bot_banner: { host: '@weather_bot', sub: 'ربات · ۸۹۲٬۴۱۲ کاربر', normal: 'سلام! برای دریافت وضعیت آب‌وهوای شهر خود، نام شهر را ارسال کنید.', btn: 'باز کردن' },
        search_result: { host: 'جستجو در تلگرام', sub: 'کانال‌ها و رسانه‌های عمومی', normal: 'نتایج جستجو برای کانال‌ها، گروه‌ها، ربات‌ها و رسانه‌های عمومی...', btn: 'مشاهده' },
        video_banner: { host: 'ویدیوهای تلگرام', sub: 'در حال پخش', normal: '▶ ویدیوی پربازدید — گزارش کامل مسابقات هفته (۰۲:۴۵)', btn: 'باز کردن' },
    };

    const SAMPLE = {
        title: 'فروشگاه آنلاین مهر',
        username: 'mehr_shop',
        text: 'جشنواره پایان فصل فروشگاه مهر شروع شد! تا ۵۰٪ تخفیف روی لباس، کیف و اکسسوری. همین حالا سفارش دهید.',
        btn: 'مشاهده کانال',
    };

    function currentHandle(which) {
        const inp = document.getElementById(which + '-target-handle');
        const raw = cleanHandleInput(inp?.value || '');
        const info = state.chan[which];
        const ok = info && info.ok && info.channel;
        return {
            raw,
            title: ok ? (info.channel.title || raw) : raw,
            username: ok ? (info.channel.username || raw) : raw,
            photo: ok ? (info.channel.photo_url || '') : '',
            isBot: /bot$/i.test(raw) || !!(ok && info.channel.is_bot),
        };
    }

    function mockHtml(data) {
        const mode = state.placement;
        const meta = PREVIEW_META[mode] || PREVIEW_META.channel_post;
        const letter = (data.title || 'ت').trim().charAt(0);
        const avatar = data.photo ? `<img src="${esc(data.photo)}" alt="" referrerpolicy="no-referrer" onerror="this.remove()">` : `<span>${esc(letter)}</span>`;
        const hostAvatar = mode === 'bot_banner' ? '<span>🤖</span>' : (mode === 'news_feed' ? '<span>📰</span>' : (mode === 'search_result' ? '<span>🔍</span>' : (mode === 'video_banner' ? '<span>🎬</span>' : avatar)));
        const searchBar = mode === 'search_result'
            ? `<div class="ta-search"><span class="ta-search-ico">🔍</span><span>${esc(data.searchQuery || 'آموزش زبان')}</span></div><div class="ta-search-cap">نتیجه تبلیغاتی</div>`
            : '';
        const btnLabel = data.isBot ? 'شروع ربات' : (data.btnLabel || meta.btn);
        const adBtnIcon = data.isBot ? '▶' : '↗';
        const now = new Date();
        const clock = toFa(String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0'));
        return `
        <div class="ta-mock" data-mode="${esc(mode)}">
            <div class="ta-device">
                <div class="ta-device-notch"></div>
                <div class="ta-statusbar"><span class="ta-clock">${clock}</span><span class="ta-sig"><i></i><i></i><i></i><b></b></span></div>
                <div class="ta-phone">
                    <div class="ta-mock-top">
                        <span class="ta-back">‹</span>
                        <div class="ta-mock-avatar">${hostAvatar}</div>
                        <div class="ta-mock-title"><strong>${esc(mode === 'channel_post' && data.live ? (data.title || meta.host) : meta.host)}</strong><span>${esc(meta.sub)}</span></div>
                        <span class="ta-more">⋮</span>
                    </div>
                    <div class="ta-mock-chat">
                        ${searchBar}
                        <div class="ta-normal">${esc(meta.normal)}<span class="ta-time">9:43</span></div>
                        <div class="ta-ad">
                            <div class="ta-ad-head">
                                <div class="ta-ad-avatar">${avatar}</div>
                                <div class="ta-ad-who">
                                    <strong>${esc(data.title || 'عنوان کانال')}</strong>
                                    <span>${data.username ? esc('@' + String(data.username).replace(/^@/, '')) + ' · ' : ''}تبلیغ</span>
                                </div>
                                <span class="ta-ad-tag">Ad</span>
                            </div>
                            <p class="ta-ad-text">${esc(data.text || 'متن تبلیغ شما دقیقاً به همین شکل نمایش داده می‌شود...')}</p>
                            <div class="ta-ad-btn"><span>${esc(btnLabel)}</span><span class="ta-ad-btn-ico">${adBtnIcon}</span></div>
                        </div>
                    </div>
                </div>
                <div class="ta-device-bar"></div>
            </div>
        </div>`;
    }

    function renderMock() {
        const stage = document.getElementById('telad-mock');
        if (!stage) return;
        const mode = state.placement;
        const pl = PLACEMENTS[mode] || {};
        const label = document.getElementById('preview-placement-label');
        if (label) label.textContent = pl.label || '';

        if (state.previewTab === 'sample') {
            stage.innerHTML = mockHtml({ title: SAMPLE.title, username: SAMPLE.username, photo: '', text: SAMPLE.text, btnLabel: SAMPLE.btn, live: true });
            return;
        }

        if (state.createMode === 'ai') {
            const h = currentHandle('ai');
            const variant = state.aiVariants[state.aiSelectedVariantIdx];
            const goal = (document.getElementById('ai-goal')?.value || '').trim();
            stage.innerHTML = mockHtml({
                title: h.title,
                username: h.username,
                photo: h.photo,
                isBot: h.isBot,
                live: true,
                text: variant ? variant.text : (goal ? 'هدف شما: ' + goal : 'هدف یا زمینه کاری را بنویسید و «ساخت متن تبلیغ» را بزنید تا پیش‌نمایش زنده همین‌جا ساخته شود...'),
            });
            return;
        }

        const h = currentHandle('manual');
        const website = state.promoteType === 'website';
        const siteName = (document.getElementById('manual-website-name')?.value || '').trim();
        const btnKey = document.getElementById('manual-website-button')?.value || '';
        let hostname = '';
        try { hostname = new URL(document.getElementById('manual-promote-url')?.value || '').hostname.replace(/^www\./, ''); } catch (e) {}
        stage.innerHTML = mockHtml({
            title: website ? (siteName || 'وب‌سایت شما') : h.title,
            username: website ? hostname : h.username,
            photo: website ? '' : h.photo,
            isBot: !website && h.isBot,
            live: true,
            btnLabel: website ? ((CFG.buttons || {})[btnKey] || 'مشاهده') : '',
            text: document.getElementById('manual-ad-text')?.value || '',
        });
    }

    document.querySelectorAll('#preview-tabs button').forEach((b) => {
        b.addEventListener('click', () => {
            state.previewTab = b.dataset.ptab;
            document.querySelectorAll('#preview-tabs button').forEach((x) => x.classList.toggle('is-active', x === b));
            renderMock();
        });
    });

    // ---------- Manual: preview/summary ----------
    const inpText = document.getElementById('manual-ad-text');
    const inpBudget = document.getElementById('manual-budget');
    const inpUrl = document.getElementById('manual-promote-url');
    const inpWebsiteName = document.getElementById('manual-website-name');
    const inpButton = document.getElementById('manual-website-button');

    function getSelectedManualPlan() {
        return CFG.plans.find((p) => p.slug === state.manualPlanSlug) || CFG.plans[0];
    }
    function currentBudget() {
        return Math.max(0, Number(inpBudget?.value || 0));
    }

    function updateManualPreviewAndSummary() {
        const text = inpText?.value || '';
        const len = [...text].length;
        const counter = document.getElementById('manual-char-counter');
        if (counter) {
            counter.textContent = `${toFa(len)} / ۱۶۰ کاراکتر`;
            counter.classList.toggle('is-over', len > 160);
        }
        const isSearch = state.placement === 'search_result';
        const hasNl = /[\r\n]/.test(text);
        const hasFa = /[\u0600-\u06FF]/.test(text);
        const hasBanned = /(bit\.ly|tinyurl\.com|b2n\.ir|شرط\s*بندی|قمار|کازینو)/i.test(text);
        const policyOk = isSearch ? (len <= 160 && !hasNl) : (len > 0 && len <= 160 && !hasNl && !hasBanned);

        const cNl = document.getElementById('check-no-nl');
        const cLang = document.getElementById('check-lang');
        const cRule = document.getElementById('check-rules');
        if (cNl) { cNl.className = 'telad-policy-pill ' + (!hasNl ? 'is-ok' : 'is-err'); cNl.textContent = !hasNl ? '✓ بدون خط اضافه' : '✕ خط اضافه مجاز نیست'; }
        if (cLang) { cLang.className = 'telad-policy-pill ' + (hasFa || isSearch || !len ? 'is-ok' : 'is-err'); cLang.textContent = (hasFa || isSearch || !len) ? '✓ زبان هماهنگ' : '✕ متن فارسی وارد کنید'; }
        if (cRule) { cRule.className = 'telad-policy-pill ' + (policyOk ? 'is-ok' : 'is-err'); cRule.textContent = policyOk ? '✓ تأیید قوانین تلگرام' : '✕ نیازمند اصلاح متن'; }

        const budget = currentBudget();
        const plan = getSelectedManualPlan();
        const price10k = Number(plan.price_per_10k) || 400000;
        const estViews = Math.round((budget / price10k) * 10000);
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        set('summary-est-views', '~' + fmtNum(estViews) + ' نمایش');
        set('summary-cpm', fmtToman(Math.round(price10k / 10)));
        set('summary-total-toman', fmtToman(budget));
        set('summary-placement', (PLACEMENTS[state.placement] || {}).label || '');

        updateCryptoAmounts();
        renderMock();
    }

    ['manual-ad-text', 'manual-budget', 'manual-promote-url', 'manual-website-name'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', updateManualPreviewAndSummary);
    });
    inpButton && inpButton.addEventListener('change', updateManualPreviewAndSummary);

    document.querySelectorAll('#manual-speed-grid .telad-speed-card').forEach((card) => {
        card.addEventListener('click', () => {
            state.manualPlanSlug = card.dataset.slug;
            document.querySelectorAll('#manual-speed-grid .telad-speed-card').forEach((c) => c.classList.toggle('is-selected', c === card));
            updateManualPreviewAndSummary();
        });
    });

    document.querySelectorAll('#manual-budget-presets button').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (inpBudget) inpBudget.value = btn.dataset.amount;
            document.querySelectorAll('#manual-budget-presets button').forEach((b) => b.classList.toggle('is-active', b === btn));
            updateManualPreviewAndSummary();
        });
    });

    // ---------- AI name suggester (manual) ----------
    document.getElementById('btn-suggest-names')?.addEventListener('click', async () => {
        const btn = document.getElementById('btn-suggest-names');
        const box = document.getElementById('manual-name-suggestions');
        btn.disabled = true;
        const old = btn.textContent;
        btn.textContent = '...';
        try {
            const h = currentHandle('manual');
            const res = await api('/ai/suggest-names', {
                method: 'POST',
                body: { handle: h.raw ? '@' + h.raw : '@myshop_channel', topic: inpText?.value || '' },
            });
            box.innerHTML = (res.names || []).map((n) => `<button type="button" class="telad-name-chip">${esc(n)}</button>`).join('');
            box.style.display = 'flex';
            box.querySelectorAll('.telad-name-chip').forEach((chip) => {
                chip.addEventListener('click', () => {
                    document.getElementById('manual-campaign-title').value = chip.textContent;
                    box.style.display = 'none';
                });
            });
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = old;
        }
    });

    // ---------- Submit manual campaign ----------
    function buildTargetConfig() {
        const t = state.target;
        const tt = PLACEMENTS[state.placement].target;
        if (tt === 'search') return { search_queries: t.search_queries };
        if (tt === 'bots') return { bots: t.bots };
        if (tt === 'users') return {
            countries: t.countries,
            languages: t.languages,
            topics: t.topics,
            audience_channels: t.audience_channels,
            device: t.device,
        };
        if (t.mode === 'channels') return { exclude_channels: t.exclude_channels };
        if (t.mode === 'topics') return { topics: t.topics, languages: t.languages.length === 1 ? t.languages : [] };
        return { languages: t.languages.length ? t.languages : ['fa'] };
    }

    function handleValue(which) {
        const raw = cleanHandleInput(document.getElementById(which + '-target-handle')?.value || '');
        if (!raw) return '';
        return /^\+/.test(raw) ? 'https://t.me/' + raw : '@' + raw;
    }

    document.getElementById('btn-submit-manual-campaign')?.addEventListener('click', async () => {
        const btn = document.getElementById('btn-submit-manual-campaign');
        const time = (document.getElementById('manual-activate-time')?.value || '00:00').split(':');
        const body = {
            title: document.getElementById('manual-campaign-title')?.value || '',
            target_handle: handleValue('manual'),
            ad_text: inpText?.value || '',
            mode: 'manual',
            plan_slug: state.manualPlanSlug,
            budget_toman: currentBudget(),
            placement: state.placement,
            target_type: PLACEMENTS[state.placement].target,
            target_config: buildTargetConfig(),
            target_channels: state.placement === 'channel_post' && state.target.mode === 'channels' ? state.target.channels : [],
            promote_type: state.promoteType,
            promote_url: state.promoteType === 'website' ? (inpUrl?.value || '') : '',
            website_name: inpWebsiteName?.value || '',
            button: inpButton?.value || '',
            impression_frequency: Number(document.getElementById('manual-frequency')?.value || 1),
            daily_budget_limit_toman: Number(document.getElementById('manual-daily-limit')?.value || 0),
            show_userpic: document.getElementById('manual-show-userpic')?.checked ? 1 : 0,
            activate_jalali: document.getElementById('manual-activate-date')?.value || '',
            activate_hour: Number(time[0] || 0),
            activate_minute: Number(time[1] || 0),
            deactivate_jalali: document.getElementById('manual-deactivate-date')?.value || '',
        };

        btn.disabled = true;
        const old = btn.textContent;
        btn.textContent = 'در حال ثبت و ارسال به Telegram Ads...';
        try {
            const res = await api('/campaigns', { method: 'POST', body });
            toast(res.message || 'کمپین با موفقیت ثبت شد!', 'success');
            await loadDashboard();
            switchTab('campaigns');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = old;
        }
    });

    // ---------- AI Mode: step-by-step wizard ----------
    function getAIPlan() {
        return CFG.plans.find((p) => p.slug === state.aiPlanSlug) || CFG.plans.find((p) => p.recommended) || CFG.plans[0] || { slug: 'normal', name: 'نرمال', price_per_10k: 400000 };
    }

    function aiBudget() {
        return Math.max(0, Number(document.getElementById('ai-budget')?.value || 0));
    }

    function aiViews() {
        const plan = getAIPlan();
        return Math.round((aiBudget() / (Number(plan.price_per_10k) || 400000)) * 10000);
    }

    function updateAISummaryBar() {
        const cnt = state.aiSelectedHandles.size;
        const el = document.getElementById('ai-selected-channels-count');
        if (el) el.textContent = toFa(cnt) + ' کانال منتخب';
    }

    function renderAIReview() {
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        const h = currentHandle('ai');
        const plan = getAIPlan();
        const variant = state.aiVariants[state.aiSelectedVariantIdx];
        set('ai-review-handle', h.raw ? (h.title || h.raw) + (h.username ? '  @' + h.username : '') : '—');
        set('ai-review-placement', (PLACEMENTS[state.placement] || {}).label || '—');
        set('ai-review-speed', plan.name + ' — ' + (plan.subtitle || ''));
        set('ai-review-budget', fmtToman(aiBudget()));
        set('ai-review-views', '~' + fmtNum(aiViews()) + ' نمایش');
        set('ai-review-channels', state.placement === 'channel_post'
            ? (state.aiSelectedHandles.size ? toFa(state.aiSelectedHandles.size) + ' کانال' : 'بر اساس موضوع و زبان')
            : (TARGET_TAGS[PLACEMENTS[state.placement].target] || '—'));
        set('ai-review-text', variant ? variant.text : '—');
    }

    function goWizardStep(step, opts = {}) {
        const wiz = document.getElementById('ai-wizard');
        if (!wiz) return;
        step = Math.max(1, Math.min(4, Number(step) || 1));
        state.aiStep = step;
        wiz.dataset.step = String(step);
        wiz.querySelectorAll('.telad-wizard-panel').forEach((p) => p.classList.toggle('is-active', Number(p.dataset.wstep) === step));
        wiz.querySelectorAll('.telad-stepper-item').forEach((it) => {
            const n = Number(it.dataset.step);
            it.classList.toggle('is-active', n === step);
            it.classList.toggle('is-done', n < step);
            it.querySelector('.telad-stepper-dot').textContent = n < step ? '✓' : toFa(n);
        });
        const bar = document.getElementById('ai-stepper');
        if (bar) bar.dataset.step = String(step);
        if (step === 4) renderAIReview();
        renderMock();
        if (opts.scroll) {
            const panel = wiz.querySelector(`.telad-wizard-panel[data-wstep="${step}"]`);
            if (panel && window.innerWidth < 1081) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function wizardValidate(step) {
        if (step === 1) {
            const raw = cleanHandleInput(document.getElementById('ai-target-handle')?.value || '');
            if (raw.length < 4) {
                toast('آیدی کانال یا ربات مقصد را وارد کنید (مثلاً t.me/myshop).', 'error');
                document.getElementById('ai-target-handle')?.focus();
                return false;
            }
            const info = state.chan.ai;
            if (info && info.ok && info.channel && !info.channel.is_bot) {
                const members = Number(info.channel.members_count) || 0;
                const min = Number(info.channel.min_subs) || 0;
                if (members > 0 && min > 0 && members < min) {
                    toast(`کانال مقصد فقط ${fmtNum(members)} عضو دارد؛ Telegram Ads حداقل ${fmtNum(min)} عضو لازم دارد (CHANNEL_TOO_SMALL).`, 'error');
                    return false;
                }
            }
            return true;
        }
        if (step === 2) {
            const budget = aiBudget();
            if (budget < (CFG.minBudget || 500000)) {
                toast('حداقل بودجه کمپین ' + fmtToman(CFG.minBudget || 500000) + ' است.', 'error');
                document.getElementById('ai-budget')?.focus();
                return false;
            }
            const goal = (document.getElementById('ai-goal')?.value || '').trim();
            if (goal.length < 3) {
                toast('هدف یا زمینه کاری تبلیغ را بنویسید تا هوش مصنوعی متن بسازد.', 'error');
                document.getElementById('ai-goal')?.focus();
                return false;
            }
            return true;
        }
        if (step === 3) {
            if (!state.aiVariants.length) {
                toast('ابتدا متن تبلیغ را بسازید.', 'error');
                return false;
            }
            return true;
        }
        return true;
    }

    async function triggerAIGeneration() {
        const btn = document.getElementById('btn-generate-ai-campaign');
        const goal = (document.getElementById('ai-goal')?.value || '').trim();
        const budget = aiBudget();
        if (!wizardValidate(2)) return false;
        btn.disabled = true;
        const old = btn.innerHTML;
        btn.innerHTML = '<span class="telad-btn-spinner"></span> در حال نوشتن متن‌ها...';
        try {
            const res = await api('/ai/generate', { method: 'POST', body: { handle: handleValue('ai'), goal, budget } });
            state.aiVariants = res.variants || [];
            state.aiSelectedVariantIdx = 0;
            state.aiChannels = res.channels || [];
            state.aiSelectedHandles = new Set(state.aiChannels.map((c) => c.handle));
            renderAIVariants();
            renderAIChannels();
            updateAISummaryBar();
            renderMock();
            toast('متن‌های تبلیغاتی و کانال‌های هدف آماده شدند.', 'success');
            goWizardStep(3, { scroll: true });
            return true;
        } catch (err) {
            toast(err.message, 'error');
            return false;
        } finally {
            btn.disabled = false;
            btn.innerHTML = old;
        }
    }

    function renderAIVariants() {
        const wrap = document.getElementById('ai-variants-list');
        if (!wrap) return;
        if (!state.aiVariants.length) {
            wrap.innerHTML = '<p class="telad-muted-sm">پس از نوشتن هدف و زدن دکمه «ساخت متن»، ۳ متن پیشنهادی اینجا نمایش داده می‌شود.</p>';
            return;
        }
        wrap.innerHTML = state.aiVariants.map((v, idx) => `
            <div class="telad-variant-card ${idx === state.aiSelectedVariantIdx ? 'is-selected' : ''}" data-idx="${idx}">
                <div class="telad-variant-top">
                    <input type="radio" name="ai_variant_pick" ${idx === state.aiSelectedVariantIdx ? 'checked' : ''}>
                    <p>${esc(v.text)}</p>
                </div>
                <div class="telad-variant-foot">
                    <span class="telad-policy-pill is-ok">مناسب قوانین تلگرام</span>
                    <span>${toFa([...v.text].length)} / ۱۶۰</span>
                </div>
            </div>`).join('');
        wrap.querySelectorAll('.telad-variant-card').forEach((card) => {
            card.addEventListener('click', () => {
                state.aiSelectedVariantIdx = Number(card.dataset.idx);
                renderAIVariants();
                renderMock();
            });
        });
    }

    function renderAIChannels() {
        const wrap = document.getElementById('ai-channels-list');
        if (!wrap) return;
        wrap.innerHTML = state.aiChannels.map((ch) => {
            const checked = state.aiSelectedHandles.has(ch.handle);
            return `
                <label class="telad-ai-ch-row">
                    <div class="telad-ai-ch-right">
                        <input type="checkbox" class="js-ai-ch-cb" value="${esc(ch.handle)}" ${checked ? 'checked' : ''}>
                        <div class="telad-ch-avatar">${esc(ch.avatar_letter || 'ت')}</div>
                        <div class="telad-ch-meta"><strong>${esc(ch.title)}</strong><span>${esc(ch.handle)}</span></div>
                    </div>
                    <div class="telad-ai-ch-left">
                        <span class="telad-cat-pill">${esc(ch.category)}</span>
                        <span class="telad-ch-stats">${fmtK(ch.members_count)} عضو</span>
                    </div>
                </label>`;
        }).join('') || '<p class="telad-muted-sm">کانال پیشنهادی‌ای یافت نشد.</p>';
        wrap.querySelectorAll('.js-ai-ch-cb').forEach((cb) => {
            cb.addEventListener('change', () => {
                if (cb.checked) state.aiSelectedHandles.add(cb.value);
                else state.aiSelectedHandles.delete(cb.value);
                updateAISummaryBar();
            });
        });
    }

    // Wizard navigation (next / prev / generate)
    document.querySelectorAll('#ai-wizard .telad-wizard-nav [data-wdir]').forEach((b) => {
        b.addEventListener('click', async () => {
            const dir = b.dataset.wdir;
            if (dir === 'prev') { goWizardStep(state.aiStep - 1, { scroll: true }); return; }
            if (dir === 'generate') { triggerAIGeneration(); return; }
            if (wizardValidate(state.aiStep)) goWizardStep(state.aiStep + 1, { scroll: true });
        });
    });

    // Stepper: allow jumping back to completed steps
    document.querySelectorAll('#ai-stepper .telad-stepper-item').forEach((it) => {
        it.addEventListener('click', () => {
            const n = Number(it.dataset.step);
            if (n < state.aiStep) goWizardStep(n);
            else if (n > state.aiStep) {
                for (let s = state.aiStep; s < n; s++) { if (!wizardValidate(s)) return; }
                goWizardStep(n);
            }
        });
    });

    document.querySelectorAll('#ai-speed-grid .telad-speed-card').forEach((card) => {
        card.addEventListener('click', () => {
            state.aiPlanSlug = card.dataset.slug;
            document.querySelectorAll('#ai-speed-grid .telad-speed-card').forEach((c) => c.classList.toggle('is-selected', c === card));
            renderMock();
        });
    });

    document.querySelectorAll('#ai-budget-presets button').forEach((btn) => {
        btn.addEventListener('click', () => {
            const inp = document.getElementById('ai-budget');
            if (inp) inp.value = btn.dataset.amount;
            document.querySelectorAll('#ai-budget-presets button').forEach((b) => b.classList.toggle('is-active', b === btn));
            renderMock();
        });
    });

    document.getElementById('ai-budget')?.addEventListener('input', () => {
        document.querySelectorAll('#ai-budget-presets button').forEach((b) => b.classList.toggle('is-active', b.dataset.amount === String(aiBudget())));
    });
    document.getElementById('ai-goal')?.addEventListener('input', debounce(renderMock, 250));
    document.querySelectorAll('#ai-goal-chips button').forEach((b) => {
        b.addEventListener('click', () => {
            const ta = document.getElementById('ai-goal');
            ta.value = b.dataset.goal;
            ta.focus();
            renderMock();
        });
    });

    document.getElementById('btn-submit-ai-campaign')?.addEventListener('click', async () => {
        const variant = state.aiVariants[state.aiSelectedVariantIdx];
        if (!variant) { toast('ابتدا با نوشتن هدف، متن‌های تبلیغ را بسازید.', 'error'); goWizardStep(2); return; }
        const handle = handleValue('ai');
        if (!handle) { toast('آیدی کانال یا ربات مقصد را وارد کنید.', 'error'); goWizardStep(1); return; }
        const info = state.chan.ai;
        if (info && info.ok && info.channel && !info.channel.is_bot) {
            const members = Number(info.channel.members_count) || 0;
            const min = Number(info.channel.min_subs) || 0;
            if (members > 0 && min > 0 && members < min) {
                toast(`کانال مقصد فقط ${fmtNum(members)} عضو دارد؛ Telegram Ads حداقل ${fmtNum(min)} عضو لازم دارد (CHANNEL_TOO_SMALL).`, 'error');
                goWizardStep(1);
                return;
            }
        }
        const btn = document.getElementById('btn-submit-ai-campaign');
        btn.disabled = true;
        const old = btn.innerHTML;
        btn.innerHTML = '<span class="telad-btn-spinner"></span> در حال ارسال خودکار...';
        try {
            const goal = document.getElementById('ai-goal').value.trim();
            const res = await api('/campaigns', {
                method: 'POST',
                body: {
                    title: 'کمپین هوشمند — ' + goal.slice(0, 50),
                    target_handle: handle,
                    ad_text: variant.text,
                    target_channels: state.placement === 'channel_post' ? [...state.aiSelectedHandles] : [],
                    mode: 'ai',
                    plan_slug: getAIPlan().slug,
                    budget_toman: aiBudget(),
                    placement: state.placement,
                    target_type: PLACEMENTS[state.placement].target,
                    target_config: {},
                    promote_type: 'channel',
                    show_userpic: 1,
                },
            });
            toast(res.message || 'کمپین هوشمند ارسال شد!', 'success');
            await loadDashboard();
            switchTab('campaigns');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = old;
        }
    });

    // ---------- Channel Bank ----------
    function renderChannelBank() {
        const grid = document.getElementById('channel-bank-grid');
        if (!grid) return;
        const q = state.chBankSearch.trim().toLowerCase();
        const filtered = (state.data.channels || []).filter((ch) => {
            const catOk = state.chBankCat === 'all' || ch.category === state.chBankCat;
            const qOk = !q || (ch.title || '').toLowerCase().includes(q) || (ch.handle || '').toLowerCase().includes(q);
            return catOk && qOk;
        });
        grid.innerHTML = filtered.map((ch) => {
            const added = state.target.channels.includes(ch.handle);
            return `
                <div class="telad-ch-bank-card">
                    <div class="telad-ch-bank-top">
                        <div class="telad-ch-avatar">${esc(ch.avatar_letter || 'ت')}</div>
                        <div class="telad-ch-meta"><strong>${esc(ch.title)}</strong><span>${esc(ch.handle)}</span></div>
                        <span class="telad-cat-pill" style="margin-right:auto;">${esc(ch.category)}</span>
                    </div>
                    <div class="telad-ch-bank-stats">
                        <span>اعضا: <strong>${fmtNum(ch.members_count)}</strong></span>
                        <span>میانگین بازدید: <strong>${fmtNum(ch.avg_views)}</strong></span>
                    </div>
                    <button type="button" class="telad-btn ${added ? 'telad-btn-outline' : 'telad-btn-primary'} telad-btn-xs js-toggle-bank-ch" data-handle="${esc(ch.handle)}">
                        ${added ? '✓ افزوده‌شده به هدف‌گیری' : '+ افزودن به هدف‌گیری کانال'}
                    </button>
                </div>`;
        }).join('') || '<p style="color:#64748b;">کانالی با این مشخصات پیدا نشد.</p>';
        grid.querySelectorAll('.js-toggle-bank-ch').forEach((btn) => {
            btn.addEventListener('click', () => {
                const h = btn.dataset.handle;
                if (state.target.channels.includes(h)) {
                    state.target.channels = state.target.channels.filter((x) => x !== h);
                } else {
                    state.target.channels.push(h);
                    toast(`کانال ${h} به هدف‌گیری اضافه شد.`, 'success');
                }
                state.target.mode = 'channels';
                renderTargetingPanel();
                renderChannelBank();
                updateManualPreviewAndSummary();
            });
        });
    }
    document.querySelectorAll('#channel-bank-categories .telad-filter-pill').forEach((p) => {
        p.addEventListener('click', () => {
            state.chBankCat = p.dataset.cat;
            document.querySelectorAll('#channel-bank-categories .telad-filter-pill').forEach((x) => x.classList.toggle('is-active', x === p));
            renderChannelBank();
        });
    });
    document.getElementById('channel-bank-search')?.addEventListener('input', (e) => {
        state.chBankSearch = e.target.value;
        renderChannelBank();
    });

    // ---------- Wallet: payment methods & crypto ----------
    function isCryptoMethod(id) {
        return String(id).indexOf('crypto_') === 0;
    }
    function cryptoAssetForMethod(id) {
        return (CFG.cryptoAssets || []).find((a) => a.method === id) || null;
    }
    function cryptoAmountFor(toman, asset) {
        if (!asset) return 0;
        const rate = Number(asset.usdRate) * Number(CFG.usdTomanRate) * (1 + Number(CFG.fxBuffer) / 100);
        if (!rate) return 0;
        const val = toman / rate;
        return Number(val.toFixed(asset.precision || 2));
    }
    function fmtCrypto(v) {
        return toFa(Number(v).toFixed(6).replace(/0+$/, '').replace(/\.$/, ''));
    }

    function renderPaymentMethods() {
        const wrap = document.getElementById('wallet-payment-methods');
        if (!wrap) return;
        const methods = CFG.paymentMethods || [];
        document.getElementById('wallet-payment-empty').style.display = methods.length ? 'none' : 'block';
        if (!methods.find((m) => m.id === state.walletMethod)) state.walletMethod = methods.length ? methods[0].id : '';

        wrap.innerHTML = methods.map((m) => `
            <label class="telad-pay-tile ${isCryptoMethod(m.id) ? 'is-crypto' : ''} ${m.id === state.walletMethod ? 'is-selected' : ''}" data-method="${esc(m.id)}">
                ${m.badge ? `<span class="telad-pay-badge">${esc(m.badge)}</span>` : ''}
                <input type="radio" name="wallet_pay_method" value="${esc(m.id)}" ${m.id === state.walletMethod ? 'checked' : ''}>
                <span>${esc(m.label)}</span>
                ${isCryptoMethod(m.id) ? '<small class="telad-pay-sub">واریز به کیف پول + تأیید مدیر</small>' : '<small class="telad-pay-sub">پرداخت آنی با کارت بانکی</small>'}
            </label>`).join('');

        wrap.querySelectorAll('.telad-pay-tile').forEach((tile) => {
            tile.addEventListener('click', () => {
                state.walletMethod = tile.dataset.method;
                renderPaymentMethods();
            });
        });
        renderCryptoBox();
    }

    function renderCryptoBox() {
        const box = document.getElementById('wallet-crypto-box');
        const btn = document.getElementById('btn-wallet-topup');
        const asset = cryptoAssetForMethod(state.walletMethod);
        if (!box) return;
        if (asset) {
            box.style.display = 'block';
            document.getElementById('crypto-label').textContent = asset.label;
            document.getElementById('crypto-network').textContent = 'شبکه ' + asset.network;
            document.getElementById('crypto-address').textContent = asset.address;
            if (btn) btn.textContent = 'ثبت واریز رمزارزی و ارسال برای تأیید';
        } else {
            box.style.display = 'none';
            if (btn) btn.textContent = 'پرداخت آنلاین و شارژ آنی';
        }
        updateCryptoAmounts();
    }

    function currentWalletAmount() {
        return Math.max(0, Number(document.getElementById('wallet-custom-amount')?.value || 0));
    }

    function updateCryptoAmounts() {
        const asset = cryptoAssetForMethod(state.walletMethod);
        if (!asset) return;
        const amount = cryptoAmountFor(currentWalletAmount(), asset);
        document.getElementById('crypto-amount').textContent = fmtCrypto(amount) + ' ' + (asset.id === 'TON' ? 'TON' : 'USDT');
        const unitToman = Number(asset.usdRate) * Number(CFG.usdTomanRate) * (1 + Number(CFG.fxBuffer) / 100);
        document.getElementById('crypto-rate').textContent = 'نرخ: هر واحد ≈ ' + fmtToman(unitToman);
    }

    document.getElementById('btn-copy-crypto-address')?.addEventListener('click', async () => {
        const addr = document.getElementById('crypto-address').textContent.trim();
        try {
            await navigator.clipboard.writeText(addr);
            toast('آدرس کیف‌پول کپی شد.', 'success');
        } catch (e) {
            window.prompt('آدرس را کپی کنید:', addr);
        }
    });

    function updateWalletCalculator(amount) {
        amount = Math.max(200000, Number(amount) || 5000000);
        const normalPlan = CFG.plans[0] || { price_per_10k: 400000 };
        const price10k = Number(normalPlan.price_per_10k) || 400000;
        const views = Math.round((amount / price10k) * 10000);
        const cpv = Math.round(price10k / 10000);
        document.getElementById('calc-budget-label').textContent = 'برآورد بازدید برای ' + fmtToman(amount);
        document.getElementById('calc-views-big').textContent = fmtNum(views) + ' بازدید';
        document.getElementById('calc-cpv-line').textContent = 'میانگین هزینه هر بازدید: ' + toFa(cpv) + ' تومان';
    }

    const walletAmountInp = document.getElementById('wallet-custom-amount');
    const walletSlider = document.getElementById('wallet-calc-slider');
    document.querySelectorAll('#wallet-amount-presets .telad-amount-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const amt = Number(btn.dataset.amount);
            if (walletAmountInp) walletAmountInp.value = amt;
            if (walletSlider) walletSlider.value = amt;
            document.querySelectorAll('#wallet-amount-presets .telad-amount-btn').forEach((b) => {
                b.classList.toggle('is-selected', b === btn);
                b.innerHTML = (b === btn ? '<span class="check-dot">✓</span> ' : '') + fmtToman(b.dataset.amount);
            });
            updateWalletCalculator(amt);
            updateCryptoAmounts();
        });
    });
    walletAmountInp?.addEventListener('input', () => {
        if (walletSlider) walletSlider.value = Math.min(50000000, Number(walletAmountInp.value) || 500000);
        updateWalletCalculator(walletAmountInp.value);
        updateCryptoAmounts();
    });
    walletSlider?.addEventListener('input', () => {
        if (walletAmountInp) walletAmountInp.value = walletSlider.value;
        updateWalletCalculator(walletSlider.value);
        updateCryptoAmounts();
    });

    document.getElementById('btn-wallet-topup')?.addEventListener('click', async () => {
        const btn = document.getElementById('btn-wallet-topup');
        const amount = currentWalletAmount();
        const isCrypto = isCryptoMethod(state.walletMethod);
        const txh = (document.getElementById('crypto-txhash')?.value || '').trim();
        if (amount < 200000) { toast('حداقل مبلغ شارژ ۲۰۰,۰۰۰ تومان است.', 'error'); return; }
        if (isCrypto && !txh && !confirm('هش تراکنش وارد نشده است. در صورت واریز، هش را بعداً از بخش «سفارشات» یا تیکت ارسال کنید. ادامه می‌دهید؟')) return;

        btn.disabled = true;
        btn.textContent = isCrypto ? 'در حال ثبت سفارش...' : 'در حال اتصال به درگاه پرداخت...';
        try {
            const res = await api('/wallet/topup', { method: 'POST', body: { amount, payment_method: state.walletMethod, tx_hash: txh } });
            if (res.redirect_url) {
                window.location.href = res.redirect_url;
                return;
            }
            if (res.is_demo) {
                state.data.wallet.balance += amount;
                syncWalletTexts();
                toast(res.message, 'success');
                return;
            }
            toast(res.message || 'سفارش ثبت شد.', 'success');
            await loadDashboard();
            const txInput = document.getElementById('crypto-txhash');
            if (txInput) txInput.value = '';
            switchTab('orders');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            renderCryptoBox();
            btn.disabled = false;
        }
    });

    // ---------- Transactions ----------
    const TX_STATUS = {
        success: { label: 'موفق', cls: 'st-active' },
        pending: { label: 'در انتظار تأیید', cls: 'st-in_review' },
        rejected: { label: 'رد شده', cls: 'st-declined' },
        failed: { label: 'ناموفق', cls: 'st-declined' },
    };

    function methodLabel(t) {
        const m = t.payment_method || '';
        if (m === 'gateway') return 'درگاه بانکی';
        if (m === 'crypto_ton') return 'Gram (TON)';
        if (m === 'crypto_usdt_trc20') return 'USDT (TRC20)';
        if (m === 'crypto_usdt_ton') return 'USDT (TON)';
        if (m === 'wallet') return 'کیف‌پول';
        if (m === 'admin') return 'مدیر';
        return m;
    }

    function renderTransactionsTable() {
        const tbody = document.getElementById('wallet-tx-tbody');
        if (!tbody) return;
        const list = (state.data.transactions || []).filter((t) => state.txFilter === 'all' || t.type === state.txFilter);
        tbody.innerHTML = list.length
            ? list.map((t) => {
                const pos = Number(t.amount) >= 0;
                const sign = pos ? '+' : '-';
                const st = TX_STATUS[t.status] || TX_STATUS.success;
                return `
                    <tr>
                        <td>${esc(t.date_jalali || '')}</td>
                        <td><strong>${esc(t.description)}</strong><br><small>${esc(methodLabel(t))}${t.crypto_amount ? ' — <span dir="ltr">' + esc(t.crypto_amount) + '</span>' : ''}</small></td>
                        <td class="${pos ? 'tx-positive' : 'tx-negative'}" dir="ltr" style="text-align:right;">${sign}${fmtToman(Math.abs(t.amount))}</td>
                        <td><span class="telad-status-pill ${st.cls}">${st.label}</span></td>
                        <td><button type="button" class="telad-btn-ghost-sm js-open-invoice" data-id="${t.id}">رسید</button></td>
                    </tr>`;
            }).join('')
            : '<tr><td colspan="5" style="text-align:center;color:#64748b;padding:24px;">تراکنشی ثبت نشده است.</td></tr>';
        tbody.querySelectorAll('.js-open-invoice').forEach((b) => {
            b.addEventListener('click', () => {
                const tx = state.data.transactions.find((x) => x.id === Number(b.dataset.id));
                if (!tx) return;
                const st = TX_STATUS[tx.status] || TX_STATUS.success;
                openModal('رسید تراکنش — ' + CFG.brandName, `
                    <div style="border:1px solid #e2e8f0;border-radius:12px;padding:16px;line-height:2;">
                        <div><strong>شماره پیگیری:</strong> <code dir="ltr">${esc(tx.reference_code || 'TA-' + tx.id)}</code></div>
                        <div><strong>تاریخ:</strong> ${esc(tx.date_jalali)}</div>
                        <div><strong>شرح:</strong> ${esc(tx.description)}</div>
                        <div><strong>روش پرداخت:</strong> ${esc(methodLabel(tx))}</div>
                        ${tx.crypto_amount ? `<div><strong>مبلغ رمزارزی:</strong> <span dir="ltr">${esc(tx.crypto_amount)} ${esc(tx.crypto_currency || '')}</span></div>` : ''}
                        ${tx.tx_hash ? `<div style="word-break:break-all;"><strong>هش تراکنش:</strong> <code dir="ltr" style="font-size:10px;">${esc(tx.tx_hash)}</code></div>` : ''}
                        ${tx.gateway_ref_id ? `<div><strong>کد مرجع درگاه:</strong> <code dir="ltr">${esc(tx.gateway_ref_id)}</code></div>` : ''}
                        <div><strong>مبلغ:</strong> ${fmtToman(Math.abs(tx.amount))}</div>
                        <div><strong>وضعیت:</strong> ${st.label}</div>
                    </div>
                    <button type="button" class="telad-btn telad-btn-primary telad-btn-block" style="margin-top:14px;" onclick="window.print()">چاپ / ذخیره PDF</button>
                `);
            });
        });
    }

    document.querySelectorAll('#wallet-tx-filters .telad-filter-pill').forEach((p) => {
        p.addEventListener('click', () => {
            state.txFilter = p.dataset.type;
            document.querySelectorAll('#wallet-tx-filters .telad-filter-pill').forEach((x) => x.classList.toggle('is-active', x === p));
            renderTransactionsTable();
        });
    });

    // ---------- Orders ----------
    function renderOrders() {
        const tbody = document.getElementById('orders-tbody');
        if (!tbody) return;
        const deposits = (state.data.transactions || []).filter((t) => t.type === 'deposit');
        const statsEl = document.getElementById('order-stats');
        const paid = deposits.filter((d) => d.status === 'success').reduce((s, d) => s + Math.abs(Number(d.amount)), 0);
        const pendingCount = deposits.filter((d) => d.status === 'pending').length;
        if (statsEl) {
            statsEl.innerHTML = `
                <div class="telad-card telad-order-stat"><span>کل سفارشات</span><strong>${toFa(deposits.length)}</strong></div>
                <div class="telad-card telad-order-stat"><span>مبلغ پرداخت‌شده</span><strong>${fmtToman(paid)}</strong></div>
                <div class="telad-card telad-order-stat is-pending"><span>در انتظار تأیید</span><strong>${toFa(pendingCount)}</strong></div>`;
        }
        const list = deposits.filter((d) => state.ordersFilter === 'all' || (state.ordersFilter === 'rejected' ? ['rejected', 'failed'].includes(d.status) : d.status === state.ordersFilter));
        tbody.innerHTML = list.length
            ? list.map((t) => {
                const st = TX_STATUS[t.status] || TX_STATUS.success;
                return `
                    <tr>
                        <td><code dir="ltr">${esc(t.reference_code)}</code></td>
                        <td>${esc(t.date_jalali)}</td>
                        <td>${esc(methodLabel(t))}</td>
                        <td><strong>${fmtToman(Math.abs(t.amount))}</strong>${t.crypto_amount ? `<br><small dir="ltr">${esc(t.crypto_amount)} ${esc(t.crypto_currency || '')}</small>` : ''}</td>
                        <td style="max-width:180px;word-break:break-all;"><small dir="ltr">${esc(t.tx_hash || t.gateway_ref_id || '—')}</small></td>
                        <td><span class="telad-status-pill ${st.cls}">${st.label}</span></td>
                        <td><button type="button" class="telad-btn-ghost-sm js-order-details" data-id="${t.id}">جزئیات</button></td>
                    </tr>`;
            }).join('')
            : '<tr><td colspan="7" style="text-align:center;color:#64748b;padding:24px;">سفارشی در این وضعیت وجود ندارد.</td></tr>';

        tbody.querySelectorAll('.js-order-details').forEach((b) => {
            b.addEventListener('click', () => {
                const tx = deposits.find((x) => x.id === Number(b.dataset.id));
                if (!tx) return;
                const st = TX_STATUS[tx.status] || TX_STATUS.success;
                const asset = cryptoAssetForMethod(tx.payment_method);
                openModal('سفارش ' + tx.reference_code, `
                    <div style="line-height:2;">
                        <div><strong>وضعیت:</strong> <span class="telad-status-pill ${st.cls}">${st.label}</span></div>
                        <div><strong>تاریخ:</strong> ${esc(tx.date_jalali)}</div>
                        <div><strong>روش پرداخت:</strong> ${esc(methodLabel(tx))}</div>
                        <div><strong>مبلغ تومانی:</strong> ${fmtToman(Math.abs(tx.amount))}</div>
                        ${tx.crypto_amount ? `<div><strong>مبلغ واریزی:</strong> <span dir="ltr">${esc(tx.crypto_amount)} ${esc(tx.crypto_currency || '')}</span></div>` : ''}
                        ${tx.tx_hash ? `<div style="word-break:break-all;"><strong>هش تراکنش:</strong> <code dir="ltr" style="font-size:10px;">${esc(tx.tx_hash)}</code></div>` : ''}
                        ${tx.status === 'pending' && asset ? `
                            <p style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:10px;font-size:12.5px;color:#92400e;">
                                پس از واریز ${esc(tx.crypto_amount)} ${esc(tx.crypto_currency)} به آدرس زیر، مدیر سفارش را تأیید می‌کند:
                                <br><code dir="ltr" style="word-break:break-all;">${esc(asset.address)}</code>
                            </p>` : ''}
                        ${tx.admin_note ? `<p style="color:#b91c1c;font-size:12.5px;">${esc(tx.admin_note)}</p>` : ''}
                    </div>`);
            });
        });
    }

    document.querySelectorAll('#orders-filters .telad-filter-pill').forEach((p) => {
        p.addEventListener('click', () => {
            state.ordersFilter = p.dataset.status;
            document.querySelectorAll('#orders-filters .telad-filter-pill').forEach((x) => x.classList.toggle('is-active', x === p));
            renderOrders();
        });
    });

    // ---------- Tickets ----------
    function ticketStatusClass(s) {
        return s === 'answered' ? 'st-active' : (s === 'closed' ? 'st-completed' : 'st-in_review');
    }

    function renderTicketList() {
        const list = document.getElementById('ticket-list');
        const pill = document.getElementById('ticket-count-pill');
        const badge = document.getElementById('telad-nav-ticket-badge');
        if (!list) return;
        const unread = state.tickets.reduce((s, t) => s + Number(t.user_unread || 0), 0);
        if (pill) pill.textContent = toFa(state.tickets.length);
        if (badge) {
            badge.textContent = toFa(unread);
            badge.style.display = unread ? 'inline-flex' : 'none';
        }
        list.innerHTML = state.tickets.length
            ? state.tickets.map((t) => `
                <button type="button" class="telad-ticket-item ${state.activeTicketId === t.id ? 'is-active' : ''} ${Number(t.user_unread) ? 'has-unread' : ''}" data-ticket="${t.id}">
                    <div class="telad-ticket-item-top">
                        <strong>${esc(t.subject)}</strong>
                        <span class="telad-status-pill ${ticketStatusClass(t.status)}">${esc(t.status_label)}</span>
                    </div>
                    <div class="telad-ticket-item-meta">
                        <span>${esc(t.code)}</span><span>${esc(t.category_label)}</span><span>${esc(t.updated_jalali)}</span>
                    </div>
                    <p>${esc(t.last_message || '')}</p>
                </button>`).join('')
            : '<p class="telad-muted-sm" style="padding:12px;">هنوز تیکتی ثبت نکرده‌اید. اولین تیکت خود را از فرم روبه‌رو ثبت کنید.</p>';
        list.querySelectorAll('.telad-ticket-item').forEach((el) => {
            el.addEventListener('click', () => openTicket(Number(el.dataset.ticket)));
        });
    }

    async function openTicket(id) {
        try {
            const res = await api('/tickets/' + id);
            state.activeTicketId = id;
            const t = res.ticket;
            document.getElementById('ticket-new-form').style.display = 'none';
            document.getElementById('ticket-thread-wrap').style.display = 'block';
            document.getElementById('ticket-thread-subject').textContent = t.subject;
            document.getElementById('ticket-thread-meta').textContent = `${t.code} • ${t.category_label} • اولویت: ${t.priority_label} • وضعیت: ${t.status_label}`;
            renderThread(res.thread || []);
            const tkt = state.tickets.find((x) => x.id === id);
            if (tkt) tkt.user_unread = 0;
            renderTicketList();
            const composer = document.querySelector('.telad-ticket-composer');
            if (composer) composer.style.display = t.status === 'closed' ? 'none' : '';
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    function renderThread(thread) {
        const wrap = document.getElementById('ticket-thread');
        wrap.innerHTML = thread.map((m) => `
            <div class="telad-ticket-msg ${Number(m.is_admin) ? 'is-admin' : 'is-user'}">
                <div class="telad-ticket-msg-head">
                    <strong>${esc(m.author)}</strong>
                    <span>${esc(m.created_jalali)} — ${esc(m.created_time)}</span>
                </div>
                <div class="telad-ticket-msg-body">${esc(m.message).replace(/\n/g, '<br>')}</div>
            </div>`).join('');
        wrap.scrollTop = wrap.scrollHeight;
    }

    document.getElementById('btn-ticket-back')?.addEventListener('click', showTicketForm);
    document.getElementById('btn-new-ticket')?.addEventListener('click', showTicketForm);
    function showTicketForm() {
        state.activeTicketId = null;
        document.getElementById('ticket-thread-wrap').style.display = 'none';
        document.getElementById('ticket-new-form').style.display = 'block';
        renderTicketList();
    }

    document.getElementById('ticket-new-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!CFG.isLoggedIn) {
            toast('برای ثبت تیکت باید وارد حساب کاربری شوید.', 'error');
            return;
        }
        try {
            const res = await api('/tickets', {
                method: 'POST',
                body: {
                    subject: document.getElementById('ticket-subject').value,
                    category: document.getElementById('ticket-category').value,
                    priority: document.getElementById('ticket-priority').value,
                    message: document.getElementById('ticket-message').value,
                },
            });
            toast(res.message || 'تیکت ثبت شد.', 'success');
            e.target.reset();
            await loadDashboard();
            showTicketForm();
            if (res.ticket_id) openTicket(res.ticket_id);
        } catch (err) {
            toast(err.message, 'error');
        }
    });

    document.getElementById('btn-ticket-reply')?.addEventListener('click', async () => {
        const msg = document.getElementById('ticket-reply-text').value.trim();
        if (!msg) { toast('متن پاسخ را بنویسید.', 'error'); return; }
        try {
            const res = await api(`/tickets/${state.activeTicketId}/reply`, { method: 'POST', body: { message: msg } });
            document.getElementById('ticket-reply-text').value = '';
            renderThread(res.thread || []);
            toast(res.message || 'پاسخ ثبت شد.', 'success');
            const listRes = await api('/tickets');
            state.tickets = listRes.tickets || state.tickets;
            renderTicketList();
        } catch (err) {
            toast(err.message, 'error');
        }
    });

    // ---------- User settings ----------
    function populateUserSettings() {
        const s = state.data.user_settings || {};
        const elName = document.getElementById('set-display-name');
        const elComp = document.getElementById('set-company-name');
        const elChat = document.getElementById('set-tg-chat');
        if (elName) elName.value = s.display_name || '';
        if (elComp) elComp.value = s.company_name || '';
        if (elChat) elChat.value = s.telegram_chat_id || '';
        const n1 = document.getElementById('set-notify-approved');
        const n2 = document.getElementById('set-notify-declined');
        const n3 = document.getElementById('set-notify-low');
        if (n1) n1.checked = !!Number(s.notify_approved ?? 1);
        if (n2) n2.checked = !!Number(s.notify_declined ?? 1);
        if (n3) n3.checked = !!Number(s.notify_low_budget ?? 1);
    }

    document.getElementById('btn-save-user-settings')?.addEventListener('click', async () => {
        try {
            const res = await api('/user-settings', {
                method: 'POST',
                body: {
                    display_name: document.getElementById('set-display-name')?.value || '',
                    company_name: document.getElementById('set-company-name')?.value || '',
                    telegram_chat_id: document.getElementById('set-tg-chat')?.value || '',
                    notify_approved: document.getElementById('set-notify-approved')?.checked ? 1 : 0,
                    notify_declined: document.getElementById('set-notify-declined')?.checked ? 1 : 0,
                    notify_low_budget: document.getElementById('set-notify-low')?.checked ? 1 : 0,
                },
            });
            toast(res.message || 'تنظیمات ذخیره شد.', 'success');
        } catch (err) {
            toast(err.message, 'error');
        }
    });

    // ---------- Payment return notice ----------
    try {
        const params = new URLSearchParams(window.location.search);
        const pay = params.get('telad_pay');
        if (pay === 'ok') {
            toast('پرداخت با موفقیت انجام شد و کیف‌پول شارژ شد ✓', 'success');
            switchTab('orders');
        } else if (pay === 'failed') {
            toast('پرداخت ناموفق بود یا توسط شما لغو شد.', 'error');
        } else if (pay) {
            toast('سفارش پرداخت یافت نشد.', 'error');
        }
        if (pay) {
            params.delete('telad_pay');
            params.delete('order');
            const qs = params.toString();
            window.history.replaceState({}, '', window.location.pathname + (qs ? '?' + qs : ''));
        }
    } catch (e) {}

    // ---------- Official Telegram bot (link / unlink) ----------
    let tgLinkTimer = null;
    function renderTelegramCard() {
        const box = document.getElementById('tg-link-card');
        if (!box) return;
        const tg = state.data.telegram || {};
        const txt = document.getElementById('tg-link-text');
        const act = document.getElementById('tg-link-actions');
        if (tgLinkTimer) { clearInterval(tgLinkTimer); tgLinkTimer = null; }

        if (tg.linked) {
            const who = tg.tg_username ? '@' + tg.tg_username : (tg.tg_name || 'حساب تلگرام');
            txt.innerHTML = `✅ حساب شما به <b dir="ltr">${esc(who)}</b> متصل است. اعلان شارژ کیف پول، ثبت کمپین و پاسخ تیکت‌ها را داخل تلگرام دریافت می‌کنید.`;
            act.innerHTML = '';
            const ul = document.createElement('button');
            ul.type = 'button';
            ul.className = 'telad-btn telad-btn-outline';
            ul.textContent = 'قطع اتصال';
            ul.addEventListener('click', async () => {
                try {
                    await api('/telegram/unlink', { method: 'POST', body: {} });
                    toast('اتصال حساب تلگرام قطع شد.', 'success');
                    await loadDashboard();
                } catch (err) { toast(err.message, 'error'); }
            });
            act.appendChild(ul);
            return;
        }

        if (!tg.enabled) {
            txt.textContent = 'ربات تلگرام هنوز توسط مدیر سایت فعال نشده است.';
            act.innerHTML = '';
            return;
        }
        if (!CFG.isLoggedIn) {
            txt.textContent = 'برای اتصال حساب، ابتدا وارد سایت شوید.';
            act.innerHTML = `<a class="telad-btn telad-btn-primary" href="${esc(CFG.loginUrl)}">ورود به حساب</a>`;
            return;
        }

        txt.textContent = 'با اتصال به ربات رسمی، از داخل تلگرام وارد داشبورد (Mini App) شوید و اعلان‌ها را دریافت کنید.';
        act.innerHTML = '<button type="button" class="telad-btn telad-btn-primary" id="btn-tg-link">اتصال حساب به ربات تلگرام</button>';
        document.getElementById('btn-tg-link').addEventListener('click', async (e) => {
            const b = e.currentTarget;
            b.disabled = true;
            try {
                const r = await api('/telegram/link-code', { method: 'POST', body: {} });
                const left = Math.round((r.expires_in || 900) / 60);
                let m = left;
                act.innerHTML = `
                    <a class="telad-btn telad-btn-primary" id="tg-open-link" href="${esc(r.link)}" target="_blank" rel="noopener">باز کردن ربات و تأیید ←</a>
                    <span class="telad-tg-code">کد: <code dir="ltr">${esc(r.code)}</code></span>
                    <span class="telad-muted-sm" id="tg-link-countdown">اعتبار لینک: ${toFa(m)} دقیقه</span>`;
                document.getElementById('tg-open-link').addEventListener('click', () => {
                    tgLinkTimer = setInterval(async () => {
                        m -= 1;
                        const c = document.getElementById('tg-link-countdown');
                        if (c) c.textContent = 'اعتبار لینک: ' + toFa(Math.max(0, m)) + ' دقیقه';
                        if (m <= 0) { clearInterval(tgLinkTimer); tgLinkTimer = null; return; }
                        try {
                            const st = await api('/telegram/status');
                            if (st.telegram && st.telegram.linked) {
                                clearInterval(tgLinkTimer); tgLinkTimer = null;
                                toast('حساب تلگرام با موفقیت متصل شد ✓', 'success');
                                await loadDashboard();
                            }
                        } catch (err) {}
                    }, 30000);
                });
                window.open(r.link, '_blank', 'noopener');
            } catch (err) {
                toast(err.message, 'error');
                b.disabled = false;
            }
        });
    }

    // ---------- Telegram Mini App auto-login ----------
    async function telegramWebappAuth() {
        const tgw = window.Telegram && window.Telegram.WebApp;
        if (!tgw || !tgw.initData) return false;
        if (sessionStorage.getItem('telad_tg_auth')) return false;
        try {
            const r = await api('/telegram/webapp-auth', { method: 'POST', body: { init_data: tgw.initData } });
            sessionStorage.setItem('telad_tg_auth', '1');
            if (r.logged_in && !CFG.isLoggedIn) { window.location.reload(); return true; }
        } catch (err) {}
        return false;
    }

    // ---------- Boot ----------
    setPlacement('channel_post');
    setCreateMode('ai');
    goWizardStep(1);
    try {
        const qTab = new URLSearchParams(window.location.search).get('telad_tab');
        if (qTab) state.activeTab = qTab;
    } catch (e) {}
    renderAIVariants();
    renderAIChannels();
    updateAISummaryBar();
    updateManualPreviewAndSummary();
    renderPaymentMethods();
    updateWalletCalculator(5000000);
    switchTab(state.activeTab);
    telegramWebappAuth().then((reloading) => {
        if (reloading) return;
        loadDashboard().then(renderTelegramCard);
    });
})();
