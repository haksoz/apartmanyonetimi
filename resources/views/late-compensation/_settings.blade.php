@php
    $latestPolicy = $lateCompensationPolicies->first();
    $today = now('Europe/Istanbul')->toDateString();
    $currentPolicy = $lateCompensationPolicies->first(fn ($policy) => $policy->effective_from->toDateString() <= $today);
    $formPolicy = $currentPolicy ?? $latestPolicy;
    $initial = $lateCompensationInitialBoundary !== null || $latestPolicy === null;
    $includeOpen = (bool) old('late_compensation.include_open');
    $dateField = $initial ? 'starts_on' : 'effective_from';
    $normalMinimum = $initial
        ? ($lateCompensationInitialPolicyFloor ?? $today)
        : max($today, $apartment->late_compensation_starts_on?->toDateString() ?? $today);
    $openMinimum = $lateCompensationInitialBoundary ?? $normalMinimum;
    $dateMinimum = $includeOpen ? $openMinimum : $normalMinimum;
    $initialDefault = max($today, $dateMinimum);
    $isActive = (bool) $currentPolicy?->is_active;
    $nextPolicy = $lateCompensationPolicies->last(fn ($policy) => $policy->effective_from->toDateString() > $today);
    $action = old('late_compensation_action') ?: ($includeOpen ? ($isActive ? 'enroll' : 'activate') : null);
    if ($action === null && $errors->hasAny(['late_compensation.monthly_rate', 'late_compensation.'.$dateField])) {
        $action = $isActive ? (old('late_compensation.is_active') ? 'rate' : 'deactivate') : 'activate';
    }
@endphp
<section class="space-y-3 rounded-2xl bg-white p-4 shadow-sm sm:p-5">
    <h2 class="text-xl font-semibold text-slate-900">Gecikme Tazminatı</h2>
    <p class="text-sm text-slate-600">Bugünkü durum {{ $currentPolicy?->is_active ? 'aktif' : 'pasif' }}.</p>
    <dl class="grid gap-3 text-sm sm:grid-cols-2">
        <div><dt class="text-slate-500">Geçerli aylık oran</dt><dd class="font-semibold">{{ $isActive ? '%'.str_replace('.', ',', rtrim(rtrim($currentPolicy->monthly_rate, '0'), '.')) : '—' }}</dd></div>
        <div><dt class="text-slate-500">Uygulama başlangıcı</dt><dd class="font-semibold">{{ $apartment->late_compensation_starts_on?->format('d.m.Y') ?? '—' }}</dd></div>
    </dl>
    @if ($nextPolicy)
        <p class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700">Sıradaki değişiklik · {{ $nextPolicy->effective_from->format('d.m.Y') }} · {{ $nextPolicy->is_active ? 'Aktif, aylık %'.str_replace('.', ',', rtrim(rtrim($nextPolicy->monthly_rate, '0'), '.')) : 'Pasif' }}</p>
    @endif
    <div id="late-compensation-actions" class="flex flex-wrap gap-2">
        @if ($isActive)
            <button type="button" data-policy-action="rate" class="rounded-xl border px-3 py-2 text-sm font-semibold">Oranı değiştir</button>
            <button type="button" data-policy-action="deactivate" class="rounded-xl border px-3 py-2 text-sm font-semibold">Pasife al</button>
            <button type="button" data-policy-action="enroll" class="rounded-xl border px-3 py-2 text-sm font-semibold">Açık borçları kapsama al</button>
        @else
            <button type="button" data-policy-action="activate" class="rounded-xl border px-3 py-2 text-sm font-semibold">{{ $initial ? 'Etkinleştir' : 'Tekrar etkinleştir' }}</button>
        @endif
    </div>
    <div id="late-compensation-action-form" class="space-y-3 rounded-xl border border-slate-200 p-4" @if (! $action) hidden @endif>
        <h3 id="late-compensation-action-title" class="text-sm font-semibold"></h3>
        <input id="late-compensation-action" type="hidden" name="late_compensation_action" value="{{ $action }}">
        <input id="late-compensation-active" type="hidden" name="late_compensation[is_active]" value="{{ old('late_compensation.is_active', $isActive ? '1' : '0') }}">
    <div id="late-compensation-policy-fields" class="grid gap-3 sm:grid-cols-2">
        <label id="late-compensation-rate-field" class="block text-sm">
            Aylık oran (%)
            <input id="late-compensation-rate" type="number" name="late_compensation[monthly_rate]" min="0" max="9999.999999" step="0.000001"
                value="{{ old('late_compensation.monthly_rate', $formPolicy?->monthly_rate) }}" class="mt-1 block w-full rounded-xl border border-slate-300 px-3 py-2">
            @error('late_compensation.monthly_rate')<span class="text-red-600">{{ $message }}</span>@enderror
        </label>
        <label class="block text-sm">
            <span id="late-compensation-date-label">{{ $initial ? 'Uygulama başlangıç tarihi' : 'Geçerlilik tarihi' }}</span>
            <input id="late-compensation-date" type="date" name="late_compensation[{{ $dateField }}]" min="{{ $dateMinimum }}"
                value="{{ old('late_compensation.'.$dateField, $initial ? $initialDefault : null) }}"
                class="mt-1 block w-full rounded-xl border border-slate-300 px-3 py-2">
            <span id="late-compensation-deactivate-hint" class="mt-1 block text-xs text-slate-500" hidden>Tarihi boş bırakırsanız uygulama bugün durur. Birikmiş tazminatlar korunur.</span>
            @error('late_compensation.'.$dateField)<span class="text-red-600">{{ $message }}</span>@enderror
        </label>
    </div>
    <div id="late-compensation-open-options" class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
        <input id="late-compensation-preview-confirmation" type="hidden" name="late_compensation_preview_confirmation" value="">
        <label id="late-compensation-include-open-label" class="flex items-center gap-2 font-medium">
            <input id="late-compensation-include-open" type="checkbox" name="late_compensation[include_open]" value="1" @checked($includeOpen)>
            Mevcut açık borçlara da uygula
        </label>
        @if ($initial)
            <p class="leading-relaxed text-slate-600">Açık borçlar da kapsama alındığında en erken başlangıç tarihi <strong class="text-slate-950">{{ \Carbon\CarbonImmutable::parse($openMinimum)->format('d.m.Y') }}</strong>’dir. Her borç için hesaplama en erken vadenin ertesi günü başlar.</p>
        @endif
        <p class="text-slate-600">Başlangıç tarihinden önce vadesi dolan borçlar kapsam dışında kalır.</p>
        <button id="late-compensation-preview-button" type="submit" name="preview_late_compensation" value="1" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold disabled:opacity-50">
            Açık Borçları Önizle
        </button>
        <p id="late-compensation-preview-status" role="status" class="text-sm text-slate-700" hidden>Tarih onaylandı. Açık borçlara uygulamak için Kaydet’e basın.</p>
        @error('late_compensation.include_open')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
    </div>
        <div class="flex justify-end gap-2">
            <button id="late-compensation-cancel-action" type="button" class="rounded-xl border px-4 py-2 text-sm font-semibold">Vazgeç</button>
            <button id="late-compensation-save" type="submit" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Kaydet</button>
        </div>
    </div>
    @if ($lateCompensationPreview !== null)
        @include('late-compensation._open-preview')
    @endif
    @if ($latestPolicy)
        <details class="rounded-xl border border-slate-200 p-3 text-sm">
            <summary class="cursor-pointer font-semibold">Politika geçmişi</summary>
        <div class="mt-2 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr><th scope="col">Geçerlilik tarihi</th><th scope="col">Durum</th><th scope="col">Aylık oran (%)</th></tr></thead>
                <tbody>
                    @foreach ($lateCompensationPolicies as $policy)
                        <tr class="border-t border-slate-200">
                            <td class="py-2">{{ $policy->effective_from->format('d.m.Y') }}</td>
                            <td>{{ $policy->is_active ? 'Aktif' : 'Pasif' }}</td>
                            <td>{{ str_replace('.', ',', $policy->monthly_rate) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($lateCompensationPolicySwitches->isNotEmpty())
            <details class="text-sm">
                <summary class="cursor-pointer font-semibold">Aynı gün yapılan durum değişiklikleri</summary>
                <ul class="mt-2 space-y-1">
                    @foreach ($lateCompensationPolicySwitches as $switch)
                        <li>{{ $switch->effective_on }} · {{ $switch->is_active ? 'Aktif' : 'Pasif' }} · {{ $switch->created_at }} · Kullanıcı #{{ $switch->created_by }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
        </details>
    @endif
</section>

<dialog id="late-compensation-confirmation-warning" aria-labelledby="late-compensation-warning-title"
    class="fixed inset-0 m-auto w-11/12 max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-xl backdrop:bg-slate-950/60">
    <h3 id="late-compensation-warning-title" class="text-lg font-semibold text-slate-900">Önce başlangıç tarihini onaylayın</h3>
    <p class="mt-2 text-sm leading-relaxed text-slate-600">Açık borçlara uygulamak için önizlemeyi açın ve <strong>Bu tarihi kullan</strong> düğmesine basın. Kararı uygulamadan ayarlara dönmek için <strong>Geri dön</strong> düğmesini kullanın.</p>
    <div class="mt-5 flex flex-wrap justify-end gap-2">
        <button type="button" data-close-warning class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold">Geri dön</button>
        <button type="button" data-open-preview class="rounded-xl bg-slate-950 px-3 py-2 text-sm font-semibold text-white">Önizlemeyi aç</button>
    </div>
</dialog>

<script>
    (() => {
        const active = document.getElementById('late-compensation-active');
        const action = document.getElementById('late-compensation-action');
        const actions = document.getElementById('late-compensation-actions');
        const actionForm = document.getElementById('late-compensation-action-form');
        const actionTitle = document.getElementById('late-compensation-action-title');
        const includeOpen = document.getElementById('late-compensation-include-open');
        const includeLabel = document.getElementById('late-compensation-include-open-label');
        const rateField = document.getElementById('late-compensation-rate-field');
        const rate = document.getElementById('late-compensation-rate');
        const options = document.getElementById('late-compensation-open-options');
        const date = document.getElementById('late-compensation-date');
        const dateLabel = document.getElementById('late-compensation-date-label');
        const previewButton = document.getElementById('late-compensation-preview-button');
        const confirmation = document.getElementById('late-compensation-preview-confirmation');
        const previewStatus = document.getElementById('late-compensation-preview-status');
        const save = document.getElementById('late-compensation-save');
        const warning = document.getElementById('late-compensation-confirmation-warning');
        const syncConfirmation = () => {
            previewStatus.hidden = options.hidden || !includeOpen.checked || !confirmation.value;
        };
        const resetConfirmation = () => {
            confirmation.value = '';
            syncConfirmation();
        };
        const first = @json($initial);
        const normalMinimum = @json($normalMinimum);
        const openMinimum = @json($openMinimum);
        const today = @json($today);
        const sync = () => {
            includeOpen.disabled = options.hidden;
            previewButton.disabled = options.hidden || !includeOpen.checked;
            date.min = !options.hidden && includeOpen.checked ? openMinimum : normalMinimum;
            if (first && action.value === 'activate' && (!date.value || date.value < date.min)) {
                date.value = date.min > today ? date.min : today;
            }
            resetConfirmation();
        };
        const showAction = (mode, restore) => {
            action.value = mode;
            actionForm.hidden = !mode;
            actions.hidden = !!mode;
            if (!mode) return;

            active.value = mode === 'deactivate' ? '0' : '1';
            const showRate = mode === 'rate' || mode === 'activate';
            rateField.hidden = !showRate;
            rate.required = showRate;
            options.hidden = mode !== 'enroll' && mode !== 'activate';
            includeLabel.hidden = mode === 'enroll';
            document.getElementById('late-compensation-deactivate-hint').hidden = mode !== 'deactivate';
            actionTitle.textContent = actions.querySelector(`[data-policy-action="${mode}"]`)?.textContent.trim() ?? '';
            dateLabel.textContent = mode === 'enroll' ? 'Kapsama alma başlangıç tarihi'
                : first && mode === 'activate' ? 'Uygulama başlangıç tarihi' : 'Geçerlilik tarihi';
            date.required = mode === 'rate' || (first && mode === 'activate');
            if (!restore) {
                rate.value = @json($formPolicy?->monthly_rate);
                date.value = first && mode === 'activate' ? (normalMinimum > today ? normalMinimum : today)
                    : (mode === 'enroll' ? normalMinimum : '');
                includeOpen.checked = false;
            }
            if (mode === 'enroll') includeOpen.checked = true;
            sync();
        };
        actions.querySelectorAll('[data-policy-action]').forEach(button => {
            button.addEventListener('click', () => showAction(button.dataset.policyAction, false));
        });
        document.getElementById('late-compensation-cancel-action').addEventListener('click', () => {
            const button = actions.querySelector(`[data-policy-action="${action.value}"]`);
            showAction('', false);
            button?.focus();
        });
        includeOpen.addEventListener('change', sync);
        date.addEventListener('input', resetConfirmation);
        showAction(action.value, true);

        save.form.addEventListener('submit', event => {
            if (event.submitter && event.submitter !== save) return;
            if (options.hidden || !includeOpen.checked || confirmation.value) return;

            event.preventDefault();
            warning.showModal();
        });
        warning.querySelector('[data-close-warning]').addEventListener('click', () => warning.close());
        warning.querySelector('[data-open-preview]').addEventListener('click', () => {
            warning.close();
            save.form.requestSubmit(previewButton);
        });

        const dialog = document.getElementById('late-compensation-preview');
        if (!dialog) return;

        const previewDate = document.getElementById('late-compensation-preview-date');
        const accept = document.getElementById('late-compensation-accept-date');
        const shownDate = dialog.dataset.previewDate;
        const syncAcceptance = () => accept.disabled = previewDate.value !== shownDate;
        previewDate.addEventListener('input', syncAcceptance);
        const refresh = document.getElementById('late-compensation-refresh-preview');
        dialog.querySelectorAll('[data-preview-select-date]').forEach(button => {
            button.addEventListener('click', () => {
                previewDate.value = button.dataset.previewSelectDate;
                previewDate.form.requestSubmit(refresh);
            });
        });
        accept.addEventListener('click', () => {
            date.value = shownDate;
            confirmation.value = dialog.dataset.previewToken;
            dialog.close();
            syncConfirmation();
        });
        dialog.querySelector('[data-close-preview]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => previewDate.disabled = true);
        syncAcceptance();
        if (@json((bool) session('show_late_compensation_preview') || $errors->has('preview_date') || ($errors->has('late_compensation.'.$dateField) && old('preview_late_compensation') === 'refresh'))) {
            dialog.showModal();
        } else {
            previewDate.disabled = true;
        }
    })();
</script>
