@extends('layouts.app')

@section('content')
    @php $isIncome = $transaction->type === 'income'; @endphp

    <div class="mx-auto max-w-xl">
        <div class="mb-3 flex flex-wrap justify-end gap-2">
            @if (! $transaction->payment_id)
                <a href="{{ route('cash.edit', $transaction) }}" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Düzenle</a>
            @endif
            <a href="{{ route('cash.index') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Kasaya Dön</a>
        </div>

        <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header class="p-5 sm:p-7">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm font-semibold text-slate-600">Kasa Hareketi</p>
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $transaction->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $transaction->is_active ? 'Aktif' : 'Pasif' }}</span>
                </div>
                <h1 class="mt-2 break-words text-xl font-bold tracking-tight text-slate-950">{{ $transaction->description ?: 'Kasa hareketi' }}</h1>

                <div class="mt-5 rounded-xl px-4 py-3 {{ $isIncome ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-800' }}">
                    <p class="text-sm font-semibold">{{ $isIncome ? 'Gelir' : 'Gider' }}</p>
                    <p class="mt-1 break-words text-2xl font-bold tabular-nums sm:text-3xl">{{ number_format($transaction->amount, 2, ',', '.') }} TL</p>
                </div>
            </header>

            <dl class="grid grid-cols-2 gap-x-4 gap-y-4 border-t border-dashed border-slate-200 px-5 py-4 text-sm sm:px-7">
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-slate-500">İşlem Tarihi</dt>
                    <dd class="mt-1 font-semibold tabular-nums text-slate-900">{{ $transaction->transaction_date->format('d.m.Y') }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-slate-500">Kasa</dt>
                    <dd class="mt-1 break-words font-semibold text-slate-900">{{ $transaction->cashBox?->name ?? '-' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-slate-500">Hesap</dt>
                    <dd class="mt-1 break-words font-semibold text-slate-900">{{ $transaction->account?->name ?? 'Hesap bağlantısı yok' }}</dd>
                </div>
                @if ($transaction->reference_number)
                    <div class="min-w-0">
                        <dt class="text-xs font-medium text-slate-500">Referans No</dt>
                        <dd class="mt-1 break-words font-semibold tabular-nums text-slate-900">{{ $transaction->reference_number }}</dd>
                    </div>
                @endif
            </dl>

            @if ($transaction->expense || $transaction->payment_id)
                <nav aria-label="İlgili kayıtlar" class="grid gap-3 bg-slate-50 px-5 py-4 text-sm sm:px-7">
                    @if ($transaction->payment_id)
                        <a href="{{ route('payments.show', $transaction->payment_id) }}" class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 font-semibold text-blue-700 hover:underline">
                            <span>{{ $isIncome ? 'Tahsilatı Görüntüle' : 'Ödemeyi Görüntüle' }}</span>
                            <span class="break-words text-xs font-medium text-slate-600">{{ $transaction->payment?->reference_number ?? '#'.$transaction->payment_id }}</span>
                        </a>
                    @endif
                    @if ($transaction->expense)
                        <a href="{{ route('expenses.show', $transaction->expense) }}" class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 font-semibold text-blue-700 hover:underline">
                            <span>Gideri Görüntüle</span>
                            <span class="min-w-0 break-words text-xs font-medium text-slate-600">{{ collect([$transaction->expense->reference_number, $transaction->expense->description ?: $transaction->expense->category])->filter()->join(' · ') }}</span>
                        </a>
                    @endif
                </nav>
            @endif
        </article>
    </div>
@endsection
