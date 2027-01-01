(function () {
    'use strict';

    const PRESET_URLS = {
        'OpenAI Compatible': 'https://api.openai.com/v1',
        'AvalAI': 'https://api.avalai.ir/v1',
        'OpenRouter': 'https://openrouter.ai/api/v1',
        'GapGPT': 'https://api.gapgpt.app/v1',
        'DeepSeek': 'https://api.deepseek.com/v1',
    };

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m];
        });
    }

    function faDigits(v) {
        return String(v ?? '').replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
    }

    async function adminApi(path, body) {
        const resp = await fetch(TELAD_ADMIN.restUrl + path, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': TELAD_ADMIN.nonce,
            },
            body: JSON.stringify(body || {}),
        });
        const data = await resp.json().catch(() => ({ ok: false, error: 'پاسخ نامعتبر از سرور' }));
        return data;
    }

    /* ================= AI Model Cards ================= */
    function bindModelCard(card) {
        const providerSelect = card.querySelector('.telad-provider-preset');
        const baseUrlInput = card.querySelector('.js-base-url');
        const removeBtn = card.querySelector('.telad-remove-ai-btn');
        const testBtn = card.querySelector('.telad-test-ai-btn');
        const resultEl = card.querySelector('.js-test-result');

        if (providerSelect && baseUrlInput) {
            providerSelect.addEventListener('change', function () {
                const preset = PRESET_URLS[providerSelect.value];
                if (preset) {
                    baseUrlInput.value = preset;
                }
            });
        }

        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                const list = document.getElementById('telad-ai-models-list');
                if (list && list.querySelectorAll('.telad-ai-model-card').length <= 1) {
                    alert('حداقل یک مدل در لیست باید باقی بماند.');
                    return;
                }
                card.remove();
            });
        }

        if (testBtn && resultEl) {
            testBtn.addEventListener('click', async function () {
                const baseUrl = card.querySelector('.js-base-url')?.value.trim() || '';
                const modelId = card.querySelector('.js-model-id')?.value.trim() || '';
                const apiKey = card.querySelector('.js-api-key')?.value.trim() || '';
                const temperature = parseFloat(card.querySelector('.js-temperature')?.value || '0.7');

                if (!baseUrl || !modelId || !apiKey) {
                    resultEl.innerHTML = '<div class="telad-test-err">لطفاً ابتدا آدرس Base URL، شناسه مدل و کلید API را وارد کنید.</div>';
                    return;
                }

                testBtn.disabled = true;
                testBtn.textContent = 'در حال تست...';
                resultEl.innerHTML = '<div class="telad-adm-muted">در حال ارسال درخواست آزمایشی به مدل...</div>';

                try {
                    const data = await adminApi('/admin/test-ai', { base_url: baseUrl, model_id: modelId, api_key: apiKey, temperature });
                    if (data.ok) {
                        resultEl.innerHTML = `<div class="telad-test-ok"><strong>اتصال موفق (${data.latency_ms}ms):</strong> ${escapeHtml(data.reply)}</div>`;
                    } else {
                        resultEl.innerHTML = `<div class="telad-test-err"><strong>خطای اتصال:</strong> ${escapeHtml(data.error || 'پاسخ نامعتبر')}</div>`;
                    }
                } catch (err) {
                    resultEl.innerHTML = `<div class="telad-test-err">خطای شبکه: ${escapeHtml(err.message)}</div>`;
                } finally {
                    testBtn.disabled = false;
                    testBtn.textContent = 'تست اتصال زنده';
                }
            });
        }
    }

    document.querySelectorAll('.telad-ai-model-card').forEach(bindModelCard);

    const addModelBtn = document.getElementById('telad-add-ai-model');
    const modelsList = document.getElementById('telad-ai-models-list');
    if (addModelBtn && modelsList) {
        addModelBtn.addEventListener('click', function () {
            const idx = Date.now();
            const uid = 'custom-' + idx;
            const wrapper = document.createElement('div');
            wrapper.className = 'telad-ai-model-card';
            wrapper.innerHTML = `
                <input type="hidden" name="ai_models[${idx}][id]" value="${uid}">
                <div class="telad-ai-model-top">
                    <label class="telad-radio-default">
                        <input type="radio" name="ai_default_model_id" value="${uid}">
                        <strong>مدل پیش‌فرض سیستم</strong>
                    </label>
                    <div class="telad-ai-model-top-actions">
                        <label class="telad-switch-label">
                            <input type="checkbox" name="ai_models[${idx}][enabled]" value="1" checked>
                            <span>فعال</span>
                        </label>
                        <button type="button" class="telad-adm-btn telad-adm-btn-outline telad-test-ai-btn">تست اتصال زنده</button>
                        <button type="button" class="telad-adm-btn telad-adm-btn-danger telad-remove-ai-btn">حذف</button>
                    </div>
                </div>
                <div class="telad-adm-fields-3">
                    <div class="telad-field">
                        <label>نام نمایشی مدل</label>
                        <input type="text" name="ai_models[${idx}][label]" placeholder="مثلاً: DeepSeek V3 / Gemini Flash" required>
                    </div>
                    <div class="telad-field">
                        <label>پیش‌تنظیم سریع سرویس‌دهنده</label>
                        <select class="telad-provider-preset" name="ai_models[${idx}][provider]">
                            <option value="Custom Endpoint">آدرس سفارشی (Custom / Ollama)</option>
                            <option value="OpenAI Compatible">OpenAI (api.openai.com)</option>
                            <option value="AvalAI">AvalAI ایران (api.avalai.ir)</option>
                            <option value="OpenRouter">OpenRouter (openrouter.ai)</option>
                            <option value="GapGPT">GapGPT (api.gapgpt.app)</option>
                            <option value="DeepSeek">DeepSeek (api.deepseek.com)</option>
                        </select>
                    </div>
                    <div class="telad-field">
                        <label>شناسه دقیق مدل (Model ID)</label>
                        <input type="text" dir="ltr" class="js-model-id" name="ai_models[${idx}][model_id]" placeholder="deepseek-chat / gemini-2.5-flash" required>
                    </div>
                </div>
                <div class="telad-adm-fields-4">
                    <div class="telad-field telad-col-span-2">
                        <label>آدرس API Endpoint (Base URL)</label>
                        <input type="url" dir="ltr" class="js-base-url" name="ai_models[${idx}][base_url]" placeholder="https://api.example.com/v1" required>
                    </div>
                    <div class="telad-field telad-col-span-2">
                        <label>کلید API (Bearer Token)</label>
                        <input type="password" dir="ltr" class="js-api-key" name="ai_models[${idx}][api_key]" placeholder="sk-..." autocomplete="off">
                    </div>
                </div>
                <div class="telad-adm-fields-4">
                    <div class="telad-field">
                        <label>دمای خلاقیت (Temperature)</label>
                        <input type="number" step="0.05" min="0" max="2" class="js-temperature" name="ai_models[${idx}][temperature]" value="0.7">
                    </div>
                    <div class="telad-field">
                        <label>حداکثر توکن (Max Tokens)</label>
                        <input type="number" min="100" max="8000" name="ai_models[${idx}][max_tokens]" value="700">
                    </div>
                    <div class="telad-field telad-col-span-2">
                        <div class="telad-test-result js-test-result"></div>
                    </div>
                </div>
            `;
            modelsList.appendChild(wrapper);
            bindModelCard(wrapper);
            wrapper.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    }

    /* ================= Telegram mode cards ================= */
    document.querySelectorAll('.telad-mode-card input[type=radio]').forEach((radio) => {
        radio.addEventListener('change', () => {
            document.querySelectorAll('.telad-mode-card').forEach((c) => {
                const inp = c.querySelector('input[type=radio]');
                c.classList.toggle('is-selected', !!(inp && inp.checked));
            });
        });
    });

    /* ================= Relay: generate secret ================= */
    const genSecretBtn = document.getElementById('telad-gen-secret-btn');
    const secretInput = document.getElementById('telad-relay-secret-input');
    if (genSecretBtn && secretInput) {
        genSecretBtn.addEventListener('click', function () {
            const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
            const arr = new Uint8Array(32);
            if (window.crypto && window.crypto.getRandomValues) {
                window.crypto.getRandomValues(arr);
            } else {
                for (let i = 0; i < arr.length; i++) arr[i] = Math.floor(Math.random() * 256);
            }
            let out = 'telad_sec_';
            for (let i = 0; i < arr.length; i++) out += chars[arr[i] % chars.length];
            secretInput.value = out;
            secretInput.focus();
            secretInput.select();
        });
    }

    /* ================= Relay: live test ================= */
    const relayUrlInput = document.getElementById('telad-relay-url-input');
    const relayResultEl = document.getElementById('telad-relay-test-result') || document.getElementById('telad-status-test-result');

    async function runRelayTest(btn, resultEl, doneLabel) {
        const url = (relayUrlInput ? relayUrlInput.value.trim() : '') || '';
        const secret = secretInput ? secretInput.value.trim() : '';
        if (!url) {
            resultEl.innerHTML = '<div class="telad-test-err">لطفاً ابتدا آدرس فایل Relay روی سرور خارج را وارد و فرم را ذخیره کنید.</div>';
            return;
        }
        btn.disabled = true;
        const prev = btn.textContent;
        btn.textContent = 'در حال تست...';
        resultEl.innerHTML = '<div class="telad-adm-muted">در حال ارسال پینگ امن به سرور خارج (Relay)...</div>';
        try {
            const data = await adminApi('/admin/test-relay', { relay_url: url, relay_secret: secret });
            if (data.ok) {
                const r = data.relay || {};
                const acc = r.telegram || null;
                let html = `<div class="telad-test-ok"><strong>✓ سرور خارج (Relay v${escapeHtml(r.version || '?')} — PHP ${escapeHtml(r.php_version || '?')}) در ${faDigits(r.latency_ms || 0)} میلی‌ثانیه پاسخ داد.</strong>`;
                if (r.telegram_ok && acc) {
                    html += `<br>✓ اتصال به Telegram Ads API برقرار است — اکانت: <strong>${escapeHtml(acc.title || '')}</strong> (<code dir="ltr">${escapeHtml(acc.account_id || '')}</code>) | واحد: ${escapeHtml(acc.currency || 'TON')} | موجودی: <strong dir="ltr">${faDigits(Number(acc.remaining_budget || 0).toFixed(2))}</strong>`;
                } else {
                    html += `<br>⚠ Relay آنلاین است اما اتصال به تلگرام ناموفق: ${escapeHtml(r.telegram_error || 'توکن تنظیم نشده')}`;
                }
                html += '</div>';
                resultEl.innerHTML = html;
            } else {
                resultEl.innerHTML = `<div class="telad-test-err"><strong>خطای Relay:</strong> ${escapeHtml(data.error || 'پاسخ نامعتبر')}</div>`;
            }
        } catch (err) {
            resultEl.innerHTML = `<div class="telad-test-err">خطای شبکه: ${escapeHtml(err.message)}</div>`;
        } finally {
            btn.disabled = false;
            btn.textContent = doneLabel || prev;
        }
    }

    const testRelayBtn = document.getElementById('telad-test-relay-btn');
    if (testRelayBtn && relayResultEl) {
        testRelayBtn.addEventListener('click', () => runRelayTest(testRelayBtn, relayResultEl, 'تست اتصال زنده Relay'));
    }
    const testRelayNowBtn = document.getElementById('telad-test-relay-now');
    if (testRelayNowBtn) {
        testRelayNowBtn.addEventListener('click', () => {
            const el = document.getElementById('telad-status-test-result');
            if (el) runRelayTest(testRelayNowBtn, el, 'تست اتصال Relay');
        });
    }

    /* ================= Relay: update token ================= */
    const updateTokenBtn = document.getElementById('telad-relay-update-token-btn');
    const newTokenInput = document.getElementById('telad-relay-new-token');
    const tokenResultEl = document.getElementById('telad-relay-token-result');
    if (updateTokenBtn && newTokenInput && tokenResultEl) {
        updateTokenBtn.addEventListener('click', async () => {
            const token = newTokenInput.value.trim();
            const url = relayUrlInput ? relayUrlInput.value.trim() : '';
            const secret = secretInput ? secretInput.value.trim() : '';
            if (!token || !url) {
                tokenResultEl.innerHTML = '<div class="telad-test-err">آدرس Relay، کلید امنیتی و توکن جدید الزامی است.</div>';
                return;
            }
            updateTokenBtn.disabled = true;
            tokenResultEl.innerHTML = '<div class="telad-adm-muted">در حال ارسال امن توکن به Relay...</div>';
            try {
                const data = await adminApi('/admin/relay-token', { relay_url: url, relay_secret: secret, token });
                if (data.ok) {
                    tokenResultEl.innerHTML = '<div class="telad-test-ok"><strong>✓ توکن جدید با موفقیت روی سرور خارج (Relay) رمزنگاری و جایگزین شد.</strong></div>';
                    newTokenInput.value = '';
                } else {
                    tokenResultEl.innerHTML = `<div class="telad-test-err"><strong>خطا:</strong> ${escapeHtml(data.error || 'ناموفق')}</div>`;
                }
            } catch (err) {
                tokenResultEl.innerHTML = `<div class="telad-test-err">خطای شبکه: ${escapeHtml(err.message)}</div>`;
            } finally {
                updateTokenBtn.disabled = false;
            }
        });
    }

    /* ================= Live direct Telegram test ================= */
    const testTgBtn = document.getElementById('telad-test-tg-btn');
    const tgTokenInput = document.getElementById('telad-tg-token-input');
    const tgResultEl = document.getElementById('telad-tg-test-result');
    if (testTgBtn && tgTokenInput && tgResultEl) {
        testTgBtn.addEventListener('click', async function () {
            const token = tgTokenInput.value.trim();
            if (!token) {
                tgResultEl.innerHTML = '<div class="telad-test-err">لطفاً کلید API تلگرام ادز را وارد کنید.</div>';
                return;
            }
            testTgBtn.disabled = true;
            testTgBtn.textContent = 'در حال بررسی...';
            try {
                const data = await adminApi('/admin/test-telegram', { token });
                if (data.ok) {
                    const acc = data.account || {};
                    tgResultEl.innerHTML = `<div class="telad-test-ok"><strong>✓ اتصال مستقیم برقرار شد!</strong> اکانت: ${escapeHtml(acc.title || '')} (<code dir="ltr">${escapeHtml(acc.account_id || '')}</code>) | واحد: ${escapeHtml(acc.currency || 'TON')}</div>`;
                } else {
                    tgResultEl.innerHTML = `<div class="telad-test-err"><strong>خطا:</strong> ${escapeHtml(data.error || 'کلید نامعتبر است')} — اگر هاست شما داخل ایران است، از «پل سرور خارج» استفاده کنید.</div>`;
                }
            } catch (err) {
                tgResultEl.innerHTML = `<div class="telad-test-err">خطای ارتباط: ${escapeHtml(err.message)}</div>`;
            } finally {
                testTgBtn.disabled = false;
                testTgBtn.textContent = 'تست مستقیم';
            }
        });
    }

    /* ================= Manual stats sync ================= */
    const syncNowBtn = document.getElementById('telad-sync-now');
    if (syncNowBtn) {
        syncNowBtn.addEventListener('click', async () => {
            const el = document.getElementById('telad-status-test-result');
            syncNowBtn.disabled = true;
            const prev = syncNowBtn.textContent;
            syncNowBtn.textContent = 'در حال همگام‌سازی...';
            try {
                const data = await adminApi('/admin/sync-now', {});
                const r = data.result || {};
                if (el) {
                    el.innerHTML = Number(r.synced)
                        ? `<div class="telad-test-ok">✓ ${faDigits(r.synced)} از ${faDigits(r.total || r.synced)} کمپین با Telegram Ads همگام‌سازی شد.</div>`
                        : '<div class="telad-adm-muted">حالت فعلی «دمو» است یا کمپین فعالی برای همگام‌سازی وجود ندارد.</div>';
                }
                setTimeout(() => window.location.reload(), 1400);
            } catch (err) {
                if (el) el.innerHTML = `<div class="telad-test-err">خطای شبکه: ${escapeHtml(err.message)}</div>`;
            } finally {
                syncNowBtn.disabled = false;
                syncNowBtn.textContent = prev;
            }
        });
    }

    /* ================= Copy buttons ================= */
    document.querySelectorAll('.telad-copy-btn, [data-copy]').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const val = btn.getAttribute('data-copy') || '';
            if (!val) return;
            try {
                await navigator.clipboard.writeText(val);
                const prev = btn.textContent;
                btn.textContent = 'کپی شد!';
                setTimeout(() => { btn.textContent = prev; }, 1600);
            } catch (e) {
                window.prompt('مقدار را کپی کنید:', val);
            }
        });
    });
})();
