@extends('layouts.app')

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold text-slate-950 sm:text-2xl">Ödeme Al</h1>
        <a href="{{ route('accounts.show', $due->account_id) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 text-center">Hesaba Dön</a>
    </div>

    <form method="POST" action="{{ route('dues.payment.store', $due) }}" class="rounded-2xl bg-white p-4 shadow-sm sm:p-5">
        @csrf
        @if ($tracked)<input type="hidden" name="full_payment" value="1">@endif
        @error('allocations')<div class="mb-3 text-sm text-red-600">{{ $message }}</div>@enderror

        <section aria-label="Tahsilat özeti" class="mb-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
            <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
                <div class="min-w-0">
                    <p class="break-words text-sm font-semibold text-slate-950">{{ $due->description ?: $due->due_type_label }}</p>
                    <p class="mt-0.5 text-xs text-slate-600">
                        {{ $due->account?->name ?? '—' }}@if ($due->unit) · Daire {{ $due->unit->unit_no }}@endif
                    </p>
                </div>
                <div class="sm:text-right">
                    <p class="text-xs text-slate-600">Ödenecek tutar</p>
                    <p id="due-payment-current-amount" aria-live="polite" class="text-lg font-bold tabular-nums text-slate-950">{{ number_format($payable, 2, ',', '.') }} TL</p>
                </div>
            </div>
            @if ($tracked)
                <dl id="due-payment-breakdown" @class([
                    'mt-2 flex-wrap gap-x-5 gap-y-1 border-t border-slate-200 pt-2 text-xs text-slate-600',
                    'flex' => $quote['compensation'] > 0,
                    'hidden' => $quote['compensation'] <= 0,
                ])>
                    <div class="flex gap-1.5"><dt>Kalan ana para</dt><dd id="due-payment-principal" class="font-semibold tabular-nums text-slate-900">{{ number_format($quote['principal'] / 100, 2, ',', '.') }} TL</dd></div>
                    <div class="flex gap-1.5"><dt>Gecikme tazminatı</dt><dd id="due-payment-compensation" class="font-semibold tabular-nums text-slate-900">{{ number_format($quote['compensation'] / 100, 2, ',', '.') }} TL</dd></div>
                </dl>
            @endif
            <input type="hidden" name="amount" id="due-payment-amount-field" value="{{ $payable }}">
            @error('amount')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
        </section>

        <div class="grid gap-4 sm:grid-cols-2">

            <div>
                <label for="cash_box_id" class="mb-2 block text-sm font-semibold text-slate-700">Ödeme Kasası</label>
                <select id="cash_box_id" name="cash_box_id" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                    <option value="">Kasa seçin</option>
                    @foreach ($cashBoxes as $cashBox)
                        <option value="{{ $cashBox->id }}" @selected((string) old('cash_box_id') === (string) $cashBox->id)>{{ $cashBox->name }}</option>
                    @endforeach
                </select>
                @error('cash_box_id')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div>
                <label for="payment_date" class="mb-2 block text-sm font-semibold text-slate-700">Ödeme Tarihi</label>
                <input id="payment_date" name="payment_date" type="date" value="{{ old('payment_date', $date) }}" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                @error('payment_date')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div class="sm:col-span-2">
                <label for="description" class="mb-2 block text-sm font-semibold text-slate-700">Açıklama</label>
                <input id="description" name="description" type="text" value="{{ old('description', ($due->description ? $due->description . ' Tahsilatı' : 'Aidat Tahsilatı')) }}" placeholder="Opsiyonel açıklama" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">
                @error('description')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
            </div>

            <div class="sm:col-span-2">
                <button type="submit" class="rounded-xl bg-slate-950 px-5 py-3 text-sm font-semibold text-white hover:bg-slate-800">Ödemeyi Kaydet</button>
            </div>
        </div>
    </form>
    @if ($tracked)
        <script>
            (() => {
                const date = document.getElementById('payment_date');
                const amount = document.getElementById('due-payment-amount-field');
                const display = document.getElementById('due-payment-current-amount');
                const breakdown = document.getElementById('due-payment-breakdown');
                const principal = document.getElementById('due-payment-principal');
                const compensation = document.getElementById('due-payment-compensation');
                const submit = date.form.querySelector('[type="submit"]');
                const currency = new Intl.NumberFormat('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                const format = value => currency.format(Number(value)) + ' TL';
                const showBreakdown = visible => {
                    breakdown.classList.toggle('flex', visible);
                    breakdown.classList.toggle('hidden', !visible);
                };
                let pendingQuote = 0;
                const refresh = async () => {
                    const requestId = ++pendingQuote;
                    const value = date.value;
                    submit.disabled = true;
                    if (!value) {
                        showBreakdown(false);
                        display.textContent = 'Ödeme tarihi seçin.';
                        return;
                    }
                    showBreakdown(false);
                    display.textContent = 'Hesaplanıyor…';
                    const url = new URL(@json(route('dues.payment.create', $due)), location.origin);
                    url.searchParams.set('payment_date', value);
                    try {
                        const response = await fetch(url, {headers: {'Accept': 'application/json'}});
                        if (!response.ok) throw new Error();
                        const quote = await response.json();
                        if (requestId !== pendingQuote) return;
                        amount.value = quote.amount;
                        display.textContent = format(quote.amount);
                        principal.textContent = format(quote.principal);
                        compensation.textContent = format(quote.compensation);
                        showBreakdown(Number(quote.compensation) > 0);
                        submit.disabled = Number(quote.amount) <= 0;
                    } catch {
                        if (requestId === pendingQuote) {
                            display.textContent = 'Tutar hesaplanamadı.';
                        }
                    }
                };
                date.addEventListener('change', refresh);
                if (date.value !== @json($date)) refresh();
            })();
        </script>
    @endif
@endsection
