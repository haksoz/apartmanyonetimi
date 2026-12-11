@extends('layouts.app')

@section('content_spacing', 'py-3 sm:py-4')


@section('content')

    @php

        $expensePayment = $expense->paymentAllocations->first()?->payment;

        $paymentTx = $expensePayment

            ? \App\Models\AccountTransaction::where('transactionable_type', \App\Models\Payment::class)

                ->where('transactionable_id', $expensePayment->id)

                ->where('type', 'debit')

                ->first()

            : $expense->transactions->firstWhere('type', 'debit');

        $months = ['January' => 'Ocak', 'February' => 'Şubat', 'March' => 'Mart', 'April' => 'Nisan', 'May' => 'Mayıs', 'June' => 'Haziran',

                   'July' => 'Temmuz', 'August' => 'Ağustos', 'September' => 'Eylül', 'October' => 'Ekim', 'November' => 'Kasım', 'December' => 'Aralık'];

        $periodText = $expense->period_month ? $expense->period_month->format('F Y') : null;

        if ($periodText) { foreach ($months as $en => $tr) { $periodText = str_replace($en, $tr, $periodText); } }

        $expenseTitle = $expense->description ?: 'Gider';
        $expenseCategory = $expense->categoryRelation?->name ?: ($expense->category ?: null);

    @endphp



    {{-- Header --}}
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 sm:gap-3">
        <p class="text-xl font-bold leading-tight tracking-tight text-slate-950 sm:text-2xl">Gider</p>

        <div class="ml-auto flex max-w-full flex-wrap items-center justify-end gap-1 sm:gap-2">
            <div class="flex items-center gap-1 sm:gap-2">
                @unless ($expense->is_paid)
                    <button type="button" data-expense-id="{{ $expense->id }}" data-amount="{{ $expense->remaining_amount ?? $expense->amount }}" data-description="{{ $expenseTitle }}" data-category="{{ $expenseCategory }}" data-supplier="{{ $expense->account?->name }}" onclick="openExpensePaymentModal(Number(this.dataset.expenseId), Number(this.dataset.amount), this.dataset.description, this.dataset.category, this.dataset.supplier)" class="inline-flex h-11 w-24 items-center justify-center whitespace-nowrap text-center sm:h-auto sm:w-auto rounded-xl bg-emerald-600 px-1 py-2 text-xs sm:px-4 sm:py-2.5 sm:text-sm font-semibold text-white hover:bg-emerald-700">Öde</button>
                @endunless

                <div class="hidden sm:flex items-center gap-2">
                <a href="{{ route('expenses.edit', $expense) }}" class="inline-flex h-11 w-14 items-center justify-center text-center sm:h-auto sm:w-auto rounded-xl border border-slate-300 px-1 py-2 text-xs sm:px-4 sm:py-2.5 sm:text-sm font-semibold text-slate-700 hover:bg-slate-50">Düzenle</a>

                @if ($expense->paymentAllocations->isNotEmpty())
                    <button type="button" onclick="document.getElementById('delete-expense-modal').classList.remove('hidden')" class="inline-flex h-11 w-14 items-center justify-center text-center sm:h-auto sm:w-auto rounded-xl border border-red-200 px-1 py-2 text-xs sm:px-4 sm:py-2.5 sm:text-sm font-semibold text-red-600 hover:bg-red-50">Sil</button>
                @else
                    <form method="POST" action="{{ route('expenses.destroy', $expense) }}" onsubmit="return confirm('Gider kaydı silinsin mi?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex h-11 w-14 items-center justify-center text-center sm:h-auto sm:w-auto rounded-xl border border-red-200 px-1 py-2 text-xs sm:px-4 sm:py-2.5 sm:text-sm font-semibold text-red-600 hover:bg-red-50">Sil</button>
                    </form>
                @endif
                </div>

                <details class="group relative sm:hidden">
                    <summary class="inline-flex h-12 cursor-pointer list-none items-center justify-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-300">
                        İşlemler
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </summary>
                    <div class="absolute right-0 top-full z-20 mt-2 flex w-40 flex-col gap-2 rounded-xl bg-white p-2 shadow-lg ring-1 ring-slate-200">
                <a href="{{ route('expenses.edit', $expense) }}" class="flex w-full items-center justify-start text-left rounded-xl border border-slate-300 px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Düzenle</a>

                @if ($expense->paymentAllocations->isNotEmpty())
                    <button type="button" onclick="document.getElementById('delete-expense-modal').classList.remove('hidden')" class="flex w-full items-center justify-start text-left rounded-xl border border-red-200 px-3 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50">Sil</button>
                @else
                    <form method="POST" action="{{ route('expenses.destroy', $expense) }}" onsubmit="return confirm('Gider kaydı silinsin mi?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="flex w-full items-center justify-start text-left rounded-xl border border-red-200 px-3 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50">Sil</button>
                    </form>
                @endif
                    </div>
                </details>
            </div>



            <a href="{{ session('expense_return.'.auth()->id().'.'.$expense->id, route('expenses.index')) }}" class="inline-flex h-11 px-3 shrink-0 items-center justify-center sm:h-auto sm:w-auto gap-1 whitespace-nowrap rounded-xl border border-slate-300 px-1 py-2 sm:gap-2 sm:py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 sm:px-4 sm:text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h14" />
                </svg>
                Giderlere Dön
            </a>
        </div>
    </div>


    @include('expenses._expense-summary')

    {{-- Documents Card --}}
    <div class="rounded-2xl bg-white p-6 shadow-sm mb-6">
        <div class="mb-4">
            <h2 class="text-lg font-semibold text-slate-950">Dokümanlar</h2>
        </div>

        @if ($expense->documents->isEmpty())
            <div class="py-6 text-sm text-slate-500">Bu giderde henüz doküman yok.</div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach ($expense->documents as $document)
                    <div class="rounded-xl border border-slate-200 p-4 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-slate-900">{{ basename($document->file_path) }}</div>
                            <div class="text-xs text-slate-500 truncate">Doküman</div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            @if ($document->isImage())
                                <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($document->file_path) }}" target="_blank" class="rounded-lg border border-slate-200 px-3 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">Görüntüle</a>
                            @endif
                            <a href="{{ route('expenses.documents.download', [$expense, $document]) }}" class="rounded-lg border border-slate-200 px-3 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">İndir</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Payment Allocations Card --}}

    <div class="rounded-2xl bg-white p-6 shadow-sm mb-6">

        <h2 class="text-lg font-semibold text-slate-950 mb-4">Gideri Kapatan Ödeme / Ödemeler</h2>

        @if ($expense->paymentAllocations->isEmpty())

            <div class="flex flex-col items-center gap-3 rounded-xl bg-slate-50 px-4 py-7 text-center sm:flex-row sm:gap-4 sm:px-5 sm:py-5 sm:text-left">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-white text-slate-500">
                    <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 4h12v16l-3-2-3 2-3-2-3 2V4ZM9 8h6m-6 4h6" />
                    </svg>
                </span>
                <p class="text-sm font-medium text-slate-600">Bu gidere henüz herhangi bir ödeme tahsis edilmedi.</p>
            </div>

        @else

            <div class="overflow-hidden rounded-xl border border-slate-200">

                <table class="hidden md:table min-w-full divide-y divide-slate-200 text-sm">

                    <thead class="bg-slate-50 text-left text-slate-500">

                        <tr>

                            <th class="px-5 py-3">Ref No</th>

                            <th class="px-5 py-3">Açıklama</th>

                            <th class="px-5 py-3 text-right">Ödeme Tutarı</th>

                            <th class="px-5 py-3 text-right">Bağlanan</th>

                            <th class="px-5 py-3">Ödeme Tarihi</th>

                            <th class="px-5 py-3"></th>

                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-100">

                        @foreach ($expense->paymentAllocations as $allocation)

                            <tr>

                                <td class="px-5 py-4">

                                    <a href="{{ route('payments.show', $allocation->payment) }}" class="font-medium text-slate-900 hover:text-emerald-600">{{ $allocation->payment->reference_number ?? '#'.$allocation->payment->id }}</a>

                                </td>

                                <td class="px-5 py-4 text-slate-700">{{ $allocation->payment->description ?: 'Ödeme' }}</td>

                                <td class="px-5 py-4 text-right font-semibold text-slate-900 tabular-nums">{{ number_format($allocation->payment->amount, 2, ',', '.') }} TL</td>

                                <td class="px-5 py-4 text-right font-semibold text-emerald-600 tabular-nums">{{ number_format($allocation->amount, 2, ',', '.') }} TL</td>

                                <td class="px-5 py-4 text-slate-700">{{ $allocation->payment->payment_date?->format('d.m.Y') ?? '-' }}</td>

                                <td class="px-5 py-4 text-right">

                                    <button type="button" onclick="document.getElementById('revert-allocation-modal-{{ $allocation->id }}').classList.remove('hidden')"
                                            class="rounded-lg border border-red-200 px-3 py-1 text-xs font-semibold text-red-600 hover:bg-red-50">Geri Al</button>

                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

                {{-- Mobil: Kapatan Ödemeler Kartları --}}
                <div class="md:hidden divide-y divide-slate-100">
                    @foreach ($expense->paymentAllocations as $allocation)
                        <div class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                            <div class="flex-1 min-w-0">
                                <a href="{{ route('payments.show', $allocation->payment) }}" class="block">
                                    <div class="text-sm text-slate-700 truncate">
                                        {{ $allocation->payment->description ?: 'Ödeme' }}
                                    </div>
                                    <div class="mt-0.5 flex items-center justify-between gap-2">
                                        <span class="text-xs text-slate-500">{{ $allocation->payment->payment_date?->format('d.m.Y') ?? '-' }}</span>
                                        <span class="text-sm font-semibold text-emerald-600">{{ number_format($allocation->amount, 2, ',', '.') }} TL</span>
                                    </div>
                                </a>
                            </div>
                            <button type="button" onclick="document.getElementById('revert-allocation-modal-{{ $allocation->id }}').classList.remove('hidden')"
                                    class="shrink-0 rounded-lg border border-red-200 px-3 py-1 text-xs font-semibold text-red-600 hover:bg-red-50">Geri Al</button>
                        </div>
                    @endforeach
                </div>

            </div>

            @foreach ($expense->paymentAllocations as $allocation)
                @php
                    $canDeletePayment = $allocation->payment->allocations_count === 1
                        && round((float) $allocation->payment->amount, 2) === round((float) $allocation->amount, 2);
                @endphp

                <div id="revert-allocation-modal-{{ $allocation->id }}" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center">
                    <div class="bg-white rounded-2xl p-6 w-full max-w-lg mx-4 shadow-xl">
                        <h3 class="text-lg font-semibold text-slate-900 mb-1">Gider Kapamayı Geri Al</h3>
                        <p class="text-sm text-slate-500 mb-4">
                            {{ $allocation->payment->reference_number ?? '#'.$allocation->payment->id }} —
                            {{ number_format($allocation->payment->amount, 2, ',', '.') }} TL
                        </p>

                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 mb-4">
                            <div class="text-xs text-slate-500 mb-1">BU GİDERE TAHŞİS EDİLEN</div>
                            <div class="text-sm font-semibold text-slate-900">{{ number_format($allocation->amount, 2, ',', '.') }} TL</div>
                        </div>

                        <div class="flex flex-col gap-3">
                            @unless ($canDeletePayment)
                                <form method="POST" action="{{ route('payments.allocations.destroy', [$allocation->payment, $allocation]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="redirect_to" value="{{ route('expenses.show', $expense) }}">
                                    <button type="submit" class="w-full rounded-xl border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50">
                                        Geri Al (Ödeme Hesapta Kalır)
                                    </button>
                                </form>
                            @endunless

                            <form method="POST" action="{{ route('payments.destroy', $allocation->payment) }}">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="redirect_to" value="{{ route('expenses.show', $expense) }}">
                                <button type="submit" @disabled(! $canDeletePayment)
                                        class="w-full rounded-xl px-4 py-2.5 text-sm font-semibold {{ $canDeletePayment ? 'bg-red-600 text-white hover:bg-red-700' : 'bg-slate-100 text-slate-400 cursor-not-allowed' }}">
                                    Ödemeyi Sil
                                </button>
                            </form>

                            @unless ($canDeletePayment)
                                <p class="text-xs text-amber-600">Bu ödeme bu gideri birebir kapatmadığından silinemez; yalnızca gider kapamayı geri alabilirsiniz.</p>
                            @endunless

                            <button type="button" onclick="document.getElementById('revert-allocation-modal-{{ $allocation->id }}').classList.add('hidden')"
                                    class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                Vazgeç
                            </button>
                        </div>
                    </div>
                </div>

                <script>
                    document.getElementById('revert-allocation-modal-{{ $allocation->id }}')?.addEventListener('click', function(e) {
                        if (e.target === this) this.classList.add('hidden');
                    });
                </script>
            @endforeach

        @endif

    </div>

    @if ($expense->paymentAllocations->isNotEmpty())
        <div id="delete-expense-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center">
            <div class="bg-white rounded-2xl p-6 w-full max-w-lg mx-4 shadow-xl">
                <h3 class="text-lg font-semibold text-slate-900 mb-1">Gideri Sil</h3>
                <p class="text-sm text-slate-500 mb-4">Bu gideri kapatan ödemeler:</p>

                <div class="overflow-hidden rounded-xl border border-slate-200 mb-4">
                    <div class="divide-y divide-slate-100">
                        @foreach ($expense->paymentAllocations as $allocation)
                            <div class="flex items-center justify-between gap-4 px-4 py-3 text-sm">
                                <div class="min-w-0">
                                    <div class="font-medium text-slate-900">{{ $allocation->payment->reference_number ?? '#'.$allocation->payment_id }}</div>
                                    <div class="truncate text-slate-500">{{ $allocation->payment->description ?: 'Ödeme' }}</div>
                                </div>
                                <div class="shrink-0 font-semibold text-slate-900 tabular-nums">{{ number_format($allocation->amount, 2, ',', '.') }} TL</div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 mb-4">
                    Bu gideri kapatan ödemeler olduğu için gider silinemez.
                </div>

                <button type="button" onclick="document.getElementById('delete-expense-modal').classList.add('hidden')" class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>
            </div>
        </div>

        <script>
            document.getElementById('delete-expense-modal')?.addEventListener('click', function(e) {
                if (e.target === this) this.classList.add('hidden');
            });
        </script>
    @endif

    @include('expenses._payment_modal', ['cashBoxes' => $cashBoxes])
    @include('expenses._payment_modal_script')
@endsection

