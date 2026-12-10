@php
    $paid = $expense->paid_amount ?? 0;
    $remaining = $expense->remaining_amount ?? $expense->amount;
    $status = match (true) {
        $expense->is_paid => ['Ödendi', 'border-emerald-200 bg-emerald-50 text-emerald-600'],
        $paid > 0 => ['Kısmen Ödendi', 'border-amber-200 bg-amber-50 text-amber-600'],
        default => ['Bekliyor', 'border-slate-200 bg-slate-50 text-slate-600'],
    };
@endphp

<section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="p-4 md:p-6">
        <div class="-mx-4 -mt-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 bg-emerald-50 p-4 shadow-[inset_0_-1px_0_var(--color-emerald-100)] md:-mx-6 md:-mt-6 md:p-6">
            <div class="min-w-0">
                <p class="break-words text-sm font-semibold text-slate-600">{{ $expense->expense_relation->label() }}{{ $expenseCategory ? ' · '.$expenseCategory : '' }}</p>
                <h1 class="mt-1.5 break-words text-xl font-bold leading-tight tracking-tight text-slate-950 sm:text-2xl">{{ $expenseTitle }}</h1>
            </div>
            <span class="inline-flex shrink-0 rounded-lg border px-2.5 py-1 text-xs font-semibold {{ $status[1] }}">{{ $status[0] }}</span>
        </div>

        <div class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(min(100%,9rem),1fr))] items-start gap-x-4 gap-y-2 sm:gap-x-6">
            @if ($expense->account)
                <div class="flex min-w-0 items-center gap-3">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-600">
                        <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
                            <circle cx="12" cy="8" r="3.5" />
                            <path d="M5 20a7 7 0 0 1 14 0" />
                        </svg>
                    </span>
                    <div class="min-w-0 break-words">
                        <a href="{{ route('accounts.show', $expense->account) }}" class="block text-sm font-semibold leading-5 text-slate-900 underline decoration-slate-300 underline-offset-4 hover:decoration-slate-700">{{ $expense->account->name }}</a>
                        <p class="mt-0.5 text-xs font-medium leading-5 text-slate-600">Hesap / Tedarikçi</p>
                    </div>
                </div>
            @endif
            <div class="flex items-center justify-end gap-3 text-right">
                <dl class="flex flex-col gap-0.5">
                    <dt class="order-last text-xs font-medium leading-5 text-slate-600">{{ $expense->due_date ? 'Son Ödeme' : 'Gider Tarihi' }}</dt>
                    <dd class="text-sm font-semibold leading-5 tabular-nums text-slate-900">{{ ($expense->due_date ?? $expense->expense_date)?->format('d.m.Y') ?? '-' }}</dd>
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
                    <p class="whitespace-nowrap text-xl font-bold leading-tight tracking-tight text-slate-950 tabular-nums sm:mt-1.5 md:text-2xl">{{ number_format($expense->amount, 2, ',', '.') }} TL</p>
                </div>
            </div>
            <div class="min-w-0 rounded-xl border p-3.5 sm:p-4 {{ $paid > 0 ? 'border-emerald-200 bg-emerald-50' : 'border-slate-200 bg-slate-50' }}">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 sm:block">
                    <h2 class="text-sm font-semibold {{ $paid > 0 ? 'text-emerald-700' : 'text-slate-600' }}">Ödenen</h2>
                    <p class="whitespace-nowrap text-xl font-bold leading-tight tracking-tight tabular-nums sm:mt-1.5 md:text-2xl {{ $paid > 0 ? 'text-emerald-700' : 'text-slate-950' }}">{{ number_format($paid, 2, ',', '.') }} TL</p>
                </div>
            </div>
            <div class="min-w-0 rounded-xl border p-3.5 sm:p-4 {{ $remaining > 0 ? 'border-amber-200 bg-amber-100/70' : 'border-slate-200 bg-slate-50' }}">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 sm:block">
                    <h2 class="text-sm font-semibold {{ $remaining > 0 ? 'text-amber-900' : 'text-slate-600' }}">Kalan</h2>
                    <p class="whitespace-nowrap text-xl font-bold leading-tight tracking-tight tabular-nums sm:mt-1.5 md:text-2xl {{ $remaining > 0 ? 'text-amber-900' : 'text-slate-900' }}">{{ number_format($remaining, 2, ',', '.') }} TL</p>
                </div>
            </div>
        </div>
    </div>

    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 bg-slate-50 px-4 py-3.5 sm:flex sm:flex-wrap sm:gap-x-8 md:px-6">
        @if ($expense->due_date)
            <div class="min-w-0">
                <dt class="text-xs font-medium text-slate-500">Gider Tarihi</dt>
                <dd class="mt-1 text-sm font-semibold tabular-nums text-slate-700">{{ $expense->expense_date?->format('d.m.Y') ?? '-' }}</dd>
            </div>
        @endif
        <div class="min-w-0">
            <dt class="text-xs font-medium text-slate-500">Dönem</dt>
            <dd class="mt-1 break-words text-sm font-semibold text-slate-700">{{ $periodText ?? '-' }}</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-xs font-medium text-slate-500">Kaynak</dt>
            <dd class="mt-1 break-words text-sm font-semibold text-slate-700">
                @if ($expense->expensePlan)
                    <a href="{{ route('expense-plans.show', $expense->expensePlan) }}" class="text-violet-700 hover:underline">Gider Planı: {{ $expense->expensePlan->name }}</a>
                @else
                    {{ $expense->is_imported ? 'İçe Aktarma' : 'Manuel' }}
                @endif
            </dd>
        </div>
        @if ($expense->reference_number)
            <div class="min-w-0">
                <dt class="text-xs font-medium text-slate-500">Referans</dt>
                <dd class="mt-1 break-words text-sm font-semibold tabular-nums text-slate-700">{{ $expense->reference_number }}</dd>
            </div>
        @endif
    </dl>
</section>
