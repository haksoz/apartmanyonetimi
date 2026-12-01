@extends('layouts.app')

@section('content')
    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-950">Gecikme Tazminatı</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $movement->lateCompensationReference() }}</p>
        </div>
        <a href="{{ route('ledger.index') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Muhasebe Hareketleri</a>
    </div>

    <div class="max-w-3xl rounded-2xl bg-white p-5 shadow-sm sm:p-6">
        <div class="text-sm text-slate-600">Tahsil edilen gecikme tazminatı</div>
        <div class="mt-1 text-2xl font-bold tabular-nums text-slate-950">{{ number_format($movement->amount, 2, ',', '.') }} TL</div>

        <dl class="mt-5 grid gap-4 border-t border-slate-100 pt-5 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-slate-500">İşlem tarihi</dt>
                <dd class="font-medium">{{ $movement->transaction_date->format('d.m.Y') }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Cari hesap</dt>
                <dd class="font-medium">
                    @if ($movement->account && ! $movement->account->trashed())
                        <a href="{{ route('accounts.show', $movement->account) }}" class="text-blue-700 hover:underline">{{ $movement->account->name }}</a>
                    @else
                        {{ $movement->account?->name ?? '—' }}
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-slate-500">Bağlı borç</dt>
                <dd class="font-medium">
                    @if ($allocation->due->trashed())
                        {{ $allocation->due->reference_number ?? '#'.$allocation->due_id }}
                    @else
                        <a href="{{ route('dues.show', $allocation->due) }}" class="text-blue-700 hover:underline">{{ $allocation->due->reference_number ?? '#'.$allocation->due_id }}</a>
                    @endif
                </dd>
                @if ($allocation->due->description)
                    <dd class="mt-0.5 break-words text-slate-600">{{ $allocation->due->description }}</dd>
                @endif
            </div>
            <div>
                <dt class="text-slate-500">İlgili tahsilat</dt>
                <dd class="font-medium"><a href="{{ route('payments.show', $allocation->payment) }}#payment-allocations" class="text-blue-700 hover:underline">{{ $allocation->payment->reference_number ?? '#'.$allocation->payment_id }}</a></dd>
            </div>
            <div>
                <dt class="text-slate-500">Bu borca ayrılan toplam</dt>
                <dd class="font-medium tabular-nums">{{ number_format($allocation->amount, 2, ',', '.') }} TL</dd>
            </div>
            <div>
                <dt class="text-slate-500">Ana paraya mahsup</dt>
                <dd class="font-medium tabular-nums">{{ number_format($allocation->principal_amount, 2, ',', '.') }} TL</dd>
            </div>
        </dl>
    </div>
@endsection
