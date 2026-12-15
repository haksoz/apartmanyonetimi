<ul class="{{ $benefitsClass ?? 'mt-2 list-disc space-y-1 pl-4 text-xs text-emerald-900' }}">
    @forelse (\App\Support\FeatureCatalog::paidFeatures() as $paidFeature)
        <li>{{ \App\Support\FeatureCatalog::title($paidFeature) }}</li>
    @empty
        <li>Özelliklerin tamamı şu anda AidatCep Temel kapsamında kullanılabilir.</li>
    @endforelse
</ul>
