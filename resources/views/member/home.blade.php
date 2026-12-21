@extends('layouts.app')

@section('title', $apartment->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Dairem</p>
            <h1 class="mt-1 text-xl font-bold text-slate-950 sm:text-2xl">{{ $apartment->name }}</h1>
            <p class="mt-1 text-sm text-slate-500">Dairenizin borç, alacak ve aidat durumu.</p>
        </div>
        <div class="ml-auto flex flex-wrap items-center justify-end gap-2">
            <a href="{{ route('subscriber.dashboard') }}#residence-accounts" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl border border-slate-300 px-5 text-xs font-semibold text-slate-700 hover:bg-slate-50 sm:min-h-0 sm:rounded-xl sm:px-4 sm:py-2.5 sm:text-sm">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7 7-7m-7 7h18"/></svg>
                Geri
            </a>
            @if ($accounts->count() === 1 && ! $accounts->first()->portalIsSuspended())
                @php
                    $headerAccount = $accounts->first();
                @endphp
                <a href="{{ route('reports.account-statement', ['account_id' => $headerAccount->id, 'date_from' => $headerAccount->residenceHasEnded() ? ($headerAccount->residence_started_at?->toDateString() ?? now()->startOfYear()->toDateString()) : now()->startOfYear()->toDateString(), 'date_to' => now()->toDateString()]) }}" class="inline-flex min-h-12 items-center justify-center rounded-2xl bg-slate-950 px-5 text-xs font-semibold text-white hover:bg-slate-800 sm:min-h-0 sm:rounded-xl sm:px-4 sm:py-2.5 sm:text-sm">Cari Ekstre</a>
            @endif
        </div>
    </div>

    @if ($accounts->isEmpty())
        <div class="rounded-2xl bg-white px-6 py-8 text-sm text-slate-500 shadow-sm">Bu binada size bağlı bir daire hesabı yok.</div>
    @endif

    <div class="space-y-4">
        @foreach ($accounts as $account)
            @if ($account->portalIsSuspended())
                <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-900">
                    <h2 class="text-lg font-bold">{{ $apartment->name }} · Daire {{ $account->unit?->unit_no }}</h2>
                    <p class="mt-1 text-sm">{{ $account->residence_status_label }}</p>
                    <p class="mt-3 font-semibold">Bu hesaba erişiminiz geçici olarak durduruldu.</p>
                    <p class="mt-2 text-sm">Gerekçe: {{ $account->portal_suspension_reason }}</p>
                    <p class="mt-2 text-sm">Erişimin yeniden açılacağı tarih: {{ $account->portal_suspended_until->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</p>
                    <p class="mt-2 text-xs">AidatCep hesabınız ve diğer dairelere erişiminiz etkilenmez.</p>
                </section>
                @continue
            @endif
            @php
                $balance = (float) $account->status_balance;
                $openDues = $account->dues->where('is_imported', false);
                $importedDues = $account->dues->where('is_imported', true);
                $openPayments = $account->payments->where('is_imported', false);
                $importedPayments = $account->payments->where('is_imported', true);
                $moveIn = $account->residence_started_at;
            @endphp
            <section class="overflow-hidden rounded-2xl bg-white shadow-sm">
                <div class="border-b border-slate-100 p-4 md:p-6">
                    <p class="text-sm font-semibold text-emerald-800">{{ $apartment->name }}</p>
                    <div class="mt-1 flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-xl font-bold text-slate-950">
                            @if ($account->unit)
                                Daire {{ str_pad($account->unit->unit_no, 2, '0', STR_PAD_LEFT) }} - {{ $account->name }}
                            @else
                                {{ $account->name }}
                            @endif
                        </h2>
                        @if ($account->residenceHasEnded())
                            <span class="inline-flex rounded-lg bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-600">{{ $account->residence_status_label }}</span>
                        @endif
                        @if ($accounts->count() > 1)
                            <a href="{{ route('reports.account-statement', ['account_id' => $account->id, 'date_from' => $account->residenceHasEnded() ? ($account->residence_started_at?->toDateString() ?? now()->startOfYear()->toDateString()) : now()->startOfYear()->toDateString(), 'date_to' => now()->toDateString()]) }}" class="ml-auto inline-flex min-h-12 shrink-0 items-center justify-center rounded-2xl bg-slate-950 px-5 text-xs font-semibold text-white hover:bg-slate-800 sm:min-h-0 sm:rounded-xl sm:px-4 sm:py-2.5 sm:text-sm">Cari Ekstre</a>
                        @endif
                    </div>
                    <p class="mt-2 inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ $account->type_label }}</p>
                    @if ($account->residenceHasEnded())
                        <p class="mt-2 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
                            {{ $moveIn?->format('d.m.Y') ?? '—' }} – {{ $account->account_end_date?->format('d.m.Y') ?? '—' }}
                            dönemindeki kendi hesabınızı görüntülüyorsunuz. Bu hesaba yapılan sonraki ödemeler de gösterilir.
                        </p>
                    @endif

                    <details class="group mt-4">
                        <summary class="cursor-pointer list-none text-sm font-semibold text-slate-600">Detaylar</summary>
                        <div class="mt-4 grid gap-3 text-sm md:grid-cols-2">
                            @if (! $account->residenceHasEnded() && $account->unit?->floor)
                                <div class="flex items-center justify-between gap-2"><span class="text-slate-500">Kat</span><span class="font-semibold">{{ $account->unit->floor }}</span></div>
                            @endif
                            @if (! $account->residenceHasEnded() && $account->unit?->block)
                                <div class="flex items-center justify-between gap-2"><span class="text-slate-500">Blok</span><span class="font-semibold">{{ $account->unit->block }}</span></div>
                            @endif
                            @if (! $account->residenceHasEnded() && $account->unit?->square_meters)
                                <div class="flex items-center justify-between gap-2"><span class="text-slate-500">Alan</span><span class="font-semibold">{{ number_format($account->unit->square_meters, 0, ',', '.') }} m²</span></div>
                            @endif
                            @if (! $account->residenceHasEnded() && $account->unit?->share_coefficient)
                                <div class="flex items-center justify-between gap-2"><span class="text-slate-500">Hisse Katsayısı</span><span class="font-semibold">{{ $account->unit->share_coefficient }}</span></div>
                            @endif
                            @if ($account->phone)
                                <div class="flex items-center justify-between gap-2"><span class="text-slate-500">Telefon</span><span class="font-semibold">{{ $account->phone }}</span></div>
                            @endif
                            @if ($account->email)
                                <div class="flex items-center justify-between gap-2"><span class="text-slate-500">E-posta</span><span class="font-semibold">{{ $account->email }}</span></div>
                            @endif
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-500">{{ $account->type === \App\Models\Account::TYPE_TENANT ? 'Kiracı Girişi' : 'Hesap Açılışı' }}</span>
                                <span class="font-semibold">{{ $moveIn ? $moveIn->format('d.m.Y') : '—' }}</span>
                            </div>
                            @if ($account->account_end_date)
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-500">{{ $account->type === \App\Models\Account::TYPE_TENANT ? 'Kiracı Çıkışı' : 'Maliklik Bitişi' }}</span>
                                    <span class="font-semibold text-red-600">{{ $account->account_end_date->format('d.m.Y') }}</span>
                                </div>
                            @endif
                        </div>
                    </details>
                </div>

                <div class="grid grid-cols-3 gap-1 bg-slate-100 p-1 text-center sm:gap-3 sm:bg-white sm:p-4 sm:text-left md:px-6">
                    <div class="min-w-0 rounded-xl border border-slate-200 bg-slate-50 px-1 py-3 sm:p-4">
                        <div class="text-xs font-medium text-slate-600 sm:text-sm">Borç</div>
                        <div class="mt-1 break-words text-sm font-bold tabular-nums text-red-600 sm:mt-2 sm:text-2xl">{{ number_format((float) $account->status_debit, 2, ',', '.') }} TL</div>
                    </div>
                    <div class="min-w-0 rounded-xl border border-emerald-200 bg-emerald-50 px-1 py-3 sm:p-4">
                        <div class="text-xs font-medium text-emerald-700 sm:text-sm">Alacak</div>
                        <div class="mt-1 break-words text-sm font-bold tabular-nums text-emerald-700 sm:mt-2 sm:text-2xl">{{ number_format((float) $account->status_credit, 2, ',', '.') }} TL</div>
                    </div>
                    <div class="min-w-0 rounded-xl border px-1 py-3 sm:p-4 {{ $balance < 0 ? 'border-red-200 bg-red-50' : ($balance > 0 ? 'border-emerald-200 bg-emerald-50' : 'border-slate-200 bg-slate-50') }}">
                        <div class="text-xs font-medium text-slate-600 sm:text-sm">Bakiye</div>
                        <div class="mt-1 break-words text-sm font-bold tabular-nums sm:mt-2 sm:text-2xl {{ $balance < 0 ? 'text-red-600' : ($balance > 0 ? 'text-emerald-700' : 'text-slate-900') }}">
                            {{ number_format(abs($balance), 2, ',', '.') }} TL
                            @if ($balance != 0)
                                <span class="text-xs font-normal">{{ $balance < 0 ? '(B)' : '(A)' }}</span>
                            @endif
                        </div>
                    </div>
                </div>

            </section>

            <section class="rounded-2xl bg-white p-4 shadow-sm md:p-6">
                <h3 class="text-lg font-semibold text-slate-950">Açık Aidatlar</h3>
                @if ($openDues->isEmpty() && $importedDues->isEmpty())
                    <p class="mt-4 text-sm text-slate-500">Bu hesap için ödenmemiş aidat yok.</p>
                @else
                    <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200">
                        <div class="hidden gap-3 bg-slate-50 px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500 lg:grid lg:grid-cols-[minmax(0,1fr)_6.5rem_6.5rem_7rem_7rem_5rem]">
                            <span>Açıklama</span><span>Tarih</span><span>Son ödeme</span><span class="text-right">Tutar</span><span class="text-right">Kalan</span><span>Durum</span>
                        </div>
                        <div class="divide-y divide-slate-100">
                            @foreach ($openDues->concat($importedDues) as $due)
                                @php
                                    $createdOn = $due->created_at_manual ? \Carbon\Carbon::parse($due->created_at_manual) : $due->created_at;
                                    $source = $due->batch?->plan ? 'Aidat Planı ile' : ($due->batch ? 'Toplu Borçlandırma' : 'Manuel');
                                @endphp
                                <article class="grid gap-x-3 gap-y-3 px-4 py-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_6.5rem_6.5rem_7rem_7rem_5rem] lg:items-start lg:gap-y-0 lg:py-3">
                                    <div class="min-w-0 sm:col-span-2 lg:col-span-1">
                                        <p class="break-words font-semibold text-slate-950">{{ $due->description ?: 'Aidat' }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ $due->due_type_label }}{{ $due->category ? ' · '.$due->category->name : '' }}</p>
                                        @if ($due->is_imported)<span class="mt-1 inline-block rounded-md bg-blue-100 px-1.5 py-0.5 text-xs font-medium text-blue-700">İçe Aktarma</span>@endif
                                    </div>
                                    <div class="text-sm text-slate-700"><span class="mb-1 block text-xs text-slate-500 lg:hidden">Tarih</span>{{ $createdOn?->format('d.m.Y') ?? '—' }}<p class="mt-1 text-xs text-slate-500">{{ $source }}</p></div>
                                    <div class="text-sm {{ $due->computed_status === 'overdue' ? 'font-semibold text-red-700' : 'text-slate-700' }}"><span class="mb-1 block text-xs font-normal text-slate-500 lg:hidden">Son ödeme</span>{{ $due->due_date?->format('d.m.Y') ?? '—' }}</div>
                                    <div class="text-sm font-semibold text-slate-900 lg:text-right"><span class="mb-1 block text-xs font-normal text-slate-500 lg:hidden">Tutar</span>{{ number_format((float) $due->amount, 2, ',', '.') }} TL</div>
                                    <div class="text-sm font-semibold text-slate-900 lg:text-right"><span class="mb-1 block text-xs font-normal text-slate-500 lg:hidden">Kalan</span>{{ number_format((float) $due->remaining_amount, 2, ',', '.') }} TL
                                        @include('late-compensation._payable', ['summary' => $due->relationLoaded('lateCompensationBalance') ? $due->getRelation('lateCompensationBalance') : null])
                                    </div>
                                    <div>
                                        @if ($due->computed_status === 'overdue')
                                            <span class="inline-flex rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">Gecikti</span>
                                        @elseif ($due->computed_status === 'partial')
                                            <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">Kısmi</span>
                                        @elseif ($due->computed_status === 'paid')
                                            <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">Ödendi</span>
                                        @else
                                            <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">Bekliyor</span>
                                        @endif
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>

            @if ($openPayments->isNotEmpty() || $importedPayments->isNotEmpty())
                <section class="rounded-2xl bg-white p-4 shadow-sm md:p-6">
                    <h3 class="text-lg font-semibold text-slate-950">Açık Tahsilatlar</h3>
                    <p class="mt-1 text-sm text-slate-500">Aidata henüz bağlanmamış ödemeler.</p>
                    <div class="mt-4 divide-y divide-slate-100 rounded-2xl border border-slate-200">
                        @foreach ($openPayments->concat($importedPayments) as $payment)
                            <div class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                <div>
                                    <div class="text-xs text-slate-500">{{ $payment->payment_date?->format('d.m.Y') ?? '—' }}</div>
                                    <div class="text-slate-700">
                                        {{ $payment->description ?: 'Tahsilat' }}
                                        @if ($payment->is_imported)
                                            <span class="ml-1 rounded-md bg-blue-100 px-1.5 py-0.5 text-xs font-medium text-blue-700">İçe Aktarma</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="font-semibold text-emerald-700">{{ number_format((float) $payment->unallocated_amount, 2, ',', '.') }} TL</div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="rounded-2xl bg-white p-4 shadow-sm md:p-6">
                <h3 class="text-lg font-semibold text-slate-950">Son Hareketler</h3>
                @if ($account->recentTransactions->isEmpty())
                    <p class="mt-4 text-sm text-slate-500">Henüz hareket yok.</p>
                @else
                    <div class="mt-4 divide-y divide-slate-100 rounded-2xl border border-slate-200">
                        <div class="hidden gap-3 px-4 py-2 text-xs font-semibold text-slate-500 md:grid md:grid-cols-[6.5rem_minmax(0,1fr)_7rem_7rem_7rem]">
                            <span>Tarih</span><span>Açıklama</span><span class="text-right">Borç</span><span class="text-right">Alacak</span><span class="text-right">Bakiye</span>
                        </div>
                        @foreach ($account->recentTransactions as $transaction)
                            <div class="grid grid-cols-2 gap-2 px-4 py-3 text-sm md:grid-cols-[6.5rem_minmax(0,1fr)_7rem_7rem_7rem] md:gap-3">
                                <div class="whitespace-nowrap text-slate-500">{{ $transaction->transaction_date?->format('d.m.Y') ?? '—' }}</div>
                                <div class="min-w-0 break-words text-slate-700">{{ $transaction->description ?: ($transaction->type === 'debit' ? 'Borç' : 'Alacak') }}</div>
                                <div class="whitespace-nowrap text-right font-semibold text-red-600">{{ $transaction->type === 'debit' ? number_format((float) $transaction->amount, 2, ',', '.').' TL' : '—' }}</div>
                                <div class="whitespace-nowrap text-right font-semibold text-emerald-600">{{ $transaction->type === 'credit' ? number_format((float) $transaction->amount, 2, ',', '.').' TL' : '—' }}</div>
                                <div class="col-span-2 whitespace-nowrap text-right font-semibold text-slate-900 md:col-span-1">{{ number_format((float) $transaction->running_balance, 2, ',', '.') }} TL</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach
    </div>
@endsection
