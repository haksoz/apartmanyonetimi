@extends('layouts.app')

@section('content_spacing', 'py-3 sm:py-8')


@section('content')

    <div class="mb-2 flex items-center justify-between gap-2 min-w-0 sm:mb-6 sm:gap-3">
        <div class="min-w-0 flex-1">
            <h1 class="text-2xl font-bold text-slate-950">
                <a href="{{ route('accounts.index') }}" class="hover:text-slate-600">Hesaplar</a>
                @if ($account->type === App\Models\Account::TYPE_SUPPLIER)
                    <span class="font-normal text-slate-400"> / </span>
                    Tedarikçi
                @else
                    <span class="font-normal text-slate-400"> / </span>
                    @if ($account->unit)
                        Daire {{ str_pad($account->unit->unit_no, 2, '0', STR_PAD_LEFT) }}
                    @else
                        {{ $account->name }}
                    @endif
                @endif
                @if (!$account->is_active)
                    <span class="ml-2 align-middle inline-flex items-center gap-1.5 rounded-lg bg-red-50 px-3 py-1 text-sm font-semibold text-red-600">Pasif</span>
                @endif
            </h1>
            <p class="mt-1 text-base font-semibold text-slate-800">{{ $account->name }} ({{ $account->type_label }})</p>
        </div>

        {{-- Hesap Sekmeleri --}}
        <div class="flex items-center justify-end gap-2 shrink-0">
            @php
                $showTransfer = in_array($account->type, [App\Models\Account::TYPE_OWNER, App\Models\Account::TYPE_TENANT]) && ($account->dues->isNotEmpty() || $importedDues->isNotEmpty()) && $transferableAccounts->isNotEmpty();
            @endphp
            @include('accounts._tabs', ['account' => $account, 'active' => 'overview', 'withOverview' => false, 'showTransfer' => $showTransfer, 'compactHeader' => true])
            <a href="{{ session('account_return.'.auth()->id().'.'.$account->id, route('accounts.index')) }}" class="inline-flex h-11 px-3 shrink-0 items-center justify-center gap-1 whitespace-nowrap rounded-xl border border-slate-300 px-1 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 sm:h-auto sm:w-auto sm:gap-2 sm:px-4 sm:py-2.5 sm:text-sm">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h14" />
                </svg>
                Hesaplara Dön
            </a>
        </div>
    </div>



    {{-- Özet + Bilgiler Birleşik Kart --}}
    <div class="rounded-2xl bg-white shadow-sm mb-6 overflow-hidden">
        {{-- Üst: Bilgiler --}}
        <div class="p-4 md:p-6 border-b border-slate-100">
    {{-- Borç / Alacak / Bakiye özeti --}}
        @php
            $debit = $account->ledger_debit;
            $credit = $account->ledger_credit;
            $bookedBalance = round($credit - $debit, 2);
            $balance = round($bookedBalance - $outstandingCompensation, 2);
            $debitCompensation = $collectedCompensation + $outstandingCompensation;
        @endphp
        <div class="mb-5 grid grid-cols-3 gap-1 rounded-2xl bg-slate-100 p-1 text-center ring-1 ring-inset ring-slate-200/60 sm:gap-3 sm:rounded-none sm:bg-transparent sm:p-0 sm:text-left sm:ring-0">
            <div class="min-w-0 rounded-xl bg-white px-1 py-3 shadow-sm sm:border sm:border-slate-200 sm:bg-slate-50 sm:p-4 sm:shadow-none">
                <div class="text-xs font-medium text-slate-500 sm:text-sm sm:text-slate-600">Borç</div>
                <div class="mt-1 whitespace-nowrap text-[clamp(0.65rem,3.5vw,1rem)] font-bold leading-tight text-red-600 tabular-nums sm:mt-2 sm:text-2xl">{{ number_format($debit + $outstandingCompensation, 2, ',', '.') }} TL</div>
                @if ($debitCompensation > 0)
                    <div class="mt-2 space-y-0.5 text-xs tabular-nums text-slate-600">
                        <div>Ana Para <span class="whitespace-nowrap">{{ number_format($debit - $collectedCompensation, 2, ',', '.') }} TL</span></div>
                        <div>Gecikme Tazminatı <span class="whitespace-nowrap">{{ number_format($debitCompensation, 2, ',', '.') }} TL</span></div>
                    </div>
                @endif
            </div>
            <div class="min-w-0 rounded-xl bg-emerald-50 px-1 py-3 sm:border sm:border-emerald-200 sm:p-4">
                <div class="text-xs font-medium text-emerald-700 sm:text-sm">Alacak</div>
                <div class="mt-1 whitespace-nowrap text-[clamp(0.65rem,3.5vw,1rem)] font-bold leading-tight text-emerald-700 tabular-nums sm:mt-2 sm:text-2xl">{{ number_format($credit, 2, ',', '.') }} TL</div>
                @if ($collectedCompensation > 0)
                    <div class="mt-2 space-y-0.5 text-xs tabular-nums text-emerald-800">
                        <div>Ana Tahsilat <span class="whitespace-nowrap">{{ number_format($credit - $collectedCompensation, 2, ',', '.') }} TL</span></div>
                        <div>Gecikme Tahsilatı <span class="whitespace-nowrap">{{ number_format($collectedCompensation, 2, ',', '.') }} TL</span></div>
                    </div>
                @endif
            </div>
            <div class="min-w-0 rounded-xl px-1 py-3 sm:border sm:p-4 {{ $balance < 0 ? 'bg-red-50 sm:border-red-200' : ($balance > 0 ? 'bg-emerald-50 sm:border-emerald-200' : 'bg-white sm:border-slate-200 sm:bg-slate-50') }}">
                <div class="text-xs font-medium text-slate-500 sm:text-sm sm:text-slate-600">Bakiye</div>
                <div class="mt-1 whitespace-nowrap text-[clamp(0.65rem,3.5vw,1rem)] font-bold leading-tight tabular-nums sm:mt-2 sm:text-2xl {{ $balance < 0 ? 'text-red-600' : ($balance > 0 ? 'text-emerald-700' : 'text-slate-900') }}">
                    {{ number_format(abs($balance), 2, ',', '.') }} TL
                    <span class="text-[0.65rem] font-normal sm:text-xs">{{ $balance < 0 ? '(B)' : ($balance > 0 ? '(A)' : '') }}</span>
                </div>
                @if ($outstandingCompensation > 0)
                    <div class="mt-2 space-y-0.5 text-xs tabular-nums text-slate-600">
                        <div>Ana Para <span class="whitespace-nowrap">{{ number_format(abs($bookedBalance), 2, ',', '.') }} TL{{ $bookedBalance < 0 ? ' (B)' : ($bookedBalance > 0 ? ' (A)' : '') }}</span></div>
                        <div>Gecikme Tazminatı <span class="whitespace-nowrap">{{ number_format($outstandingCompensation, 2, ',', '.') }} TL</span></div>
                    </div>
                @endif
            </div>
        </div>

            <div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-px overflow-hidden rounded-xl border border-slate-200 bg-slate-200 text-sm">

                {{-- Açılış tarihi --}}
                <div class="flex items-center justify-between gap-3 bg-white px-4 py-3">
                    <div class="text-xs text-slate-500">
                        @if ($account->type === App\Models\Account::TYPE_TENANT) Kiracı Girişi
                        @else Hesap Açılışı
                        @endif
                    </div>
                    <div class="text-xs text-slate-500">
                        @if ($account->type === App\Models\Account::TYPE_TENANT && $account->active_tenant_assignment)
                            {{ $account->active_tenant_assignment->move_in_date->format('d.m.Y') }}
                        @else
                            {{ $account->account_opening_date ? $account->account_opening_date->format('d.m.Y') : '—' }}
                        @endif
                    </div>
                </div>

                {{-- Daire bilgileri --}}
                @if ($account->unit)
                    @php
                        $floor = $account->unit->floor;
                        $unitFacts = array_filter([
                            $account->unit->block ? $account->unit->block.' Blok' : null,
                            ($floor !== null && $floor !== '') ? 'Kat '.$floor : null,
                            $account->unit->square_meters ? number_format($account->unit->square_meters, 0, ',', '.').'m2 Daire' : null,
                            $account->unit->share_coefficient ? 'Katsayı '.number_format($account->unit->share_coefficient, 2, '.', '') : null,
                        ]);
                    @endphp
                    @if ($unitFacts)
                    <div class="bg-white px-4 py-3">
                        <div class="text-xs text-slate-500">{{ implode(', ', $unitFacts) }}</div>
                    </div>
                    @endif
                @endif

                @if ($account->type === App\Models\Account::TYPE_SUPPLIER && $account->defaultCategory)
                <div class="flex items-center justify-between gap-3 bg-white px-4 py-3">
                    <div class="text-xs text-slate-500">Kategori</div>
                    <div class="text-xs text-slate-500">{{ $account->defaultCategory->name }}</div>
                </div>
                @endif

                {{-- Telefon --}}
                @if ($account->phone)
                <div class="flex items-center justify-between gap-3 bg-white px-4 py-3">
                    <div class="text-xs text-slate-500">Telefon</div>
                    <div class="text-xs text-slate-500">{{ $account->phone }}</div>
                </div>
                @endif

                {{-- E-posta --}}
                @if ($account->email)
                <div class="flex items-center justify-between gap-3 bg-white px-4 py-3">
                    <div class="text-xs text-slate-500">E-posta</div>
                    <div class="text-xs text-slate-500">{{ $account->email }}</div>
                </div>
                @endif

                {{-- Kapanış tarihi --}}
                @if ($account->account_end_date)
                <div class="flex items-center justify-between gap-3 bg-white px-4 py-3">
                    <div class="text-xs text-slate-500">
                        @if ($account->type === App\Models\Account::TYPE_TENANT) Kiracı Çıkışı
                        @elseif ($account->type === App\Models\Account::TYPE_OWNER) Maliklik Bitişi
                        @else Hesap Kapanışı
                        @endif
                    </div>
                    <div class="text-xs text-slate-500">{{ $account->account_end_date->format('d.m.Y') }}</div>
                </div>
                @endif

                @include('accounts._aidatcep', ['account' => $account])

            </div>
        </div>
    </div>

    </div>

    @if (!in_array($account->type, [App\Models\Account::TYPE_SUPPLIER]))

        <div class="rounded-2xl bg-white p-4 md:p-6 shadow-sm mb-6">

            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">

                <div class="flex items-center gap-3">

                    <h2 class="text-lg font-semibold text-slate-950">Açık Borçlar</h2>

                    @if ($importedDues->isNotEmpty())

                        <label class="flex items-center gap-1.5 cursor-pointer text-xs text-slate-500 select-none">

                            <input type="checkbox" id="show-imported-dues" class="rounded">

                            İçe Aktarılanları Göster ({{ $importedDues->count() }})

                        </label>

                    @endif

                </div>

                @if ($account->dues->isNotEmpty() || $importedDues->isNotEmpty())

                    <button type="button" id="bulk-pay-btn" onclick="openBulkPayModal()"

                        class="rounded-xl px-4 py-2 text-sm font-semibold transition-colors bg-slate-200 text-slate-400 cursor-not-allowed w-full md:w-auto" disabled>

                        Seçilenleri Tahsil Et &mdash; <span id="selected-count">0</span> borç / <span id="selected-total">0,00</span> TL

                    </button>

                @endif

            </div>

            @if ($account->dues->isEmpty() && $importedDues->isEmpty())

                <div class="py-6 text-sm text-slate-500">Bu hesap için ödenmemiş borç yok.</div>

            @else

                <div class="overflow-hidden rounded-2xl border border-slate-200">

                    <table class="hidden md:table min-w-full divide-y divide-slate-200 text-sm">

                        <thead class="bg-slate-50 text-left text-slate-500">

                            <tr>

                                <th class="px-5 py-3"><input type="checkbox" id="select-all-dues" class="rounded"></th>

                                <th class="px-5 py-3">Tarih</th>

                                <th class="px-5 py-3">Açıklama</th>

                                <th class="px-5 py-3 text-right">Kalan Tutar</th>

                                <th class="px-5 py-3 text-right">Durum</th>

                                <th class="px-5 py-3 text-right">İşlem</th>

                            </tr>

                        </thead>

                        <tbody class="divide-y divide-slate-100">

                            @foreach ($account->dues as $due)

                                <tr class="cursor-pointer hover:bg-slate-50" data-href="{{ route('dues.show', $due) }}">

                                    <td class="px-5 py-4">

                                        <input type="checkbox" class="due-checkbox due-checkbox-desktop rounded"

                                               @include('accounts._open-due-selection-data')>

                                    </td>

                                    <td class="px-5 py-4">@include('accounts._open-due-dates')</td>

                                    <td class="px-5 py-4 text-slate-700">{{ $due->description ?: 'Aidat' }}</td>

                                    <td class="px-5 py-4 text-right text-slate-900 font-semibold">

                                        @include('accounts._open-due-balance')

                                    </td>

                                    <td class="px-5 py-4 text-right {{ $due->status === 'partial' ? 'text-amber-500' : 'text-amber-600' }}">

                                        @php

                                            $statusLabel = match($due->status) {

                                                'paid'    => 'Ödendi',

                                                'partial' => 'Kısmi Ödendi',

                                                'overdue' => 'Gecikmiş',

                                                default   => 'Bekliyor',

                                            };

                                        @endphp

                                        {{ $statusLabel }}

                                    </td>

                                    <td class="px-5 py-4 text-right">

                                        <button type="button" id="open-due-payment-{{ $due->id }}"
                                                onclick="if (@json((bool) $due->late_compensation_applies)) { window.location.assign(@js(route('dues.payment.create', $due))); return; } openDuePaymentModal({{ $due->id }}, {{ $due->remaining_amount }}, '{{ addslashes($due->description ?: 'Aidat') }}', '{{ addslashes($due->account?->name ?: '-') }}', '{{ $due->unit?->unit_no ? str_pad($due->unit->unit_no, 2, '0', STR_PAD_LEFT) : '-' }}')"
                                                class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                            Tahsil Et
                                        </button>

                                    </td>

                                </tr>

                            @endforeach

                            {{-- İçe Aktarılan Borçlar (toggle ile gösterilir) --}}

                            @foreach ($importedDues as $due)

                                <tr class="imported-due-row hidden bg-blue-50/40 cursor-pointer hover:bg-blue-100/40" data-href="{{ route('dues.show', $due) }}">

                                    <td class="px-5 py-4">

                                        <input type="checkbox" class="due-checkbox due-checkbox-desktop rounded"

                                               @include('accounts._open-due-selection-data')>

                                    </td>

                                    <td class="px-5 py-4">@include('accounts._open-due-dates')</td>

                                    <td class="px-5 py-4 text-slate-700">

                                        {{ $due->description ?: 'Aidat' }}

                                        <span class="ml-1 inline-block rounded-md bg-blue-100 px-1.5 py-0.5 text-xs font-medium text-blue-700">İçe Aktarma</span>

                                    </td>

                                    <td class="px-5 py-4 text-right text-slate-900 font-semibold">

                                        @include('accounts._open-due-balance')

                                    </td>

                                    <td class="px-5 py-4 text-right text-amber-600">

                                        @php

                                            $statusLabel = match($due->status) {

                                                'paid'    => 'Ödendi',

                                                'partial' => 'Kısmi Ödendi',

                                                'overdue' => 'Gecikmiş',

                                                default   => 'Bekliyor',

                                            };

                                        @endphp

                                        {{ $statusLabel }}

                                    </td>

                                    <td class="px-5 py-4 text-right">

                                        <button type="button" id="open-due-payment-{{ $due->id }}"
                                                onclick="if (@json((bool) $due->late_compensation_applies)) { window.location.assign(@js(route('dues.payment.create', $due))); return; } openDuePaymentModal({{ $due->id }}, {{ $due->remaining_amount }}, '{{ addslashes($due->description ?: 'Aidat') }}', '{{ addslashes($due->account?->name ?: '-') }}', '{{ $due->unit?->unit_no ? str_pad($due->unit->unit_no, 2, '0', STR_PAD_LEFT) : '-' }}')"
                                                class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                            Tahsil Et
                                        </button>

                                    </td>

                                </tr>

                            @endforeach

                        </tbody>

                    </table>

                    {{-- Mobil: Açık Borçlar Kartları --}}
                    <div class="md:hidden divide-y divide-slate-100 rounded-2xl border border-slate-200">
                        @foreach ($account->dues as $due)
                            @php
                                $statusLabel = match($due->status) {
                                    'paid'    => 'Ödendi',
                                    'partial' => 'Kısmi Ödendi',
                                    'overdue' => 'Gecikmiş',
                                    default   => 'Bekliyor',
                                };
                            @endphp
                            <div class="flex items-center justify-between gap-3 px-4 py-3 cursor-pointer hover:bg-slate-50"
                                 onclick="window.location.href='{{ route('dues.show', $due) }}'">
                                <div class="flex items-center gap-3 min-w-0 flex-1">
                                    <input type="checkbox" class="due-checkbox due-checkbox-mobile rounded shrink-0"
                                           @include('accounts._open-due-selection-data')
                                           onclick="event.stopPropagation()">
                                    <div class="min-w-0">
                                        @include('accounts._open-due-dates')
                                        <div class="text-sm text-slate-700 truncate">
                                            {{ \Illuminate\Support\Str::limit($due->description ?: 'Aidat', 30) }}
                                        </div>
                                    </div>
                                </div>
                                <div class="shrink-0 text-right text-sm">
                                    @include('accounts._open-due-balance')
                                    <div class="text-xs {{ $due->status === 'partial' ? 'text-amber-500' : 'text-amber-600' }}">{{ $statusLabel }}</div>
                                </div>
                            </div>
                        @endforeach

                        @foreach ($importedDues as $due)
                            @php
                                $statusLabel = match($due->status) {
                                    'paid'    => 'Ödendi',
                                    'partial' => 'Kısmi Ödendi',
                                    'overdue' => 'Gecikmiş',
                                    default   => 'Bekliyor',
                                };
                            @endphp
                            <div class="imported-due-row-mobile hidden flex items-center justify-between gap-3 px-4 py-3 cursor-pointer hover:bg-blue-100/40 bg-blue-50/40"
                                 onclick="window.location.href='{{ route('dues.show', $due) }}'">
                                <div class="flex items-center gap-3 min-w-0 flex-1">
                                    <input type="checkbox" class="due-checkbox due-checkbox-mobile rounded shrink-0"
                                           @include('accounts._open-due-selection-data')
                                           onclick="event.stopPropagation()">
                                    <div class="min-w-0">
                                        @include('accounts._open-due-dates')
                                        <div class="text-sm text-slate-700 truncate">
                                            {{ \Illuminate\Support\Str::limit($due->description ?: 'Aidat', 30) }}
                                            <span class="ml-1 inline-block rounded-md bg-blue-100 px-1.5 py-0.5 text-xs font-medium text-blue-700">İçe Aktarma</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="shrink-0 text-right text-sm">
                                    @include('accounts._open-due-balance')
                                    <div class="text-xs text-amber-600">{{ $statusLabel }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                </div>

            @endif

        </div>



        {{-- Bulk Pay Modal --}}

        <div id="bulk-pay-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center">

            <div class="bg-white rounded-2xl p-6 w-full max-w-md mx-4 max-h-[90vh] overflow-y-auto shadow-xl">

                <h3 class="text-lg font-semibold text-slate-900 mb-1">Seçili Borçları Tahsil Et</h3>

                <p class="text-sm text-slate-500 mb-4">Toplam: <span id="modal-total" class="font-bold text-slate-900">0,00 TL</span></p>



                <form id="bulk-pay-form" method="POST" action="{{ route('accounts.dues.bulk-pay', $account) }}">

                    @csrf

                    <div id="bulk-due-ids"></div>
                    <input type="hidden" id="bulk-expected-amount" name="expected_amount" disabled>



                    <div class="space-y-4">

                        <div>

                            <label class="block text-xs font-medium text-slate-600 mb-1.5">Kasa</label>

                            <select name="cash_box_id" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">

                                <option value="">Kasa seçin</option>

                                @foreach ($cashBoxes as $cashBox)

                                    <option value="{{ $cashBox->id }}">{{ $cashBox->name }}</option>

                                @endforeach

                            </select>

                        </div>

                        <div>

                            <label class="block text-xs font-medium text-slate-600 mb-1.5">Ödeme Tarihi</label>

                            <input type="date" id="bulk-payment-date" name="payment_date" required value="{{ now()->toDateString() }}"

                                   class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">

                        </div>

                        <div>

                            <label class="block text-xs font-medium text-slate-600 mb-1.5">Açıklama <span class="text-slate-400">(opsiyonel)</span></label>

                            <input type="text" name="description" id="bulk-description" placeholder="Toplu Borç Tahsilatı"

                                   class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-slate-950 focus:outline-none">

                        </div>

                    </div>



                    @if (\App\Services\DiscountedDueSettlement::available())
                        @include('payments._discounted-bulk-settlement')
                    @endif

                    <div class="flex gap-3 mt-5">

                        <button id="bulk-normal-submit" type="submit" class="flex-1 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">

                            Tahsil Et

                        </button>

                        <button type="button" onclick="closeBulkPayModal()"

                                class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm text-slate-600 hover:bg-slate-50">

                            İptal

                        </button>

                    </div>

                </form>

            </div>

        </div>

        @include('dues._payment_modal', ['cashBoxes' => $cashBoxes])

    @endif



    @if (!in_array($account->type, [App\Models\Account::TYPE_SUPPLIER]) && ($account->payments->isNotEmpty() || $importedPayments->isNotEmpty()))

        <div class="rounded-2xl bg-white p-4 md:p-6 shadow-sm mb-6">

            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">

                <div class="flex items-center gap-3">

                    <h2 class="text-lg font-semibold text-slate-950">Açık Tahsilatlar</h2>

                    @if ($importedPayments->isNotEmpty())

                        <label class="flex items-center gap-1.5 cursor-pointer text-xs text-slate-500 select-none">

                            <input type="checkbox" id="show-imported-payments" class="rounded">

                            İçe Aktarılanları Göster ({{ $importedPayments->count() }})

                        </label>

                    @endif

                </div>

                <form id="multi-allocate-form" method="POST" action="{{ route('accounts.payments.multi-allocate', $account) }}">

                    @csrf

                    <input type="hidden" name="payment_ids" id="multi-allocate-payment-ids">

                    <button type="submit" id="multi-allocate-btn"
                        class="rounded-xl px-4 py-2 text-sm font-semibold transition-colors bg-slate-200 text-slate-400 cursor-not-allowed w-full md:w-auto" disabled>

                        Seçilenleri Aidata Bağla &mdash; <span id="selected-payment-count">0</span> tahsilat / <span id="selected-payment-total">0,00</span> TL

                    </button>

                </form>

            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200">

                <table class="hidden md:table min-w-full divide-y divide-slate-200 text-sm">

                    <thead class="bg-slate-50 text-left text-slate-500">

                        <tr>

                            <th class="px-4 py-3"><input type="checkbox" id="select-all-payments" class="rounded"></th>

                            <th class="px-5 py-3">Tarih</th>

                            <th class="px-5 py-3">Açıklama</th>

                            <th class="px-5 py-3 text-right">Dağıtılabilir Bakiye</th>

                            <th class="px-5 py-3 text-right">İşlem</th>

                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-100">

                        @foreach ($account->payments as $payment)

                            <tr class="payment-row" data-imported="0">

                                <td class="px-4 py-4">

                                    <input type="checkbox" class="payment-checkbox payment-checkbox-desktop rounded"

                                        data-payment-id="{{ $payment->id }}"

                                        data-amount="{{ $payment->unallocated_amount }}">

                                </td>

                                <td class="px-5 py-4 text-slate-700">{{ $payment->payment_date?->format('d.m.Y') ?? '-' }}</td>

                                <td class="px-5 py-4 text-slate-700">{{ $payment->description ?: 'Ödeme' }}</td>

                                <td class="px-5 py-4 text-right font-semibold text-slate-900">{{ number_format($payment->unallocated_amount, 2, ',', '.') }} TL</td>

                                <td class="px-5 py-4 text-right space-x-2">

                                    <a href="{{ route('payments.show', $payment) }}" class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Detay</a>

                                    <a href="{{ route('payments.allocations.create', $payment) }}" class="rounded-xl bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Aidata Bağla</a>

                                </td>

                            </tr>

                        @endforeach

                        @foreach ($importedPayments as $payment)

                            <tr class="payment-row imported-payment-row hidden bg-blue-50/40" data-imported="1">

                                <td class="px-4 py-4">

                                    <input type="checkbox" class="payment-checkbox payment-checkbox-desktop rounded"

                                        data-payment-id="{{ $payment->id }}"

                                        data-amount="{{ $payment->unallocated_amount }}">

                                </td>

                                <td class="px-5 py-4 text-slate-700">{{ $payment->payment_date?->format('d.m.Y') ?? '-' }}</td>

                                <td class="px-5 py-4 text-slate-700">

                                    {{ $payment->description ?: 'Ödeme' }}

                                    <span class="ml-1 inline-block rounded-md bg-blue-100 px-1.5 py-0.5 text-xs font-medium text-blue-700">İçe Aktarma</span>

                                </td>

                                <td class="px-5 py-4 text-right font-semibold text-slate-900">{{ number_format($payment->unallocated_amount, 2, ',', '.') }} TL</td>

                                <td class="px-5 py-4 text-right space-x-2">

                                    <a href="{{ route('payments.show', $payment) }}" class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Detay</a>

                                    <a href="{{ route('payments.allocations.create', $payment) }}" class="rounded-xl bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Aidata Bağla</a>

                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

                {{-- Mobil: Açık Tahsilatlar Kartları --}}
                <div class="md:hidden divide-y divide-slate-100 rounded-2xl border border-slate-200">
                    @foreach ($account->payments as $payment)
                        <div class="flex items-center justify-between gap-3 px-4 py-3 cursor-pointer hover:bg-slate-50"
                             onclick="window.location.href='{{ route('payments.show', $payment) }}'">
                            <div class="flex items-center gap-3 min-w-0 flex-1">
                                <input type="checkbox" class="payment-checkbox payment-checkbox-mobile rounded shrink-0"
                                       data-payment-id="{{ $payment->id }}"
                                       data-amount="{{ $payment->unallocated_amount }}"
                                       onclick="event.stopPropagation()">
                                <div class="min-w-0">
                                    <div class="text-xs text-slate-500">{{ $payment->payment_date?->format('d.m.Y') ?? '-' }}</div>
                                    <div class="text-sm text-slate-700 truncate">
                                        {{ \Illuminate\Support\Str::limit($payment->description ?: 'Ödeme', 30) }}
                                    </div>
                                </div>
                            </div>
                            <div class="shrink-0 text-right text-sm">
                                <div class="font-semibold text-slate-900">{{ number_format($payment->unallocated_amount, 2, ',', '.') }} TL</div>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($importedPayments as $payment)
                        <div class="imported-payment-row-mobile hidden flex items-center justify-between gap-3 px-4 py-3 cursor-pointer hover:bg-blue-100/40 bg-blue-50/40"
                             onclick="window.location.href='{{ route('payments.show', $payment) }}'">
                            <div class="flex items-center gap-3 min-w-0 flex-1">
                                <input type="checkbox" class="payment-checkbox payment-checkbox-mobile rounded shrink-0"
                                       data-payment-id="{{ $payment->id }}"
                                       data-amount="{{ $payment->unallocated_amount }}"
                                       onclick="event.stopPropagation()">
                                <div class="min-w-0">
                                    <div class="text-xs text-slate-500">{{ $payment->payment_date?->format('d.m.Y') ?? '-' }}</div>
                                    <div class="text-sm text-slate-700 truncate">
                                        {{ \Illuminate\Support\Str::limit($payment->description ?: 'Ödeme', 30) }}
                                        <span class="ml-1 inline-block rounded-md bg-blue-100 px-1.5 py-0.5 text-xs font-medium text-blue-700">İçe Aktarma</span>
                                    </div>
                                </div>
                            </div>
                            <div class="shrink-0 text-right text-sm">
                                <div class="font-semibold text-slate-900">{{ number_format($payment->unallocated_amount, 2, ',', '.') }} TL</div>
                            </div>
                        </div>
                    @endforeach
                </div>

            </div>

        </div>

    @endif





    @if ($account->type === App\Models\Account::TYPE_SUPPLIER && $account->expenses->isNotEmpty())

        <div class="rounded-2xl bg-white p-4 md:p-6 shadow-sm mb-6">

            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">

                <h2 class="text-lg font-semibold text-slate-950">Açık Giderler</h2>

                <div class="flex items-center gap-3 w-full md:w-auto">

                    <input type="hidden" id="multi-expense-pay-ids">
                    <button type="button" id="multi-expense-pay-btn"
                        onclick="openMultiExpensePayFromSelection({{ $account->id }})"
                        class="rounded-xl px-4 py-2 text-sm font-semibold transition-colors bg-slate-200 text-slate-400 cursor-not-allowed w-full md:w-auto" disabled>
                        Seçilenleri Öde &mdash; <span id="selected-expense-count">0</span> gider / <span id="selected-expense-total">0,00</span> TL
                    </button>

                </div>

            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200">

                <table class="block md:table min-w-full divide-y divide-slate-200 text-sm">

                    <thead class="hidden md:table-header-group bg-slate-50 text-left text-slate-500">

                        <tr>

                            <th class="px-4 py-3"><input type="checkbox" id="select-all-expenses" class="rounded"></th>

                            <th class="px-5 py-3">Tarih</th>

                            <th class="px-5 py-3">Açıklama</th>

                            <th class="px-5 py-3 text-right">Tutar</th>

                            <th class="px-5 py-3 text-right">Durum</th>

                            <th class="px-5 py-3 text-right">İşlem</th>

                        </tr>

                    </thead>

                    <tbody class="block md:table-row-group divide-y divide-slate-100">

                        @foreach ($account->expenses as $expense)

                            <tr class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 px-4 py-3 md:table-row md:p-0 cursor-pointer hover:bg-slate-50" data-href="{{ route('expenses.show', $expense) }}">

                                <td class="col-start-1 row-start-1 row-span-2 md:px-4 md:py-4">
                                    <input type="checkbox" class="expense-checkbox rounded"
                                        data-expense-id="{{ $expense->id }}"
                                        data-amount="{{ $expense->amount }}">
                                </td>

                                <td class="col-start-2 row-start-1 text-xs text-slate-500 md:px-5 md:py-4 md:text-sm md:text-slate-700">{{ $expense->expense_date?->format('d.m.Y') ?? '-' }}</td>

                                <td class="col-start-2 row-start-2 min-w-0 break-words text-sm text-slate-700 md:px-5 md:py-4">{{ $expense->description ?: $expense->category }}</td>

                                <td class="col-start-3 row-start-1 row-span-2 text-right text-sm font-semibold text-slate-900 tabular-nums whitespace-nowrap md:px-5 md:py-4">
                                    {{ number_format($expense->amount, 2, ',', '.') }} TL
                                    <div class="md:hidden mt-0.5 text-xs font-normal {{ $expense->payment_status === 'partial' ? 'text-amber-500' : 'text-amber-600' }}">{{ $expense->payment_status_label }}</div>
                                </td>

                                <td class="hidden md:table-cell px-5 py-4 text-right {{ $expense->payment_status === 'partial' ? 'text-amber-500' : 'text-amber-600' }}">
                                    {{ $expense->payment_status_label }}
                                </td>

                                <td class="hidden md:table-cell px-5 py-4 text-right">

                                    <button type="button"
                                            onclick="openExpensePaymentModal({{ $expense->id }}, {{ $expense->amount }}, '{{ addslashes($expense->description ?: $expense->category) }}', '{{ addslashes($expense->category ?: '-') }}', '{{ addslashes($expense->account?->name ?: '-') }}')"
                                            class="rounded-xl bg-slate-950 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800">
                                        Ödeme Yap
                                    </button>

                                </td>

                            </tr>

                        @endforeach


                    </tbody>

                </table>

            </div>

        </div>

        @include('expenses._payment_modal', ['cashBoxes' => $cashBoxes])

    @endif



    @if ($account->type === App\Models\Account::TYPE_SUPPLIER && ($account->payments->isNotEmpty() || $importedPayments->isNotEmpty()))

        <div class="rounded-2xl bg-white p-4 md:p-6 shadow-sm mb-6">

            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">

                <div class="flex flex-wrap items-center gap-3">

                    <h2 class="text-lg font-semibold text-slate-950">Açık Ödemeler</h2>

                    @if ($importedPayments->isNotEmpty())

                        <label class="flex items-center gap-1.5 cursor-pointer text-xs text-slate-500 select-none">

                            <input type="checkbox" id="show-imported-supplier-payments" class="rounded">

                            İçe Aktarılanları Göster ({{ $importedPayments->count() }})

                        </label>

                    @endif

                </div>

                <form id="multi-supplier-allocate-form" method="POST" action="{{ route('accounts.payments.multi-supplier-allocate', $account) }}">

                    @csrf

                    <input type="hidden" name="payment_ids" id="multi-supplier-allocate-payment-ids">

                    <button type="submit" id="multi-supplier-allocate-btn"
                        class="rounded-xl px-4 py-2 text-sm font-semibold transition-colors bg-slate-200 text-slate-400 cursor-not-allowed w-full md:w-auto" disabled>

                        Seçilenleri Gidere Bağla &mdash; <span id="selected-supplier-payment-count">0</span> ödeme / <span id="selected-supplier-payment-total">0,00</span> TL

                    </button>

                </form>

            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200">

                <table class="block md:table min-w-full divide-y divide-slate-200 text-sm">

                    <thead class="hidden md:table-header-group bg-slate-50 text-left text-slate-500">

                        <tr>

                            <th class="px-4 py-3"><input type="checkbox" id="select-all-supplier-payments" class="rounded"></th>

                            <th class="px-5 py-3">Tarih</th>

                            <th class="px-5 py-3">Açıklama</th>

                            <th class="px-5 py-3 text-right">Dağıtılabilir Bakiye</th>

                            <th class="px-5 py-3 text-right">İşlem</th>

                        </tr>

                    </thead>

                    <tbody class="block md:table-row-group divide-y divide-slate-100">

                        @foreach ($account->payments as $payment)

                            <tr class="supplier-payment-row grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 px-4 py-3 md:table-row md:p-0" data-imported="0">

                                <td class="col-start-1 row-start-1 row-span-2 md:px-4 md:py-4">

                                    <input type="checkbox" class="supplier-payment-checkbox rounded"

                                        data-payment-id="{{ $payment->id }}"

                                        data-amount="{{ $payment->unallocated_amount }}">

                                </td>

                                <td class="col-start-2 row-start-1 text-xs text-slate-500 md:px-5 md:py-4 md:text-sm md:text-slate-700">{{ $payment->payment_date?->format('d.m.Y') ?? '-' }}</td>

                                <td class="col-start-2 row-start-2 min-w-0 break-words text-sm text-slate-700 md:px-5 md:py-4">{{ $payment->description ?: 'Ödeme' }}</td>

                                <td class="col-start-3 row-start-1 row-span-2 text-right text-sm font-semibold text-slate-900 tabular-nums whitespace-nowrap md:px-5 md:py-4">{{ number_format($payment->unallocated_amount, 2, ',', '.') }} TL</td>

                                <td class="col-start-2 col-span-2 row-start-3 pt-3 text-right space-x-2 md:px-5 md:py-4">

                                    <a href="{{ route('payments.show', $payment) }}" class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Detay</a>

                                    <a href="{{ route('payments.supplier-allocations.create', $payment) }}" class="rounded-xl bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Gidere Bağla</a>

                                </td>

                            </tr>

                        @endforeach

                        @foreach ($importedPayments as $payment)

                            <tr class="supplier-payment-row imported-supplier-payment-row hidden grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 px-4 py-3 md:[&:not(.hidden)]:table-row md:p-0 bg-blue-50/40" data-imported="1">

                                <td class="col-start-1 row-start-1 row-span-2 md:px-4 md:py-4">

                                    <input type="checkbox" class="supplier-payment-checkbox rounded"

                                        data-payment-id="{{ $payment->id }}"

                                        data-amount="{{ $payment->unallocated_amount }}">

                                </td>

                                <td class="col-start-2 row-start-1 text-xs text-slate-500 md:px-5 md:py-4 md:text-sm md:text-slate-700">{{ $payment->payment_date?->format('d.m.Y') ?? '-' }}</td>

                                <td class="col-start-2 row-start-2 min-w-0 break-words text-sm text-slate-700 md:px-5 md:py-4">

                                    {{ $payment->description ?: 'Ödeme' }}

                                    <span class="ml-1 inline-block rounded-md bg-blue-100 px-1.5 py-0.5 text-xs font-medium text-blue-700">İçe Aktarma</span>

                                </td>

                                <td class="col-start-3 row-start-1 row-span-2 text-right text-sm font-semibold text-slate-900 tabular-nums whitespace-nowrap md:px-5 md:py-4">{{ number_format($payment->unallocated_amount, 2, ',', '.') }} TL</td>

                                <td class="col-start-2 col-span-2 row-start-3 pt-3 text-right space-x-2 md:px-5 md:py-4">

                                    <a href="{{ route('payments.show', $payment) }}" class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Detay</a>

                                    <a href="{{ route('payments.supplier-allocations.create', $payment) }}" class="rounded-xl bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Gidere Bağla</a>

                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

        </div>

    @endif



    <script>

        // Checkbox & bulk pay

        (function(){

            const selectAll = document.getElementById('select-all-dues');

            const bulkBtn   = document.getElementById('bulk-pay-btn');

            const countEl   = document.getElementById('selected-count');



            if (!selectAll) return;



            const totalEl = document.getElementById('selected-total');



            const isDesktop = () => window.innerWidth >= 768;

            const dueCheckboxSelector = () => isDesktop() ? '.due-checkbox-desktop' : '.due-checkbox-mobile';

            function visibleDueChecked() {
                return document.querySelectorAll(dueCheckboxSelector() + ':checked');
            }

            function syncDueCheckboxes(source) {
                const dueId = source.dataset.dueId;
                document.querySelectorAll('.due-checkbox[data-due-id="' + dueId + '"]').forEach(cb => {
                    if (cb !== source) cb.checked = source.checked;
                });
            }

            const updateBtn = () => {

                const checked = visibleDueChecked();

                let total = 0;

                checked.forEach(cb => total += parseFloat(cb.dataset.amount));

                countEl.textContent = checked.length;

                totalEl.textContent = total.toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2});

                if (checked.length > 0) {

                    bulkBtn.disabled = false;

                    bulkBtn.classList.remove('bg-slate-200', 'text-slate-400', 'cursor-not-allowed');

                    bulkBtn.classList.add('bg-emerald-600', 'text-white', 'hover:bg-emerald-700', 'cursor-pointer');

                } else {

                    bulkBtn.disabled = true;

                    bulkBtn.classList.remove('bg-emerald-600', 'text-white', 'hover:bg-emerald-700', 'cursor-pointer');

                    bulkBtn.classList.add('bg-slate-200', 'text-slate-400', 'cursor-not-allowed');

                }

            };



            selectAll.addEventListener('change', function() {

                document.querySelectorAll('.due-checkbox').forEach(cb => cb.checked = this.checked);

                updateBtn();

            });



            document.querySelectorAll('.due-checkbox').forEach(cb => {

                cb.addEventListener('change', function() {

                    syncDueCheckboxes(this);

                    const allDesktop = document.querySelectorAll('.due-checkbox-desktop');

                    selectAll.checked = Array.from(allDesktop).every(c => c.checked);

                    selectAll.indeterminate = !selectAll.checked && Array.from(allDesktop).some(c => c.checked);

                    updateBtn();

                });

            });

            window.addEventListener('resize', updateBtn);
        })();



        const bulkMonthNames = ['Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];

        const formatBulkDescription = (dateString) => {
            if (!dateString) return '';
            const [year, month] = dateString.split('-');
            if (!year || !month) return '';
            return `${year} ${bulkMonthNames[parseInt(month, 10) - 1]} Toplu Borç Tahsilatı`;
        };

        const bulkPaymentDate = document.getElementById('bulk-payment-date');
        const bulkDescription = document.getElementById('bulk-description');
        let lastBulkSuggestion = formatBulkDescription(bulkPaymentDate?.value);
        const updateBulkDescription = () => {
            if (!bulkPaymentDate || !bulkDescription) return;
            const current = bulkDescription.value.trim();
            if (!current || current === lastBulkSuggestion) {
                lastBulkSuggestion = formatBulkDescription(bulkPaymentDate.value);
                bulkDescription.value = lastBulkSuggestion;
            }
        };

        let bulkQuoteVersion = 0;
        let bulkRequiresQuote = false;
        const refreshBulkDueQuote = async () => {
            const form = document.getElementById('bulk-pay-form');
            if (!bulkRequiresQuote) return;
            form.dispatchEvent(new CustomEvent('bulk-discount-availability', {detail: null}));
            const version = ++bulkQuoteVersion;
            const submit = form.querySelector('[type="submit"]');
            const date = document.getElementById('bulk-payment-date').value;
            const expected = document.getElementById('bulk-expected-amount');
            const display = document.getElementById('modal-total');
            submit.disabled = true;
            expected.disabled = true;
            if (!date) return;
            const ids = Array.from(form.querySelectorAll('input[name="due_ids[]"]'), input => Number(input.value));
            const url = new URL(@json(route('payments.preview-allocations')), location.origin);
            url.searchParams.set('account_id', @json($account->id));
            url.searchParams.set('amount', '0.01');
            url.searchParams.set('payment_date', date);
            try {
                const response = await fetch(url, {headers: {'Accept': 'application/json'}});
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (version !== bulkQuoteVersion) return;
                const selected = data.dues.filter(due => ids.includes(due.id));
                if (selected.length !== ids.length) throw new Error();
                const totalCents = selected.reduce((sum, due) => sum + Math.round(due.remaining_amount * 100), 0);
                const compensation = selected.reduce((sum, due) => sum + Math.round((due.remaining_compensation ?? 0) * 100), 0);
                const total = totalCents / 100;
                display.textContent = total.toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' TL';
                expected.value = total.toFixed(2);
                expected.disabled = false;
                submit.disabled = total <= 0;
                form.dispatchEvent(new CustomEvent('bulk-discount-availability', {
                    detail: {principal: totalCents - compensation, compensation},
                }));
            } catch {
                if (version === bulkQuoteVersion) display.textContent = 'Toplam tutar hesaplanamadı.';
            }
        };

        bulkPaymentDate?.addEventListener('change', function() {
            updateBulkDescription();
            refreshBulkDueQuote();
        });



        function openBulkPayModal() {

            const checked = document.querySelectorAll(window.innerWidth >= 768 ? '.due-checkbox-desktop:checked' : '.due-checkbox-mobile:checked');

            if (!checked.length) return;

            if (checked.length === 1) {
                document.getElementById('open-due-payment-' + checked[0].dataset.dueId).click();
                return;
            }

            let total = 0;

            const container = document.getElementById('bulk-due-ids');

            container.innerHTML = '';

            checked.forEach(cb => {

                total += parseFloat(cb.dataset.amount);

                const inp = document.createElement('input');

                inp.type = 'hidden';

                inp.name = 'due_ids[]';

                inp.value = cb.dataset.dueId;

                container.appendChild(inp);

            });



            updateBulkDescription();

            document.getElementById('modal-total').textContent =

                total.toLocaleString('tr-TR', {minimumFractionDigits: 2}) + ' TL';

            document.getElementById('bulk-pay-modal').classList.remove('hidden');
            bulkRequiresQuote = Array.from(checked).some(input => input.dataset.lateCompensation === '1');
            const form = document.getElementById('bulk-pay-form');
            form.dispatchEvent(new CustomEvent('bulk-discount-availability', {detail: false}));
            form.querySelector('[type="submit"]').disabled = false;
            document.getElementById('bulk-expected-amount').disabled = true;
            refreshBulkDueQuote();

        }



        function closeBulkPayModal() {

            ++bulkQuoteVersion;
            document.getElementById('bulk-pay-modal').classList.add('hidden');

        }



        document.getElementById('bulk-pay-modal')?.addEventListener('click', function(e) {

            if (e.target === this) closeBulkPayModal();

        });



        // İçe Aktarma toggle — DOMContentLoaded ile bağla (ödemeler bölümü bu script'ten sonra render edilir)

        document.addEventListener('DOMContentLoaded', function() {

            document.querySelectorAll('tr[data-href]').forEach(function(row) {

                row.addEventListener('click', function(e) {

                    if (e.target.closest('td:first-child') || e.target.closest('td:last-child')) return;

                    window.location.href = row.dataset.href;

                });

            });



            document.getElementById('show-imported-dues')?.addEventListener('change', function() {

                document.querySelectorAll('.imported-due-row, .imported-due-row-mobile').forEach(r => r.classList.toggle('hidden', !this.checked));

            });



            document.getElementById('show-imported-payments')?.addEventListener('change', function() {

                document.querySelectorAll('.imported-payment-row, .imported-payment-row-mobile').forEach(r => r.classList.toggle('hidden', !this.checked));

            });



            document.getElementById('show-imported-supplier-payments')?.addEventListener('change', function() {

                document.querySelectorAll('.imported-supplier-payment-row').forEach(r => r.classList.toggle('hidden', !this.checked));

            });


        });



        // Tedarikçi ödeme checkbox & toplu tahsis

        (function(){

            const selectAllPay = document.getElementById('select-all-supplier-payments');

            const multiBtn     = document.getElementById('multi-supplier-allocate-btn');

            const countEl      = document.getElementById('selected-supplier-payment-count');

            const totalEl      = document.getElementById('selected-supplier-payment-total');

            const idsInput     = document.getElementById('multi-supplier-allocate-payment-ids');



            if (!selectAllPay) return;



            const updateBtn = () => {

                const checked = document.querySelectorAll('.supplier-payment-checkbox:checked');

                let total = 0, ids = [];

                checked.forEach(cb => { total += parseFloat(cb.dataset.amount); ids.push(cb.dataset.paymentId); });

                countEl.textContent = checked.length;

                totalEl.textContent = total.toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2});

                idsInput.value = ids.join(',');

                if (checked.length > 0) {

                    multiBtn.disabled = false;

                    multiBtn.classList.remove('bg-slate-200', 'text-slate-400', 'cursor-not-allowed');

                    multiBtn.classList.add('bg-slate-950', 'text-white', 'hover:bg-slate-800', 'cursor-pointer');

                } else {

                    multiBtn.disabled = true;

                    multiBtn.classList.remove('bg-slate-950', 'text-white', 'hover:bg-slate-800', 'cursor-pointer');

                    multiBtn.classList.add('bg-slate-200', 'text-slate-400', 'cursor-not-allowed');

                    idsInput.value = '';

                }

            };



            selectAllPay.addEventListener('change', function() {

                document.querySelectorAll('.supplier-payment-checkbox').forEach(cb => cb.checked = this.checked);

                updateBtn();

            });



            document.querySelectorAll('.supplier-payment-checkbox').forEach(cb => {

                cb.addEventListener('change', function() {

                    const all = document.querySelectorAll('.supplier-payment-checkbox');

                    selectAllPay.checked = Array.from(all).every(c => c.checked);

                    selectAllPay.indeterminate = !selectAllPay.checked && Array.from(all).some(c => c.checked);

                    updateBtn();

                });

            });

        })();



        // Kiracı/Kat maliki ödeme checkbox & toplu tahsis

        (function(){

            const selectAllPay = document.getElementById('select-all-payments');

            const multiBtn     = document.getElementById('multi-allocate-btn');

            const countEl      = document.getElementById('selected-payment-count');

            const totalEl      = document.getElementById('selected-payment-total');

            const idsInput     = document.getElementById('multi-allocate-payment-ids');



            if (!selectAllPay) return;



            const isDesktopPaymentView = () => window.innerWidth >= 768;

            const paymentCheckboxSelector = () => isDesktopPaymentView() ? '.payment-checkbox-desktop' : '.payment-checkbox-mobile';

            const visiblePaymentCheckboxes = () => document.querySelectorAll(paymentCheckboxSelector());

            const visibleCheckedPayments = () => document.querySelectorAll(paymentCheckboxSelector() + ':checked');

            function syncPaymentCheckboxes(source) {

                const paymentId = source.dataset.paymentId;

                document.querySelectorAll('.payment-checkbox[data-payment-id="' + paymentId + '"]').forEach(cb => {

                    if (cb !== source) cb.checked = source.checked;

                });

            }

            const updatePayBtn = () => {

                const checked = visibleCheckedPayments();

                let total = 0, ids = [];

                checked.forEach(cb => { total += parseFloat(cb.dataset.amount); ids.push(cb.dataset.paymentId); });

                countEl.textContent = checked.length;

                totalEl.textContent = total.toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2});

                idsInput.value = ids.join(',');

                if (checked.length > 0) {

                    multiBtn.disabled = false;

                    multiBtn.classList.remove('bg-slate-200', 'text-slate-400', 'cursor-not-allowed');

                    multiBtn.classList.add('bg-slate-950', 'text-white', 'hover:bg-slate-800', 'cursor-pointer');

                } else {

                    multiBtn.disabled = true;

                    multiBtn.classList.remove('bg-slate-950', 'text-white', 'hover:bg-slate-800', 'cursor-pointer');

                    multiBtn.classList.add('bg-slate-200', 'text-slate-400', 'cursor-not-allowed');

                    idsInput.value = '';

                }

            };



            selectAllPay.addEventListener('change', function() {

                document.querySelectorAll('.payment-checkbox').forEach(cb => cb.checked = this.checked);

                updatePayBtn();

            });



            document.querySelectorAll('.payment-checkbox').forEach(cb => {

                cb.addEventListener('change', function() {

                    syncPaymentCheckboxes(this);

                    const all = visiblePaymentCheckboxes();

                    selectAllPay.checked = all.length > 0 && Array.from(all).every(c => c.checked);

                    selectAllPay.indeterminate = !selectAllPay.checked && Array.from(all).some(c => c.checked);

                    updatePayBtn();

                });

            });

            window.addEventListener('resize', function() {

                const all = visiblePaymentCheckboxes();

                selectAllPay.checked = all.length > 0 && Array.from(all).every(c => c.checked);

                selectAllPay.indeterminate = !selectAllPay.checked && Array.from(all).some(c => c.checked);

                updatePayBtn();

            });

        })();



        // Tedarikçi gider checkbox & toplu ödeme

        (function(){

            const selectAll = document.getElementById('select-all-expenses');
            const multiBtn  = document.getElementById('multi-expense-pay-btn');
            const countEl   = document.getElementById('selected-expense-count');
            const totalEl   = document.getElementById('selected-expense-total');
            const idsInput  = document.getElementById('multi-expense-pay-ids');

            if (!selectAll) return;

            const updateBtn = () => {
                const checked = document.querySelectorAll('.expense-checkbox:checked');
                let total = 0, ids = [];
                checked.forEach(cb => { total += parseFloat(cb.dataset.amount); ids.push(cb.dataset.expenseId); });
                countEl.textContent = checked.length;
                totalEl.textContent = total.toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                idsInput.value = ids.join(',');
                if (checked.length > 0) {
                    multiBtn.disabled = false;
                    multiBtn.classList.remove('bg-slate-200', 'text-slate-400', 'cursor-not-allowed');
                    multiBtn.classList.add('bg-slate-950', 'text-white', 'hover:bg-slate-800', 'cursor-pointer');
                } else {
                    multiBtn.disabled = true;
                    multiBtn.classList.remove('bg-slate-950', 'text-white', 'hover:bg-slate-800', 'cursor-pointer');
                    multiBtn.classList.add('bg-slate-200', 'text-slate-400', 'cursor-not-allowed');
                    idsInput.value = '';
                }
            };

            selectAll.addEventListener('change', function() {
                document.querySelectorAll('.expense-checkbox').forEach(cb => cb.checked = this.checked);
                updateBtn();
            });

            document.querySelectorAll('.expense-checkbox').forEach(cb => {
                cb.addEventListener('change', function() {
                    const all = document.querySelectorAll('.expense-checkbox');
                    selectAll.checked = Array.from(all).every(c => c.checked);
                    selectAll.indeterminate = !selectAll.checked && Array.from(all).some(c => c.checked);
                    updateBtn();
                });
            });

        })();



        (function(){

            function toggleAlloc(e){

                const target = e.currentTarget.getAttribute('data-toggle-alloc');

                if(!target) return;

                const rows = document.querySelectorAll('[data-parent="'+target+'"]');

                rows.forEach(r => r.classList.toggle('hidden'));

                // toggle button text

                const open = Array.from(rows).some(r => !r.classList.contains('hidden'));

                e.currentTarget.textContent = open ? 'Tahsisleri Gizle' : 'Tahsisleri Göster';

            }



            document.addEventListener('click', function(e){

                const btn = e.target.closest('[data-toggle-alloc]');

                if(btn) toggleAlloc({currentTarget: btn});

            });

        })();

        // Tekli aidat tahsilatı popup
        function openDuePaymentModal(dueId, amount, description, accountName, unitNo) {
            const modal = document.getElementById('due-payment-modal');
            const form = document.getElementById('due-payment-form');
            if (!modal || !form) return;

            form.action = (form.dataset.baseUrl || '').replace('__DUE_ID__', dueId);
            document.getElementById('due-payment-due-id').value = dueId;
            document.getElementById('due-payment-amount-input').value = amount;
            document.getElementById('due-payment-description').textContent = description || 'Aidat';
            document.getElementById('due-payment-amount').textContent = amount.toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' TL';
            document.getElementById('due-payment-account').textContent = 'No:' + (unitNo || '-') + ' ' + (accountName || '-');

            const descInput = document.getElementById('due-payment-description-input');
            if (descInput) {
                descInput.value = (description ? description + ' Tahsilatı' : 'Aidat Tahsilatı');
            }

            modal.classList.remove('hidden');
        }

        function closeDuePaymentModal() {
            document.getElementById('due-payment-modal')?.classList.add('hidden');
        }

        document.getElementById('due-payment-modal')?.addEventListener('click', function(e) {
            if (e.target === this) closeDuePaymentModal();
        });

        // Gider ödemesi popup
        const expenseMonthNames = ['Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];

        function formatMultiExpenseDescription(dateString) {
            if (!dateString) return '';
            const [year, month] = dateString.split('-');
            if (!year || !month) return '';
            return `${year} ${expenseMonthNames[parseInt(month, 10) - 1]} Toplu Ödeme`;
        }

        function isAutoExpenseDescription(current, description) {
            if (!current) return true;
            return current === (description ? description + ' ödemesi' : 'Gider ödemesi');
        }

        function isAutoMultiExpenseDescription(current, dateString) {
            if (!current) return true;
            return current === formatMultiExpenseDescription(dateString);
        }

        function openExpensePaymentModal(expenseId, amount, description, category, supplier) {
            const modal = document.getElementById('expense-payment-modal');
            const form = document.getElementById('expense-payment-form');
            if (!modal || !form) return;

            form.action = (form.dataset.baseUrlSingle || '').replace('__EXPENSE_ID__', expenseId);
            document.getElementById('expense-payment-expense-id').value = expenseId;
            document.getElementById('expense-payment-amount-input').value = amount;
            document.getElementById('expense-payment-expense-ids').value = '';

            document.getElementById('expense-payment-modal-title').textContent = 'Gider Ödemesi';
            document.getElementById('expense-payment-modal-subtitle').textContent = 'Gider ödemesi yapın.';
            document.getElementById('expense-payment-info-single').classList.remove('hidden');
            document.getElementById('expense-payment-info-multi').classList.add('hidden');

            document.getElementById('expense-payment-description').textContent = description || 'Gider';
            document.getElementById('expense-payment-category').textContent = category || '-';
            document.getElementById('expense-payment-amount').textContent = amount.toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' TL';
            document.getElementById('expense-payment-supplier').textContent = supplier || '-';

            const descInput = document.getElementById('expense-payment-description-input');
            if (descInput && isAutoExpenseDescription(descInput.value.trim(), description)) {
                descInput.value = description ? description + ' ödemesi' : 'Gider ödemesi';
            }

            modal.classList.remove('hidden');
        }

        function openMultiExpensePayFromSelection(accountId) {
            const checked = document.querySelectorAll('.expense-checkbox:checked');
            if (!checked.length) return;

            const expenses = [];
            checked.forEach(cb => {
                const row = cb.closest('tr');
                const descCell = row ? row.querySelector('td:nth-child(3)') : null;
                expenses.push({
                    id: cb.dataset.expenseId,
                    amount: parseFloat(cb.dataset.amount),
                    description: descCell ? descCell.textContent.trim() : 'Gider'
                });
            });

            openMultiExpensePaymentModal(accountId, expenses);
        }

        function openMultiExpensePaymentModal(accountId, expenses) {
            const modal = document.getElementById('expense-payment-modal');
            const form = document.getElementById('expense-payment-form');
            if (!modal || !form) return;

            form.action = (form.dataset.baseUrlMulti || '').replace('__ACCOUNT_ID__', accountId);
            document.getElementById('expense-payment-expense-id').value = '';
            document.getElementById('expense-payment-amount-input').value = '';
            document.getElementById('expense-payment-expense-ids').value = expenses.map(e => e.id).join(',');

            document.getElementById('expense-payment-modal-title').textContent = 'Seçili Giderleri Öde';
            document.getElementById('expense-payment-modal-subtitle').textContent = expenses.length + ' gider seçildi';
            document.getElementById('expense-payment-info-single').classList.add('hidden');
            document.getElementById('expense-payment-info-multi').classList.remove('hidden');

            const list = document.getElementById('expense-payment-multi-list');
            list.innerHTML = '';
            let total = 0;
            expenses.forEach(e => {
                total += e.amount;
                const div = document.createElement('div');
                div.className = 'py-2 flex justify-between text-sm';
                div.innerHTML = `<span class="text-slate-700 truncate pr-2">${e.description || 'Gider'}</span><span class="font-semibold text-slate-900 whitespace-nowrap">${e.amount.toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2})} TL</span>`;
                list.appendChild(div);
            });
            document.getElementById('expense-payment-multi-total').textContent = total.toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' TL';

            const descInput = document.getElementById('expense-payment-description-input');
            const dateInput = document.getElementById('expense-payment-date');
            if (descInput && isAutoMultiExpenseDescription(descInput.value.trim(), dateInput.value)) {
                descInput.value = formatMultiExpenseDescription(dateInput.value);
            }

            modal.classList.remove('hidden');
        }

        function closeExpensePaymentModal() {
            document.getElementById('expense-payment-modal')?.classList.add('hidden');
        }

        document.getElementById('expense-payment-date')?.addEventListener('change', function() {
            const descInput = document.getElementById('expense-payment-description-input');
            if (!descInput) return;
            const mode = document.getElementById('expense-payment-expense-ids').value ? 'multi' : 'single';
            if (mode === 'multi' && isAutoMultiExpenseDescription(descInput.value.trim(), this.value)) {
                descInput.value = formatMultiExpenseDescription(this.value);
            }
        });

        document.getElementById('expense-payment-modal')?.addEventListener('click', function(e) {
            if (e.target === this) closeExpensePaymentModal();
        });

    </script>






    <div class="rounded-2xl bg-white p-4 md:p-6 shadow-sm">

        <h2 class="mb-4 text-lg font-semibold text-slate-950">Son Hareketler</h2>

        @if ($transactions->isEmpty())

            <div class="py-6 text-sm text-slate-500">Henüz hareket yok.</div>

        @else

            <div class="overflow-hidden rounded-2xl border border-slate-200">

                <table class="hidden md:table min-w-full divide-y divide-slate-200 text-sm">

                    <thead class="bg-slate-50 text-left text-slate-500">

                        <tr>

                            <th class="px-5 py-3">Tarih</th>

                            <th class="px-5 py-3">Açıklama</th>

                            <th class="px-5 py-3 text-right">Borç</th>

                            <th class="px-5 py-3 text-right">Alacak</th>

                            <th class="px-5 py-3 text-right">Bakiye</th>

                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-100">

                        @foreach ($transactions as $t)

                            @php

                                $debit = $t->type === 'debit' ? ($t->compensation_group_amount ?? $t->amount) : 0;

                                $credit = $t->type === 'credit' ? $t->amount : 0;

                            @endphp

                            @php
                                $detailUrl = null;
                                if ($t->compensation_group_payment_id)
                                    $detailUrl = route('ledger.late-compensation.group', $t->compensation_group_payment_id);
                                elseif ($t->late_compensation_allocation_id)
                                    $detailUrl = route('ledger.late-compensation.show', $t->id);
                                elseif(($t->transactionable_type ?? '') === \App\Models\Payment::class && $t->transactionable_id)
                                    $detailUrl = route('payments.show', $t->transactionable_id);
                                elseif(($t->transactionable_type ?? '') === \App\Models\Expense::class && $t->transactionable_id)
                                    $detailUrl = route('expenses.show', $t->transactionable_id);
                                elseif(($t->transactionable_type ?? '') === \App\Models\Due::class && $t->transactionable_id)
                                    $detailUrl = route('dues.show', $t->transactionable_id);
                            @endphp

                            <tr class="hover:bg-slate-50 transition-colors {{ $detailUrl ? 'cursor-pointer' : '' }}"
                                @if($detailUrl) onclick="window.location.href='{{ $detailUrl }}'" @endif>

                                <td class="px-5 py-4 text-slate-700">{{ $t->transaction_date->format('d.m.Y') }}</td>

                                <td class="px-5 py-4 text-slate-700">
                                    @include('accounts._transaction-description', ['transaction' => $t])
                                </td>

                                <td class="px-5 py-4 text-right text-red-600 font-semibold">{{ $debit ? number_format($debit, 2, ',', '.') . ' TL' : '-' }}</td>

                                <td class="px-5 py-4 text-right text-emerald-600 font-semibold">{{ $credit ? number_format($credit, 2, ',', '.') . ' TL' : '-' }}</td>

                                <td class="px-5 py-4 text-right font-semibold">{{ number_format($t->running_balance, 2, ',', '.') }} TL</td>


                            </tr>



                            @if($t->allocations->isNotEmpty())

                                @foreach($t->allocations as $a)

                                    <tr class="bg-slate-50 text-sm alloc-row alloc-{{ $t->id }} hidden" data-parent="alloc-{{ $t->id }}">

                                        <td class="px-5 py-2"></td>

                                        @if ($a->due_id && $a->due)

                                            <td class="px-5 py-2">Tahsis — Aidat <a href="{{ route('dues.show', $a->due) }}" class="font-medium text-slate-900 hover:text-emerald-600">#{{ $a->due->id }}</a> — {{ $a->due->due_date->format('d.m.Y') }}

                                                @php $desc = $a->due->description ?: 'Aidat'; @endphp

                                                <div class="text-slate-500 text-xs mt-1" title="{{ $desc }}">{{ \Illuminate\Support\Str::limit($desc, 80) }}</div>

                                            </td>

                                            <td class="px-5 py-2 text-right">—</td>

                                            <td class="px-5 py-2 text-right text-emerald-600 font-medium tabular-nums">{{ number_format($a->amount,2,',','.') }} TL</td>

                                            <td class="px-5 py-2 text-right">—</td>

                                            <td class="px-5 py-2 text-right">

                                                <a href="{{ route('dues.show', $a->due) }}" class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">Aidat Detay</a>

                                            </td>

                                        @elseif ($a->expense_id && $a->expense)

                                            <td class="px-5 py-2">Tahsis — Gider <a href="{{ route('expenses.show', $a->expense) }}" class="font-medium text-slate-900 hover:text-emerald-600">#{{ $a->expense->id }}</a>

                                                @if ($a->expense->expense_date)
                                                    — {{ $a->expense->expense_date->format('d.m.Y') }}
                                                @endif

                                                @php $desc = $a->expense->description ?: ($a->expense->category ?? 'Gider'); @endphp

                                                <div class="text-slate-500 text-xs mt-1" title="{{ $desc }}">{{ \Illuminate\Support\Str::limit($desc, 80) }}</div>

                                            </td>

                                            <td class="px-5 py-2 text-right">—</td>

                                            <td class="px-5 py-2 text-right text-emerald-600 font-medium tabular-nums">{{ number_format($a->amount,2,',','.') }} TL</td>

                                            <td class="px-5 py-2 text-right">—</td>

                                            <td class="px-5 py-2 text-right">

                                                <a href="{{ route('expenses.show', $a->expense) }}" class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">Gider Detay</a>

                                            </td>

                                        @endif

                                    </tr>

                                @endforeach

                            @endif

                        @endforeach

                    </tbody>

                </table>

                {{-- Mobil: Son Hareketler Kartları --}}
                <div class="md:hidden divide-y divide-slate-100">
                    @foreach ($transactions as $t)
                        @php
                            $debit = $t->type === 'debit' ? ($t->compensation_group_amount ?? $t->amount) : 0;
                            $credit = $t->type === 'credit' ? $t->amount : 0;
                            $detailUrl = null;
                            if ($t->compensation_group_payment_id)
                                $detailUrl = route('ledger.late-compensation.group', $t->compensation_group_payment_id);
                            elseif ($t->late_compensation_allocation_id)
                                $detailUrl = route('ledger.late-compensation.show', $t->id);
                            elseif(($t->transactionable_type ?? '') === \App\Models\Payment::class && $t->transactionable_id)
                                $detailUrl = route('payments.show', $t->transactionable_id);
                            elseif(($t->transactionable_type ?? '') === \App\Models\Expense::class && $t->transactionable_id)
                                $detailUrl = route('expenses.show', $t->transactionable_id);
                            elseif(($t->transactionable_type ?? '') === \App\Models\Due::class && $t->transactionable_id)
                                $detailUrl = route('dues.show', $t->transactionable_id);
                        @endphp

                        <div class="flex items-center justify-between gap-3 px-4 py-3 {{ $detailUrl ? 'cursor-pointer hover:bg-slate-50' : '' }}"
                             @if($detailUrl) onclick="window.location.href='{{ $detailUrl }}'" @endif>
                            <div class="min-w-0 flex-1">
                                <div class="text-xs text-slate-500 mb-0.5">{{ $t->transaction_date->format('d.m.Y') }}</div>
                                <div class="text-sm text-slate-700">
                                    @include('accounts._transaction-description', ['transaction' => $t, 'compact' => true])
                                </div>
                            </div>
                            <div class="shrink-0 text-sm">
                                @if ($debit)
                                    <span class="font-semibold text-red-600">-{{ number_format($debit,2,',','.') }} TL</span>
                                @elseif ($credit)
                                    <span class="font-semibold text-emerald-600">+{{ number_format($credit,2,',','.') }} TL</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

            </div>

        @endif

    </div>



    {{-- Borç Devri Modal --}}

    @if (in_array($account->type, [App\Models\Account::TYPE_OWNER, App\Models\Account::TYPE_TENANT]) && ($account->dues->isNotEmpty() || $importedDues->isNotEmpty()) && $transferableAccounts->isNotEmpty())

    <div id="transfer-dues-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center">

        <div class="bg-white rounded-2xl p-6 w-full max-w-lg mx-4 shadow-xl">

            <h3 class="text-lg font-semibold text-slate-900 mb-1">Borç Devri</h3>

            <p class="text-sm text-slate-500 mb-4">Seçilen açık aidat(lar) başka bir hesaba devredilir.</p>



            <form method="POST" id="transfer-form" action="" class="space-y-4">

                @csrf



                <div>

                    <label class="block text-xs font-semibold text-slate-600 mb-2">Devredilecek Aidat</label>

                    <div class="rounded-xl border border-slate-200 divide-y divide-slate-100 max-h-48 overflow-y-auto">

                        @foreach ($account->dues as $due)
                            @php
                                $isPartial = $due->remaining_amount < $due->amount && $due->remaining_amount > 0;
                            @endphp

                            <label class="flex items-center gap-3 px-4 py-3 {{ $isPartial ? 'cursor-not-allowed bg-slate-50 text-slate-400' : 'cursor-pointer hover:bg-slate-50' }}">

                                <input type="radio" name="due_id" value="{{ $due->id }}"

                                       data-action="{{ $isPartial ? '' : route('dues.transfer', $due) }}"

                                       class="due-radio" {{ $isPartial ? 'disabled' : 'required' }}>

                                <div class="flex-1 text-sm">

                                    <span class="font-medium {{ $isPartial ? 'text-slate-500' : 'text-slate-900' }}">{{ number_format($due->amount, 2, ',', '.') }} TL</span>

                                    <span class="ml-2 text-slate-500">{{ $due->due_date?->format('d.m.Y') }}</span>

                                    @if($due->description)

                                        <div class="text-xs text-slate-400 mt-0.5">{{ $due->description }}</div>

                                    @endif

                                </div>

                                @if($isPartial)

                                    <span class="text-xs text-amber-600">Kısmen ödenmiş aidat devredilemez</span>

                                @elseif($due->remaining_amount < $due->amount)

                                    <span class="text-xs text-amber-600">Kalan: {{ number_format($due->remaining_amount, 2, ',', '.') }} TL</span>
                                    @include('late-compensation._payable', ['summary' => $due->relationLoaded('lateCompensationBalance') ? $due->getRelation('lateCompensationBalance') : null])

                                @endif

                            </label>

                        @endforeach

                        @foreach ($importedDues as $due)
                            @php
                                $isPartial = $due->remaining_amount < $due->amount && $due->remaining_amount > 0;
                            @endphp

                            <label class="flex items-center gap-3 px-4 py-3 {{ $isPartial ? 'cursor-not-allowed bg-slate-50 text-slate-400' : 'cursor-pointer hover:bg-slate-50 bg-blue-50/40' }}">

                                <input type="radio" name="due_id" value="{{ $due->id }}"

                                       data-action="{{ $isPartial ? '' : route('dues.transfer', $due) }}"

                                       class="due-radio" {{ $isPartial ? 'disabled' : 'required' }}>

                                <div class="flex-1 text-sm">

                                    <span class="font-medium {{ $isPartial ? 'text-slate-500' : 'text-slate-900' }}">{{ number_format($due->amount, 2, ',', '.') }} TL</span>

                                    <span class="ml-2 text-slate-500">{{ $due->due_date?->format('d.m.Y') }}</span>

                                    @if($due->description)

                                        <div class="text-xs text-slate-400 mt-0.5">{{ $due->description }}</div>

                                    @endif

                                    <div class="text-xs {{ $isPartial ? 'text-blue-500' : 'text-blue-700' }}">İçe Aktarma</div>

                                </div>

                                @if($isPartial)

                                    <span class="text-xs text-amber-600">Kısmen ödenmiş aidat devredilemez</span>

                                @elseif($due->remaining_amount < $due->amount)

                                    <span class="text-xs text-amber-600">Kalan: {{ number_format($due->remaining_amount, 2, ',', '.') }} TL</span>
                                    @include('late-compensation._payable', ['summary' => $due->relationLoaded('lateCompensationBalance') ? $due->getRelation('lateCompensationBalance') : null])

                                @endif

                            </label>

                        @endforeach

                    </div>

                </div>



                <div>

                    <label class="block text-xs font-semibold text-slate-600 mb-2">Hedef Hesap</label>

                    <select name="target_account_id" required

                            class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-slate-300">

                        <option value="">— Hesap seçin —</option>

                        @foreach ($transferableAccounts as $ta)

                            @php

                                $taType = match($ta->type) {

                                    App\Models\Account::TYPE_OWNER  => 'Kat Maliki',

                                    App\Models\Account::TYPE_TENANT => 'Kiracı',

                                    default => ''

                                };

                            @endphp

                            <option value="{{ $ta->id }}">{{ $ta->name }} @if($taType)( {{ $taType }})@endif</option>

                        @endforeach

                    </select>

                </div>



                <div class="flex gap-3 pt-1">

                    <button type="submit" class="flex-1 rounded-xl bg-orange-500 px-4 py-2.5 text-sm font-semibold text-white hover:bg-orange-600">Devret</button>

                    <button type="button" onclick="document.getElementById('transfer-dues-modal').classList.add('hidden')"

                            class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>

                </div>

            </form>

        </div>

    </div>



    <script>

        document.querySelectorAll('.due-radio').forEach(function(radio) {

            radio.addEventListener('change', function() {

                document.getElementById('transfer-form').action = this.dataset.action;

            });

        });

        document.getElementById('transfer-dues-modal')?.addEventListener('click', function(e) {

            if (e.target === this) this.classList.add('hidden');

        });

    </script>

    @endif



@endsection

