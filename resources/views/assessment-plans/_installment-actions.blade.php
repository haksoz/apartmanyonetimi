@if (\App\Support\FeatureGate::allows($apartment, 'assessment_plans') && $plan->is_active && ! in_array($inst->period, $plan->skipped_periods ?? [], true))
    @if ($inst->status === 'pending' || ($inst->status === 'generated' && $inst->has_missing_dues))
        <form method="POST" action="{{ route('assessment-plans.regenerate-installment', [$plan, $inst]) }}" class="inline-flex">
            @csrf
            <button type="submit" class="rounded-lg border border-indigo-200 px-3 py-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-50">{{ $inst->status === 'pending' ? 'Borçları Oluştur' : 'Eksik Borçları Oluştur' }}</button>
        </form>
    @endif
@endif
@unless ($isDetail ?? false)
    <a href="{{ route('assessment-plans.installment-detail', [$plan, $inst]) }}" aria-label="{{ $inst->sequence }}. taksiti incele" title="İncele" class="inline-flex items-center justify-center rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">İncele</a>
@endunless
