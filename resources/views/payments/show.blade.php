@extends('layouts.app')

@section('content_spacing', 'py-3 sm:py-4')



@section('content')

    @php

        $isTahsilat = $payment->account && in_array($payment->account->type, [App\Models\Account::TYPE_OWNER, App\Models\Account::TYPE_TENANT]);

        $label = $isTahsilat ? 'Tahsilat' : 'Ödeme';

        $labelLower = $isTahsilat ? 'tahsilat' : 'ödeme';

        $labelAccusative = $isTahsilat ? 'Tahsilatı' : 'Ödemeyi';
        $canIssueReceipt = $payment->canIssueCollectionReceipt();

        $hasDueAllocations = $payment->allocations->contains(fn ($allocation) => $allocation->due_id !== null);
        $linkedRecordsLabel = $hasDueAllocations ? 'aidatlar' : 'giderler';
        $linkedToLabel = $hasDueAllocations ? 'tahsilata' : 'ödemeye';

    @endphp

    {{-- Header --}}

    <div class="mb-3 flex min-w-0 items-center gap-2 sm:gap-3 justify-end">

        <p class="mr-auto text-xl font-bold leading-tight tracking-tight text-slate-950 sm:text-2xl">{{ $label }}</p>

        <div class="flex items-center justify-end gap-2 shrink-0">
        {{-- Masaüstü butonlar --}}
        <div class="hidden lg:flex flex-wrap items-center gap-2">
            @if ($canIssueReceipt)
                <a href="{{ route('payments.receipt', $payment) }}" target="_blank" rel="noopener" class="rounded-xl bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">Tahsilat Makbuzu</a>
            @endif

            @if ($payment->unallocated_amount > 0)

                <a href="{{ $isTahsilat ? route('payments.allocations.create', $payment) : route('payments.supplier-allocations.create', $payment) }}" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">Tahsis Et</a>

            @endif

            <a href="{{ route('payments.edit', $payment) }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Düzenle</a>

            @if ($payment->allocations->isNotEmpty())

                <button type="button" onclick="document.getElementById('delete-payment-modal').classList.remove('hidden')" class="rounded-xl border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50">Sil</button>

            @else

                <form method="POST" action="{{ route('payments.destroy', $payment) }}" onsubmit="return confirm('{{ $label }} kaydı silinsin mi? Bu işlem geri alınamaz.')">

                    @csrf

                    @method('DELETE')

                    <button type="submit" class="rounded-xl border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50">Sil</button>

                </form>

            @endif

        </div>

        {{-- Mobil işlemler menüsü --}}
        <details class="lg:hidden relative group">
            <summary class="inline-flex h-12 cursor-pointer list-none items-center justify-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-300">
                İşlemler
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </summary>
            <div class="absolute right-0 top-full z-20 mt-2 flex w-44 flex-col gap-2 rounded-xl bg-white p-2 shadow-lg ring-1 ring-slate-200">
                @if ($canIssueReceipt)
                    <a href="{{ route('payments.receipt', $payment) }}" target="_blank" rel="noopener" class="block w-full rounded-xl bg-slate-950 px-4 py-2.5 text-left text-sm font-semibold text-white hover:bg-slate-800">Tahsilat Makbuzu</a>
                @endif

                @if ($payment->unallocated_amount > 0)

                    <a href="{{ $isTahsilat ? route('payments.allocations.create', $payment) : route('payments.supplier-allocations.create', $payment) }}" class="block w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white text-left hover:bg-emerald-700">Tahsis Et</a>

                @endif

                <a href="{{ route('payments.edit', $payment) }}" class="block w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 text-left hover:bg-slate-50">Düzenle</a>

                @if ($payment->allocations->isNotEmpty())

                    <button type="button" onclick="document.getElementById('delete-payment-modal').classList.remove('hidden')" class="block w-full rounded-xl border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-600 text-left hover:bg-red-50">Sil</button>

                @else

                    <form method="POST" action="{{ route('payments.destroy', $payment) }}" onsubmit="return confirm('{{ $label }} kaydı silinsin mi? Bu işlem geri alınamaz.')">

                        @csrf

                        @method('DELETE')

                        <button type="submit" class="block w-full rounded-xl border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-600 text-left hover:bg-red-50">Sil</button>

                    </form>

                @endif

            </div>
        </details>

            <button type="button" onclick="history.back()" class="inline-flex h-11 w-14 shrink-0 items-center justify-center sm:h-auto sm:w-auto gap-1 whitespace-nowrap rounded-xl border border-slate-300 px-1 py-2 sm:gap-2 sm:py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 sm:px-4 sm:text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h14" />
                </svg>
                Geri
            </button>
        </div>

    </div>



    {{-- Info Card --}}

    @php $cashTx = $payment->cashTransactions->first(); @endphp

    @include('payments._payment-summary')

    @if ($discountDecision = $settlementWaivers->first())
        <section class="mb-6 rounded-2xl bg-white p-4 shadow-sm md:p-6">
            <h2 class="text-lg font-semibold text-slate-900">Gecikme Tazminatı İndirimi</h2>
            <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-[auto_1fr] sm:gap-8">
                <div>
                    <dt class="text-slate-500">Toplam indirim</dt>
                    <dd class="font-semibold tabular-nums text-slate-900">{{ number_format($discountByDue->sum(), 2, ',', '.') }} TL</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Gerekçe</dt>
                    <dd class="whitespace-pre-wrap break-words">{{ $discountDecision->reason }}</dd>
                </div>
            </dl>
        </section>
    @endif

    {{-- Allocations Section --}}

    <div id="payment-allocations" class="scroll-mt-20 rounded-2xl bg-white p-4 md:p-6 shadow-sm mb-6">

        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">
            <h2 class="text-lg font-semibold text-slate-950">{{ $isTahsilat ? 'Tahsilatın Dağıtıldığı Aidatlar' : 'Bağlı Giderler' }}</h2>

        </div>

        @if ($payment->allocations->isEmpty())

            <div class="flex flex-col items-center gap-3 rounded-xl bg-slate-50 px-4 py-7 text-center sm:flex-row sm:gap-4 sm:px-5 sm:py-5 sm:text-left">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-white text-slate-500">
                    <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 4h12v16l-3-2-3 2-3-2-3 2V4ZM9 8h6m-6 4h6" />
                    </svg>
                </span>
                <p class="text-sm font-medium text-slate-600">{{ $isTahsilat ? 'Bu tahsilat henüz herhangi bir borca tahsis edilmedi.' : 'Bu ödeme henüz herhangi bir gidere tahsis edilmedi.' }}</p>
            </div>

        @else

            <div class="overflow-hidden rounded-xl border border-slate-200">

                <table class="hidden md:table min-w-full divide-y divide-slate-200 text-sm">

                    <thead class="bg-slate-50 text-left">

                        <tr>

                            <th class="px-5 py-3.5 text-xs font-semibold uppercase tracking-wide text-slate-500">Ref / No</th>

                            <th class="px-5 py-3.5 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $isTahsilat ? 'Borç / Açıklama' : 'Gider / Açıklama' }}</th>

                            <th class="px-5 py-3.5 text-xs font-semibold uppercase tracking-wide text-slate-500 text-right">Bağlanan Tutar</th>

                            <th class="px-5 py-3.5 text-xs font-semibold uppercase tracking-wide text-slate-500">Durum</th>


                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-100">

                        @foreach ($payment->allocations as $allocation)

                            <tr class="hover:bg-slate-50 transition-colors">

                                @if ($allocation->due_id && $allocation->due)

                                    <td class="px-5 py-4">

                                        <a href="{{ route('dues.show', $allocation->due) }}" class="font-medium text-slate-900 hover:text-emerald-600">{{ $allocation->due->reference_number ?? '#'.$allocation->due->id }}</a>

                                    </td>

                                    <td class="px-5 py-4 text-slate-700">
                                        <span class="inline-block rounded-full bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-700 mr-1">Aidat</span>
                                        {{ $allocation->due->description ?: 'Aidat' }}
                                    </td>

                                    <td class="px-5 py-4 text-right font-semibold text-slate-900 tabular-nums">{{ number_format($allocation->amount, 2, ',', '.') }} TL
    @if ($allocation->due_id && $allocation->late_compensation_amount > 0)
        <div class="text-xs">Ana para {{ number_format($allocation->principal_amount, 2, ',', '.') }} TL</div>
        <div class="text-xs">Gecikme Tazminatı {{ number_format($allocation->late_compensation_amount, 2, ',', '.') }} TL</div>
    @endif
    @include('payments._allocation-discount')
    </td>

                                    <td class="px-5 py-4">

                                        <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $allocation->due->computed_status === 'paid' ? 'bg-emerald-100 text-emerald-700' : ($allocation->due->computed_status === 'partial' ? 'bg-amber-100 text-amber-700' : ($allocation->due->computed_status === 'overdue' ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-700')) }}">

                                            {{ $allocation->due->computed_status === 'paid' ? 'Ödendi' : ($allocation->due->computed_status === 'partial' ? 'Kısmen Ödendi' : ($allocation->due->computed_status === 'overdue' ? 'Gecikti' : 'Bekliyor')) }}

                                        </span>

                                    </td>


                                @elseif ($allocation->expense_id && $allocation->expense)

                                    <td class="px-5 py-4">

                                        <a href="{{ route('expenses.show', $allocation->expense) }}" class="font-medium text-slate-900 hover:text-emerald-600">{{ $allocation->expense->reference_number ?? '#'.$allocation->expense->id }}</a>

                                    </td>

                                    <td class="px-5 py-4 text-slate-700">
                                        <span class="inline-block rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700 mr-1">Gider</span>
                                        {{ $allocation->expense->description ?: ($allocation->expense->category ?? 'Gider') }}
                                    </td>

                                    <td class="px-5 py-4 text-right font-semibold text-slate-900 tabular-nums">{{ number_format($allocation->amount, 2, ',', '.') }} TL
    @if ($allocation->due_id && $allocation->late_compensation_amount > 0)
        <div class="text-xs">Ana para {{ number_format($allocation->principal_amount, 2, ',', '.') }} TL</div>
        <div class="text-xs">Gecikme Tazminatı {{ number_format($allocation->late_compensation_amount, 2, ',', '.') }} TL</div>
    @endif</td>

                                    <td class="px-5 py-4">

                                        <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $allocation->expense->is_paid ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-700' }}">

                                            {{ $allocation->expense->is_paid ? 'Ödendi' : 'Açık' }}

                                        </span>

                                    </td>


                                @endif

                            </tr>

                        @endforeach

                    </tbody>

                </table>

                {{-- Mobil: Bağlı Aidatlar/Giderler Kartları --}}
                <div class="md:hidden divide-y divide-slate-100">
                    @foreach ($payment->allocations as $allocation)
                        @if ($allocation->due_id && $allocation->due)
                            <div class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                                <a href="{{ route('dues.show', $allocation->due) }}" class="flex-1 min-w-0 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-xs text-slate-500 mb-0.5">Aidat</div>
                                        <div class="text-sm text-slate-700 truncate">
                                            {{ $allocation->due->description ?: 'Aidat' }}
                                        </div>
                                    </div>
                                    <div class="shrink-0 text-sm font-semibold text-slate-900">
                                        {{ number_format($allocation->amount, 2, ',', '.') }} TL
    @if ($allocation->due_id && $allocation->late_compensation_amount > 0)
        <div class="text-xs">Ana para {{ number_format($allocation->principal_amount, 2, ',', '.') }} TL</div>
        <div class="text-xs">Gecikme Tazminatı {{ number_format($allocation->late_compensation_amount, 2, ',', '.') }} TL</div>
    @endif
                                        @include('payments._allocation-discount')
                                    </div>
                                </a>
                            </div>
                        @elseif ($allocation->expense_id && $allocation->expense)
                            <div class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                                <a href="{{ route('expenses.show', $allocation->expense) }}" class="flex-1 min-w-0 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-xs text-slate-500 mb-0.5">Gider</div>
                                        <div class="text-sm text-slate-700 truncate">
                                            {{ $allocation->expense->description ?: ($allocation->expense->category ?? 'Gider') }}
                                        </div>
                                    </div>
                                    <div class="shrink-0 text-sm font-semibold text-slate-900">
                                        {{ number_format($allocation->amount, 2, ',', '.') }} TL
    @if ($allocation->due_id && $allocation->late_compensation_amount > 0)
        <div class="text-xs">Ana para {{ number_format($allocation->principal_amount, 2, ',', '.') }} TL</div>
        <div class="text-xs">Gecikme Tazminatı {{ number_format($allocation->late_compensation_amount, 2, ',', '.') }} TL</div>
    @endif
                                    </div>
                                </a>
                            </div>
                        @endif
                    @endforeach
                </div>

            </div>

        @endif

    </div>

    @if ($payment->allocations->isNotEmpty())
        <div id="delete-payment-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center">
            <div class="bg-white rounded-2xl p-6 w-full max-w-lg mx-4 shadow-xl">
                <h3 class="text-lg font-semibold text-slate-900 mb-1">{{ $labelAccusative }} Sil</h3>
                <p class="text-sm text-slate-500 mb-4">Bu {{ $linkedToLabel }} bağlı {{ $linkedRecordsLabel }}:</p>

                <div class="overflow-hidden rounded-xl border border-slate-200 mb-4">
                    <div class="divide-y divide-slate-100">
                        @foreach ($payment->allocations as $allocation)
                            <div class="flex items-center justify-between gap-4 px-4 py-3 text-sm">
                                <div class="min-w-0">
                                    <div class="font-medium text-slate-900">
                                        @if ($allocation->due)
                                            {{ $allocation->due->reference_number ?? '#'.$allocation->due_id }}
                                        @else
                                            {{ $allocation->expense->reference_number ?? '#'.$allocation->expense_id }}
                                        @endif
                                    </div>
                                    <div class="truncate text-slate-500">
                                        @if ($allocation->due)
                                            {{ $allocation->due->description ?: 'Aidat' }}
                                        @else
                                            {{ $allocation->expense->description ?: 'Gider' }}
                                        @endif
                                    </div>
                                </div>
                                <div class="shrink-0 font-semibold text-slate-900 tabular-nums">{{ number_format($allocation->amount, 2, ',', '.') }} TL
    @if ($allocation->due_id && $allocation->late_compensation_amount > 0)
        <div class="text-xs">Ana para {{ number_format($allocation->principal_amount, 2, ',', '.') }} TL</div>
        <div class="text-xs">Gecikme Tazminatı {{ number_format($allocation->late_compensation_amount, 2, ',', '.') }} TL</div>
    @endif</div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 mb-4">
                    Bağlı {{ $hasDueAllocations ? 'aidatların tahsilat kapamaları' : 'giderlerin ödeme kapamaları' }} geri alınacak, ardından {{ $labelLower }} ve ilgili kasa hareketi silinecek. Bu işlem geri alınamaz.
                </div>

                <div class="flex gap-3">
                    <form method="POST" action="{{ route('payments.destroy', $payment) }}" class="flex-1">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="w-full rounded-xl bg-red-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-700">{{ $labelAccusative }} Sil</button>
                    </form>
                    <button type="button" onclick="document.getElementById('delete-payment-modal').classList.add('hidden')" class="flex-1 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>
                </div>
            </div>
        </div>

        <script>
            document.getElementById('delete-payment-modal')?.addEventListener('click', function(e) {
                if (e.target === this) this.classList.add('hidden');
            });
        </script>
    @endif

@endsection

