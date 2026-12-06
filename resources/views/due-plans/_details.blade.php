@php
    $status = ! $plan->is_active ? 'Pasif' : ($plan->end_date?->lt(today()) ? 'Süresi Doldu' : 'Aktif');
@endphp

<section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="aidat-plan-info-title">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="aidat-plan-info-title" class="text-base font-semibold text-slate-900">Plan Bilgileri</h2>
        <span @class([
            'rounded-full px-2.5 py-1 text-xs font-semibold',
            'bg-emerald-50 text-emerald-800' => $status === 'Aktif',
            'bg-amber-50 text-amber-800' => $status === 'Süresi Doldu',
            'bg-slate-100 text-slate-700' => $status === 'Pasif',
        ])>{{ $status }}</span>
    </div>
    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl bg-slate-50 px-3 py-3 lg:grid-cols-4">
        <div>
            <dt class="text-xs text-slate-600">Aylık Dağıtılacak Tutar</dt>
            <dd class="mt-0.5 font-semibold tabular-nums text-slate-900">{{ number_format($plan->monthly_amount_resolved, 2, ',', '.') }} ₺</dd>
        </div>
        <div>
            <dt class="text-xs text-slate-600">Dağıtım Yöntemi</dt>
            <dd class="mt-0.5 text-sm font-medium text-slate-900">{{ $plan->distribution_label }}</dd>
            @if ($plan->round_to_integer)
                <dd class="text-xs text-slate-600">Tam TL’ye yuvarlanır</dd>
            @endif
        </div>
        <div>
            <dt class="text-xs text-slate-600">Oluşturma</dt>
            <dd class="mt-0.5 text-sm font-medium text-slate-900">
                @if ($plan->createsOnSchedule())
                    Her ayın {{ $plan->generate_day }}. günü
                @else
                    Toplu oluşturma
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-xs text-slate-600">Son Ödeme</dt>
            <dd class="mt-0.5 text-sm font-medium text-slate-900">Her ayın {{ $plan->due_day }}. günü</dd>
        </div>
    </dl>
    <p class="mt-3 text-xs leading-relaxed text-slate-600">Aidat, dönemde kiracı varsa kiracıya, yoksa kat malikine yazılır.</p>
</section>
