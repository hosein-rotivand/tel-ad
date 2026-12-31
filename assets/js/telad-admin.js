(function () {
    'use strict';

    const PRESET_URLS = {
        'OpenAI Compatible': 'https://api.openai.com/v1',
        'AvalAI': 'https://api.avalai.ir/v1',
        'OpenRouter': 'https://openrouter.ai/api/v1',
        'GapGPT': 'https://api.gapgpt.app/v1',
        'DeepSeek': 'https://api.deepseek.com/v1',
    };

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
                    const resp = await fetch(TELAD_ADMIN.restUrl + '/admin/test-ai', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': TELAD_ADMIN.nonce,
                        },
                        body: JSON.stringify({ base_url: baseUrl, model_id: modelId, api_key: apiKey, temperature }),
                    });
                    const data = await resp.json();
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

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m];
        });
    }

    // Bind existing Custom AI model cards
    document.querySelectorAll('.telad-ai-model-card').forEach(bindModelCard);

    // Add new Custom AI Model dynamically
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
                        <input type="text" name="ai_models[${idx}][label]" placeholder="مثلاً: DeepSeek V3 / Claude 3.5" required>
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

    // Live Telegram Ads API connection test button
    const testTgBtn = document.getElementById('telad-test-tg-btn');
    const tgTokenInput = document.getElementById('telad-tg-token-input');
    const tgResultEl = document.getElementById('telad-tg-test-result');

    if (testTgBtn && tgTokenInput && tgResultEl) {
        testTgBtn.addEventListener('click', async function () {
            const token = tgTokenInput.value.trim();
            if (!token) {
                tgResultEl.innerHTML = '<div class="telad-test-err">لطفاً ابتدا کلید API تلگرام ادز را وارد کنید.</div>';
                return;
            }
            testTgBtn.disabled = true;
            testTgBtn.textContent = 'در حال بررسی...';
            try {
                const resp = await fetch(TELAD_ADMIN.restUrl + '/admin/test-telegram', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': TELAD_ADMIN.nonce,
                    },
                    body: JSON.stringify({ token }),
                });
                const data = await resp.json();
                if (data.ok) {
                    const acc = data.account || {};
                    tgResultEl.innerHTML = `<div class="telad-test-ok"><strong>اتصال به promoteapi.telegram.org برقرار شد!</strong> شناسه اکانت: ${escapeHtml(acc.account_id || 'تأیید شده')} | واحد ارز: ${escapeHtml(acc.currency || 'TON')}</div>`;
                } else {
                    tgResultEl.innerHTML = `<div class="telad-test-err"><strong>خطا:</strong> ${escapeHtml(data.error || 'کلید نامعتبر است')}</div>`;
                }
            } catch (err) {
                tgResultEl.innerHTML = `<div class="telad-test-err">خطای ارتباط: ${escapeHtml(err.message)}</div>`;
            } finally {
                testTgBtn.disabled = false;
                testTgBtn.textContent = 'تست اتصال API تلگرام';
            }
        });
    }

    // Generate random strong secret token for n8n bridge
    const genSecretBtn = document.getElementById('telad-gen-secret-btn');
    const secretInput = document.getElementById('telad-n8n-secret-input');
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

    // Copy-to-clipboard buttons for n8n callback URLs
    document.querySelectorAll('.telad-copy-btn').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const val = btn.getAttribute('data-copy') || '';
            if (!val) return;
            try {
                await navigator.clipboard.writeText(val);
                const prev = btn.textContent;
                btn.textContent = 'کپی شد!';
                setTimeout(() => { btn.textContent = prev; }, 1600);
            } catch (e) {
                window.prompt('آدرس را کپی کنید:', val);
            }
        });
    });

    // Live n8n Webhook Bridge test button
    const testN8nBtn = document.getElementById('telad-test-n8n-btn');
    const n8nUrlInput = document.getElementById('telad-n8n-url-input');
    const n8nResultEl = document.getElementById('telad-n8n-test-result');
    if (testN8nBtn && n8nUrlInput && n8nResultEl) {
        testN8nBtn.addEventListener('click', async function () {
            const webhookUrl = n8nUrlInput.value.trim();
            const secret = secretInput ? secretInput.value.trim() : '';
            if (!webhookUrl) {
                n8nResultEl.innerHTML = '<div class="telad-test-err">لطفاً ابتدا آدرس Webhook سرور n8n را وارد کنید.</div>';
                return;
            }
            testN8nBtn.disabled = true;
            testN8nBtn.textContent = 'در حال ارسال پینگ به n8n...';
            n8nResultEl.innerHTML = '<div class="telad-adm-muted">در حال تست اتصال به سرور n8n...</div>';
            try {
                const resp = await fetch(TELAD_ADMIN.restUrl + '/admin/test-n8n', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': TELAD_ADMIN.nonce,
                    },
                    body: JSON.stringify({ webhook_url: webhookUrl, secret }),
                });
                const data = await resp.json();
                if (data.ok) {
                    const r = data.response || {};
                    const acc = r.account ? ` | اکانت تلگرام: ${escapeHtml(r.account.account_id || 'متصل')} (${escapeHtml(r.account.currency || 'TON')})` : '';
                    n8nResultEl.innerHTML = `<div class="telad-test-ok"><strong>اتصال به پل n8n با موفقیت برقرار شد (${data.latency_ms}ms)!</strong>${acc}</div>`;
                } else {
                    n8nResultEl.innerHTML = `<div class="telad-test-err"><strong>خطای اتصال به n8n:</strong> ${escapeHtml(data.error || 'پاسخ نامعتبر')}</div>`;
                }
            } catch (err) {
                n8nResultEl.innerHTML = `<div class="telad-test-err">خطای شبکه: ${escapeHtml(err.message)}</div>`;
            } finally {
                testN8nBtn.disabled = false;
                testN8nBtn.textContent = 'تست اتصال زنده به n8n';
            }
        });
    }
})();
