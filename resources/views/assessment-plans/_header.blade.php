<div class="mb-6 flex min-w-0 flex-row items-start justify-between gap-3 sm:items-center">
    <div class="min-w-0 flex-1">
        <h1 class="text-2xl font-bold text-slate-950">
            <span class="inline-block"><a href="{{ route('financial-plans.index') }}" class="hover:text-slate-600">Aidat ve Gider Planla</a><span class="font-normal text-slate-400"> / </span></span>
            <span class="block break-words text-lg font-semibold text-slate-800 sm:inline">{{ isset($plan) ? 'Taksitli Borç Planı · '.$plan->name : 'Taksitli Borç Planı Oluştur' }}</span>
        </h1>
        @if (! isset($plan) || ($editing ?? false))
            <p class="mt-1 text-sm text-slate-600">{{ isset($plan) ? 'Değişiklikler bundan sonra oluşturulacak borçlara uygulanır. Mevcut borçların tutarı ve vadesi korunur.' : 'Toplam tutarı, daire paylarını ve taksit takvimini belirleyin.' }}</p>
        @endif
    </div>
    <div class="flex shrink-0 flex-wrap items-center justify-end gap-2">
        @if (\App\Support\FeatureGate::allows($apartment, 'assessment_plans') && ($canEdit ?? false) && ! ($editing ?? false))
            <a href="{{ route('assessment-plans.show', ['assessmentPlan' => $plan, 'edit' => 1]) }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Düzenle</a>
        @endif
        <a href="{{ route('financial-plans.index') }}" aria-label="“Aidat ve Gider Planla” sayfasına geri dön" class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-xl border border-slate-300 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 sm:px-4 sm:text-sm">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7 7-7-7 7-7" /></svg><span class="hidden sm:inline">Geri</span>
        </a>
    </div>
</div>
