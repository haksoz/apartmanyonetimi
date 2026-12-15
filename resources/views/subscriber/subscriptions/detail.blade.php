@extends('layouts.app')
@section('title', 'Abonelik ayrıntıları')
@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <a href="{{ route('subscriber.dashboard') }}" class="text-sm font-semibold text-emerald-700 underline">Abone paneline dön</a>
    <header class="rounded-2xl border border-slate-200 bg-white p-5">
        <h1 class="text-xl font-bold text-slate-950">{{ $permanent->productLabel() }}</h1>
        <p class="mt-2 font-mono text-sm font-semibold text-slate-700">{{ $permanent->subscription_no }}</p>
        <p class="mt-1 text-sm text-slate-600">{{ $permanent->product_code === \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT ? 'Üye hesabınıza bağlı · '.\App\Support\MultiApartmentManagement::LIMIT.' apartmana kadar yönetim' : $permanent->displayApartmentName() }}</p>
    </header>
    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <h2 class="font-bold text-slate-950">Plus kullanım dönemleri</h2>
        <ul class="mt-3 divide-y divide-slate-100 text-sm">
            @forelse ($periods as $period)
                <li class="flex flex-wrap justify-between gap-2 py-3">
                    <span>{{ $period->usageLabel() }} · {{ $period->started_at?->format('d.m.Y') }} – {{ $period->expires_at?->format('d.m.Y') ?? 'Süresiz' }}</span>
                    <span class="font-semibold {{ $period->expires_at?->lt(now()) ? 'text-slate-500' : 'text-emerald-700' }}">{{ $period->started_at?->isFuture() ? 'Sonraki ödenmiş dönem' : ($period->expires_at?->lt(now()) ? 'Sona erdi' : 'Mevcut dönem') }}</span>
                </li>
            @empty
                <li class="py-3 text-slate-600">Geçerli Plus kullanım dönemi bulunmuyor.</li>
            @endforelse
        </ul>
    </section>
    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <h2 class="font-bold text-slate-950">Sipariş geçmişiniz</h2>
        <p class="mt-1 text-sm text-slate-500">Yalnızca sizin verdiğiniz siparişler ve bu siparişlere ait belgeler gösterilir.</p>
        <div class="mt-3 divide-y divide-slate-100">
            @forelse ($orders as $subscription)
                <article class="flex flex-wrap items-center justify-between gap-3 py-4 text-sm">
                    <div>
                        @include('subscriber.subscriptions.partials.order-identity')
                        <p class="mt-1 text-xs text-slate-500">{{ $subscription->created_at?->format('d.m.Y H:i') }} · {{ number_format((float) $subscription->price, 2, ',', '.') }} ₺ · {{ match ($subscription->status) { 'active' => 'Onaylandı', 'pending' => 'Bekliyor', 'cancelled' => 'İptal edildi', default => '—' } }}</p>
                    </div>
                    <a href="{{ route('subscriber.subscriptions.receipt', $subscription) }}" class="rounded-lg border border-slate-300 px-3 py-2 font-semibold text-slate-700">Sipariş ve belgeler</a>
                </article>
            @empty
                <p class="py-4 text-sm text-slate-600">Bu aboneliğe bağlı siparişiniz bulunmuyor.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    </section>
</div>
@endsection
