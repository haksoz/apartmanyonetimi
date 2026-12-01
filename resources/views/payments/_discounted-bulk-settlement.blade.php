<details id="bulk-discount-options" class="mt-4 hidden rounded-xl border border-slate-200 p-3 text-sm">
    <summary class="cursor-pointer font-semibold">Diğer tahsilat seçenekleri</summary>
    <label class="mt-2 flex items-center gap-2 font-medium">
        <input type="checkbox" id="bulk-discount-mode"> İndirimli tam tahsilat
    </label>
    <div id="bulk-discount-fields" class="mt-3 hidden space-y-3">
        <p class="text-slate-600">Seçili borçlar, ödenecek tutar tek seferde tahsil edildiğinde kapanır.</p>
        <dl class="space-y-1 rounded-lg bg-slate-50 p-3 tabular-nums">
            <div class="flex justify-between gap-3"><dt>Ana para</dt><dd id="bulk-discount-principal">—</dd></div>
            <div class="flex justify-between gap-3"><dt>Gecikme tazminatı</dt><dd id="bulk-discount-compensation">—</dd></div>
        </dl>
        <label class="block">İndirim (TL)
            <input id="bulk-discount-amount" type="number" min="0.01" step="0.01" inputmode="decimal" class="mt-1 block w-full rounded-lg border px-3 py-2">
        </label>
        <dl class="rounded-lg bg-emerald-50 p-3 font-semibold tabular-nums" aria-live="polite">
            <div class="flex justify-between gap-3"><dt>Ödenecek tutar</dt><dd id="bulk-discount-payable">—</dd></div>
        </dl>
        <label class="block">Gerekçe
            <textarea id="bulk-discount-reason" maxlength="500" class="mt-1 block w-full rounded-lg border px-3 py-2"></textarea>
        </label>
        <p id="bulk-discount-error" class="text-red-700" role="status"></p>
        <button type="button" id="bulk-discount-confirm" disabled class="rounded-xl bg-emerald-600 px-4 py-2.5 font-semibold text-white disabled:opacity-50">Tam tutarı tahsil et</button>
    </div>
</details>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const options = document.getElementById('bulk-discount-options');
        const form = options.closest('form');
        const mode = document.getElementById('bulk-discount-mode');
        const fields = document.getElementById('bulk-discount-fields');
        const discount = document.getElementById('bulk-discount-amount');
        const reason = document.getElementById('bulk-discount-reason');
        const confirm = document.getElementById('bulk-discount-confirm');
        const principal = document.getElementById('bulk-discount-principal');
        const compensation = document.getElementById('bulk-discount-compensation');
        const payable = document.getElementById('bulk-discount-payable');
        const error = document.getElementById('bulk-discount-error');
        const normalSubmit = document.getElementById('bulk-normal-submit');
        const currency = new Intl.NumberFormat('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const endpoint = @json(route('payments.discounted-settlement'));
        let quote = null;
        let busy = false;
        let revision = 0;
        const format = cents => currency.format(cents / 100) + ' TL';
        const sync = () => {
            fields.classList.toggle('hidden', !mode.checked);
            normalSubmit.classList.toggle('hidden', mode.checked);
            const cents = Math.round(Number(discount.value) * 100);
            const validDiscount = !!quote && discount.checkValidity() && cents <= quote.compensation;
            const net = validDiscount ? quote.principal + quote.compensation - cents : null;
            principal.textContent = quote ? format(quote.principal) : '—';
            compensation.textContent = quote ? format(quote.compensation) : '—';
            payable.textContent = net === null ? '—' : format(net);
            confirm.disabled = busy || net === null || net <= 0 || cents <= 0 || !reason.value.trim();
            return net;
        };
        const changed = () => {
            revision++;
            error.textContent = '';
            sync();
        };
        const request = async body => {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value},
                body: JSON.stringify(body),
            });
            const result = await response.json();
            if (!response.ok) throw new Error(Object.values(result.errors ?? {}).flat()[0] ?? 'İşlem tamamlanamadı.');
            return result;
        };
        form.addEventListener('bulk-discount-availability', event => {
            quote = event.detail || null;
            options.classList.toggle('hidden', event.detail === false || (!!quote && quote.compensation <= 0) || (!quote && !mode.checked));
            if (event.detail === false || (quote && quote.compensation <= 0)) {
                options.open = false;
                mode.checked = false;
                discount.value = '';
                reason.value = '';
            }
            discount.max = quote ? (quote.compensation / 100).toFixed(2) : '';
            changed();
        });
        form.addEventListener('submit', event => {
            if (mode.checked || busy) event.preventDefault();
        });
        mode.addEventListener('change', changed);
        discount.addEventListener('input', changed);
        reason.addEventListener('input', changed);
        confirm.addEventListener('click', async () => {
            const expected = sync();
            if (confirm.disabled || !form.reportValidity()) return;
            const requestRevision = revision;
            const body = {
                account_id: @json($account->id),
                due_ids: Array.from(form.querySelectorAll('input[name="due_ids[]"]'), input => input.value),
                payment_date: form.elements.payment_date.value,
                discount_amount: discount.value,
                discount_reason: reason.value.trim(),
                cash_box_id: form.elements.cash_box_id.value,
                description: form.elements.description.value,
            };
            busy = true;
            mode.disabled = true;
            sync();
            try {
                const checked = await request(body);
                if (requestRevision !== revision) return;
                if (expected !== checked.net || quote.principal !== checked.principal || quote.compensation !== checked.compensation) {
                    quote = {principal: checked.principal, compensation: checked.compensation};
                    discount.max = (quote.compensation / 100).toFixed(2);
                    error.textContent = 'Tutarlar değişti. Güncel tutarı kontrol edip yeniden onaylayın.';
                    return;
                }
                const result = await request({...body, amount: (expected / 100).toFixed(2), discount_preview_token: checked.token});
                window.location.assign(result.url);
            } catch (exception) {
                error.textContent = exception.message;
            } finally {
                busy = false;
                mode.disabled = false;
                sync();
            }
        });
    });
</script>
