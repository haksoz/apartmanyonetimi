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
        <label class="mt-3 inline-flex cursor-pointer items-center gap-2 py-1 text-sm text-slate-700">
            <input id="round_to_integer" name="round_to_integer" type="checkbox" value="1" @checked(old('round_to_integer', $plan->round_to_integer)) class="h-4 w-4 rounded border-slate-300 accent-emerald-600">
            Daire paylarını tam TL’ye yuvarla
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
            <label for="is_active" class="mt-4 flex cursor-pointer items-center justify-between gap-3 rounded-xl bg-slate-50 px-3 py-2.5">
                <span>
                    <span class="block text-sm font-medium text-slate-800">Plan aktif</span>
                    <span id="active-help" class="block text-xs text-slate-600">Pasif planda aidat oluşturulmaz.</span>
                </span>
                <span class="relative inline-flex shrink-0 items-center">
                    <input type="hidden" name="is_active" value="0">
                    <input id="is_active" name="is_active" type="checkbox" value="1" role="switch" aria-label="Plan aktif" aria-describedby="active-help" @checked(old('is_active', $plan->is_active ?? true)) class="peer sr-only">
                    <span class="h-6 w-11 rounded-full bg-slate-300 transition-colors peer-checked:bg-emerald-700 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-500 peer-focus-visible:ring-offset-2 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:transition-transform after:content-[''] peer-checked:after:translate-x-5"></span>
                </span>
            </label>
            @error('is_active')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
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
                <dd class="mt-1 leading-relaxed">Aidat, dönemde kiracı varsa <strong>kiracıya</strong>, yoksa <strong>kat malikine</strong> yazılır.</dd>
            </div>
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-emerald-950">
                <dt class="font-semibold">Aidat ne zaman oluşturulur?</dt>
                <dd class="mt-1 leading-relaxed">Aktif planın aidatları her ay belirlediğiniz oluşturma gününde <strong>otomatik oluşturulur</strong>.</dd>
            </div>
        </dl>
        <p class="mt-3 border-t border-slate-200 pt-3 text-xs text-slate-600">Kategori · {{ $apartment->defaultAidatCategory?->name ?? 'Genel Aidat (tanımlı değil)' }}</p>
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

        const unitsData = [
            @foreach ($units as $u)
            {
                label: {!! json_encode(($u->block ? $u->block . '/' : '') . $u->unit_no) !!},
                sqm: {{ (float) ($u->square_meters ?? 0) }},
                coef: {{ (float) ($u->share_coefficient ?? 0) }}
            }@if (!$loop->last),@endif
            @endforeach
        ];

        const monthlyAmount = document.getElementById('monthly_amount');
        const distributionType = document.getElementById('distribution_type');
        const roundToInteger = document.getElementById('round_to_integer');

        const formatMoney = (amount, fractionDigits = 2) => {
            const n = Number(amount);
            if (! Number.isFinite(n)) {
                return '—';
            }
            return new Intl.NumberFormat('tr-TR', {
                minimumFractionDigits: fractionDigits,
                maximumFractionDigits: fractionDigits
            }).format(n) + ' TL';
        };

        const getActiveUnits = (distType) => {
            return unitsData.filter(u => {
                if (distType === 'square_meters') return Number(u.sqm) > 0;
                if (distType === 'share_coefficient') return Number(u.coef) > 0;
                return true;
            });
        };

        const getTotalWeight = (activeUnits, distType) => {
            return activeUnits.reduce((s, u) => {
                if (distType === 'square_meters') return s + Number(u.sqm);
                if (distType === 'share_coefficient') return s + Number(u.coef);
                return s + 1;
            }, 0);
        };

        const getRoundedTotal = (total) => {
            const distType = distributionType.value;
            const activeUnits = getActiveUnits(distType);
            if (! total || total <= 0 || activeUnits.length === 0) return 0;

            const totalWeight = getTotalWeight(activeUnits, distType);
            if (! totalWeight || ! Number.isFinite(totalWeight)) return 0;

            const baseTotal = Math.ceil(total);
            let sum = 0;
            activeUnits.forEach(u => {
                const w = distType === 'equal' ? 1 : (distType === 'square_meters' ? Number(u.sqm) : Number(u.coef));
                sum += Math.ceil(baseTotal * w / totalWeight);
            });
            return sum;
        };

        const updateDistributionPreview = (total) => {
            const distType = distributionType.value;
            const previewEl = document.getElementById('distribution-preview');
            const groupsEl = document.getElementById('preview-groups');
            const warningEl = document.getElementById('preview-warning');
            const totalLbl = document.getElementById('preview-total-label');
            const round = roundToInteger?.checked;
            const baseTotal = round ? Math.ceil(total) : total;

            if (! baseTotal || baseTotal <= 0 || ! unitsData.length) {
                previewEl.classList.add('hidden');
                return;
            }

            const activeUnits = getActiveUnits(distType);
            const zeroCount = unitsData.length - activeUnits.length;
            if (distType !== 'equal' && zeroCount > 0) {
                warningEl.textContent = zeroCount + ' dairenin ' + (distType === 'square_meters' ? 'metrekare' : 'gider dağıtım katsayısı') + ' bilgisi 0 veya boş — bu daireler dağıtımdan hariç tutulur.';
                warningEl.classList.remove('hidden');
            } else {
                warningEl.classList.add('hidden');
            }

            if (activeUnits.length === 0) {
                previewEl.classList.add('hidden');
                return;
            }

            const totalWeight = getTotalWeight(activeUnits, distType);
            if (! totalWeight || ! Number.isFinite(totalWeight)) {
                previewEl.classList.add('hidden');
                return;
            }

            let shares = [];
            let allocated = 0;
            activeUnits.forEach((u, idx) => {
                const w = distType === 'equal' ? 1 : (distType === 'square_meters' ? Number(u.sqm) : Number(u.coef));
                const share = round
                    ? Math.ceil(baseTotal * w / totalWeight)
                    : (idx === activeUnits.length - 1
                        ? Math.round((baseTotal - allocated) * 100) / 100
                        : Math.round(baseTotal * w / totalWeight * 100) / 100);
                allocated += share;
                shares.push({ unit: u, w, share });
            });

            const totalToUse = round ? allocated : baseTotal;

            const groups = {};
            shares.forEach(s => {
                const key = s.w + ':' + Math.round(s.share * 100);
                if (! groups[key]) groups[key] = { w: s.w, share: s.share, count: 0 };
                groups[key].count++;
            });

            const sortedGroups = Object.values(groups).sort((a, b) => a.w - b.w || a.share - b.share);

            let html = '';
            sortedGroups.forEach(g => {
                let weightLabel = distType === 'equal' ? 'Eşit dağıtım'
                    : distType === 'square_meters' ? Number(g.w).toLocaleString('tr-TR') + ' m²'
                    : Number(g.w).toLocaleString('tr-TR') + ' çarpan';
                html += `<div class="flex items-center justify-between px-4 py-3 text-sm">
                    <div class="text-slate-700"><span class="font-medium">${weightLabel}</span> — <span class="text-slate-500">${g.count} daire</span></div>
                    <div class="font-bold text-slate-900 tabular-nums">${formatMoney(g.share, round ? 0 : 2)} / daire</div>
                </div>`;
            });

            groupsEl.innerHTML = html;
            totalLbl.textContent = formatMoney(totalToUse, round ? 0 : 2) + ' · ' + activeUnits.length + ' daire';
            previewEl.classList.remove('hidden');
        };

        const updateCalculation = () => {
            const total = parseFloat(String(monthlyAmount?.value ?? '').replace(',', '.')) || 0;
            updateDistributionPreview(total);
        };

        monthlyAmount?.addEventListener('input', updateCalculation);
        distributionType?.addEventListener('change', updateCalculation);
        roundToInteger?.addEventListener('change', updateCalculation);

        updateCalculation();
    })();
</script>
