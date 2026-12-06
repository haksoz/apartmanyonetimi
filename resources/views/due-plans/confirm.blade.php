@extends('layouts.app')

@section('content_width', 'max-w-none')

@section('content')
    @php
        $canChooseCurrent = $summary['current']['can_skip'] ?? false;
        $hasChoices = $summary['past']['eligible'] || $canChooseCurrent;
        $createsDues = $summary['count'] > 0;
        $firstScheduled = collect($summary['rows'])->first(fn ($row) => $row['scheduled_for'] !== null);
        $distributionPreview = $summary['distribution_preview'];
    @endphp
    <div class="mb-6 flex min-w-0 flex-wrap items-start justify-between gap-3 sm:items-center">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-slate-950">
                <span class="block sm:inline">{{ $planYear }} Aidat Planı</span>
                <span class="hidden font-normal text-slate-400 sm:inline"> / </span>
                <span class="block text-lg font-semibold text-slate-800 sm:inline">Kayıt Öncesi Özet</span>
            </h1>
            <p class="mt-1 text-sm text-slate-600">Henüz kayıt yapılmadı. {{ $hasChoices ? 'Oluşturulacak dönemleri seçip işlem özetini kontrol edin.' : 'Planı kaydetmeden önce dönem takvimini kontrol edin.' }}</p>
        </div>
        <div class="flex shrink-0 items-center justify-end gap-2">
            @if ($hasChoices)
                <button id="refresh-plan-summary" type="submit" form="aidat-plan-confirm" name="update_summary" value="1" formnovalidate class="rounded-xl border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700">Özeti Güncelle</button>
            @endif
            <button type="submit" form="aidat-plan-confirm" name="return_to_form" value="1" formnovalidate aria-label="Forma geri dön" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-3 py-3 text-sm font-semibold text-slate-700 sm:px-4">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7 7-7-7 7-7" /></svg>
                <span>Forma Dön</span>
            </button>
        </div>
    </div>
    @if ($changed)
        <p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Plan veya hesap bilgileri değişti. Güncellenen özeti tekrar kontrol edip onaylayın.</p>
    @endif

    <form id="aidat-plan-confirm" method="POST" action="{{ route('due-plans.store') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="confirmation_token" value="{{ $token }}">

        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(17rem,1fr)]">
            <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="plan-summary-title">
                <h2 id="plan-summary-title" class="mb-3 text-base font-semibold text-slate-900">İşlem Özeti</h2>
                <dl class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-600">Aylık Dağıtılacak Toplam Tutar</dt>
                        <dd class="mt-1 text-lg font-bold tabular-nums text-slate-900">{{ number_format($proposed->monthly_amount_resolved, 2, ',', '.') }} ₺</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600">Dağıtım Yöntemi</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $proposed->distribution_label }}</dd>
                        @if ($proposed->round_to_integer)
                            <dd class="mt-1 text-xs text-slate-600">Daire payları tam TL’ye yuvarlanır.</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600">Vade Günü</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900">Her ayın {{ $proposed->due_day }}. günü</dd>
                    </div>
                </dl>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-emerald-950 sm:p-4">
                    @if ($createsDues)
                        <div id="summary-totals" class="grid grid-cols-2 gap-4">
                            <div><p class="text-xs text-slate-600">Şimdi Oluşturulacak</p><p class="mt-1 text-xl font-bold text-slate-900">{{ $summary['count'] }} kayıt</p></div>
                            <div><p class="text-xs text-slate-600">Şimdi Oluşturulacak Toplam Tutar</p><p class="mt-1 text-xl font-bold text-slate-900">{{ number_format($summary['amount'], 2, ',', '.') }} ₺</p></div>
                        </div>
                        <p class="mt-3 text-xs text-slate-600">Yalnızca bu planın eksik aidatları oluşturulur. Mevcut borçlar değiştirilmez.</p>
                    @elseif (! $proposed->is_active)
                        <p class="text-sm">Plan pasif kaydedilecek. Aidat oluşturulmayacak.</p>
                    @elseif ($summary['current']['eligible'] && $summary['current']['action'] === null)
                        <p class="text-sm">Bu ay için seçiminizi yaptığınızda işlem özeti güncellenecek.</p>
                    @else
                        <p class="text-sm">Plan kaydedilecek. Bugün aidat oluşturulmayacak.</p>
                    @endif
                    @if ($firstScheduled)
                        <p class="mt-2 flex flex-wrap items-center gap-x-2 text-sm">@include('financial-plans._clock') İlk planlanan otomatik oluşturma <strong>{{ \Carbon\CarbonImmutable::parse($firstScheduled['scheduled_for'])->format('d.m.Y') }}</strong></p>
                    @endif
                </div>
            </section>

            <details open class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
                <summary class="cursor-pointer bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-950 sm:px-5">Dağıtım Önizlemesi · {{ $distributionPreview['label'] }}</summary>
                @if ($distributionPreview['groups'] === [])
                    <p class="border-t border-slate-100 px-5 py-4 text-sm text-slate-600">Bu dönemde seçilen yöntemle dağıtıma alınabilecek daire yok.</p>
                @else
                    <ul role="list" class="max-h-72 divide-y divide-slate-100 overflow-auto border-y border-emerald-200 bg-white">
                        @foreach ($distributionPreview['groups'] as $group)
                            <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 py-3 text-sm">
                                <span class="text-slate-800">
                                    @if ($proposed->distribution_type === \App\Models\DuePlan::DISTRIBUTION_EQUAL)
                                        <strong class="font-medium">Eşit dağıtım</strong>
                                    @else
                                        <strong class="font-medium">{{ rtrim(rtrim(number_format($group['weight'], 6, ',', '.'), '0'), ',') }} {{ $proposed->distribution_type === \App\Models\DuePlan::DISTRIBUTION_SQUARE_METERS ? 'm²' : 'çarpan' }}</strong>
                                    @endif
                                    <span class="text-slate-600">· {{ $group['count'] }} daire</span>
                                </span>
                                <strong class="whitespace-nowrap tabular-nums text-slate-900">{{ number_format($group['amount'], 2, ',', '.') }} ₺ / daire</strong>
                            </li>
                        @endforeach
                    </ul>
                    <p class="flex justify-between gap-3 px-5 py-3 text-sm font-semibold text-slate-900">
                        <span>Hesaplanan Dağıtım Toplamı</span>
                        <span class="whitespace-nowrap tabular-nums">{{ number_format($distributionPreview['total'], 2, ',', '.') }} ₺</span>
                    </p>
                @endif
            </details>
        </div>

        @if ($summary['past']['eligible'] || $summary['current']['eligible'])
            <div @class(['grid gap-4', 'md:grid-cols-2' => $summary['past']['eligible'] && $summary['current']['eligible']])>
                @if ($summary['past']['eligible'])
                <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="past-title">
                    <h2 id="past-title" class="mb-2 text-sm font-semibold text-slate-800">Geçmiş Aylar</h2>
                        <p class="mb-4 text-sm text-slate-500">{{ $summary['past']['months'] }} ayda {{ $summary['past']['count'] }} eksik kayıt · {{ number_format($summary['past']['amount'], 2, ',', '.') }} ₺</p>
                        <input type="hidden" name="include_past_periods" value="0">
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm font-medium text-slate-800 hover:bg-slate-50 has-checked:border-emerald-300 has-checked:bg-emerald-50">
                            <input id="include_past_periods" name="include_past_periods" type="checkbox" value="1" @checked($summary['past']['included']) aria-describedby="past-help" class="mt-0.5 rounded border-slate-300 accent-emerald-600">
                            Geçmiş aylara ait aidatları da oluştur
                        </label>
                        <p id="past-help" class="mt-2 text-xs text-slate-500">Yalnızca eksik aidatlar oluşturulur.</p>
                </section>
                @endif

                @if ($summary['current']['eligible'])
                <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="current-title">
                    <h2 id="current-title" class="mb-2 text-sm font-semibold text-slate-800">Bu Ay</h2>
                        <p class="mb-3 text-sm text-slate-500">{{ $summary['current']['label'] }} · {{ $summary['current']['count'] }} eksik kayıt · {{ number_format($summary['current']['amount'], 2, ',', '.') }} ₺</p>
                        @if ($canChooseCurrent)
                        <p class="mb-3 text-xs text-slate-500">Oluşturma günü geldi veya geçti. Bu ay için seçiminizi yapın.</p>
                        <label class="mb-2 flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm font-medium text-slate-800 hover:bg-slate-50 has-checked:border-emerald-300 has-checked:bg-emerald-50">
                            <input name="current_month_action" type="radio" value="create" required @checked($summary['current']['action'] === 'create') class="mt-0.5 accent-emerald-600">
                            Bu ayın eksik aidatlarını şimdi oluştur.
                        </label>
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm font-medium text-slate-800 hover:bg-slate-50 has-checked:border-emerald-300 has-checked:bg-emerald-50">
                            <input name="current_month_action" type="radio" value="skip" required @checked($summary['current']['action'] === 'skip') class="mt-0.5 accent-emerald-600">
                            Bu ayı atla, gelecek aydan başlat.
                        </label>
                        <p class="mt-2 text-xs text-slate-500">Atlanan ay otomatik oluşturulmaz.</p>
                        @else
                            <p class="rounded-xl border border-sky-200 bg-sky-50 px-3 py-2.5 text-sm text-sky-950">Aralık planın son ayı. Onayladığınızda bu ayın eksik aidatları oluşturulacak.</p>
                        @endif
                </section>
                @endif
            </div>
        @endif

        <details open class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <summary class="cursor-pointer border-b border-slate-100 px-5 py-4 text-sm font-semibold text-slate-900">Dönemlere Göre İşlem Dökümü</summary>
            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                        <th class="px-4 py-3">Açıklama</th><th class="px-4 py-3">Yapılacak İşlem</th><th class="px-4 py-3">Mevcut Kayıt</th>
                        <th class="px-4 py-3">Planlanan Oluşturma</th>
                        @if ($createsDues)
                        <th class="px-4 py-3">Şimdi Oluşturulacak</th><th class="px-4 py-3 text-right">Yeni Tutar</th>
                        <th scope="col" class="px-4 py-3 text-right">Ayrıntılar</th>
                        @endif
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($summary['rows'] as $row)
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $row['description'] }}</td>
                                <td class="px-4 py-3">@include('due-plans._confirmation-period-status')</td>
                                <td class="px-4 py-3">{{ $row['existing'] }}</td>
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ $row['scheduled_for'] ? \Carbon\CarbonImmutable::parse($row['scheduled_for'])->format('d.m.Y') : '—' }}</td>
                                @if ($createsDues)
                                <td class="px-4 py-3">{{ $row['count'] ?: '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $row['count'] ? number_format($row['amount'], 2, ',', '.').' ₺' : '—' }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($row['count'])
                                        <button type="button" data-period-accounts="{{ $row['period'] }}" aria-haspopup="dialog" aria-controls="period-accounts-dialog" aria-label="{{ $row['label'] }} hesaplarını ve tutarlarını göster" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">Hesapları ve tutarları göster</button>
                                    @endif
                                </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="divide-y divide-slate-100 md:hidden">
                @foreach ($summary['rows'] as $row)
                    <article class="min-w-0 p-4 text-sm">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <h3 class="font-semibold text-slate-900">{{ $row['description'] }}</h3>
                            @include('due-plans._confirmation-period-status')
                        </div>
                        <dl class="mt-3 grid grid-cols-2 gap-3 text-xs">
                            <div><dt class="text-slate-500">Mevcut Kayıt</dt><dd class="mt-1 font-medium tabular-nums text-slate-900">{{ $row['existing'] }}</dd></div>
                            @if ($row['scheduled_for'])
                                <div><dt class="text-slate-500">Planlanan Oluşturma</dt><dd class="mt-1 font-medium tabular-nums text-slate-900">{{ \Carbon\CarbonImmutable::parse($row['scheduled_for'])->format('d.m.Y') }}</dd></div>
                            @endif
                            @if ($row['count'])
                            <div><dt class="text-slate-500">Şimdi Oluşturulacak</dt><dd class="mt-1 font-medium tabular-nums text-slate-900">{{ $row['count'] }}</dd></div>
                            <div class="col-span-2"><dt class="text-slate-500">Yeni Tutar</dt><dd class="mt-1 break-all text-sm font-semibold tabular-nums text-slate-900">{{ number_format($row['amount'], 2, ',', '.') }} ₺</dd></div>
                            @endif
                        </dl>
                        @if ($row['count'])
                            <div class="mt-3 text-right">
                                <button type="button" data-period-accounts="{{ $row['period'] }}" aria-haspopup="dialog" aria-controls="period-accounts-dialog" aria-label="{{ $row['label'] }} hesaplarını ve tutarlarını göster" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">Hesapları ve tutarları göster</button>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        </details>

        <div class="flex flex-wrap items-center justify-end gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3">
            <p class="mr-auto text-xs text-slate-500">Son onayınıza kadar plan ve borçlar kaydedilmez.</p>
            <button type="submit" name="return_to_form" value="1" formnovalidate class="rounded-xl border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700">İptal</button>
            <button id="confirm-plan-button" type="submit" @disabled($summary['current']['eligible'] && $summary['current']['action'] === null) class="rounded-xl bg-slate-950 px-5 py-3 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">{{ $createsDues ? 'Onayla ve Kaydet' : 'Planı Kaydet' }}</button>
        </div>
    </form>
    <p id="plan-summary-progress" role="status" class="fixed bottom-4 right-4 z-50 rounded-xl bg-slate-950 px-4 py-3 text-sm font-semibold text-white shadow-lg" hidden></p>
    @include('due-plans._summary-accounts-dialog')
    <script>
        (() => {
            const form = document.getElementById('aidat-plan-confirm');
            const refresh = document.getElementById('refresh-plan-summary');
            const progress = document.getElementById('plan-summary-progress');
            if (!refresh || typeof form.requestSubmit !== 'function') return;

            refresh.hidden = true;
            form.querySelectorAll('input[name="current_month_action"], #include_past_periods').forEach(input => {
                input.addEventListener('change', () => form.requestSubmit(refresh));
            });

            form.addEventListener('submit', event => {
                if (event.submitter !== refresh) return;

                form.inert = true;
                progress.hidden = false;
                progress.textContent = 'İşlem özeti güncelleniyor…';
            });

            window.addEventListener('pageshow', () => {
                form.inert = false;
                progress.hidden = true;
                progress.textContent = '';
            });
        })();
    </script>
@endsection
