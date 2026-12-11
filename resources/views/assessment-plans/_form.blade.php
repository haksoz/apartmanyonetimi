@php
    $canEditSchedule = ! isset($plan) || $plan->canReviseDistribution();
    $schedule = isset($plan) ? $plan->scheduleSettings() : [];
    $minimumStartPeriod = $apartment->account_opening_date?->format('Y-m');
@endphp

<div class="grid items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(17rem,1fr)]">
    <div class="min-w-0 space-y-4">
        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6" aria-labelledby="debt-info-title">
            <h2 id="debt-info-title" class="mb-4 text-base font-semibold text-slate-900">İşlem Bilgileri</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="name" class="mb-2 block text-sm font-medium text-slate-600">Plan Adı <span class="text-red-500">*</span></label>
                    <input id="name" name="name" value="{{ old('name', $plan->name ?? '') }}" required maxlength="255" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                    @error('name')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                @unless (isset($plan))
                    <div>
                        <label for="due_type" class="mb-2 block text-sm font-medium text-slate-600">Borç Türü <span class="text-red-500">*</span></label>
                        <select id="due_type" name="due_type" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                            @foreach (\App\Models\AssessmentPlan::debtTypes() as $type)
                                <option value="{{ $type->value }}" data-selects-category="{{ $type->selectsCategory() ? '1' : '0' }}" @selected(old('due_type', 'malik_payi') === $type->value)>{{ \App\Models\AssessmentPlan::debtTypeLabel($type) }}</option>
                            @endforeach
                        </select>
                        @error('due_type')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    @include('assessment-plans._work-category')
                @endunless
            </div>
            <div class="mt-5 grid grid-cols-2 gap-4 border-t border-slate-100 pt-4 md:grid-cols-4">
                @if (! $canEditSchedule)
                    <div>
                        <p class="mb-2 text-sm font-medium text-slate-600">Dağıtılacak Toplam Tutar</p>
                        <p class="text-sm font-semibold tabular-nums text-slate-900">{{ number_format($plan->total_amount, 2, ',', '.') }} ₺</p>
                    </div>
                    <div>
                        <p class="mb-2 text-sm font-medium text-slate-600">Taksit Sayısı</p>
                        <p class="text-sm font-medium text-slate-900">{{ $plan->installment_count }}</p>
                    </div>
                    <div class="col-span-2">
                        <p class="mb-2 text-sm font-medium text-slate-600">Dağıtım Yöntemi</p>
                        <p class="text-sm font-medium text-slate-900">{{ match ($plan->distribution_type) { 'square_meters' => 'Metrekareye göre', 'share_coefficient' => 'Gider Dağıtım Katsayısına Göre', default => 'Eşit dağıtım' } }}</p>
                    </div>
                @else
                    <div>
                        <label for="total_amount" class="mb-2 block text-sm font-medium text-slate-600">Dağıtılacak Toplam Tutar</label>
                        <div class="relative">
                            <input id="total_amount" type="number" name="total_amount" step="{{ isset($plan) && fmod((float) $plan->total_amount, 1) !== 0.0 ? '0.01' : '1' }}" min="{{ isset($plan) && (float) $plan->total_amount < 1 ? '0.01' : '1' }}" value="{{ old('total_amount', $plan->total_amount ?? '') }}" required placeholder="0" class="w-full rounded-xl border border-slate-300 py-2.5 pl-3 pr-10 text-sm font-semibold focus:border-emerald-500 focus:outline-none">
                            <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-500" aria-hidden="true">₺</span>
                        </div>
                        @error('total_amount')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                        <div>
                            <label for="installment_count" class="mb-2 block text-sm font-medium text-slate-600">Taksit Sayısı</label>
                            <input id="installment_count" type="number" name="installment_count" min="1" max="60" value="{{ old('installment_count', $schedule['installment_count'] ?? 5) }}" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                            @error('installment_count')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                    <div class="col-span-2">
                        <label for="distribution_type" class="mb-2 block text-sm font-medium text-slate-600">Dağıtım Yöntemi</label>
                        <select id="distribution_type" name="distribution_type" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                            @foreach (['equal' => 'Eşit dağıtım', 'square_meters' => 'Metrekareye göre', 'share_coefficient' => 'Gider Dağıtım Katsayısına Göre'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('distribution_type', $schedule['distribution_type'] ?? 'equal') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('distribution_type')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                @endif
            </div>
            @if (! $canEditSchedule)
                <p class="text-xs text-slate-600">Tutar, taksit sayısı ve dağıtım yöntemi plan oluşturulurken belirlenir.</p>
            @endif
            <div class="mt-3 min-w-0">
                @if (! $canEditSchedule)
                    @include('assessment-plans._saved-distribution', ['savedDistributionTitle' => 'Kaydedilen Dağıtım'])
                @else
                    @include('assessment-plans._distribution-preview')
                @endif
            </div>
            <div class="mt-5 border-t border-slate-100 pt-4">
                <h3 class="mb-3 text-sm font-semibold text-slate-900">Taksit Takvimi</h3>
                <div class="grid grid-cols-2 gap-4">
                    @if (! $canEditSchedule)
                        <div class="col-span-2">
                            <dl class="grid grid-cols-2 gap-4 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm">
                                <div><dt class="text-xs text-slate-500">Başlangıç Ayı</dt><dd class="mt-1 text-slate-700">{{ $plan->installments->first()?->due_date?->format('m.Y') ?? '—' }}</dd></div>
                                <div><dt class="text-xs text-slate-500">Son Taksit Tarihi</dt><dd class="mt-1 text-slate-700">{{ $plan->installments->last()?->due_date?->format('d.m.Y') ?? '—' }}</dd></div>
                                @if ($plan->installments->count() > 1)
                                    <div><dt class="text-xs text-slate-500">Taksit Aralığı (ay)</dt><dd class="mt-1 text-slate-700">{{ (int) $plan->installments->first()->due_date->copy()->startOfMonth()->diffInMonths($plan->installments->get(1)->due_date->copy()->startOfMonth()) }}</dd></div>
                                @endif
                            </dl>
                        </div>
                    @else
                        <div class="min-w-0">
                            @php
                                $defaultStartPeriod = max($schedule['start_period'] ?? now()->addMonthNoOverflow()->format('Y-m'), $minimumStartPeriod ?? '');
                                $startPeriod = old('start_period', $defaultStartPeriod);
                                if (! is_string($startPeriod) || ! preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $startPeriod) || $startPeriod < ($minimumStartPeriod ?? '')) {
                                    $startPeriod = $defaultStartPeriod;
                                }
                            @endphp
                            <label id="assessment-start-period-label" for="assessment-start-period" class="mb-2 block text-sm font-medium text-slate-600">Başlangıç Ayı</label>
                            <input id="assessment-start-period" type="month" name="start_period" value="{{ $startPeriod }}" @if ($minimumStartPeriod) min="{{ $minimumStartPeriod }}" @endif required aria-describedby="assessment-start-period-help" class="min-w-0 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                            <button type="button" id="assessment-start-period-open" hidden aria-haspopup="dialog" aria-labelledby="assessment-start-period-label assessment-start-period-text" aria-describedby="assessment-start-period-help" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-left text-sm hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-emerald-600">
                                <span id="assessment-start-period-text">{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $startPeriod)->locale('tr')->translatedFormat('F Y') }}</span>
                            </button>
                            <p id="assessment-start-period-help" class="mt-2 text-xs text-slate-500">
                                @if ($minimumStartPeriod)
                                    En erken {{ $apartment->account_opening_date->locale('tr')->translatedFormat('F Y') }} seçilebilir.
                                @else
                                    İlk taksidin ait olduğu ayı seçin.
                                @endif
                            </p>
                            @error('start_period')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                            <div>
                                <label for="due_interval_months" class="mb-2 block text-sm font-medium text-slate-600">Taksit Aralığı (ay)</label>
                                <input id="due_interval_months" type="number" name="due_interval_months" min="1" max="12" value="{{ old('due_interval_months', $schedule['due_interval_months'] ?? 1) }}" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                                @error('due_interval_months')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                    @endif
                    <div>
                        <label for="generate_day" class="mb-2 block text-sm font-medium text-slate-700">Oluşturma Günü</label>
                        <input id="generate_day" type="number" name="generate_day" min="1" max="28" value="{{ old('generate_day', $plan->generate_day ?? 1) }}" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                        <p class="mt-2 text-xs text-slate-500">Zamanlı planda taksit, vade ayının seçilen gününde oluşturulur (1–28).</p>
                        @error('generate_day')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="due_day" class="mb-2 block text-sm font-medium text-slate-600">Son Ödeme Günü</label>
                        @if (! $canEditSchedule)
                            <p class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700">{{ $plan->installments->first()?->due_date?->day ?? '—' }}</p>
                            <p class="mt-2 text-xs text-slate-500">Mevcut taksitlerin vadeleri korunur.</p>
                        @else
                            <input id="due_day" type="number" name="due_day" min="1" max="28" value="{{ old('due_day', $schedule['due_day'] ?? 10) }}" required aria-describedby="due-day-help" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                            <p id="due-day-help" class="mt-2 text-xs text-slate-500">Vade ayının 1–28. günleri seçilebilir.</p>
                            @error('due_day')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                        @endif
                    </div>
                </div>
            </div>
            <div class="mt-5 border-t border-slate-100 pt-4">
                <h3 class="mb-3 text-sm font-semibold text-slate-900">Oluşturma ve Durum</h3>
                <div class="grid gap-4 md:grid-cols-2">
                    @if ($canEditSchedule)
                        @php $generationMode = old('generation_mode', $schedule['generation_mode'] ?? 'on_schedule'); @endphp
                        <details id="assessment-generation-options" class="rounded-xl border border-slate-200 bg-slate-50 p-3 md:col-span-2" @if ($generationMode === 'create_all_now' || $errors->has('generation_mode')) open @endif>
                            <summary class="cursor-pointer text-sm text-slate-700">
                                <span class="font-medium">Oluşturma yöntemi</span>
                                <span class="text-slate-500">·</span>
                                <strong id="assessment-generation-label">{{ $generationMode === 'create_all_now' ? 'Tümünü şimdi oluştur' : 'Zamanı geldikçe oluştur' }}</strong>
                            </summary>
                            <fieldset class="mt-3 min-w-0" aria-label="Oluşturma yöntemi">
                                <div class="grid gap-3 sm:grid-cols-2">
                                    @foreach (['on_schedule' => ['Zamanı geldikçe oluştur', 'Taksitler kendi aylarında oluşturulur.'], 'create_all_now' => ['Tümünü şimdi oluştur', 'Onayladığınızda gelecek taksitler de bugünden borç olarak yazılır.']] as $value => $option)
                                        <label class="cursor-pointer">
                                            <input type="radio" name="generation_mode" value="{{ $value }}" data-generation-label="{{ $option[0] }}" @checked($generationMode === $value) class="peer sr-only">
                                            <span class="block h-full rounded-xl border border-slate-200 bg-white p-3 peer-checked:border-emerald-500 peer-checked:bg-emerald-50 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-600"><span class="block text-sm font-semibold text-slate-800">{{ $option[0] }}</span><span class="mt-1 block text-xs text-slate-600">{{ $option[1] }}</span></span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            @error('generation_mode')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                        </details>
                        <p id="assessment-past-schedule" role="status" hidden class="rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-950 md:col-span-2">
                            <strong>Tümünü şimdi oluştur</strong><span class="mt-1 block">Tüm taksitler geçmiş aylara ait. Borçlar son onayınızla oluşturulacak.</span>
                        </p>
                    @else
                        <div class="md:col-span-2">
                            <p class="mb-2 text-sm font-medium text-slate-600">Oluşturma Yöntemi</p>
                            <p class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700">{{ $plan->createsOnSchedule() ? 'Zamanı geldikçe oluştur' : 'Tümünü şimdi oluştur' }}</p>
                        </div>
                    @endif
                    <p class="text-xs text-slate-600 md:col-span-2">Geçmişte veya bu ay oluşturulabilecek taksitler varsa seçiminizi kayıt öncesi özette yapabilirsiniz.</p>
                    <div class="md:col-span-2">
                        @include('financial-plans._plan-active-switch', ['inactivePlanHelp' => 'Pasif planda taksit borcu oluşturulmaz.'])
                    </div>
                </div>
            </div>
        </section>
    </div>
    <section class="min-w-0 rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:p-5" aria-labelledby="description-title">
        <h2 id="description-title" class="mb-3 text-sm font-semibold text-slate-900">Açıklama</h2>
        <div class="rounded-xl border border-slate-200 bg-white p-3">
            <p class="mb-1 text-xs font-medium text-slate-500">Oluşacak Borç Açıklaması</p>
            <p id="assessment-description-example" class="break-words text-sm font-semibold text-slate-800" aria-live="polite">{{ old('name', $plan->name ?? '') ?: 'Plan adı' }} 1/{{ old('installment_count', $plan->installment_count ?? 5) }}</p>
            <p class="mt-2 text-xs text-slate-500">Plan adı ve taksit sırasına göre otomatik oluşturulur.</p>
        </div>
        <div class="mt-3">
            @include('financial-plans._debt-audience', [
                'targetType' => $plan->due_type->value ?? old('due_type', 'malik_payi'),
                'switchable' => ! isset($plan),
                'emphasized' => true,
            ])
        </div>
        <div class="mt-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-sm text-emerald-950">
            <h3 class="font-semibold">Borç ne zaman oluşturulur?</h3>
            @php $allNow = old('generation_mode', $schedule['generation_mode'] ?? 'on_schedule') === 'create_all_now'; @endphp
            <p id="assessment-scheduled-help" class="mt-1 leading-relaxed" @if ($allNow) hidden @endif>Aktif planda taksitler, vade ayının seçilen gününde <strong>otomatik oluşturulur</strong>.</p>
            <p id="assessment-all-now-help" class="mt-1 leading-relaxed" @unless ($allNow) hidden @endunless>Özette yer alan taksit borçları <strong>son onayla</strong> oluşturulur.</p>
        </div>
        @isset($plan)
            <dl class="mt-3 space-y-2 border-t border-slate-200 pt-3 text-sm">
                <div><dt class="text-xs text-slate-600">Borç Türü</dt><dd class="font-medium text-slate-900">{{ \App\Models\AssessmentPlan::debtTypeLabel($plan->due_type) }}</dd></div>
                <div><dt class="text-xs text-slate-600">İşin Kategorisi</dt><dd class="font-medium text-slate-900">{{ $plan->category?->name ?? '—' }}</dd></div>
            </dl>
        @endisset
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const name = document.getElementById('name');
                const count = document.getElementById('installment_count');
                const example = document.getElementById('assessment-description-example');
                const generationLabel = document.getElementById('assessment-generation-label');
                const update = () => {
                    const total = count ? (count.validity.valid && count.value ? count.value : '…') : @json($plan->installment_count ?? 5);
                    example.textContent = (name.value.trim() || 'Plan adı') + ' 1/' + total;
                };
                name.addEventListener('input', update);
                count?.addEventListener('input', update);
                if (generationLabel) {
                    const start = document.getElementById('assessment-start-period');
                    const interval = document.getElementById('due_interval_months');
                    const options = document.getElementById('assessment-generation-options');
                    const pastNotice = document.getElementById('assessment-past-schedule');
                    const scheduledHelp = document.getElementById('assessment-scheduled-help');
                    const allNowHelp = document.getElementById('assessment-all-now-help');
                    const scheduled = options.querySelector('[value="on_schedule"]');
                    const allNow = options.querySelector('[value="create_all_now"]');
                    const currentMonth = {{ now()->year * 12 + now()->month }};
                    let preferredMode = allNow.checked ? allNow : scheduled;
                    const updateGenerationMode = () => {
                        const [year, month] = start.value.split('-').map(Number);
                        const lastMonth = year * 12 + month + (Number(count.value) - 1) * Number(interval.value);
                        const allPast = count.validity.valid && interval.validity.valid && lastMonth < currentMonth;
                        const selected = allPast ? allNow : preferredMode;

                        scheduled.disabled = allPast;
                        selected.checked = true;
                        generationLabel.textContent = selected.dataset.generationLabel;
                        options.hidden = allPast;
                        pastNotice.hidden = !allPast;
                        scheduledHelp.hidden = selected === allNow;
                        allNowHelp.hidden = selected === scheduled;
                    };
                    [scheduled, allNow].forEach(option => option.addEventListener('change', () => {
                        preferredMode = option;
                        updateGenerationMode();
                    }));
                    [start, count, interval].forEach(input => {
                        input.addEventListener('input', updateGenerationMode);
                        input.addEventListener('change', updateGenerationMode);
                    });
                    updateGenerationMode();
                }
                update();
            });
        </script>
    </section>
</div>
<div class="flex flex-wrap items-center justify-end gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3">
    <p class="mr-auto text-xs text-slate-500">Son onayınıza kadar kayıt yapılmaz.</p>
    <a href="{{ isset($plan) ? route('assessment-plans.show', $plan) : route('financial-plans.index') }}" class="rounded-xl border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700">İptal</a>
    <button type="submit" class="rounded-xl bg-slate-950 px-5 py-3 text-sm font-semibold text-white">Kayıt Öncesi Özeti İncele</button>
</div>
