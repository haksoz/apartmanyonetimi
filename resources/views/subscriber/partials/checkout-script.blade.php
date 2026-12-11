        <script>
            function payTrack(modal, type, stage, field) {
                const form = modal?.closest('form');
                const endpoint = form?.querySelector('[data-journey-url]')?.dataset.journeyUrl;
                if (!endpoint) return Promise.resolve(null);
                const read = name => form.querySelector('input[type="hidden"][name="' + name + '"], input[name="' + name + '"]:checked, select[name="' + name + '"]')?.value || null;
                const payload = {
                    type, stage: stage || modal.querySelector('[data-pay-document][open]')?.dataset.payDocument || modal.querySelector('[data-pay-panel]:not([hidden])')?.dataset.payPanel || 'plan',
                    period: read('period'),
                };
                if (payload.stage !== 'plan') {
                    payload.billing_mode = read('billing_mode');
                    payload.billing_profile_id = read('billing_profile_id');
                    payload.billing_party_type = read('billing_party_type');
                }
                if (['payment', 'distance', 'pre'].includes(payload.stage)) payload.payment_method = read('payment_method');
                if (payload.billing_mode === 'new') payload.billing_profile_id = null;
                if (field) payload.field = field;
                // Sequential requests preserve the user's action order. Tracking never blocks checkout.
                const send = () => fetch(endpoint, {
                    method: 'POST', credentials: 'same-origin', keepalive: true,
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value},
                    body: JSON.stringify(payload),
                });
                if (['timeout_closed', 'timeout_dismissed'].includes(type)) { send().catch(() => {}); return; }
                const task = (modal.journeyQueue || Promise.resolve()).then(send).then(response => {
                    if (!response.ok) {
                        if (response.status === 409 && type !== 'renewed') window.payCheckoutTimers?.expire(modal);
                        throw new Error('İşlem süresi yenilenemedi. Lütfen tekrar deneyin.');
                    }
                    if (!['closed', 'timed_out', 'timeout_prompt'].includes(type)) window.payCheckoutTimers?.touch(modal);
                    return response;
                });
                modal.journeyQueue = task.catch(() => {});
                return task;
            }
            function payStep(node, action) {
                const modal = node && node.hasAttribute && node.hasAttribute('data-pay-modal')
                    ? node
                    : (node && node.closest ? node.closest('[data-pay-modal]') : null);
                if (!modal) return false;
                if (modal.dataset.checkoutCancelling) return false;
                if (action !== 'close' && window.payCheckoutTimers?.ensure(modal) === false) return false;
                const reveal = function (element, on) {
                    if (!element) return;
                    element.hidden = !on;
                    element.classList.toggle('hidden', !on);
                    if (element.hasAttribute('data-pay-panel')) {
                        element.classList.toggle('flex', on);
                    }
                };
                const show = function (name) {
                    modal.querySelector('[data-pay-document][open]')?.close();
                    modal.querySelectorAll('[data-pay-panel]').forEach(function (panel) {
                        reveal(panel, panel.getAttribute('data-pay-panel') === name);
                    });
                    payTrack(modal, 'viewed', name);
                    const heading = modal.querySelector('[data-pay-panel]:not([hidden]) h2');
                    heading?.setAttribute('tabindex', '-1');
                    heading?.focus();
                };
                if (action === 'close') {
                    const submitButton = modal.querySelector('[data-checkout-submit]');
                    if (modal.dataset.billingSaving || (submitButton?.disabled && !submitButton.hasAttribute('data-payment-unavailable'))) return false;
                    if (!window.confirm('Satın alma işlemini iptal etmek istiyor musunuz?')) return false;

                    const cancelButton = modal.querySelector('[data-checkout-cancel]');
                    const error = modal.querySelector('[data-checkout-cancel-error]');
                    modal.dataset.checkoutCancelling = '1';
                    cancelButton.disabled = true;
                    error.hidden = true;
                    payTrack(modal, 'closed').then(() => {
                        window.payCheckoutTimers?.stop(modal);
                        window.location.assign(modal.dataset.checkoutCloseUrl);
                    }).catch(() => {
                        delete modal.dataset.checkoutCancelling;
                        cancelButton.disabled = false;
                        error.textContent = 'Satın alma işlemi kapatılamadı. Bağlantınızı kontrol edip tekrar deneyin.';
                        error.hidden = false;
                    });
                    return false;
                }
                if (action === 'next') {
                    const next = node.getAttribute('data-pay-next');
                    const billingError = modal.querySelector('[data-pay-billing-error]');
                    if (next === 'payment' && ! payStepReady(modal)) {
                        payTrack(modal, 'validation_failed', 'billing');
                        billingError.textContent = 'Devam etmek için fatura alanlarını doldurun.';
                        reveal(billingError, true);
                        return false;
                    }
                    reveal(billingError, false);
                    if (next === 'payment') {
                        if (modal.dataset.billingSaving) return false;
                        const picker = modal.querySelector('[data-billing-picker]');
                        const mode = picker.querySelector('input[type="hidden"][name="billing_mode"], input[name="billing_mode"]:checked');
                        if (mode?.value === 'new') {
                            paySaveBilling(modal, picker, node);
                            return false;
                        }
                    }
                    if (next === 'billing' || next === 'payment') payLegalFill(modal);
                    show(next);
                    return false;
                }
                if (action === 'back') {
                    show(node.getAttribute('data-pay-back') || node.getAttribute('data-pay-prev') || 'payment');
                    return false;
                }
                if (action === 'read') {
                    payLegalFill(modal);
                    const documentName = node.getAttribute('data-pay-open');
                    const dialog = modal.querySelector('[data-pay-document="' + documentName + '"]');
                    dialog?.showModal();
                    payTrack(modal, 'viewed', documentName);
                    return false;
                }
                if (action === 'accept') {
                    payTrack(modal, 'accepted');
                    const visual = modal.querySelector('[data-pay-box="' + node.getAttribute('data-pay-accept') + '"]');
                    if (visual) visual.checked = true;
                    const distance = modal.querySelector('[data-pay-box="distance"]');
                    const pre = modal.querySelector('[data-pay-box="pre"]');
                    const box = modal.querySelector('input[name="accept_sales"]');
                    if (box && distance && pre) box.checked = distance.checked && pre.checked;
                    if (box && box.checked) reveal(modal.querySelector('[data-pay-error]'), false);
                    show('payment');
                    return false;
                }
                if (action === 'submit') {
                    const payer = modal.querySelector('[data-card-payer]');
                    const completion = payer?.querySelector('[data-contact-completion]');
                    if (payer && !payer.disabled && completion && !completion.hidden) {
                        payToggleContactEditor(completion, true);
                        return false;
                    }
                    if (payer && !payer.disabled) {
                        const invalid = Array.from(payer.querySelectorAll('input')).find(input => !input.checkValidity());
                        if (invalid) {
                            payTrack(modal, 'validation_failed', 'payment');
                            show('payment');
                            invalid.reportValidity();
                            return false;
                        }
                    }
                    const box = modal.querySelector('input[name="accept_sales"]');
                    if (box && box.checked && payStepReady(modal)) {
                        const button = modal.querySelector('[data-checkout-submit]');
                        if (button.disabled) return false;
                        button.disabled = true;
                        button.textContent = 'Ödeme hazırlanıyor…';
                        window.payCheckoutTimers?.stop(modal);
                        return true;
                    }
                    show('payment');
                    payTrack(modal, 'validation_failed', 'payment');
                    reveal(modal.querySelector('[data-pay-error]'), true);
                    return false;
                }
                return false;
            }
            async function paySaveBilling(modal, picker, button) {
                modal.dataset.billingSaving = '1';
                button.disabled = true;
                const originalText = button.textContent;
                button.textContent = 'Kaydediliyor…';
                const error = modal.querySelector('[data-pay-billing-error]');
                try {
                    const form = modal.closest('form');
                    const payload = {};
                    payload.checkout_journey = form.querySelector('[name="checkout_journey"]')?.value;
                    new FormData(form).forEach(function (value, key) {
                        if (key.startsWith('billing_') && key !== 'billing_mode' && key !== 'billing_profile_id') {
                            payload[key.slice(8)] = value;
                        }
                    });
                    const response = await fetch(picker.dataset.profileSaveUrl, {
                        method: 'POST', credentials: 'same-origin',
                        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value},
                        body: JSON.stringify(payload),
                    });
                    const result = await response.json();
                    if (!response.ok) {
                        throw new Error(response.status === 422 ? Object.values(result.errors || {}).flat().join(' ') : 'Fatura profili kaydedilemedi. Lütfen tekrar deneyin.');
                    }
                    const profile = result.profile;
                    let select = picker.querySelector('[name="billing_profile_id"]');
                    if (!select) {
                        select = document.createElement('select');
                        select.name = 'billing_profile_id';
                        select.className = 'mt-3 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm';
                        picker.appendChild(select);
                        const notice = picker.querySelector('p');
                        if (notice) notice.textContent = 'Fatura profiliniz kaydedildi. Sonraki siparişlerde de kullanabilirsiniz.';
                    }
                    const option = new Option(profile.label + ' · ' + profile.legal_name, profile.id, true, true);
                    Object.entries(profile).forEach(function ([key, value]) {
                        option.setAttribute('data-billing-' + key.replaceAll('_', '-'), value ?? '');
                    });
                    select.add(option);
                    select.value = profile.id;
                    const hiddenMode = picker.querySelector('input[type="hidden"][name="billing_mode"]');
                    const existingMode = picker.querySelector('input[name="billing_mode"][value="existing"]');
                    if (hiddenMode) hiddenMode.value = 'existing';
                    if (existingMode) existingMode.checked = true;
                    (existingMode || hiddenMode).dispatchEvent(new Event('change'));
                    delete modal.dataset.billingSaving;
                    payStep(button, 'next');
                } catch (failure) {
                    payTrack(modal, 'validation_failed', 'billing');
                    error.textContent = failure.message || 'Fatura profili kaydedilemedi. Lütfen tekrar deneyin.';
                    error.hidden = false;
                    error.classList.remove('hidden');
                } finally {
                    delete modal.dataset.billingSaving;
                    button.disabled = false;
                    button.textContent = originalText;
                }
            }
            function payToggleContactEditor(node, open) {
                const completion = node.closest('[data-contact-completion]');
                const modal = node.closest('[data-pay-modal]');
                if (!completion || modal.dataset.contactSaving) return;
                if (open && window.payCheckoutTimers?.ensure(modal) === false) return;
                const editor = completion.querySelector('[data-contact-editor]');
                editor.hidden = !open;
                completion.querySelector('[data-contact-open]').hidden = open;
                if (open) editor.querySelector('[data-contact-field]')?.focus();
            }
            async function paySaveCheckoutContact(button) {
                const completion = button.closest('[data-contact-completion]');
                const modal = button.closest('[data-pay-modal]');
                if (!completion || modal.dataset.contactSaving || window.payCheckoutTimers?.ensure(modal) === false) return;
                const editor = completion.querySelector('[data-contact-editor]');
                const inputs = Array.from(editor.querySelectorAll('[data-contact-field]'));
                const invalid = inputs.find(input => !input.checkValidity());
                if (invalid) { invalid.reportValidity(); return; }
                const form = modal.closest('form');
                const payload = {checkout_journey: form.querySelector('[name="checkout_journey"]').value};
                inputs.forEach(input => {payload[input.dataset.contactField] = input.value;});
                const error = editor.querySelector('[data-contact-save-error]');
                const submit = modal.querySelector('[data-checkout-submit]');
                const submitWasDisabled = submit.disabled;
                modal.dataset.contactSaving = '1';
                error.hidden = true;
                button.disabled = true;
                submit.disabled = true;
                button.textContent = 'Kaydediliyor…';
                try {
                    const response = await fetch(completion.dataset.contactSaveUrl, {
                        method: 'PATCH', credentials: 'same-origin',
                        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value},
                        body: JSON.stringify(payload),
                    });
                    const result = await response.json();
                    if (!response.ok) {
                        if (result.renewal_required) window.payCheckoutTimers?.expire(modal);
                        const message = response.status === 422 ? Object.values(result.errors || {}).flat().join(' ')
                            : response.status === 409 ? result.message : null;
                        throw Object.assign(new Error('contact_save_failed'), {userMessage: message});
                    }
                    Object.entries(result.contact).forEach(([field, value]) => {
                        const label = modal.querySelector('[data-contact-value="' + field + '"]');
                        if (label) label.textContent = value || '';
                    });
                    ['payer_phone', 'payer_address'].forEach(field => {
                        modal.querySelectorAll('[data-contact-missing="' + field + '"], [data-contact-error="' + field + '"], [data-checkout-error-field="' + field + '"]').forEach(node => {node.hidden = true;});
                    });
                    const errors = modal.querySelector('[data-checkout-errors]');
                    if (errors && Array.from(errors.querySelectorAll('li')).every(node => node.hidden)) errors.hidden = true;
                    inputs.forEach(input => {input.disabled = true;});
                    completion.hidden = true;
                    modal.querySelector('[data-contact-saved]').hidden = false;
                    window.payCheckoutTimers?.touch(modal);
                } catch (failure) {
                    error.textContent = failure.userMessage || 'İletişim bilgileri kaydedilemedi. Lütfen tekrar deneyin.';
                    error.hidden = false;
                } finally {
                    delete modal.dataset.contactSaving;
                    button.disabled = false;
                    submit.disabled = submitWasDisabled;
                    button.textContent = 'Kaydet ve devam et';
                }
            }
            function payLegalText(value) {
                return value && String(value).trim() !== '' ? String(value).trim() : 'Belirtilmedi';
            }
            function payLegalMoney(amount) {
                if (amount === null || amount === '' || isNaN(Number(amount))) return 'Belirtilmedi';
                const parts = Number(amount).toFixed(2).split('.');
                parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                return parts[0] + ',' + parts[1] + ' ₺';
            }
            function payLegalAddress(parts) {
                const text = parts.map(function (value) { return value ? String(value).trim() : ''; }).filter(Boolean).join(', ');
                return text || 'Belirtilmedi';
            }
            function payLegalBilling(modal) {
                const selected = modal.querySelector('input[name="billing_mode"]:checked');
                const hidden = modal.querySelector('input[type="hidden"][name="billing_mode"]');
                const isNew = hidden ? hidden.value === 'new' : !!(selected && selected.value === 'new');
                const read = function (name) {
                    const field = modal.querySelector('[name="' + name + '"]');
                    return field ? field.value : '';
                };
                if (isNew) {
                    return {
                        legal_name: payLegalText(read('billing_legal_name')),
                        identity_number: payLegalText(read('billing_identity_number')),
                        tax_office: payLegalText(read('billing_tax_office')),
                        email: payLegalText(read('billing_email')),
                        phone: payLegalText(read('billing_phone')),
                        address: payLegalAddress([read('billing_address'), read('billing_district'), read('billing_province'), read('billing_postal_code'), read('billing_country')]),
                    };
                }
                const option = modal.querySelector('[name="billing_profile_id"] option:checked');
                if (!option || option.value === '') {
                    return { legal_name: 'Belirtilmedi', identity_number: 'Belirtilmedi', tax_office: 'Belirtilmedi', email: 'Belirtilmedi', phone: 'Belirtilmedi', address: 'Belirtilmedi' };
                }
                return {
                    legal_name: payLegalText(option.getAttribute('data-billing-legal-name')),
                    identity_number: payLegalText(option.getAttribute('data-billing-identity-number')),
                    tax_office: payLegalText(option.getAttribute('data-billing-tax-office')),
                    email: payLegalText(option.getAttribute('data-billing-email')),
                    phone: payLegalText(option.getAttribute('data-billing-phone')),
                    address: payLegalAddress([
                        option.getAttribute('data-billing-address'),
                        option.getAttribute('data-billing-district'),
                        option.getAttribute('data-billing-province'),
                        option.getAttribute('data-billing-postal-code'),
                        option.getAttribute('data-billing-country'),
                    ]),
                };
            }
            function paySyncPaymentMethod(modal) {
                const method = modal.querySelector('input[name="payment_method"]:checked, input[type="hidden"][name="payment_method"]');
                const submit = modal.querySelector('[data-checkout-submit]');
                if (submit && !submit.disabled) {
                    submit.textContent = method?.value === 'kredi_kartı' ? 'Güvenli Ödemeye Geç' : 'Siparişi Oluştur';
                }
                const payer = modal.querySelector('[data-card-payer]');
                if (payer) {
                    const show = method?.value === 'kredi_kartı';
                    payer.hidden = !show;
                    payer.disabled = !show;
                    payer.classList.toggle('hidden', !show);
                }
            }
            function payLegalFill(modal) {
                paySyncPaymentMethod(modal);
                const periodInput = modal.querySelector('input[name="period"]:checked');
                const methodInput = modal.querySelector('input[name="payment_method"]:checked, input[type="hidden"][name="payment_method"]');
                const period = periodInput ? periodInput.value : 'monthly';
                const method = methodInput ? methodInput.value : 'havale';
                const price = period === 'yearly' ? modal.getAttribute('data-price-yearly') : modal.getAttribute('data-price-monthly');
                const billing = payLegalBilling(modal);
                modal.querySelectorAll('[data-checkout-period]').forEach(function (label) {
                    label.textContent = period === 'yearly' ? 'Yıllık (12 ay)' : 'Aylık';
                });
                modal.querySelectorAll('[data-checkout-total]').forEach(function (label) {
                    label.textContent = payLegalMoney(price);
                });
                const billingSummary = modal.querySelector('[data-checkout-billing-summary]');
                if (billingSummary) {
                    const billingMode = modal.querySelector('input[name="billing_mode"]:checked, input[type="hidden"][name="billing_mode"]');
                    const profile = modal.querySelector('[name="billing_profile_id"] option:checked');
                    const summaryName = billingMode?.value === 'existing' && profile?.value
                        ? profile.textContent.trim()
                        : (billingMode?.value === 'new' && billing.legal_name !== 'Belirtilmedi' ? billing.legal_name : '');
                    billingSummary.querySelector('[data-checkout-billing-name]').textContent = summaryName;
                    billingSummary.hidden = !summaryName;
                }
                const values = {
                    apartment_name: payLegalText(modal.getAttribute('data-apartment-name')),
                    unit_count: payLegalText(modal.getAttribute('data-unit-count')),
                    period: period === 'yearly' ? '12 aylık' : (period === 'monthly' ? 'Aylık' : payLegalText(period)),
                    price: payLegalMoney(price),
                    payment_method: method === 'kredi_kartı' ? 'Kredi kartı' : (method === 'havale' ? 'Havale / EFT' : payLegalText(method)),
                    order_number: 'Sipariş oluşturulduğunda verilir',
                    billing_legal_name: billing.legal_name,
                    billing_identity_number: billing.identity_number,
                    billing_tax_office: billing.tax_office,
                    billing_address: billing.address,
                    billing_email: billing.email,
                    billing_phone: billing.phone,
                };
                modal.querySelectorAll('[data-legal-token]').forEach(function (node) {
                    const key = node.getAttribute('data-legal-token');
                    if (Object.prototype.hasOwnProperty.call(values, key)) node.textContent = values[key];
                });
            }
            function payStepReady(modal) {
                const panel = modal.querySelector('[data-pay-panel="billing"]');
                if (!panel) return false;
                const hidden = panel.querySelector('input[type="hidden"][name="billing_mode"]');
                const selected = panel.querySelector('input[name="billing_mode"]:checked');
                const isNew = hidden ? hidden.value === 'new' : !!(selected && selected.value === 'new');
                if (isNew) {
                    const type = panel.querySelector('[name="billing_party_type"]');
                    const name = panel.querySelector('[name="billing_legal_name"]');
                    const address = panel.querySelector('[name="billing_address"]');
                    const identity = panel.querySelector('[name="billing_identity_number"]');
                    const office = panel.querySelector('[name="billing_tax_office"]');
                    const profileName = panel.querySelector('[name="billing_label"]');
                    if (!profileName || profileName.value.trim() === '' || !type || type.value === '' || !name || name.value.trim() === '' || !address || address.value.trim() === '' || !identity || identity.value.trim() === '') {
                        return false;
                    }
                    if (type.value === 'corporate' && (!office || office.value.trim() === '')) return false;
                    return true;
                }
                const profile = panel.querySelector('[name="billing_profile_id"]');
                return !!(profile && profile.value !== '');
            }
        </script>
<script>
    ['input', 'change'].forEach(name => document.addEventListener(name, event => {
        const modal = event.target.closest?.('[data-pay-modal]');
        if (modal && (['period', 'payment_method'].includes(event.target.name) || event.target.closest('[data-billing-picker]'))) {
            payLegalFill(modal);
        }
    }));
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('[data-checkout-submit]').forEach(button => {
            button.disabled = button.hasAttribute('data-payment-unavailable');
            paySyncPaymentMethod(button.closest('[data-pay-modal]'));
        });
    });
    document.addEventListener('keydown', event => {
        const modal = document.querySelector('[data-pay-modal]:not([hidden])');
        if (!modal) return;
        if (modal.querySelector('[data-checkout-timeout]')?.open) return;
        if (event.key === 'Enter' && event.target.matches('[data-contact-field]') && event.target.tagName !== 'TEXTAREA') {
            event.preventDefault();
            paySaveCheckoutContact(event.target.closest('[data-contact-editor]').querySelector('[data-contact-save]'));
            return;
        }
    });
</script>
<script src="{{ asset('js/checkout-timeout.js') }}?v={{ filemtime(public_path('js/checkout-timeout.js')) }}" defer></script>
