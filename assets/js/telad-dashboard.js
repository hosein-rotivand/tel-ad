(function () {
    'use strict';

    const root = document.getElementById('telad-app');
    if (!root || typeof TELAD_CONFIG === 'undefined') {
        return;
    }

    // Telegram Mini App WebApp SDK handshake (automatic when opened inside Telegram)
    if (window.Telegram && window.Telegram.WebApp) {
        try {
            window.Telegram.WebApp.ready();
            window.Telegram.WebApp.expand();
        } catch (e) {}
    }

    // ---------- Application State ----------
    const state = {
        activeTab: root.dataset.initialTab || 'dashboard',
        createMode: 'manual',
        chartMetric: 'views',
        dashFilter: 'all',
        allCampFilter: 'all',
        allCampSearch: '',
        txFilter: 'all',
        chBankCat: 'all',
        chBankSearch: '',
        manualChannels: ['@varzesh3', '@digiato', '@tech_iran'],
        manualPlanSlug: (TELAD_CONFIG.plans.find((p) => p.recommended) || TELAD_CONFIG.plans[0]).slug,
        walletMethod: (TELAD_CONFIG.paymentMethods[0] || { id: 'shetab' }).id,
        aiVariants: [],
        aiSelectedVariantIdx: 0,
        aiChannels: [],
        aiSelectedHandles: new Set(),
        aiModelLabel: 'هوش مصنوعی تل‌اد',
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

    // ---------- Formatting Helpers ----------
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

    function toast(msg, type = 'info') {
        const stack = document.getElementById('telad-toast-stack');
        if (!stack) return;
        const el = document.createElement('div');
        el.className = 'telad-toast ' + (type === 'success' ? 'is-success' : type === 'error' ? 'is-error' : '');
        el.textContent = msg;
        stack.appendChild(el);
        setTimeout(() => el.remove(), 4200);
    }

    async function api(path, options = {}) {
        const resp = await fetch(TELAD_CONFIG.restUrl + path, {
            method: options.method || 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': TELAD_CONFIG.nonce,
            },
            body: options.body ? JSON.stringify(options.body) : undefined,
        });
        const json = await resp.json();
        if (!resp.ok) {
            throw new Error(json.message || 'خطایی در ارتباط با سرور رخ داد.');
        }
        return json;
    }

    // ---------- Modal Helpers ----------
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
        if (tab === 'dashboard') {
            renderAreaChart();
        }
    }

    root.querySelectorAll('.telad-nav-item, .telad-mnav-item, .js-nav-trigger').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (btn.dataset.tab) switchTab(btn.dataset.tab);
        });
    });

    // ---------- Load Dashboard Bootstrap Data ----------
    async function loadDashboard() {
        try {
            const payload = await api('/dashboard');
            state.data = payload;

            const demoBanner = document.getElementById('telad-demo-banner');
            if (demoBanner) {
                demoBanner.style.display = payload.is_demo ? 'flex' : 'none';
            }

            syncWalletTexts();
            renderKPIs();
            renderAreaChart();
            renderCampaignTables();
            renderTransactionsTable();
            renderChannelBank();
            renderAIModelsDropdown();
            populateUserSettings();

            // Pre-populate AI mode once with smart initial sample matching mockup
            if (state.aiVariants.length === 0) {
                triggerAIGeneration(true);
            }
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
        const elAct = document.getElementById('kpi-active-campaigns');
        const elViews = document.getElementById('kpi-weekly-views');
        const elVT = document.getElementById('kpi-views-trend');
        const elConv = document.getElementById('kpi-conversions');
        const elCT = document.getElementById('kpi-conversions-trend');

        if (elAct) elAct.textContent = toFa(k.active_campaigns || 0) + ' کمپین';
        if (elViews) elViews.textContent = fmtNum(k.weekly_views || 0);
        if (elVT) elVT.textContent = k.views_trend || '۰٪';
        if (elConv) elConv.textContent = fmtNum(k.conversions || 0);
        if (elCT) elCT.textContent = k.conversions_trend || '۰٪';
    }

    // ---------- Interactive Smooth SVG Area Chart ----------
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

        const W = 820;
        const H = 215;
        const padL = 54;
        const padR = 20;
        const padT = 18;
        const padB = 34;
        const plotW = W - padL - padR;
        const plotH = H - padT - padB;
        const maxVal = Math.max(...values, 10) * 1.15;

        const pts = values.map((v, i) => ({
            x: padL + (i / Math.max(1, values.length - 1)) * plotW,
            y: padT + plotH - (v / maxVal) * plotH,
            v,
            label: labels[i] || '',
        }));

        // Smooth cubic bezier path
        let lineD = `M ${pts[0].x} ${pts[0].y}`;
        for (let i = 0; i < pts.length - 1; i++) {
            const p0 = pts[i];
            const p1 = pts[i + 1];
            const cx = (p0.x + p1.x) / 2;
            lineD += ` C ${cx} ${p0.y}, ${cx} ${p1.y}, ${p1.x} ${p1.y}`;
        }
        const areaD = `${lineD} L ${pts[pts.length - 1].x} ${padT + plotH} L ${pts[0].x} ${padT + plotH} Z`;

        // Grid lines
        let gridSvg = '';
        for (let g = 0; g <= 4; g++) {
            const gy = padT + (g / 4) * plotH;
            const gVal = Math.round(maxVal * (1 - g / 4));
            const gLabel = state.chartMetric === 'spend' ? fmtShortToman(gVal) : fmtK(gVal);
            gridSvg += `<line x1="${padL}" y1="${gy}" x2="${W - padR}" y2="${gy}" stroke="#e2e8f0" stroke-dasharray="3 3" stroke-width="1"/>`;
            gridSvg += `<text x="${padL - 8}" y="${gy + 4}" text-anchor="end" font-size="11" fill="#94a3b8">${gLabel}</text>`;
        }

        let xLabelsSvg = '';
        let dotsSvg = '';
        pts.forEach((p, idx) => {
            xLabelsSvg += `<text x="${p.x}" y="${H - 8}" text-anchor="middle" font-size="11" fill="#64748b">${esc(p.label)}</text>`;
            dotsSvg += `<circle class="js-chart-dot" data-idx="${idx}" cx="${p.x}" cy="${p.y}" r="5.5" fill="#229ed9" stroke="#ffffff" stroke-width="2.5" style="cursor:pointer;opacity:${idx === Math.floor(pts.length / 2) ? '1' : '0.01'}"/>`;
        });

        container.innerHTML = `
            <svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" style="width:100%;height:100%;display:block;overflow:visible;">
                <defs>
                    <linearGradient id="teladAreaGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#229ed9" stop-opacity="0.28"/>
                        <stop offset="100%" stop-color="#229ed9" stop-opacity="0.01"/>
                    </linearGradient>
                </defs>
                ${gridSvg}
                <path d="${areaD}" fill="url(#teladAreaGrad)"/>
                <path d="${lineD}" fill="none" stroke="#229ed9" stroke-width="2.6" stroke-linecap="round"/>
                ${xLabelsSvg}
                ${dotsSvg}
            </svg>
            <div class="telad-chart-tooltip" id="telad-chart-tooltip"></div>
        `;

        const tooltip = container.querySelector('#telad-chart-tooltip');
        container.querySelectorAll('.js-chart-dot').forEach((dot) => {
            dot.addEventListener('mouseenter', () => {
                const idx = Number(dot.dataset.idx);
                const p = pts[idx];
                container.querySelectorAll('.js-chart-dot').forEach((d) => (d.style.opacity = '0.01'));
                dot.style.opacity = '1';
                tooltip.innerHTML = `<span style="color:#64748b;font-size:11px;">${esc(p.label)}</span><strong>${state.chartMetric === 'spend' ? fmtToman(p.v) : fmtNum(p.v) + ' بازدید'}</strong>`;
                tooltip.style.left = `${(p.x / W) * 100}%`;
                tooltip.style.top = `${(p.y / H) * 100}%`;
                tooltip.style.display = 'block';
            });
            dot.addEventListener('mouseleave', () => {
                tooltip.style.display = 'none';
            });
        });
    }

    document.querySelectorAll('#telad-chart-metric-switch button').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.chartMetric = btn.dataset.metric;
            document.querySelectorAll('#telad-chart-metric-switch button').forEach((b) => b.classList.toggle('is-active', b === btn));
            renderAreaChart();
        });
    });

    // ---------- Campaigns Tables ----------
    const STATUS_LABELS = {
        active: 'در حال اجرا',
        in_review: 'در صف بررسی تلگرام',
        declined: 'رد شده (مشاهده دلیل)',
        completed: 'تکمیل شده',
        paused: 'متوقف شده',
    };

    function buildCampaignRow(c, includeModeCol) {
        const pct = c.budget_toman > 0 ? Math.min(100, Math.round((c.spent_toman / c.budget_toman) * 100)) : 0;
        const stLabel = STATUS_LABELS[c.status] || c.status;
        const canPause = c.status === 'active';
        const canResume = c.status === 'paused';

        return `
            <tr>
                <td>
                    <div class="telad-camp-title">${esc(c.title)}</div>
                    <span class="telad-camp-handle">${esc(c.target_handle)}</span>
                </td>
                ${includeModeCol ? `<td>${c.mode === 'ai' ? '<span class="telad-ai-badge">AI</span>' : 'دستی'}</td>` : ''}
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
            </tr>
        `;
    }

    function renderCampaignTables() {
        const list = state.data.campaigns || [];

        const dashBody = document.getElementById('dashboard-campaigns-tbody');
        if (dashBody) {
            const filtered = list.filter((c) => state.dashFilter === 'all' || c.status === state.dashFilter);
            dashBody.innerHTML = filtered.length
                ? filtered.slice(0, 6).map((c) => buildCampaignRow(c, false)).join('')
                : '<tr><td colspan="5" style="text-align:center;color:#64748b;padding:28px;">کمپینی در این وضعیت وجود ندارد.</td></tr>';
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

    // Event delegation for campaign row actions
    root.addEventListener('click', async (e) => {
        const declineEl = e.target.closest('.js-show-decline');
        if (declineEl) {
            const c = state.data.campaigns.find((x) => x.id === Number(declineEl.dataset.id));
            if (c) {
                openModal('دلیل رد شدن تبلیغ توسط تلگرام', `
                    <p style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:12px;border-radius:10px;line-height:1.8;">
                        ${esc(c.decline_reason || 'متن یا مقصد آگهی با یکی از قوانین تلگرام ادز همخوانی نداشته است.')}
                    </p>
                    <p style="color:#64748b;font-size:12.5px;">باقی‌مانده بودجه به‌صورت خودکار به کیف‌پول ریالی شما برگشت داده شده است.</p>
                    <button type="button" class="telad-btn telad-btn-primary js-clone-to-editor" data-id="${c.id}">ویرایش و ارسال مجدد</button>
                `);
            }
            return;
        }

        const cloneBtn = e.target.closest('.js-clone-to-editor');
        if (cloneBtn) {
            const c = state.data.campaigns.find((x) => x.id === Number(cloneBtn.dataset.id));
            if (c) {
                document.getElementById('manual-target-handle').value = c.target_handle;
                document.getElementById('manual-campaign-title').value = c.title;
                document.getElementById('manual-ad-text').value = c.ad_text;
                state.manualChannels = Array.isArray(c.target_channels) && c.target_channels.length ? [...c.target_channels] : ['@varzesh3'];
                renderManualChips();
                updateManualPreviewAndSummary();
                closeModal();
                switchTab('create');
                setCreateMode('manual');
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
                        c.budget_toman += amount;
                        if (typeof res.new_balance === 'number') state.data.wallet.balance = res.new_balance;
                        syncWalletTexts();
                        renderCampaignTables();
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
                openModal('جزئیات کمپین #' + toFa(c.id), `
                    <div style="display:flex;flex-direction:column;gap:10px;line-height:1.8;">
                        <div><strong>عنوان:</strong> ${esc(c.title)}</div>
                        <div><strong>مقصد:</strong> <code dir="ltr">${esc(c.target_handle)}</code></div>
                        <div><strong>متن تبلیغ:</strong><div style="background:#f8fafc;border:1px solid #e2e8f0;padding:10px;border-radius:10px;margin-top:4px;">${esc(c.ad_text)}</div></div>
                        <div><strong>کانال‌های هدف:</strong> <span dir="ltr">${esc((c.target_channels || []).join(', ') || 'عمومی')}</span></div>
                        <div><strong>بازدید:</strong> ${fmtNum(c.views)} | <strong>عضویت/استارت:</strong> ${fmtNum(c.conversions)}</div>
                        <div><strong>بودجه:</strong> ${fmtToman(c.budget_toman)} (مصرف‌شده: ${fmtToman(c.spent_toman)})</div>
                    </div>
                `);
            }
        }
    });

    // Dashboard & All-Campaigns filter pills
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

    // ---------- Create Ad Mode Switcher (Manual <-> AI) ----------
    function setCreateMode(mode) {
        state.createMode = mode;
        document.querySelectorAll('#telad-mode-switcher .telad-mode-btn').forEach((b) => b.classList.toggle('is-active', b.dataset.mode === mode));
        document.getElementById('telad-manual-panel')?.classList.toggle('is-active', mode === 'manual');
        document.getElementById('telad-ai-panel')?.classList.toggle('is-active', mode === 'ai');
    }

    document.querySelectorAll('#telad-mode-switcher .telad-mode-btn').forEach((btn) => {
        btn.addEventListener('click', () => setCreateMode(btn.dataset.mode));
    });

    // ---------- Manual Mode: Live Preview, 160-Char Policy Checker, Chips & Summary ----------
    const inpHandle = document.getElementById('manual-target-handle');
    const inpText = document.getElementById('manual-ad-text');
    const inpBudget = document.getElementById('manual-budget');

    function getSelectedManualPlan() {
        return TELAD_CONFIG.plans.find((p) => p.slug === state.manualPlanSlug) || TELAD_CONFIG.plans[0];
    }

    function updateManualPreviewAndSummary() {
        const handle = (inpHandle?.value || '').trim() || '@myshop_channel';
        const validHandle = /^@[a-zA-Z0-9_]{4,}$/.test(handle);
        const hPill = document.getElementById('manual-handle-status');
        if (hPill) {
            hPill.textContent = validHandle ? '✓ کانال فعال و معتبر' : 'آیدی باید با @ و حداقل ۴ کاراکتر انگلیسی باشد';
            hPill.classList.toggle('is-invalid', !validHandle);
        }

        const text = inpText?.value || '';
        const len = [...text].length;
        const counter = document.getElementById('manual-char-counter');
        if (counter) {
            counter.textContent = `${toFa(len)} / ۱۶۰ کاراکتر`;
            counter.classList.toggle('is-over', len > 160);
        }

        const hasNl = /[\r\n]/.test(text);
        const hasFa = /[\u0600-\u06FF]/.test(text);
        const hasBanned = /(bit\.ly|tinyurl\.com|b2n\.ir|شرط\s*بندی|قمار|کازینو)/i.test(text);
        const policyOk = len > 0 && len <= 160 && !hasNl && !hasBanned;

        const cNl = document.getElementById('check-no-nl');
        const cLang = document.getElementById('check-lang');
        const cRule = document.getElementById('check-rules');
        if (cNl) { cNl.className = 'telad-policy-pill ' + (!hasNl ? 'is-ok' : 'is-err'); cNl.textContent = !hasNl ? '✓ بدون خط اضافه' : '✕ خط اضافه (Enter) مجاز نیست'; }
        if (cLang) { cLang.className = 'telad-policy-pill ' + (hasFa ? 'is-ok' : 'is-err'); cLang.textContent = hasFa ? '✓ زبان هماهنگ' : '✕ متن فارسی وارد کنید'; }
        if (cRule) { cRule.className = 'telad-policy-pill ' + (policyOk ? 'is-ok' : 'is-err'); cRule.textContent = policyOk ? '✓ تأیید قوانین تلگرام' : '✕ نیازمند اصلاح متن'; }

        // Update Live Telegram Preview Bubble
        const prevHandle = document.getElementById('preview-ad-handle');
        const prevText = document.getElementById('preview-ad-text');
        if (prevHandle) prevHandle.textContent = handle;
        if (prevText) prevText.textContent = text || 'متن تبلیغ شما دقیقاً به همین شکل زیر پست کانال‌های هدف نمایش داده می‌شود...';

        // Update Order Summary
        const budget = Math.max(0, Number(inpBudget?.value || 0));
        const plan = getSelectedManualPlan();
        const price10k = Number(plan.price_per_10k) || 400000;
        const estViews = Math.round((budget / price10k) * 10000);
        const cpm = Math.round(price10k / 10);

        document.getElementById('summary-est-views').textContent = '~' + fmtNum(estViews) + ' نمایش';
        document.getElementById('summary-cpm').textContent = fmtToman(cpm);
        document.getElementById('summary-total-toman').textContent = fmtToman(budget);
    }

    function renderManualChips() {
        const box = document.getElementById('manual-target-chips');
        if (!box) return;
        box.innerHTML = state.manualChannels
            .map((ch) => `<span class="telad-chip">${esc(ch)}<button type="button" data-remove="${esc(ch)}">&times;</button></span>`)
            .join('');
        box.querySelectorAll('button[data-remove]').forEach((b) => {
            b.addEventListener('click', () => {
                state.manualChannels = state.manualChannels.filter((x) => x !== b.dataset.remove);
                renderManualChips();
            });
        });
    }

    inpHandle?.addEventListener('input', updateManualPreviewAndSummary);
    inpText?.addEventListener('input', updateManualPreviewAndSummary);
    inpBudget?.addEventListener('input', updateManualPreviewAndSummary);

    document.getElementById('manual-add-channel-input')?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            let val = e.target.value.trim();
            if (!val) return;
            if (!val.startsWith('@')) val = '@' + val;
            if (!state.manualChannels.includes(val)) {
                state.manualChannels.push(val);
                renderManualChips();
            }
            e.target.value = '';
        }
    });

    // Speed Tier Selection
    document.querySelectorAll('#manual-speed-grid .telad-speed-card').forEach((card) => {
        card.addEventListener('click', () => {
            state.manualPlanSlug = card.dataset.slug;
            document.querySelectorAll('#manual-speed-grid .telad-speed-card').forEach((c) => c.classList.toggle('is-selected', c === card));
            updateManualPreviewAndSummary();
        });
    });

    // Budget Presets
    document.querySelectorAll('#manual-budget-presets button').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (inpBudget) inpBudget.value = btn.dataset.amount;
            document.querySelectorAll('#manual-budget-presets button').forEach((b) => b.classList.toggle('is-active', b === btn));
            updateManualPreviewAndSummary();
        });
    });

    // Channel Bank Picker Modal
    document.getElementById('btn-open-channel-picker')?.addEventListener('click', () => {
        const list = state.data.channels || [];
        const html = list.map((ch) => {
            const checked = state.manualChannels.includes(ch.handle) ? 'checked' : '';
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
                </label>
            `;
        }).join('') + '<button type="button" class="telad-btn telad-btn-primary telad-btn-block" id="btn-apply-modal-channels" style="margin-top:14px;">افزودن کانال‌های انتخاب‌شده</button>';

        openModal('انتخاب از بانک کانال‌های فارسی', html);
        document.getElementById('btn-apply-modal-channels')?.addEventListener('click', () => {
            const picked = [...modalBody.querySelectorAll('.js-modal-ch-check:checked')].map((x) => x.value);
            state.manualChannels = picked.length ? picked : state.manualChannels;
            renderManualChips();
            closeModal();
        });
    });

    // AI Campaign Name Suggester Button
    document.getElementById('btn-suggest-names')?.addEventListener('click', async () => {
        const btn = document.getElementById('btn-suggest-names');
        const box = document.getElementById('manual-name-suggestions');
        btn.disabled = true;
        btn.textContent = 'در حال ایده‌پردازی...';
        try {
            const res = await api('/ai/suggest-names', {
                method: 'POST',
                body: {
                    handle: inpHandle?.value || '@myshop_channel',
                    topic: inpText?.value || '',
                    model_id: document.getElementById('ai-model-selector')?.value || '',
                },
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
            btn.textContent = '✨ پیشنهاد نام با AI';
        }
    });

    // Submit Manual Campaign
    document.getElementById('btn-submit-manual-campaign')?.addEventListener('click', async () => {
        const btn = document.getElementById('btn-submit-manual-campaign');
        btn.disabled = true;
        btn.textContent = 'در حال ثبت و ارسال به API...';
        try {
            const res = await api('/campaigns', {
                method: 'POST',
                body: {
                    title: document.getElementById('manual-campaign-title')?.value || '',
                    target_handle: inpHandle?.value || '',
                    ad_text: inpText?.value || '',
                    target_channels: state.manualChannels,
                    mode: 'manual',
                    plan_slug: state.manualPlanSlug,
                    budget_toman: Number(inpBudget?.value || 0),
                },
            });
            toast(res.message || 'کمپین با موفقیت ثبت شد!', 'success');
            if (res.is_demo && res.campaign) {
                state.data.campaigns.unshift(res.campaign);
                renderCampaignTables();
            } else {
                await loadDashboard();
            }
            switchTab('dashboard');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'پرداخت و اجرای خودکار تبلیغ';
        }
    });

    // ---------- AI Auto Mode ----------
    function renderAIModelsDropdown() {
        const sel = document.getElementById('ai-model-selector');
        if (!sel) return;
        const models = state.data.ai_models || [];
        if (!models.length) {
            sel.style.display = 'none';
            return;
        }
        sel.style.display = 'inline-block';
        sel.innerHTML = models.map((m) => `<option value="${esc(m.id)}">مدل AI: ${esc(m.label)}</option>`).join('');
    }

    async function triggerAIGeneration(silent = false) {
        const btn = document.getElementById('btn-generate-ai-campaign');
        const handle = document.getElementById('ai-target-handle')?.value || '@academy_farsi';
        const goal = document.getElementById('ai-goal')?.value || 'جذب عضو واقعی';
        const budget = Number(document.getElementById('ai-budget')?.value || 4000000);
        const modelId = document.getElementById('ai-model-selector')?.value || '';

        if (btn && !silent) {
            btn.disabled = true;
            btn.textContent = 'در حال تولید با هوش مصنوعی...';
        }

        try {
            const res = await api('/ai/generate', {
                method: 'POST',
                body: { handle, goal, budget, model_id: modelId },
            });
            state.aiVariants = res.variants || [];
            state.aiSelectedVariantIdx = 0;
            state.aiChannels = res.channels || [];
            state.aiSelectedHandles = new Set(state.aiChannels.map((c) => c.handle));
            state.aiModelLabel = res.model_label || 'هوش مصنوعی تل‌اد';

            const badge = document.getElementById('ai-model-used-badge');
            if (badge) badge.textContent = state.aiModelLabel;

            renderAIVariants();
            renderAIChannels();
            updateAISummaryBar();
            if (!silent) toast('۳ متن تبلیغاتی و کانال‌های هدف با موفقیت تولید شد.', 'success');
        } catch (err) {
            if (!silent) toast(err.message, 'error');
        } finally {
            if (btn && !silent) {
                btn.disabled = false;
                btn.textContent = '✨ تولید هوشمند کمپین';
            }
        }
    }

    function renderAIVariants() {
        const wrap = document.getElementById('ai-variants-list');
        if (!wrap) return;
        wrap.innerHTML = state.aiVariants.map((v, idx) => `
            <div class="telad-variant-card ${idx === state.aiSelectedVariantIdx ? 'is-selected' : ''}" data-idx="${idx}">
                <div class="telad-variant-top">
                    <input type="radio" name="ai_variant_pick" ${idx === state.aiSelectedVariantIdx ? 'checked' : ''}>
                    <p>${esc(v.text)}</p>
                </div>
                <div class="telad-variant-foot">
                    <span class="telad-policy-pill is-ok">احتمال تأیید ${toFa(v.score || 96)}٪</span>
                    <span>${toFa(v.length || [...v.text].length)} / ۱۶۰ کاراکتر</span>
                </div>
            </div>
        `).join('');

        wrap.querySelectorAll('.telad-variant-card').forEach((card) => {
            card.addEventListener('click', () => {
                state.aiSelectedVariantIdx = Number(card.dataset.idx);
                renderAIVariants();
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
                        <div class="telad-ch-meta">
                            <strong>${esc(ch.title)}</strong>
                            <span>${esc(ch.handle)}</span>
                        </div>
                    </div>
                    <div class="telad-ai-ch-left">
                        <span class="telad-cat-pill">${esc(ch.category)}</span>
                        <span class="telad-ch-stats">${fmtK(ch.members_count)} عضو | ${fmtK(ch.avg_views)} بازدید</span>
                    </div>
                </label>
            `;
        }).join('');

        wrap.querySelectorAll('.js-ai-ch-cb').forEach((cb) => {
            cb.addEventListener('change', () => {
                if (cb.checked) state.aiSelectedHandles.add(cb.value);
                else state.aiSelectedHandles.delete(cb.value);
                updateAISummaryBar();
            });
        });
    }

    function updateAISummaryBar() {
        const budget = Number(document.getElementById('ai-budget')?.value || 4000000);
        const normalPlan = TELAD_CONFIG.plans[0] || { price_per_10k: 400000 };
        const views = Math.round((budget / (Number(normalPlan.price_per_10k) || 400000)) * 10000);
        const chCount = state.aiSelectedHandles.size;

        document.getElementById('ai-summary-budget').textContent = fmtToman(budget);
        document.getElementById('ai-summary-views').textContent = fmtNum(views) + ' نمایش';
        document.getElementById('ai-summary-ch-count').textContent = toFa(chCount) + ' کانال';
        document.getElementById('ai-selected-channels-count').textContent = toFa(chCount) + ' کانال منتخب';
    }

    document.getElementById('btn-generate-ai-campaign')?.addEventListener('click', () => triggerAIGeneration(false));
    document.getElementById('ai-budget')?.addEventListener('input', updateAISummaryBar);

    document.getElementById('btn-submit-ai-campaign')?.addEventListener('click', async () => {
        const variant = state.aiVariants[state.aiSelectedVariantIdx];
        if (!variant) {
            toast('لطفاً ابتدا کمپین هوشمند را تولید کنید.', 'error');
            return;
        }
        const btn = document.getElementById('btn-submit-ai-campaign');
        btn.disabled = true;
        btn.textContent = 'در حال ارسال خودکار...';
        try {
            const handle = document.getElementById('ai-target-handle')?.value || '@academy_farsi';
            const goal = document.getElementById('ai-goal')?.value || 'جذب عضو واقعی';
            const budget = Number(document.getElementById('ai-budget')?.value || 4000000);
            const res = await api('/campaigns', {
                method: 'POST',
                body: {
                    title: 'کمپین هوشمند ' + goal + ' (' + handle + ')',
                    target_handle: handle,
                    ad_text: variant.text,
                    target_channels: [...state.aiSelectedHandles],
                    mode: 'ai',
                    plan_slug: 'normal',
                    budget_toman: budget,
                    ai_model_used: state.aiModelLabel,
                },
            });
            toast(res.message || 'کمپین هوشمند با موفقیت ارسال شد!', 'success');
            if (res.is_demo && res.campaign) {
                state.data.campaigns.unshift(res.campaign);
                renderCampaignTables();
            } else {
                await loadDashboard();
            }
            switchTab('dashboard');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'تأیید و ارسال خودکار به تلگرام ادز';
        }
    });

    // ---------- Channel Bank View ----------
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
            const added = state.manualChannels.includes(ch.handle);
            return `
                <div class="telad-ch-bank-card">
                    <div class="telad-ch-bank-top">
                        <div class="telad-ch-avatar">${esc(ch.avatar_letter || 'ت')}</div>
                        <div class="telad-ch-meta">
                            <strong>${esc(ch.title)}</strong>
                            <span>${esc(ch.handle)}</span>
                        </div>
                        <span class="telad-cat-pill" style="margin-right:auto;">${esc(ch.category)}</span>
                    </div>
                    <div class="telad-ch-bank-stats">
                        <span>اعضا: <strong>${fmtNum(ch.members_count)}</strong></span>
                        <span>میانگین بازدید: <strong>${fmtNum(ch.avg_views)}</strong></span>
                    </div>
                    <button type="button" class="telad-btn ${added ? 'telad-btn-outline' : 'telad-btn-primary'} telad-btn-xs js-toggle-bank-ch" data-handle="${esc(ch.handle)}">
                        ${added ? '✓ افزوده‌شده به کمپین' : '+ افزودن به کمپین دستی'}
                    </button>
                </div>
            `;
        }).join('') || '<p style="color:#64748b;">کانالی با این مشخصات پیدا نشد.</p>';

        grid.querySelectorAll('.js-toggle-bank-ch').forEach((btn) => {
            btn.addEventListener('click', () => {
                const h = btn.dataset.handle;
                if (state.manualChannels.includes(h)) {
                    state.manualChannels = state.manualChannels.filter((x) => x !== h);
                } else {
                    state.manualChannels.push(h);
                    toast(`کانال ${h} به لیست هدف کمپین اضافه شد.`, 'success');
                }
                renderManualChips();
                renderChannelBank();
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

    // ---------- Rial Wallet & Calculator ----------
    function renderPaymentMethods() {
        const wrap = document.getElementById('wallet-payment-methods');
        if (!wrap) return;
        const methods = TELAD_CONFIG.paymentMethods || [];
        wrap.innerHTML = methods.map((m) => `
            <label class="telad-pay-tile ${m.id === state.walletMethod ? 'is-selected' : ''}" data-method="${esc(m.id)}">
                ${m.badge ? `<span class="telad-pay-badge">${esc(m.badge)}</span>` : ''}
                <input type="radio" name="wallet_pay_method" value="${esc(m.id)}" ${m.id === state.walletMethod ? 'checked' : ''}>
                <span>${esc(m.label)}</span>
            </label>
        `).join('');

        wrap.querySelectorAll('.telad-pay-tile').forEach((tile) => {
            tile.addEventListener('click', () => {
                state.walletMethod = tile.dataset.method;
                renderPaymentMethods();
            });
        });
    }

    function updateWalletCalculator(amount) {
        amount = Math.max(200000, Number(amount) || 5000000);
        const normalPlan = TELAD_CONFIG.plans[0] || { price_per_10k: 400000 };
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
        });
    });

    walletAmountInp?.addEventListener('input', () => {
        if (walletSlider) walletSlider.value = Math.min(50000000, Number(walletAmountInp.value) || 500000);
        updateWalletCalculator(walletAmountInp.value);
    });

    walletSlider?.addEventListener('input', () => {
        if (walletAmountInp) walletAmountInp.value = walletSlider.value;
        updateWalletCalculator(walletSlider.value);
    });

    document.getElementById('btn-wallet-topup')?.addEventListener('click', async () => {
        const btn = document.getElementById('btn-wallet-topup');
        const amount = Number(walletAmountInp?.value || 0);
        btn.disabled = true;
        btn.textContent = 'در حال اتصال به درگاه پرداخت...';
        try {
            const res = await api('/wallet/topup', {
                method: 'POST',
                body: { amount, payment_method: state.walletMethod },
            });
            if (res.redirect_url) {
                window.location.href = res.redirect_url;
                return;
            }
            if (res.is_demo) {
                state.data.wallet.balance += amount;
                state.data.transactions.unshift({
                    id: Date.now(),
                    type: 'deposit',
                    amount,
                    description: 'شارژ آنلاین کیف‌پول',
                    payment_method: state.walletMethod,
                    status: 'success',
                    reference_code: 'TA-DEMO' + Math.floor(Math.random() * 9999),
                    date_jalali: TELAD_CONFIG.todayJalali,
                });
                syncWalletTexts();
                renderTransactionsTable();
            } else {
                await loadDashboard();
            }
            toast(res.message || 'کیف‌پول با موفقیت شارژ شد.', 'success');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'پرداخت آنلاین و شارژ آنی';
        }
    });

    function renderTransactionsTable() {
        const tbody = document.getElementById('wallet-tx-tbody');
        if (!tbody) return;
        const list = (state.data.transactions || []).filter((t) => state.txFilter === 'all' || t.type === state.txFilter);
        tbody.innerHTML = list.length
            ? list.map((t) => {
                const pos = Number(t.amount) >= 0;
                const sign = pos ? '+' : '-';
                return `
                    <tr>
                        <td>${esc(t.date_jalali || '')}</td>
                        <td><strong>${esc(t.description)}</strong></td>
                        <td class="${pos ? 'tx-positive' : 'tx-negative'}" dir="ltr" style="text-align:right;">${sign}${fmtToman(Math.abs(t.amount))}</td>
                        <td><span class="telad-status-pill st-active">موفق</span></td>
                        <td><button type="button" class="telad-btn-ghost-sm js-open-invoice" data-id="${t.id}">⬇ دریافت فاکتور</button></td>
                    </tr>
                `;
            }).join('')
            : '<tr><td colspan="5" style="text-align:center;color:#64748b;padding:24px;">تراکنشی ثبت نشده است.</td></tr>';

        tbody.querySelectorAll('.js-open-invoice').forEach((b) => {
            b.addEventListener('click', () => {
                const tx = state.data.transactions.find((x) => x.id === Number(b.dataset.id));
                if (!tx) return;
                openModal('رسید رسمی تراکنش — ' + TELAD_CONFIG.brandName, `
                    <div style="border:1px solid #e2e8f0;border-radius:12px;padding:16px;line-height:2;">
                        <div><strong>شماره پیگیری:</strong> <code dir="ltr">${esc(tx.reference_code || 'TA-' + tx.id)}</code></div>
                        <div><strong>تاریخ:</strong> ${esc(tx.date_jalali)}</div>
                        <div><strong>شرح:</strong> ${esc(tx.description)}</div>
                        <div><strong>مبلغ:</strong> ${fmtToman(Math.abs(tx.amount))}</div>
                        <div><strong>وضعیت:</strong> پرداخت / ثبت موفق</div>
                    </div>
                    <button type="button" class="telad-btn telad-btn-primary telad-btn-block" style="margin-top:14px;" onclick="window.print()">چاپ / ذخیره PDF فاکتور</button>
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

    // ---------- User Settings ----------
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

    // ---------- Initial Boot ----------
    renderManualChips();
    updateManualPreviewAndSummary();
    renderPaymentMethods();
    updateWalletCalculator(5000000);
    switchTab(state.activeTab);
    loadDashboard();
})();
