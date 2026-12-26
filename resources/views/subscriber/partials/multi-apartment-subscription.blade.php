@php
    $multiProduct = \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT;
    $displayMultiOrder = $multiApartmentCoverage ?? $multiApartmentNext ?? $multiApartmentExpired;
    $multiRenewalEnd = $multiApartmentCoverageEnd;
    $multiDaysLeft = $multiRenewalEnd ? (int) now()->startOfDay()->diffInDays($multiRenewalEnd->copy()->startOfDay()) : null;
    $multiRenewSoon = $multiApartmentCoverage && $multiDaysLeft !== null && $multiDaysLeft <= 7;
@endphp
<section class="min-w-0 rounded-2xl border border-emerald-200 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="multi-apartment-management-title">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="multi-apartment-management-title" class="text-base font-bold text-slate-950">{{ \App\Models\UserSubscription::PRODUCT_LABELS[$multiProduct] }}</h2>
        @if ($multiApartmentCoverage)
            <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-800">Aktif abonelik</span>
        @elseif ($multiApartmentNext)
            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">Başlangıç bekleniyor</span>
        @elseif ($multiApartmentExpired)
            <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">Abonelik sona erdi</span>
        @endif
    </div>
    <p class="mt-2 text-sm text-slate-600">Tek hesabınızla toplam {{ \App\Support\MultiApartmentManagement::LIMIT }} apartmana kadar yönetim.</p>
    @if (($displayMultiOrder ?? $multiApartmentPending)?->subscription)
        <p class="mt-2 font-mono text-xs text-slate-500">{{ ($displayMultiOrder ?? $multiApartmentPending)->subscription->subscription_no }}</p>
    @endif
    @if ($displayMultiOrder)
        <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm">
            <div><dt class="text-xs text-slate-500">Abonelik dönemi</dt><dd class="font-semibold text-slate-900">{{ $displayMultiOrder->period === 'yearly' ? 'Yıllık' : 'Aylık' }}</dd></div>
            <div><dt class="text-xs text-slate-500">{{ $multiApartmentNext && ! $multiApartmentCoverage ? 'Başlangıç tarihi' : 'Mevcut dönem bitişi' }}</dt><dd class="font-semibold text-slate-900">{{ ($multiApartmentNext && ! $multiApartmentCoverage ? $multiApartmentNext->started_at : $displayMultiOrder->expires_at)?->format('d.m.Y') ?? 'Süresiz' }}</dd></div>
        </dl>
        @if ($multiApartmentNext && $multiApartmentCoverage)
            <p class="mt-2 text-xs text-slate-600">Sonraki ödenmiş dönem: {{ $multiApartmentNext->started_at->format('d.m.Y') }} – {{ $multiApartmentNext->expires_at?->format('d.m.Y') }}. Toplam ücretli kullanım bitişi: {{ $multiRenewalEnd?->format('d.m.Y') }}.</p>
        @endif
        @if ($multiRenewSoon)
            <div class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
                <p class="font-semibold">{{ $multiDaysLeft < 1 ? 'Aboneliğinizin süresi bugün doluyor.' : 'Aboneliğinizin bitmesine '.$multiDaysLeft.' gün kaldı.' }}</p>
                <p class="mt-1">Yönetim hakkınızı kesintisiz kullanmak için abonelik sürenizi uzatabilirsiniz.</p>
            </div>
        @elseif (! $multiApartmentCoverage && ! $multiApartmentNext)
            <p class="mt-3 text-sm text-amber-800">Çoklu yönetim aboneliğiniz sona erdi. Yönetim kapasiteniz 1 apartmandır. Ücretsiz yönetim seçiminizi bu panelden tamamlayabilirsiniz.</p>
        @endif
        @if ($multiRenewalEnd && ! $multiApartmentPending && $canStartMultiApartmentCheckout)
            <p class="mt-2 text-xs text-slate-500">Yeni dönem mevcut abonelik bitişiniz olan {{ $multiRenewalEnd->format('d.m.Y') }} tarihinden itibaren, ödeme onayıyla başlar.</p>
        @endif
        <div class="mt-3 flex flex-wrap gap-2">
            <a href="{{ ($displayMultiOrder->subscription ? route('subscriber.subscriptions.detail', $displayMultiOrder->subscription) : route('subscriber.subscriptions.receipt', $displayMultiOrder)) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Abonelik ayrıntıları</a>
            @if ($canStartMultiApartmentCheckout && ! $multiApartmentPending)
                <a href="{{ route('subscriber.subscriptions.create', ['product' => $multiProduct, 'period' => $displayMultiOrder->period]) }}" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-800">{{ $multiApartmentCoverage || $multiApartmentNext ? 'Aboneliği Uzat' : 'Aboneliği Yeniden Başlat' }}</a>
            @endif
        </div>
    @elseif (! $multiApartmentPending)
        <div class="mt-3 grid grid-cols-2 gap-3">
            @foreach (['monthly' => 'Aylık', 'yearly' => 'Yıllık'] as $period => $label)
                @if ($canStartMultiApartmentCheckout)
                    <a href="{{ route('subscriber.subscriptions.create', ['product' => $multiProduct, 'period' => $period]) }}" class="min-w-0 rounded-lg border border-emerald-200 bg-white px-3 py-2 hover:border-emerald-700 hover:bg-emerald-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                        <span class="block text-lg font-bold text-slate-950">{{ number_format($multiApartmentQuotes[$period]['amount'], 0, ',', '.') }} TL</span>
                        <span class="mt-1 block text-xs font-semibold text-emerald-800">{{ $label }} seç</span>
                    </a>
                @else
                    <div class="min-w-0 rounded-lg bg-emerald-50 px-3 py-2">
                        <p class="text-xs text-emerald-900">{{ $label }}</p>
                        <p class="mt-1 text-lg font-bold text-slate-950">{{ number_format($multiApartmentQuotes[$period]['amount'], 0, ',', '.') }} TL</p>
                    </div>
                @endif
            @endforeach
        </div>
        <p class="mt-2 text-xs text-slate-500">Fiyatlara KDV dahildir.</p>
        <a href="{{ $canStartMultiApartmentCheckout ? route('subscriber.subscriptions.create', ['product' => $multiProduct]) : route('pricing').'#coklu-apartman-yonetimi' }}" class="mt-3 inline-flex text-sm font-semibold text-emerald-800 underline">Abonelik seçeneklerini incele</a>
        @if (! $canBuyMultiApartment)
            <p class="mt-1 text-xs text-slate-500">Satış şu anda kullanılamıyor.</p>
        @endif
    @endif
    @if ($multiApartmentPending)
        <div class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
            <p class="font-semibold">{{ $multiApartmentPending->hasPaymentProof() ? 'Onay bekleniyor' : 'Ödeme bekleniyor' }}</p>
            <a href="{{ route('subscriber.subscriptions.receipt', $multiApartmentPending) }}" class="mt-1 inline-block font-semibold underline">Sipariş Detayları</a>
        </div>
    @endif
</section>
