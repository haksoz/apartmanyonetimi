@php
    $allocated = $payment->allocated_amount;
    $unallocated = $payment->unallocated_amount;
    $compensation = $payment->allocations->sum('late_compensation_amount');
    $status = match (true) {
        $unallocated <= 0 => ['Tam Tahsis', 'border-emerald-200 bg-emerald-50 text-emerald-600'],
        $allocated > 0 => ['Kısmen Tahsis', 'border-amber-200 bg-amber-50 text-amber-600'],
        default => ['Tahsis Bekliyor', 'border-slate-200 bg-slate-50 text-slate-600'],
    };
@endphp

<section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 bg-sky-50 p-4 shadow-[inset_0_-1px_0_var(--color-sky-100)] md:p-6">
        <div class="min-w-0">
            <p class="text-sm font-semibold text-slate-600"><a href="{{ route('ledger.index') }}" class="hover:underline">{{ $label }}</a></p>
            <h1 class="mt-1.5 break-words text-xl font-bold leading-tight tracking-tight text-slate-950 sm:text-2xl">{{ $payment->description ?: $label }}</h1>
        </div>
        <span class="inline-flex shrink-0 rounded-lg border px-2.5 py-1 text-xs font-semibold {{ $status[1] }}">{{ $status[0] }}</span>
    </div>

    <div class="px-4 pt-3 pb-4 md:px-6 md:pb-6">
        <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,9rem),1fr))] items-start gap-x-4 gap-y-2 sm:gap-x-6">
            @if ($payment->account)
                <div class="flex min-w-0 items-center gap-3">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-600">
                        <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
                            <circle cx="12" cy="8" r="3.5" />
                            <path d="M5 20a7 7 0 0 1 14 0" />
                        </svg>
                    </span>
                    <div class="min-w-0 break-words">
                        <a href="{{ route('accounts.show', $payment->account) }}" class="block text-sm font-semibold leading-5 text-slate-900 underline decoration-slate-300 underline-offset-4 hover:decoration-slate-700">{{ $payment->account->name }}</a>
                        @if ($payment->account->unit)
                            <p class="mt-0.5 text-xs font-medium leading-5 text-slate-600">Daire {{ str_pad($payment->account->unit->unit_no, 2, '0', STR_PAD_LEFT) }}</p>
                        @endif
                    </div>
                </div>
            @endif
            <div class="flex items-center justify-end gap-3 text-right">
                <dl class="flex flex-col gap-0.5">
                    <dt class="order-last text-xs font-medium leading-5 text-slate-600">{{ $label }} Tarihi</dt>
                    <dd class="text-sm font-semibold leading-5 tabular-nums text-slate-900">{{ $payment->payment_date?->format('d.m.Y') ?? '-' }}</dd>
                </dl>
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-600">
                    <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4" y="5" width="16" height="15" rx="2" />
                        <path d="M8 3v4m8-4v4M4 10h16" />
                    </svg>
                </span>
            </div>
        </div>

        <div class="mt-6 grid gap-3 sm:grid-cols-3">
            <div class="min-w-0 rounded-xl border border-slate-200 bg-slate-50 p-3.5 sm:p-4">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 sm:block">
                    <h2 class="text-sm font-semibold text-slate-600">Tutar</h2>
                    <p class="whitespace-nowrap text-xl font-bold leading-tight tracking-tight text-slate-950 tabular-nums sm:mt-1.5 md:text-2xl">{{ number_format($payment->amount, 2, ',', '.') }} TL</p>
                </div>
            </div>
            <div class="min-w-0 rounded-xl border border-sky-200 bg-sky-50 p-3.5 text-sky-700 sm:p-4">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 sm:block">
                    <h2 class="text-sm font-semibold">Bağlanan</h2>
                    <p class="whitespace-nowrap text-xl font-bold leading-tight tracking-tight tabular-nums sm:mt-1.5 md:text-2xl">{{ number_format($allocated, 2, ',', '.') }} TL</p>
                </div>
                @if ($compensation > 0)
                    <dl class="mt-1 border-t border-sky-200/70 pt-px text-xs leading-4 sm:text-[11px] lg:text-xs">
                        <div class="flex items-baseline justify-between gap-1">
                            <dt class="min-w-0 break-words">Ana Para</dt>
                            <dd class="shrink-0 whitespace-nowrap text-right tabular-nums">{{ number_format($allocated - $compensation, 2, ',', '.') }} TL</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-1">
                            <dt class="min-w-0 break-words">Gecikme Tazminatı</dt>
                            <dd class="shrink-0 whitespace-nowrap text-right tabular-nums">{{ number_format($compensation, 2, ',', '.') }} TL</dd>
                        </div>
                    </dl>
                @endif
            </div>
            <div class="min-w-0 rounded-xl border p-3.5 sm:p-4 {{ $unallocated > 0 ? 'border-amber-200 bg-amber-100/70' : 'border-slate-200 bg-slate-50' }}">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 sm:block">
                    <h2 class="text-sm font-semibold {{ $unallocated > 0 ? 'text-amber-900' : 'text-slate-600' }}">Kalan Bakiye</h2>
                    <p class="whitespace-nowrap text-xl font-bold leading-tight tracking-tight tabular-nums sm:mt-1.5 md:text-2xl {{ $unallocated > 0 ? 'text-amber-900' : 'text-slate-900' }}">{{ number_format($unallocated, 2, ',', '.') }} TL</p>
                </div>
            </div>
        </div>
    </div>

    @if ($payment->reference_number || $cashTx)
        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 bg-slate-50 px-4 py-3.5 sm:flex sm:flex-wrap sm:gap-x-8 md:px-6">
            @if ($payment->reference_number)
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-slate-500">Referans</dt>
                    <dd class="mt-1 break-words text-sm font-semibold tabular-nums text-slate-700">{{ $payment->reference_number }}</dd>
                </div>
            @endif
            @if ($cashTx)
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-slate-500">Kasa Hareketi</dt>
                    <dd class="mt-1 break-words text-sm font-semibold">
                        <a href="{{ route('cash.show', $cashTx) }}" class="text-blue-700 hover:text-blue-800 hover:underline">{{ $cashTx->reference_number }} — {{ $cashTx->cashBox?->name }}</a>
                    </dd>
                </div>
            @endif
        </dl>
    @endif
</section>
