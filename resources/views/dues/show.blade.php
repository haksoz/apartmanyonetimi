@extends('layouts.app')

@section('content_spacing', 'py-3 sm:py-4')



@section('content')
    @php
        $dueTitle = $due->is_opening ? 'Hesap Açılış Bakiyesi' : ($due->description ?: 'Aidat');
        $summary = $due->relationLoaded('lateCompensationBalance') ? $due->getRelation('lateCompensationBalance') : [];
        $headerButtonClasses = 'inline-flex h-11 shrink-0 items-center justify-center gap-1 whitespace-nowrap rounded-xl border px-1 py-2 text-xs font-semibold sm:h-auto sm:gap-2 sm:px-4 sm:py-2.5 sm:text-sm';
    @endphp

    {{-- Header --}}
    <div class="mb-3 flex justify-end">
        <div class="flex shrink-0 items-center justify-end gap-1 sm:gap-2">
            <div class="flex items-center gap-1 sm:gap-2">
                @if ($due->status !== 'paid')
                    <button type="button" @include('dues._payment_modal_trigger', ['paymentDescription' => $dueTitle]) class="{{ $headerButtonClasses }} border-transparent bg-emerald-600 text-white hover:bg-emerald-700">Tahsil Et</button>
                @endif



                <details class="group relative">
                    <summary class="{{ $headerButtonClasses }} cursor-pointer list-none border-slate-300 text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-300">
                        İşlemler
                        <svg class="h-4 w-4 shrink-0 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
                    </summary>
                    <div class="absolute right-0 top-full z-20 mt-2 flex w-40 flex-col gap-2 rounded-xl bg-white p-2 shadow-lg ring-1 ring-slate-200">
                @if ($due->is_opening)
                    <a href="{{ route('accounts.edit', $due->account_id) }}#opening-balance" class="flex w-full items-center justify-start rounded-xl border border-slate-300 px-3 py-2.5 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">Açılış Bakiyesini Yönet</a>
                @else
                <a href="{{ route('dues.edit', $due) }}" class="flex w-full items-center justify-start text-left rounded-xl border border-slate-300 px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Düzenle</a>

                @if (! in_array($due->status, ['paid', 'partial']) && $transferableAccounts->isNotEmpty())
                    <button type="button" onclick="this.closest('details').open = false; document.getElementById('transfer-due-modal').classList.remove('hidden')" class="flex w-full items-center justify-start rounded-xl border border-sky-200 bg-sky-50 px-3 py-2.5 text-left text-sm font-semibold text-sky-700 hover:bg-sky-100">Borç Aktar</button>
                @endif

                @if ($due->allocations->isNotEmpty())
                    <button type="button" onclick="document.getElementById('delete-due-modal').classList.remove('hidden')" class="flex w-full items-center justify-start text-left rounded-xl border border-red-200 px-3 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50">Sil</button>
                @else
                    <form method="POST" action="{{ route('dues.destroy', $due) }}" onsubmit="return confirm('Aidat kaydı silinsin mi?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="flex w-full items-center justify-start text-left rounded-xl border border-red-200 px-3 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50">Sil</button>
                    </form>
                @endif
                @endif
                    </div>
                </details>
            </div>



            <a href="{{ session('due_return.'.auth()->id().'.'.$due->id, route('dues.index', ['from' => 'menu'])) }}" class="{{ $headerButtonClasses }} border-slate-300 text-slate-700 hover:bg-slate-50">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h14" />
                </svg>
                Aidatlara Dön
            </a>
        </div>
    </div>


    @php
        $paidCompensation = ($summary['paid_compensation'] ?? 0) / 100;
        $remainingCompensation = ($summary['remaining_compensation'] ?? 0) / 100;
        $totalCompensation = $paidCompensation + $remainingCompensation;
        $showCompensation = ($summary['accrued_compensation'] ?? 0) > 0 || $paidCompensation > 0 || $remainingCompensation > 0
            || ($summary['waived_compensation'] ?? 0) > 0;
        $breakdownClasses = 'mt-1 border-t pt-px text-xs leading-4 sm:text-[11px] lg:text-xs';
        $paidPrincipal = $due->amount - $due->remaining_amount;
        $paidAmount = $paidPrincipal + $paidCompensation;
        $remainingAmount = $showCompensation ? $summary['total'] / 100 : $due->remaining_amount;
        $highlightPaidAmount = $paidAmount > 0 && $remainingAmount <= 0;
        $isOverdue = $due->status !== 'paid' && $due->due_date && $due->due_date->isPast();
        $statusInfo = match(true) {
            $due->status === 'paid' => ['label' => 'Ödendi', 'class' => 'bg-emerald-50 text-emerald-600 border border-emerald-200'],
            $due->status === 'partial' => ['label' => 'Kısmen Ödendi', 'class' => 'bg-amber-50 text-amber-600 border border-amber-200'],
            $isOverdue => ['label' => 'Gecikmiş', 'class' => 'bg-red-50 text-red-600 border border-red-200'],
            default => ['label' => 'Bekliyor', 'class' => 'bg-slate-50 text-slate-600 border border-slate-200'],
        };
    @endphp

    {{-- Info Card --}}

    <div class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">

        <div class="p-4 md:p-6">

            <div class="mb-6 sm:mb-7">
                <div class="-mx-4 -mt-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 bg-emerald-50 p-4 shadow-[inset_0_-1px_0_var(--color-emerald-100)] md:-mx-6 md:-mt-6 md:p-6">
                    <div class="min-w-0">
                        <p class="break-words text-sm font-semibold text-slate-600">
                            {{ $due->is_opening ? 'Açılış Borcu' : $due->due_type_label }}{{ ! $due->is_opening && $due->category ? ' · '.$due->category->name : '' }}
                        </p>
                        <h1 class="mt-1.5 break-words text-xl font-bold leading-tight tracking-tight text-slate-950 sm:text-2xl">{{ $dueTitle }}</h1>
                    </div>
                    <span class="inline-flex shrink-0 rounded-lg px-2.5 py-1 text-xs font-semibold {{ $statusInfo['class'] }}">{{ $statusInfo['label'] }}</span>
                </div>

                <div class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(min(100%,9rem),1fr))] items-start gap-x-4 gap-y-2 sm:gap-x-6">
                    @if ($due->account)
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-600">
                                <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
                                    <circle cx="12" cy="8" r="3.5" />
                                    <path d="M5 20a7 7 0 0 1 14 0" />
                                </svg>
                            </span>
                            <div class="min-w-0 break-words">
                                <a href="{{ route('accounts.show', $due->account) }}" class="block text-sm font-semibold leading-5 text-slate-900 underline decoration-slate-300 underline-offset-4 hover:decoration-slate-700">{{ $due->account->name }}</a>
                                @if ($due->unit)
                                    <p class="mt-0.5 whitespace-nowrap text-xs font-medium leading-5 text-slate-600">Daire {{ str_pad($due->unit->unit_no, 2, '0', STR_PAD_LEFT) }}</p>
                                @endif
                            </div>
                        </div>
                    @endif

                    <div class="flex items-center justify-end gap-3 text-right">
                        <dl class="flex flex-col gap-0.5">
                            <dt class="order-last text-xs font-medium leading-5 text-slate-600">Son Ödeme</dt>
                            <dd class="text-sm font-semibold leading-5 tabular-nums text-slate-900">{{ $due->due_date?->format('d.m.Y') ?? '-' }}</dd>
                        </dl>
                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-600">
                            <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="4" y="5" width="16" height="15" rx="2" />
                                <path d="M8 3v4m8-4v4M4 10h16" />
                            </svg>
                        </span>
                    </div>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-3">
                <div class="min-w-0 rounded-xl border border-slate-200 bg-slate-50 p-3.5 sm:p-4">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 sm:block">
                        <h2 class="text-sm font-semibold text-slate-600">Tutar</h2>
                        <p class="whitespace-nowrap text-xl font-bold leading-tight tracking-tight text-slate-950 tabular-nums sm:mt-1.5 md:text-2xl">{{ number_format($due->amount + $totalCompensation, 2, ',', '.') }} TL</p>
                    </div>
                    @if ($showCompensation)
                        <dl class="{{ $breakdownClasses }} border-slate-200 text-slate-700">
                            <div class="flex items-baseline justify-between gap-1">
                                <dt class="min-w-0 break-words">Ana Para</dt>
                                <dd class="shrink-0 whitespace-nowrap text-right tabular-nums">{{ number_format($due->amount, 2, ',', '.') }} TL</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-1">
                                <dt class="min-w-0 break-words">Gecikme Tazminatı</dt>
                                <dd class="shrink-0 whitespace-nowrap text-right tabular-nums">{{ number_format($totalCompensation, 2, ',', '.') }} TL</dd>
                            </div>
                        </dl>
                    @endif
                </div>
                <div class="min-w-0 rounded-xl border p-3.5 sm:p-4 {{ $highlightPaidAmount ? 'border-emerald-200 bg-emerald-50' : 'border-slate-200 bg-slate-50' }}">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 sm:block">
                        <h2 class="text-sm font-semibold {{ $highlightPaidAmount ? 'text-emerald-700' : 'text-slate-600' }}">Tahsil Edilen</h2>
                        <p class="whitespace-nowrap text-xl font-bold leading-tight tracking-tight tabular-nums sm:mt-1.5 md:text-2xl {{ $highlightPaidAmount ? 'text-emerald-700' : 'text-slate-950' }}">{{ number_format($paidAmount, 2, ',', '.') }} TL</p>
                    </div>
                    @if ($showCompensation)
                        <dl class="{{ $breakdownClasses }} {{ $highlightPaidAmount ? 'border-emerald-200/70 text-emerald-700' : 'border-slate-200 text-slate-700' }}">
                            <div class="flex items-baseline justify-between gap-1">
                                <dt class="min-w-0 break-words">Ana Tahsilat</dt>
                                <dd class="shrink-0 whitespace-nowrap text-right tabular-nums">{{ number_format($paidPrincipal, 2, ',', '.') }} TL</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-1">
                                <dt class="min-w-0 break-words">Gecikme Tahsilatı</dt>
                                <dd class="shrink-0 whitespace-nowrap text-right tabular-nums">{{ number_format($paidCompensation, 2, ',', '.') }} TL</dd>
                            </div>
                        </dl>
                    @endif
                </div>
                <div class="min-w-0 rounded-xl border p-3.5 sm:p-4 {{ $remainingAmount > 0 ? 'border-amber-200 bg-amber-100/70' : 'border-slate-200 bg-slate-50' }}">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 sm:block">
                        <h2 class="text-sm font-semibold {{ $remainingAmount > 0 ? 'text-amber-900' : 'text-slate-600' }}">Kalan</h2>
                        <p class="whitespace-nowrap text-xl font-bold leading-tight tracking-tight tabular-nums sm:mt-1.5 md:text-2xl {{ $remainingAmount > 0 ? 'text-amber-900' : 'text-slate-900' }}">{{ number_format($remainingAmount, 2, ',', '.') }} TL</p>
                    </div>
                    @if ($showCompensation)
                        <dl class="{{ $breakdownClasses }} {{ $remainingAmount > 0 ? 'border-amber-200/70' : 'border-slate-200' }} text-slate-700">
                            <div class="flex items-baseline justify-between gap-1">
                                <dt class="min-w-0 break-words">Ana Para</dt>
                                <dd class="shrink-0 whitespace-nowrap text-right tabular-nums">{{ number_format($summary['remaining_principal'] / 100, 2, ',', '.') }} TL</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-1">
                                <dt class="min-w-0 break-words">Gecikme Tazminatı</dt>
                                <dd class="shrink-0 whitespace-nowrap text-right tabular-nums">{{ number_format($remainingCompensation, 2, ',', '.') }} TL</dd>
                            </div>
                        </dl>
                    @endif
                </div>
            </div>

        </div>

        <div class="bg-slate-50 px-4 py-3.5 md:px-6">
            <dl class="grid grid-cols-2 gap-x-4 gap-y-3 sm:flex sm:flex-wrap sm:gap-x-8">
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-slate-500">Oluşturulma</dt>
                    <dd class="mt-1 text-sm font-semibold tabular-nums text-slate-700">{{ $due->record_date?->format('d.m.Y') ?? '-' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-slate-500">Kaynak</dt>
                    <dd class="mt-1 break-words text-sm font-semibold text-slate-700">{{ $due->source_label }}</dd>
                </div>
                @unless ($due->is_opening)
                    <div class="min-w-0">
                        <dt class="text-xs font-medium text-slate-500">Borçlandırma Kuralı</dt>
                        <dd class="mt-1 break-words text-sm font-semibold text-slate-700">{{ $due->targeting_rule_label }}</dd>
                    </div>
                @endunless
                @if ($due->reference_number)
                    <div class="min-w-0">
                        <dt class="text-xs font-medium text-slate-500">Referans</dt>
                        <dd class="mt-1 break-words text-sm font-semibold tabular-nums text-slate-700">{{ $due->reference_number }}</dd>
                    </div>
                @endif
            </dl>
            @if (auth()->user()->is_test_customer)
                <div class="mt-3 grid gap-px overflow-hidden rounded-xl border border-slate-200 bg-slate-200 text-sm md:grid-cols-2">
                    @include('dues._origin-details')
                </div>
            @endif
        </div>

    </div>

    {{-- Payment Allocations Section --}}

    @include('late-compensation._waiver')

    <div id="payment-allocations" class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:p-6">

        <h2 class="mb-4 text-lg font-semibold text-slate-950">{{ $due->is_opening ? 'Açılış Borcu İçin Yapılan Tahsilatlar' : 'Yapılan Tahsilatlar' }}</h2>

        @if ($due->allocations->isEmpty())

            <div class="flex flex-col items-center gap-3 rounded-xl bg-slate-50 px-4 py-7 text-center sm:flex-row sm:gap-4 sm:px-5 sm:py-5 sm:text-left">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-white text-slate-500">
                    <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 4h12v16l-3-2-3 2-3-2-3 2V4Z" />
                        <path d="M9 8h6m-6 4h6" />
                    </svg>
                </span>
                <p class="text-sm font-medium text-slate-600">Bu borca henüz tahsis edilmiş ödeme yok.</p>
            </div>

        @else

            <div class="overflow-hidden rounded-xl border border-slate-200">

                <table class="hidden md:table min-w-full divide-y divide-slate-200 text-sm">

                    <thead class="bg-slate-50 text-left text-slate-500">

                        <tr>

                            <th class="px-5 py-3">Ref No</th>

                            <th class="px-5 py-3">Açıklama</th>

                            <th class="px-5 py-3 text-right">Tutar</th>

                            <th class="px-5 py-3 text-right">Kapatılan</th>

                            <th class="px-5 py-3">Ödeme Tarihi</th>

                            <th class="px-5 py-3"></th>

                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-100">

                        @foreach ($due->allocations as $allocation)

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

                {{-- Mobil: Kapatan Tahsilatlar Kartları --}}
                <div class="md:hidden divide-y divide-slate-100">
                    @foreach ($due->allocations as $allocation)
                        <div class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">
                            <div class="flex-1 min-w-0">
                                <a href="{{ route('payments.show', $allocation->payment) }}" class="block">
                                    <div class="text-sm text-slate-700 truncate">
                                        {{ $allocation->payment->description ?: 'Tahsilat' }}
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

            @foreach ($due->allocations as $allocation)
                @php
                    $canDeletePayment = ! $allocation->payment->is_opening && $allocation->payment->allocations_count === 1
                        && round((float) $allocation->payment->amount, 2) === round((float) $allocation->amount, 2);
                @endphp

                <div id="revert-allocation-modal-{{ $allocation->id }}" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center">
                    <div class="bg-white rounded-2xl p-6 w-full max-w-lg mx-4 shadow-xl">
                        <h3 class="text-lg font-semibold text-slate-900 mb-1">{{ $due->is_opening ? 'Açılış Borcu Kapamayı Geri Al' : 'Aidat Kapamayı Geri Al' }}</h3>
                        <p class="text-sm text-slate-500 mb-4">
                            {{ $allocation->payment->reference_number ?? '#'.$allocation->payment->id }} —
                            {{ number_format($allocation->payment->amount, 2, ',', '.') }} TL
                        </p>

                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 mb-4">
                            <div class="text-xs text-slate-500 mb-1">{{ $due->is_opening ? 'BU AÇILIŞ BORCUNA TAHSİS EDİLEN' : 'BU AİDATA TAHSİS EDİLEN' }}</div>
                            <div class="text-sm font-semibold text-slate-900">{{ number_format($allocation->amount, 2, ',', '.') }} TL</div>
                        </div>

                        @unless ($canDeletePayment)
                            <p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                @if ($allocation->payment->is_opening)
                                    <strong>Tahsilatı Sil</strong> seçeneği açılış alacakları için kapalıdır.
                                @else
                                    <strong>Tahsilatı Sil</strong> seçeneği, ödemenin tamamı tek tahsisle bu borca bağlandığında kullanılabilir.
                                @endif
                            </p>
                        @endunless

                        <div class="flex flex-col gap-3">
                            @unless ($canDeletePayment)
                                <form method="POST" action="{{ route('payments.allocations.destroy', [$allocation->payment, $allocation]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="redirect_to" value="{{ route('dues.show', $due) }}">
                                    <button type="submit" class="w-full rounded-xl border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-600 hover:bg-red-50">
                                        Tahsisi Geri Al (Tahsilat Hesapta Kalır)
                                    </button>
                                </form>
                            @endunless

                            <form method="POST" action="{{ route('payments.destroy', $allocation->payment) }}">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="redirect_to" value="{{ route('dues.show', $due) }}">
                                <button type="submit" @disabled(! $canDeletePayment)
                                        class="w-full rounded-xl px-4 py-2.5 text-sm font-semibold {{ $canDeletePayment ? 'bg-red-600 text-white hover:bg-red-700' : 'bg-slate-100 text-slate-400 cursor-not-allowed' }}">
                                    Tahsilatı Sil
                                </button>
                            </form>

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

    @if (! $due->is_opening && $due->allocations->isNotEmpty())
        <div id="delete-due-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center">
            <div class="bg-white rounded-2xl p-6 w-full max-w-lg mx-4 shadow-xl">
                <h3 class="text-lg font-semibold text-slate-900 mb-1">Aidatı Sil</h3>
                <p class="text-sm text-slate-500 mb-4">Bu aidatı kapatan tahsilatlar:</p>

                <div class="overflow-hidden rounded-xl border border-slate-200 mb-4">
                    <div class="divide-y divide-slate-100">
                        @foreach ($due->allocations as $allocation)
                            <div class="flex items-center justify-between gap-4 px-4 py-3 text-sm">
                                <div class="min-w-0">
                                    <div class="font-medium text-slate-900">{{ $allocation->payment->reference_number ?? '#'.$allocation->payment_id }}</div>
                                    <div class="truncate text-slate-500">{{ $allocation->payment->description ?: 'Tahsilat' }}</div>
                                </div>
                                <div class="shrink-0 font-semibold text-slate-900 tabular-nums">{{ number_format($allocation->amount, 2, ',', '.') }} TL</div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 mb-4">
                    Bu aidatı kapatan tahsilatlar olduğu için aidat silinemez.
                </div>

                <button type="button" onclick="document.getElementById('delete-due-modal').classList.add('hidden')" class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>
            </div>
        </div>

        <script>
            document.getElementById('delete-due-modal')?.addEventListener('click', function(e) {
                if (e.target === this) this.classList.add('hidden');
            });
        </script>
    @endif

    @if (! in_array($due->status, ['paid', 'partial']) && $transferableAccounts->isNotEmpty())

    <div id="transfer-due-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center">

        <div class="bg-white rounded-2xl p-6 w-full max-w-lg mx-4 shadow-xl">

            <h3 class="text-lg font-semibold text-slate-900 mb-1">Borç Aktar</h3>

            <p class="text-sm text-slate-500 mb-4">Bu açık aidatı başka bir hesaba devredin.</p>



            <form method="POST" action="{{ route('dues.transfer', $due) }}" class="space-y-4">

                @csrf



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
                                    default => '',
                                };
                            @endphp

                            <option value="{{ $ta->id }}">{{ $ta->name }} @if($taType)({{ $taType }})@endif</option>

                        @endforeach

                    </select>

                </div>



                <div class="flex gap-3 pt-1">

                    <button type="submit" class="flex-1 rounded-xl bg-orange-500 px-4 py-2.5 text-sm font-semibold text-white hover:bg-orange-600">Devret</button>

                    <button type="button" onclick="document.getElementById('transfer-due-modal').classList.add('hidden')"
                            class="flex-1 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>

                </div>

            </form>

        </div>

    </div>



    <script>
        document.getElementById('transfer-due-modal')?.addEventListener('click', function(e) {
            if (e.target === this) this.classList.add('hidden');
        });
    </script>

    @endif

    @include('dues._payment_modal', ['cashBoxes' => $cashBoxes])
    @include('dues._payment_modal_script')
@endsection

