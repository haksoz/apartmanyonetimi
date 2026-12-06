<section class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="assessment-plan-info-title">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="assessment-plan-info-title" class="text-base font-semibold text-slate-900">Plan Bilgileri</h2>
        <span @class([
            'rounded-full px-2.5 py-1 text-xs font-semibold',
            'bg-emerald-50 text-emerald-800' => $plan->is_active,
            'bg-slate-100 text-slate-700' => ! $plan->is_active,
        ])>{{ $plan->is_active ? 'Aktif' : 'Pasif' }}</span>
    </div>

    <div class="mt-3 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <div class="rounded-xl bg-slate-50 p-3 sm:p-4">
            <dl>
                <div>
                    <dt class="text-xs text-slate-600">Toplam Tutar</dt>
                    <dd class="mt-0.5 text-xl font-bold tabular-nums text-slate-950">{{ number_format((float) $plan->total_amount, 2, ',', '.') }} ₺</dd>
                </div>
                <div class="mt-2">
                    <dt class="sr-only">Taksit Sayısı ve Dağıtım Yöntemi</dt>
                    <dd class="text-sm text-slate-700">{{ $plan->installment_count }} taksit · {{ match ($plan->distribution_type) { 'square_meters' => 'Metrekareye göre', 'share_coefficient' => 'Gider dağıtım katsayısına göre', default => 'Eşit dağıtım' } }}</dd>
                </div>
            </dl>
            <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-2 border-t border-slate-200 pt-3">
                <div>
                    <dt class="text-xs text-slate-600">Oluşturma</dt>
                    <dd class="mt-0.5 text-sm font-medium text-slate-900">{{ $plan->createsOnSchedule() ? 'Vade ayının '.$plan->generate_day.'. günü' : 'Toplu oluşturma' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-600">{{ $plan->installments->count() > 1 ? 'Vade Aralığı' : 'Son Ödeme' }}</dt>
                    <dd class="mt-0.5 text-sm font-medium tabular-nums text-slate-900">
                        {{ $plan->installments->first()?->due_date?->format('d.m.Y') ?? '—' }}
                        @if ($plan->installments->count() > 1)
                            – {{ $plan->installments->last()->due_date->format('d.m.Y') }}
                        @endif
                    </dd>
                </div>
            </dl>
        </div>

        @include('assessment-plans._saved-distribution')
    </div>

    @include('financial-plans._billing-info', [
        'billingType' => $plan->due_type,
        'billingCategory' => $plan->category?->name,
    ])
</section>
