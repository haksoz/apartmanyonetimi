@extends('layouts.app')

@section('content')
    <div class="mb-6 flex items-center justify-between">
        <div>
            <div class="flex items-center gap-2 text-sm text-slate-400 mb-1">
                <a href="{{ route('accounts.index') }}" class="hover:text-slate-600">Hesaplar</a>
                <span>/</span>
                <span>{{ $payment->account?->type_label ?? '' }}</span>
            </div>
            <h1 class="text-2xl font-bold text-slate-950">Tahsilatı Açık Aidata Bağlama</h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ $payment->account?->name ?? '-' }}
                @if ($payment->account?->unit)
                    — Daire No: {{ str_pad($payment->account->unit->unit_no, 2, '0', STR_PAD_LEFT) }}
                @endif
            </p>
        </div>
        @if ($payment->account)
            <a href="{{ route('accounts.show', $payment->account) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Geri Dön</a>
        @endif
    </div>

    <div class="rounded-2xl bg-white p-6 shadow-sm mb-6">
        <div class="grid gap-4 lg:grid-cols-2">
            <div>
                <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Ödeme</h2>
                <p class="mt-2 text-sm text-slate-900">#{{ $payment->id }} - {{ $payment->description ?: 'Ödeme' }}</p>
            </div>
            <div>
                <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Bağlanacak Bakiye</h2>
                <p class="mt-2 text-sm font-semibold text-slate-900">{{ number_format($payment->unallocated_amount, 2, ',', '.') }} TL</p>
            </div>
            <div>
                <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Hesap</h2>
                <p class="mt-2 text-sm text-slate-900">{{ $payment->account?->name ?? '-' }}</p>
            </div>
            <div>
                <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Ödeme Tarihi</h2>
                <p class="mt-2 text-sm text-slate-900">{{ $payment->payment_date?->format('d.m.Y') ?? '-' }}</p>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('payments.allocations.store', $payment) }}" class="rounded-2xl bg-white p-6 shadow-sm">
        @csrf

        <input type="hidden" name="payment_ids" value="{{ $payment->id }}">

        @include('payments.allocations._due-allocation-fields', ['account' => $payment->account, 'totalBudget' => $payment->unallocated_amount])
    </form>
@endsection
