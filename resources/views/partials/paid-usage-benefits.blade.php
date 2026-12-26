<ul class="{{ $benefitsClass ?? 'mt-2 list-disc space-y-1 pl-4 text-xs text-emerald-900' }}">
    @forelse (\App\Support\FeatureCatalog::paidFeatures()->filter(fn ($feature) => ! isset($benefitKeys) || in_array($feature->key, $benefitKeys, true)) as $paidFeature)
        <li>{{ \App\Support\FeatureCatalog::title($paidFeature) }}</li>
    @empty
        <li>{{ isset($benefitKeys) ? 'Plus özelliklerini abonelik detaylarında inceleyin.' : 'Özelliklerin tamamı şu anda AidatCep Temel kapsamında kullanılabilir.' }}</li>
    @endforelse
</ul>
