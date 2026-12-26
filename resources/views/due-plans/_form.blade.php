@php
    $formYear = $plan->exists ? $plan->plan_year : (int) old('plan_year', $selectedYear);
    if (! $plan->exists && ! in_array($formYear, $availableYears, true)) {
        $formYear = $selectedYear;
    }
@endphp

@if ($plan->exists)
    <input name="plan_id" type="hidden" value="{{ $plan->id }}">
@else
    <input name="creating_new" type="hidden" value="1">
@endif

@if ($plan->exists || count($availableYears) === 1)
    <input id="plan_year" name="plan_year" type="hidden" value="{{ $formYear }}">
@endif

<div class="grid items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(17rem,1fr)]">
    <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6" aria-labelledby="aidat-settings-title">
        <h2 id="aidat-settings-title" class="text-base font-semibold text-slate-900">İşlem Bilgileri</h2>

        @if (! $plan->exists && count($availableYears) > 1)
            <div class="mt-4 sm:max-w-48">
                <label for="plan_year" class="mb-1.5 block text-sm font-medium text-slate-700">Takvim Yılı</label>
                <select id="plan_year" name="plan_year" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($availableYears as $year)
                        <option value="{{ $year }}" @selected($year === $formYear)>{{ $year }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        @error('plan_year')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
                <label for="monthly_amount" class="mb-1.5 block text-sm font-medium text-slate-700">Aylık Dağıtılacak Toplam Tutar</label>
                <div class="relative">
                    <input id="monthly_amount" name="monthly_amount" type="number" min="0.01" step="0.01" required value="{{ old('monthly_amount', $plan->monthly_amount) }}" placeholder="0,00" class="w-full rounded-xl border border-slate-300 py-2.5 pl-3 pr-10 text-sm font-semibold focus:border-emerald-500 focus:outline-none">
                    <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-500" aria-hidden="true">₺</span>
                </div>
                @error('monthly_amount')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="distribution_type" class="mb-1.5 block text-sm font-medium text-slate-700">Dağıtım Yöntemi</label>
                <select id="distribution_type" name="distribution_type" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                    <option value="equal" @selected(old('distribution_type', $plan->distribution_type ?? 'equal') === 'equal')>Eşit dağıtım</option>
                    <option value="square_meters" @selected(old('distribution_type', $plan->distribution_type) === 'square_meters')>Metrekareye göre</option>
                    <option value="share_coefficient" @selected(old('distribution_type', $plan->distribution_type) === 'share_coefficient')>Gider Dağıtım Katsayısına Göre</option>
                </select>
                @error('distribution_type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
        <input type="hidden" name="round_to_integer" value="0">
        <label class="mt-3 inline-flex cursor-pointer items-center gap-2 py-1 text-sm text-slate-700">
            <input id="round_to_integer" name="round_to_integer" type="checkbox" value="1" @checked(old('round_to_integer', $plan->round_to_integer)) class="h-4 w-4 rounded border-slate-300 accent-emerald-600">
            Toplamı koruyarak tam TL dağıt
        </label>
        @error('round_to_integer')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror

        <div id="distribution-preview" class="mt-3 hidden overflow-hidden rounded-xl border border-emerald-200" aria-live="polite">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-emerald-200 bg-emerald-50 px-4 py-2.5">
                <h3 class="text-sm font-semibold text-emerald-950">Dağıtım Önizlemesi</h3>
                <span id="preview-total-label" class="text-xs text-emerald-900"></span>
            </div>
            <div id="preview-warning" class="hidden border-b border-amber-200 bg-amber-50 px-4 py-2 text-xs text-amber-800"></div>
            <div id="preview-groups" class="divide-y divide-slate-100"></div>
        </div>

        <div class="mt-5 border-t border-slate-100 pt-4">
            <h3 class="text-sm font-semibold text-slate-900">Oluşturma ve Durum</h3>
            <p id="aidat-days-help" class="mt-1 text-xs text-slate-600">Her iki alan için ayın 1–28. günleri seçilebilir.</p>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:gap-4">
                <div>
                    <label for="generate_day" class="mb-1.5 block text-sm font-medium text-slate-700">Oluşturma Günü</label>
                    <input id="generate_day" name="generate_day" type="number" min="1" max="28" required value="{{ old('generate_day', $plan->generate_day ?? 1) }}" aria-describedby="aidat-days-help" class="w-full max-w-36 rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                    @error('generate_day')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="due_day" class="mb-1.5 block text-sm font-medium text-slate-700">Son Ödeme Günü</label>
                    <input id="due_day" name="due_day" type="number" min="1" max="28" required value="{{ old('due_day', $plan->due_day ?? 20) }}" aria-describedby="aidat-days-help" class="w-full max-w-36 rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-emerald-500 focus:outline-none">
                    @error('due_day')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="mt-4">
                @include('financial-plans._plan-active-switch', ['inactivePlanHelp' => 'Pasif planda aidat oluşturulmaz.'])
            </div>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:p-5" aria-labelledby="aidat-description-title">
        <h2 id="aidat-description-title" class="text-sm font-semibold text-slate-900">Açıklama</h2>
        <p class="mt-2 text-sm font-medium text-slate-800">{{ $plan->name ?: 'Aidat Kararı' }}</p>
        <p class="mt-0.5 text-xs text-slate-600"><span id="aidat-plan-year-label">{{ $formYear }}</span> · 1 Ocak–31 Aralık</p>

        <div class="mt-3 rounded-xl border border-slate-200 bg-white p-3">
            <p class="text-xs text-slate-600">Oluşacak Aidat Açıklaması</p>
            <p id="aidat-description-example" class="mt-1 break-words text-sm font-semibold text-slate-900">{{ $formYear }} {{ now()->locale('tr')->isoFormat('MMMM') }} - Genel Aidat</p>
        </div>

        <dl class="mt-3 space-y-2 text-sm">
            <div class="rounded-xl border border-sky-200 bg-sky-50 px-3 py-2.5 text-sky-950">
                <dt class="font-semibold">Aidat kime yazılır?</dt>
                <dd class="mt-1 leading-relaxed">@include('dues._type-recipient', ['dueType' => \App\Enums\DueType::Aidat])</dd>
            </div>
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-emerald-950">
                <dt class="font-semibold">Aidat ne zaman oluşturulur?</dt>
                <dd class="mt-1 leading-relaxed">Aktif planın aidatları her ay belirlediğiniz oluşturma gününde <strong>otomatik oluşturulur</strong>.</dd>
            </div>
        </dl>
        <p class="mt-3 border-t border-slate-200 pt-3 text-xs text-slate-600">
            Borç Türü: {{ \App\Enums\DueType::Aidat->label() }} · Kategori: {{ $apartment->defaultAidatCategory?->name ?? 'Genel Aidat (tanımlı değil)' }}
        </p>
    </section>
</div>
<script>
    (() => {
        const planYearInput = document.getElementById('plan_year');
        const updateDescriptionExample = () => {
            const year = Number(planYearInput.value) || {{ now()->year }};
            document.getElementById('aidat-plan-year-label').textContent = year;
            document.getElementById('aidat-description-example').textContent = year + ' ' + @json(now()->locale('tr')->isoFormat('MMMM')) + ' - Genel Aidat';
        };
        planYearInput.addEventListener('input', updateDescriptionExample);
        updateDescriptionExample();

        const monthlyAmount = document.getElementById('monthly_amount');
        const distributionType = document.getElementById('distribution_type');
        const roundToInteger = document.getElementById('round_to_integer');
        const planId = monthlyAmount.form.elements.plan_id?.value;
        const preview = document.getElementById('distribution-preview');
        const groups = document.getElementById('preview-groups');
        const warning = document.getElementById('preview-warning');
        const total = document.getElementById('preview-total-label');
        let timer;
        let pending;

        const updateCalculation = () => {
            clearTimeout(timer);
            pending?.abort();
            warning.classList.add('hidden');
            groups.replaceChildren();
            total.textContent = '';
            const wholeLira = roundToInteger.checked;
            monthlyAmount.min = monthlyAmount.step = wholeLira ? '1' : '0.01';
            const showWarning = message => {
                warning.textContent = message;
                warning.classList.remove('hidden');
            };

            preview.classList.toggle('hidden', !monthlyAmount.value);
            if (!monthlyAmount.value) return;
            if (!monthlyAmount.validity.valid) {
                showWarning(wholeLira ? 'Tam TL dağıtımında aylık toplamı kuruşsuz girin.' : 'Geçerli bir aylık tutar girin.');
                return;
            }

            const request = new AbortController();
            pending = request;
            const url = new URL(@json(route('due-plans.distribution-preview')), window.location.origin);
            url.search = new URLSearchParams({
                plan_year: planYearInput.value,
                monthly_amount: monthlyAmount.value,
                distribution_type: distributionType.value,
                round_to_integer: wholeLira ? '1' : '0',
                ...(planId ? {plan_id: planId} : {}),
            });
            showWarning('Dağılım hesaplanıyor…');

            timer = setTimeout(async () => {
                try {
                    const response = await fetch(url, {headers: {'Accept': 'application/json'}, signal: request.signal});
                    const data = await response.json();
                    if (request.signal.aborted) return;
                    if (!response.ok) {
                        showWarning(Object.values(data.errors || {}).flat()[0] || 'Dağılım hesaplanamadı.');
                        return;
                    }
                    const money = new Intl.NumberFormat('tr-TR', {
                        minimumFractionDigits: wholeLira ? 0 : 2,
                        maximumFractionDigits: 2,
                    });
                    warning.classList.add('hidden');
                    total.textContent = money.format(data.total) + ' TL · ' + data.label;
                    if (!data.groups.length) {
                        showWarning('Bu dönem için borçlandırılacak uygun daire bulunamadı.');
                        return;
                    }

                    for (const group of data.groups) {
                        const row = document.createElement('div');
                        row.className = 'flex items-center justify-between gap-3 px-4 py-3 text-sm';
                        const label = document.createElement('span');
                        const weight = Number(group.weight).toLocaleString('tr-TR');
                        const type = url.searchParams.get('distribution_type');
                        label.className = 'text-slate-700';
                        label.textContent = (type === 'equal' ? 'Eşit dağıtım' : type === 'square_meters' ? weight + ' m²' : weight + ' çarpan')
                            + ' · ' + group.count + ' daire';
                        const amount = document.createElement('strong');
                        amount.className = 'text-slate-900 tabular-nums';
                        amount.textContent = money.format(group.amount) + ' TL / daire';
                        row.append(label, amount);
                        groups.append(row);
                    }
                } catch {
                    if (!request.signal.aborted) showWarning('Dağılım hesaplanamadı.');
                }
            }, 250);
        };

        monthlyAmount.addEventListener('input', updateCalculation);
        distributionType.addEventListener('change', updateCalculation);
        roundToInteger.addEventListener('change', updateCalculation);
        planYearInput.addEventListener('change', updateCalculation);
        updateCalculation();
    })();
</script>
