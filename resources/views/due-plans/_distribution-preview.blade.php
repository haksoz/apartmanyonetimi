<details open class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
    <summary class="cursor-pointer bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-950 sm:px-5">Dağıtım Önizlemesi · {{ $distributionPreview['label'] }}</summary>
    @if ($distributionPreview['groups'] === [])
        <p class="border-t border-slate-100 px-5 py-4 text-sm text-slate-600">Bu dönemde seçilen yöntemle dağıtıma alınabilecek daire yok.</p>
    @else
        <ul role="list" class="max-h-72 divide-y divide-slate-100 overflow-auto border-y border-emerald-200 bg-white">
            @foreach ($distributionPreview['groups'] as $group)
                <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-4 py-2.5 text-sm">
                    <span class="text-slate-800">
                        @if ($distributionPlan->distribution_type === \App\Models\DuePlan::DISTRIBUTION_EQUAL)
                            <strong class="font-medium">Eşit dağıtım</strong>
                        @else
                            <strong class="font-medium">{{ rtrim(rtrim(number_format($group['weight'], 6, ',', '.'), '0'), ',') }} {{ $distributionPlan->distribution_type === \App\Models\DuePlan::DISTRIBUTION_SQUARE_METERS ? 'm²' : 'çarpan' }}</strong>
                        @endif
                        <span class="text-slate-600">· {{ $group['count'] }} daire</span>
                    </span>
                    <strong class="whitespace-nowrap tabular-nums text-slate-900">{{ number_format($group['amount'], 2, ',', '.') }} ₺ / daire</strong>
                </li>
            @endforeach
        </ul>
        <p class="flex justify-between gap-3 px-4 py-2.5 text-sm font-semibold text-slate-900">
            <span>Hesaplanan Dağıtım Toplamı</span>
            <span class="whitespace-nowrap tabular-nums">{{ number_format($distributionPreview['total'], 2, ',', '.') }} ₺</span>
        </p>
    @endif
</details>
