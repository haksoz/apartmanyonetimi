@extends('layouts.app')

@section('content_width', 'max-w-none')

@section('content')
    @php
        $hasPastChoice = $summary['past_count'] > 0 && ! $pastRequired;
        $hasCurrentChoice = $summary['current_eligible'];
        $awaitingCurrentChoice = $hasCurrentChoice && $summary['current_action'] === null;
        $createsDebts = $summary['count'] > 0;
        $firstScheduled = collect($summary['rows'])->firstWhere('status', 'Zamanı bekleniyor');
        $shareGroups = collect($summary['shares'])->countBy(fn ($share) => (int) round($share['amount'] * 100))->sortKeys();
    @endphp

    <div class="mb-6 flex flex-wrap items-start justify-between gap-3 sm:items-center">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-slate-950">
                <span class="block sm:inline">Taksitli Borç Planı</span>
                <span class="hidden font-normal text-slate-400 sm:inline"> / </span>
                <span class="block text-lg font-semibold text-slate-800 sm:inline">Kayıt Öncesi Özet</span>
            </h1>
            <p class="mt-1 text-sm text-slate-600">Henüz kayıt yapılmadı. Daire paylarını ve taksit takvimini kontrol edin.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($hasPastChoice || $hasCurrentChoice)
                <button type="submit" form="assessment-confirm" name="update_summary" value="1" data-preview-refresh formnovalidate class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700">Özeti Güncelle</button>
            @endif
            <button type="submit" form="assessment-confirm" name="return_to_form" value="1" formnovalidate class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Forma Dön</button>
        </div>
    </div>

    @if ($changed)
        <p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Özet güncellendi. Daire paylarını ve oluşturulacak borçları tekrar kontrol edip onaylayın.</p>
    @endif

    <form id="assessment-confirm" method="POST" action="{{ route('assessment-plans.confirm') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="confirmation_token" value="{{ $token }}">

        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(17rem,1fr)]">
            <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="assessment-summary-title">
                <h2 id="assessment-summary-title" class="text-base font-semibold text-slate-900">İşlem Özeti</h2>
                <div class="mt-1 flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm text-slate-600">
                    <p class="break-words">{{ $proposed->name }}</p>
                    <p class="text-xs">{{ $proposed->createsOnSchedule() ? 'Taksitler zamanı geldikçe oluşturulur.' : 'Oluşturma yöntemi · Tümünü şimdi oluştur' }}</p>
                </div>
                <dl class="my-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-600">Plan Toplamı</dt>
                        <dd class="mt-1 text-lg font-bold tabular-nums text-slate-900">{{ number_format($proposed->total_amount, 2, ',', '.') }} ₺</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600">Taksit Sayısı</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $proposed->installment_count }} taksit</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600">Dağıtım Yöntemi</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900">{{ match ($proposed->distribution_type) { 'square_meters' => 'Metrekareye göre', 'share_coefficient' => 'Gider Dağıtım Katsayısına Göre', default => 'Eşit dağıtım' } }}</dd>
                    </div>
                </dl>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-950 sm:p-4">
                    @if ($createsDebts)
                        <dl class="grid grid-cols-2 gap-3">
                            <div><dt class="text-xs">Şimdi Oluşturulacak</dt><dd class="mt-1 text-lg font-bold">{{ $summary['count'] }} yeni borç</dd></div>
                            <div><dt class="text-xs">Şimdi Oluşturulacak Toplam Tutar</dt><dd class="mt-1 text-lg font-bold tabular-nums">{{ number_format($summary['amount'], 2, ',', '.') }} ₺</dd></div>
                        </dl>
                    @elseif (! $proposed->is_active)
                        <p>Plan pasif kaydedilecek. Borç oluşturulmayacak.</p>
                    @elseif ($awaitingCurrentChoice)
                        <p>Bu ay için seçiminizi yaptığınızda işlem özeti güncellenecek.</p>
                    @else
                        <p>Plan kaydedilecek. Bugün borç oluşturulmayacak.</p>
                    @endif
                    @if ($summary['existing'] > 0)
                        <p class="mt-2 text-xs">{{ $summary['existing'] }} mevcut borç kaydı korunacak.</p>
                    @endif
                    @if ($pastRequired && $createsDebts)
                        <p class="mt-2 text-xs">Tüm taksitler geçmiş aylara ait. Oluşturulabilecek tüm borçlar son onayla yazılacak.</p>
                    @endif
                    @if ($firstScheduled)
                        <p class="mt-2 flex flex-wrap items-center gap-x-2">@include('financial-plans._clock') İlk planlanan otomatik oluşturma <strong>{{ $firstScheduled['scheduled_date'] }}</strong></p>
                    @endif
                </div>
            </section>

            <div class="min-w-0 space-y-3">
                <section class="overflow-hidden rounded-2xl border border-emerald-200 bg-white" aria-labelledby="assessment-distribution-title">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-emerald-200 bg-emerald-50 px-4 py-2.5 text-emerald-950">
                        <h2 id="assessment-distribution-title" class="text-sm font-semibold">Dağıtım Önizlemesi</h2>
                        <p class="text-xs">{{ count($summary['shares']) }} daire</p>
                    </div>
                    @if ($shareGroups->isNotEmpty())
                        <ul role="list" class="max-h-64 divide-y divide-slate-100 overflow-auto">
                            @foreach ($shareGroups as $cents => $unitCount)
                                <li class="flex flex-wrap items-baseline justify-between gap-2 px-4 py-2.5 text-sm">
                                    <span class="text-slate-700">{{ $unitCount }} daire</span>
                                    <strong class="whitespace-nowrap tabular-nums text-slate-900">{{ number_format($cents / 100, 2, ',', '.') }} ₺ / daire</strong>
                                </li>
                            @endforeach
                        </ul>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-4 py-2.5">
                            <span class="text-xs text-slate-600">Tüm taksitlerin daire başına toplamı</span>
                            <button type="button" data-period-accounts="shares" aria-haspopup="dialog" aria-controls="period-accounts-dialog" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40">Daire paylarını göster</button>
                        </div>
                    @else
                        <p class="px-4 py-3 text-sm text-slate-600">Dağıtımda daire kaydı yok.</p>
                    @endif
                </section>

                <section class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm" aria-label="Borç türü ve kategori">
                    <h2 class="font-semibold text-slate-900">{{ \App\Models\AssessmentPlan::debtTypeLabel($proposed->due_type) }}</h2>
                    <p class="mt-1 text-slate-700">{{ $proposed->due_type === \App\Enums\DueType::MalikPayi ? 'Yalnızca malikler borçlandırılır.' : 'İlgili dönemde kiracı varsa kiracıya, yoksa malike borçlandırılır.' }}</p>
                    <p class="mt-2 break-words border-t border-slate-200 pt-2 text-xs text-slate-600">
                        @if ($summary['category']['is_new'])
                            Onayınızla “{{ $summary['category']['name'] }}” kategorisi oluşturulacak.
                            Kullanım: {{ \App\Models\AssessmentPlan::debtTypeLabel($proposed->due_type) }} · Gider Girişi.
                            Gider Türü: {{ ($proposed->due_type === \App\Enums\DueType::Aidat ? \App\Enums\ExpenseRelation::Aidat : \App\Enums\ExpenseRelation::MalikPayi)->label() }}.
                        @else
                            İşin kategorisi · <strong>{{ $summary['category']['name'] }}</strong>
                        @endif
                    </p>
                </section>
            </div>
        </div>

        @if ($hasPastChoice || $hasCurrentChoice)
            <div @class(['grid gap-4', 'md:grid-cols-2' => $hasPastChoice && $hasCurrentChoice])>
                @if ($hasPastChoice)
                    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="assessment-past-title">
                        <h2 id="assessment-past-title" class="mb-2 text-sm font-semibold text-slate-900">Geçmiş Aylar</h2>
                        <p class="mb-3 text-sm text-slate-600">Geçmiş aylarda {{ $summary['past_count'] }} taksit oluşturulmayı bekliyor.</p>
                        <input type="hidden" name="include_past_installments" value="0">
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm font-medium text-slate-800 hover:bg-slate-50 has-checked:border-emerald-300 has-checked:bg-emerald-50">
                            <input type="checkbox" name="include_past_installments" value="1" @checked($summary['include_past']) class="mt-0.5 accent-emerald-600">
                            Geçmiş aylara ait taksitleri de oluştur
                        </label>
                    </section>
                @endif
                @if ($hasCurrentChoice)
                    <fieldset class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="assessment-current-title">
                        <h2 id="assessment-current-title" class="mb-2 text-sm font-semibold text-slate-900">Bu Ay</h2>
                        <p class="mb-3 text-sm text-slate-600">Oluşturma günü geldi veya geçti. Bekleyen taksitler için seçiminizi yapın.</p>
                        @foreach (['create' => 'Bu ayın taksitlerini oluştur', 'skip' => 'Bu ayı atla'] as $value => $label)
                            <label class="mt-2 flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm font-medium text-slate-800 hover:bg-slate-50 has-checked:border-emerald-300 has-checked:bg-emerald-50">
                                <input type="radio" name="current_month_action" value="{{ $value }}" @checked($summary['current_action'] === $value) required class="mt-0.5 accent-emerald-600">
                                {{ $label }}
                            </label>
                        @endforeach
                        <p class="mt-2 text-xs text-slate-600">Atlanan ay otomatik oluşturulmaz.</p>
                    </fieldset>
                @endif
            </div>
        @endif

        <details open class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <summary class="cursor-pointer border-b border-slate-100 px-4 py-4 text-sm font-semibold text-slate-900">Taksitlere Göre İşlem Dökümü</summary>
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs text-slate-600">
                        <tr>
                            <th scope="col" class="px-4 py-3">Taksit</th>
                            <th scope="col" class="px-4 py-3">Son Ödeme</th>
                            <th scope="col" class="px-4 py-3">Planlanan Oluşturma</th>
                            <th scope="col" class="px-4 py-3">İşlem</th>
                            <th scope="col" class="px-4 py-3">Mevcut Borç</th>
                            @if ($createsDebts)
                                <th scope="col" class="px-4 py-3 text-right">Şimdi Oluşturulacak</th>
                            @endif
                            <th scope="col" class="px-4 py-3">Ayrıntılar</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($summary['rows'] as $row)
                            <tr>
                                <th scope="row" class="px-4 py-3 font-medium text-slate-900">{{ $row['sequence'] }}. Taksit <span class="mt-1 block break-words text-xs font-normal text-slate-600">{{ $row['description'] }}</span></th>
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ $row['date'] }}</td>
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ $row['status'] === 'Zamanı bekleniyor' ? $row['scheduled_date'] : '—' }}</td>
                                <td class="px-4 py-3">@include('assessment-plans._confirmation-installment-status')</td>
                                <td class="px-4 py-3 tabular-nums">{{ $row['existing'] }}</td>
                                @if ($createsDebts)
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                        @if ($row['count'])
                                            <strong>{{ number_format($row['amount'], 2, ',', '.') }} ₺</strong><span class="block text-xs text-slate-600">{{ $row['count'] }} borç</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                @endif
                                <td class="px-4 py-3">@include('assessment-plans._summary-accounts')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="divide-y divide-slate-100 md:hidden">
                @foreach ($summary['rows'] as $row)
                    <article class="min-w-0 p-4 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-semibold text-slate-900">{{ $row['sequence'] }}. Taksit</h3>
                            @include('assessment-plans._confirmation-installment-status')
                        </div>
                        <p class="mt-1 break-words text-slate-600">{{ $row['description'] }}</p>
                        <dl class="mt-3 grid grid-cols-2 gap-2 text-xs">
                            <div><dt class="text-slate-600">Son Ödeme</dt><dd class="mt-0.5 font-medium tabular-nums">{{ $row['date'] }}</dd></div>
                            @if ($row['status'] === 'Zamanı bekleniyor')
                                <div><dt class="text-slate-600">Planlanan Oluşturma</dt><dd class="mt-0.5 font-medium tabular-nums">{{ $row['scheduled_date'] }}</dd></div>
                            @endif
                            @if ($row['existing'])
                                <div><dt class="text-slate-600">Mevcut Borç</dt><dd class="mt-0.5 font-medium tabular-nums">{{ $row['existing'] }}</dd></div>
                            @endif
                            @if ($row['count'])
                                <div class="col-span-2"><dt class="text-slate-600">Şimdi Oluşturulacak</dt><dd class="mt-0.5 font-semibold tabular-nums">{{ $row['count'] }} borç · {{ number_format($row['amount'], 2, ',', '.') }} ₺</dd></div>
                            @endif
                        </dl>
                        <div class="mt-3">@include('assessment-plans._summary-accounts')</div>
                    </article>
                @endforeach
            </div>
        </details>

        <div class="flex flex-wrap items-center justify-end gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3">
            <p class="mr-auto text-xs text-slate-600">Son onayınıza kadar plan, taksit ve borç kaydı yapılmaz.</p>
            <button type="submit" name="return_to_form" value="1" formnovalidate class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700">Forma Dön</button>
            <button id="confirm-assessment" type="submit" @disabled($awaitingCurrentChoice) class="rounded-xl bg-slate-950 px-5 py-2.5 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">{{ $createsDebts ? 'Onayla ve Kaydet' : 'Planı Kaydet' }}</button>
        </div>
    </form>

    <p data-preview-progress role="status" class="fixed bottom-4 right-4 z-50 rounded-xl bg-slate-950 px-4 py-3 text-sm font-semibold text-white shadow-lg" hidden></p>
    @include('assessment-plans._summary-accounts-dialog')
    @include('financial-plans._auto-refresh-preview', [
        'previewFormId' => 'assessment-confirm',
        'previewDecisionSelector' => 'input[name="current_month_action"], input[type="checkbox"][name="include_past_installments"]',
    ])
@endsection
