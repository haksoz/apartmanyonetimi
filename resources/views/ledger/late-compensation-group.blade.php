@extends('layouts.app')

@section('content')
    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-950">Gecikme Tazminatı</h1>
            <a href="{{ route('payments.show', $receipt) }}" class="mt-1 inline-block text-sm text-blue-700 hover:underline">
                Tahsilat {{ $receipt->reference_number ?? '#'.$receipt->id }}
            </a>
        </div>
        <a href="{{ route('ledger.index') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Muhasebe Hareketleri</a>
    </div>

    <section class="max-w-3xl rounded-2xl bg-white p-5 shadow-sm sm:p-6">
        <div class="text-sm text-slate-600">Tahsil edilen toplam gecikme</div>
        <div class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($movements->sum('amount'), 2, ',', '.') }} TL</div>
        <ul class="mt-4 divide-y divide-slate-100 border-t border-slate-100">
            @foreach ($movements as $movement)
                <li>
                    <a href="{{ route('ledger.late-compensation.show', $movement) }}" class="flex items-center justify-between gap-3 py-3 text-sm hover:bg-slate-50">
                        <div class="min-w-0 break-words">
                            <div class="font-medium text-blue-700">{{ $movement->lateCompensationReference() }}</div>
                            <div class="text-xs text-slate-600">{{ $movement->description }}</div>
                        </div>
                        <span class="shrink-0 font-semibold tabular-nums">{{ number_format($movement->amount, 2, ',', '.') }} TL</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endsection
