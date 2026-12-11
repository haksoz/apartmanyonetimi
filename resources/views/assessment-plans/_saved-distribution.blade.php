@php
    $shareGroups = $plan->unitShares->countBy(fn ($share) => (int) round($share->share_amount * 100))->sortKeys();
@endphp

<div class="min-w-0 rounded-xl border border-emerald-200 bg-emerald-50 p-3 sm:p-4">
    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
        <h3 class="text-sm font-semibold text-emerald-950">{{ $savedDistributionTitle ?? 'Daire Başına Plan Payı' }}</h3>
        <p class="text-xs text-emerald-900">Tüm taksitlerin toplamı</p>
    </div>
    @if ($shareGroups->isNotEmpty())
        <ul role="list" class="mt-2 max-h-52 divide-y divide-emerald-200 overflow-auto">
            @foreach ($shareGroups as $cents => $unitCount)
                <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-1.5 text-sm text-emerald-900">
                    <span>{{ $unitCount }} daire</span>
                    <strong class="whitespace-nowrap tabular-nums text-emerald-950">{{ number_format($cents / 100, 2, ',', '.') }} ₺</strong>
                </li>
            @endforeach
        </ul>
    @else
        <p class="mt-2 text-sm text-emerald-900">Bu plan için daire payı kaydı bulunmuyor.</p>
    @endif
</div>
