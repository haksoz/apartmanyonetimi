@extends('layouts.app')

@section('content')
    <div class="mb-6 flex items-center justify-between">
        <div>
            <div class="flex items-center gap-2 text-sm text-slate-400 mb-1">
                <a href="{{ route('accounts.index') }}" class="hover:text-slate-600">Hesaplar</a>
                <span>/</span>
                <a href="{{ route('accounts.show', $account) }}" class="hover:text-slate-600">{{ $account->type_label }}</a>
            </div>
            <h1 class="text-2xl font-bold text-slate-950">Tahsilattan Aidat Kapama</h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ $account->name }} &mdash; {{ $payments->count() }} tahsilat seçildi
            </p>
        </div>
        <a href="{{ route('accounts.show', $account) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Geri Dön</a>
    </div>

    {{-- Seçili Tahsilatlar --}}
    <div class="rounded-2xl bg-white p-4 md:p-6 shadow-sm mb-6">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500 mb-3">Seçili Tahsilatlar</h2>
        <div class="overflow-hidden rounded-xl border border-slate-200">
            <table class="hidden md:table min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Tarih</th>
                        <th class="px-5 py-3">Açıklama</th>
                        <th class="px-5 py-3 text-right">Dağıtılabilir Bakiye</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($payments as $payment)
                        <tr>
                            <td class="px-5 py-3 text-slate-700">{{ $payment->payment_date?->format('d.m.Y') ?? '-' }}</td>
                            <td class="px-5 py-3 text-slate-700">{{ $payment->description ?: 'Ödeme' }}</td>
                            <td class="px-5 py-3 text-right font-semibold text-slate-900">{{ number_format($payment->unallocated_amount, 2, ',', '.') }} TL</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-slate-50">
                    <tr>
                        <td colspan="2" class="px-5 py-3 text-sm font-semibold text-slate-700">Toplam Bakiye</td>
                        <td class="px-5 py-3 text-right text-sm font-bold text-slate-900">{{ number_format($totalBudget, 2, ',', '.') }} TL</td>
                    </tr>
                </tfoot>
            </table>

            {{-- Mobil: Seçili Tahsilatlar Kartları --}}
            <div class="md:hidden divide-y divide-slate-100">
                @foreach ($payments as $payment)
                    <div class="flex items-center justify-between gap-3 px-4 py-3">
                        <div class="min-w-0">
                            <div class="text-sm text-slate-700 truncate">{{ $payment->description ?: 'Ödeme' }}</div>
                            <div class="text-xs text-slate-500">{{ $payment->payment_date?->format('d.m.Y') ?? '-' }}</div>
                        </div>
                        <div class="shrink-0 text-sm font-semibold text-slate-900">{{ number_format($payment->unallocated_amount, 2, ',', '.') }} TL</div>
                    </div>
                @endforeach
                <div class="flex items-center justify-between gap-3 px-4 py-3 bg-slate-50">
                    <div class="text-sm font-semibold text-slate-700">Toplam Bakiye</div>
                    <div class="text-sm font-bold text-slate-900">{{ number_format($totalBudget, 2, ',', '.') }} TL</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Tahsis Formu --}}
    <form method="POST" action="{{ route('accounts.payments.multi-allocate.store', $account) }}" class="rounded-2xl bg-white p-4 md:p-6 shadow-sm">
        @csrf
        <input type="hidden" name="payment_ids" value="{{ $payments->pluck('id')->join(',') }}">

        @include('payments.allocations._due-allocation-fields')
    </form>
@endsection
