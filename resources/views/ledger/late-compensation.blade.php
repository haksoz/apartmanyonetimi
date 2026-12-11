@extends('layouts.app')

@section('content')
    <div class="mx-auto max-w-xl">
        <div class="mb-3 flex justify-end">
            <a href="{{ route('ledger.index') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Muhasebe Hareketleri</a>
        </div>

        <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header class="p-5 sm:p-7">
                <h1 class="text-xl font-bold tracking-tight text-slate-950">Gecikme Tazminatı</h1>
                <p class="mt-1 break-words text-xs font-medium tabular-nums text-slate-600">{{ $movement->lateCompensationReference() }}</p>

                <div class="mt-5 rounded-xl bg-amber-50 px-4 py-3 text-amber-900">
                    <p class="text-sm font-semibold">Tahsil edilen gecikme tazminatı</p>
                    <p class="mt-1 break-words text-2xl font-bold tabular-nums sm:text-3xl">{{ number_format($movement->amount, 2, ',', '.') }} TL</p>
                </div>

                <dl class="mt-4 grid gap-1.5 text-sm">
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-slate-600">Bu borca ayrılan toplam</dt>
                        <dd class="shrink-0 font-semibold tabular-nums text-slate-900">{{ number_format($allocation->amount, 2, ',', '.') }} TL</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-slate-600">Ana paraya mahsup</dt>
                        <dd class="shrink-0 font-semibold tabular-nums text-slate-900">{{ number_format($allocation->principal_amount, 2, ',', '.') }} TL</dd>
                    </div>
                </dl>
            </header>

            <dl class="grid grid-cols-2 gap-x-4 gap-y-4 border-t border-dashed border-slate-200 px-5 py-4 text-sm sm:px-7">
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-slate-500">İşlem tarihi</dt>
                    <dd class="mt-1 font-semibold tabular-nums text-slate-900">{{ $movement->transaction_date->format('d.m.Y') }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-slate-500">Cari hesap</dt>
                    <dd class="mt-1 break-words font-semibold text-slate-900">
                        @if ($movement->account && ! $movement->account->trashed())
                            <a href="{{ route('accounts.show', $movement->account) }}" class="text-blue-700 hover:underline">{{ $movement->account->name }}</a>
                        @else
                            {{ $movement->account?->name ?? '—' }}
                        @endif
                    </dd>
                </div>
            </dl>

            <dl class="grid gap-3 bg-slate-50 px-5 py-4 text-sm sm:px-7">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                    <dt class="font-medium text-slate-600">Bağlı borç</dt>
                    <dd class="min-w-0 break-words font-semibold text-slate-900">
                        @if ($allocation->due->trashed())
                            {{ $allocation->due->reference_number ?? '#'.$allocation->due_id }}
                        @else
                            <a href="{{ route('dues.show', $allocation->due) }}" class="text-blue-700 hover:underline">{{ $allocation->due->reference_number ?? '#'.$allocation->due_id }}</a>
                        @endif
                    </dd>
                    @if ($allocation->due->description)
                        <dd class="w-full break-words text-xs text-slate-600">{{ $allocation->due->description }}</dd>
                    @endif
                </div>
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                    <dt class="font-medium text-slate-600">İlgili tahsilat</dt>
                    <dd class="min-w-0 break-words font-semibold"><a href="{{ route('payments.show', $allocation->payment) }}#payment-allocations" class="text-blue-700 hover:underline">{{ $allocation->payment->reference_number ?? '#'.$allocation->payment_id }}</a></dd>
                </div>
            </dl>
        </article>
    </div>
@endsection
