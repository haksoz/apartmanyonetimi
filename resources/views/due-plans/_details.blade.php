@php
    $status = ! $plan->is_active ? 'Pasif' : ($plan->end_date?->lt(today()) ? 'Süresi Doldu' : 'Aktif');
    $monthlyAmount = $plan->monthly_amount_resolved;
    $hasRoundingDifference = round($monthlyAmount, 2) !== round($distributionPreview['total'], 2);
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

    <div class="mt-3 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <div class="rounded-xl bg-slate-50 p-3 sm:p-4">
            <dl>
                <div>
                    <dt class="text-xs text-slate-600">Aylık Dağıtılacak Tutar</dt>
                    <dd class="mt-0.5 text-xl font-bold tabular-nums text-slate-950">{{ number_format($monthlyAmount, 2, ',', '.') }} ₺</dd>
                </div>
                <div class="mt-2">
                    <dt class="sr-only">Dağıtım Yöntemi</dt>
                    <dd class="text-sm text-slate-700">{{ $plan->distribution_label }}@if ($plan->round_to_integer) · Tam TL’ye yuvarlanır @endif</dd>
                </div>
            </dl>
            <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-2 border-t border-slate-200 pt-3">
                <div>
                    <dt class="text-xs text-slate-600">Oluşturma</dt>
                    <dd class="mt-0.5 text-sm font-medium text-slate-900">{{ $plan->createsOnSchedule() ? 'Her ayın '.$plan->generate_day.'. günü' : 'Toplu oluşturma' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-600">Son Ödeme</dt>
                    <dd class="mt-0.5 text-sm font-medium text-slate-900">Her ayın {{ $plan->due_day }}. günü</dd>
                </div>
            </dl>
        </div>

        <div class="min-w-0 rounded-xl border border-emerald-200 bg-emerald-50 p-3 sm:p-4">
            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h3 class="text-sm font-semibold text-emerald-950">Daire Başına Aylık Aidat</h3>
                <p class="text-xs text-emerald-900">Örnek hesap · {{ $distributionPreview['label'] }}</p>
            </div>
            @if ($distributionPreview['groups'] !== [])
                <ul role="list" class="mt-2 max-h-52 divide-y divide-emerald-200 overflow-auto">
                    @foreach ($distributionPreview['groups'] as $group)
                        <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-1.5">
                            <span class="text-sm text-emerald-900">
                                @if ($plan->distribution_type !== \App\Models\DuePlan::DISTRIBUTION_EQUAL)
                                    {{ rtrim(rtrim(number_format($group['weight'], 6, ',', '.'), '0'), ',') }} {{ $plan->distribution_type === \App\Models\DuePlan::DISTRIBUTION_SQUARE_METERS ? 'm²' : 'çarpan' }} ·
                                @endif
                                {{ $group['count'] }} daire
                            </span>
                            <strong class="whitespace-nowrap tabular-nums text-emerald-950">{{ number_format($group['amount'], 2, ',', '.') }} ₺</strong>
                        </li>
                    @endforeach
                </ul>
                @if ($hasRoundingDifference)
                    <p class="mt-2 border-t border-emerald-200 pt-2 text-xs text-emerald-900">Hesaplanan dağıtım toplamı <strong class="tabular-nums">{{ number_format($distributionPreview['total'], 2, ',', '.') }} ₺</strong></p>
                @endif
            @else
                <p class="mt-2 text-sm text-emerald-900">Bu örnek ayda dağıtıma uygun daire yok.</p>
            @endif
        </div>
    </div>

    @include('financial-plans._billing-info', [
        'billingType' => \App\Enums\DueType::Aidat,
        'billingCategory' => $plan->category?->name ?? $apartment->defaultAidatCategory?->name,
    ])
</section>
