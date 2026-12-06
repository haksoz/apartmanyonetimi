@php
    $availableTypes = [];
    if ($canCreateAidatPlan) $availableTypes[] = 'aidat';
    if ($canAssessment || auth()->user()->isAdmin()) $availableTypes[] = 'assessment';
    if ($canExpense || auth()->user()->isAdmin()) $availableTypes[] = 'expense';
    $selectedType = in_array(old('type'), $availableTypes, true) ? old('type') : ($availableTypes[0] ?? null);
    $showUnavailableAidat = ($inDialog ?? false) && $hasAidatAccess && ! $canCreateAidatPlan;
@endphp
<div class="mb-6">
    @if ($inDialog ?? false)
        <h2 id="plan-type-dialog-title" class="text-xl font-bold text-slate-900">Yeni Plan Oluştur</h2>
    @else
        <h1 class="text-2xl font-bold text-slate-900">Yeni Plan Oluştur</h1>
    @endif
    @if ($availableTypes !== [])
        <p class="mt-1 text-sm text-slate-500">Önce plan türünü seçin.</p>
    @endif
</div>

<form method="POST" action="{{ route('financial-plans.select-type') }}" class="space-y-4 {{ ($inDialog ?? false) ? '' : 'max-w-xl rounded-2xl bg-white p-6 shadow-sm' }}">
    @csrf
    @if ($canCreateAidatPlan)
        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 hover:bg-slate-50 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50">
            <input type="radio" name="type" value="aidat" class="mt-1" required @checked($selectedType === 'aidat')>
            <span>
                <span class="block font-semibold text-slate-900">Aidat Planı</span>
                <span class="text-sm text-slate-500">Yıllık aidat planı ve aylık borç üretimi</span>
            </span>
        </label>
    @elseif ($showUnavailableAidat)
        <label class="flex cursor-not-allowed items-start gap-3 rounded-xl border border-slate-200 bg-slate-100 p-4">
            <input type="radio" name="type" value="aidat" disabled aria-describedby="aidat-unavailable-reason" class="mt-1 opacity-50">
            <span>
                <span class="block font-semibold text-slate-600">Aidat Planı</span>
                <span id="aidat-unavailable-reason" class="text-sm text-slate-600">Plan açılabilecek yıllar için zaten aktif bir aidat planı var.</span>
            </span>
        </label>
    @endif
    @if (in_array('assessment', $availableTypes, true))
        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 hover:bg-slate-50 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50">
            <input type="radio" name="type" value="assessment" class="mt-1" required @checked($selectedType === 'assessment')>
            <span>
                <span class="block font-semibold text-slate-900">Taksitli Borç Planı</span>
                <span class="text-sm text-slate-500">Tek seferlik maliyetin taksitli dağıtımı</span>
            </span>
        </label>
    @endif
    @if (in_array('expense', $availableTypes, true))
        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 hover:bg-slate-50 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50">
            <input type="radio" name="type" value="expense" class="mt-1" required @checked($selectedType === 'expense')>
            <span>
                <span class="block font-semibold text-slate-900">Gider Planı</span>
                <span class="text-sm text-slate-500">Sözleşmeli tekrarlayan giderler</span>
            </span>
        </label>
    @endif

    @if ($availableTypes === [] && ! $showUnavailableAidat)
        <p class="text-sm text-slate-700">Şu anda oluşturabileceğiniz yeni bir plan yok.</p>
    @endif
    @error('type')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
    <div class="flex justify-end gap-3 pt-2">
        @if ($inDialog ?? false)
            <button type="button" data-close-plan-picker class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">{{ $availableTypes === [] ? 'Kapat' : 'İptal' }}</button>
        @else
            <a href="{{ route('financial-plans.index') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">{{ $availableTypes === [] ? 'Planlara Dön' : 'İptal' }}</a>
        @endif
        @if ($availableTypes !== [])
            <button type="submit" class="rounded-xl bg-slate-900 px-5 py-2 text-sm font-semibold text-white hover:bg-slate-800">Devam</button>
        @endif
    </div>
</form>
