<script>
    (() => {
        const modal = document.getElementById('due-payment-modal');
        const form = document.getElementById('due-payment-form');
        if (!modal || !form) return;

        const date = form.elements.payment_date;
        const amount = form.elements.amount;
        const fullPayment = form.elements.full_payment;
        const submit = form.querySelector('[type="submit"]');
        const display = document.getElementById('due-payment-amount');
        const breakdown = document.getElementById('due-payment-breakdown');
        const principal = document.getElementById('due-payment-principal');
        const compensation = document.getElementById('due-payment-compensation');
        const currency = new Intl.NumberFormat('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const format = value => currency.format(Number(value)) + ' TL';
        let quoteUrl = '';
        let pending = null;
        let opener = null;

        const showBreakdown = visible => {
            breakdown.classList.toggle('flex', visible);
            breakdown.classList.toggle('hidden', !visible);
        };

        const refreshQuote = async () => {
            if (!quoteUrl) return;
            pending?.abort();
            pending = null;
            amount.value = '';
            submit.disabled = true;
            showBreakdown(false);

            if (!date.value) {
                display.textContent = 'Ödeme tarihi seçin.';
                return;
            }

            display.textContent = 'Hesaplanıyor…';
            const request = new AbortController();
            pending = request;
            const url = new URL(quoteUrl, location.href);
            url.searchParams.set('payment_date', date.value);
            try {
                const response = await fetch(url, {headers: {'Accept': 'application/json'}, signal: request.signal});
                if (!response.ok) throw new Error();
                const quote = await response.json();
                if (pending !== request) return;

                amount.value = quote.amount;
                fullPayment.disabled = !quote.tracked;
                display.textContent = format(quote.amount);
                principal.textContent = format(quote.principal);
                compensation.textContent = format(quote.compensation);
                showBreakdown(Number(quote.compensation) > 0);
                submit.disabled = Number(quote.amount) <= 0;
            } catch {
                if (pending === request) display.textContent = 'Tutar hesaplanamadı. Tarihi değiştirin veya pencereyi yeniden açın.';
            }
        };

        window.openDuePaymentModal = trigger => {
            pending?.abort();
            pending = null;
            opener = trigger;
            const {dueId, amount: remaining, description, account, unit, quoteUrl: endpoint} = trigger.dataset;
            quoteUrl = endpoint ?? '';
            form.action = form.dataset.baseUrl.replace('__DUE_ID__', dueId);
            form.elements.due_id.value = dueId;
            form.elements.description.value = description ? description + ' Tahsilatı' : 'Aidat Tahsilatı';
            amount.value = remaining;
            date.value = date.defaultValue;
            fullPayment.disabled = true;
            submit.disabled = false;
            showBreakdown(false);
            display.textContent = format(remaining);
            document.getElementById('due-payment-description').textContent = description || 'Aidat';
            document.getElementById('due-payment-account').textContent = [account, unit && 'Daire ' + unit].filter(Boolean).join(' · ');
            modal.classList.remove('hidden');
            form.elements.cash_box_id.focus();
            refreshQuote();
        };

        window.closeDuePaymentModal = () => {
            pending?.abort();
            pending = null;
            modal.classList.add('hidden');
            opener?.focus();
        };

        date.addEventListener('change', refreshQuote);
        form.addEventListener('submit', event => {
            if (submit.disabled) event.preventDefault();
        });
        modal.addEventListener('click', event => {
            if (event.target === modal) closeDuePaymentModal();
        });
        modal.addEventListener('keydown', event => {
            if (event.key === 'Escape') closeDuePaymentModal();
        });
    })();
</script>
