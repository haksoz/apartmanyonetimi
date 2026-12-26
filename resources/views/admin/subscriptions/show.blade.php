@extends('layouts.app')
@section('title', 'Abonelik Detayı')
@section('content')
    <a href="{{ route('admin.managers.index') }}" class="text-sm font-semibold text-emerald-700">← Aboneliklere dön</a>
    <section class="mt-4 rounded-xl border border-slate-200 bg-white p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h1 class="text-xl font-bold text-slate-900">Abonelik Detayı</h1><p class="mt-1 font-mono text-lg font-semibold text-slate-900">{{ $subscription->subscription_no }}</p><p class="mt-1 text-sm text-slate-600">{{ $subscription->productLabel() }}</p></div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold">{{ $summary['label'] }}</span>
        </div>
        <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div><dt class="text-slate-500">Hizmet kapsamı</dt><dd class="mt-1 font-semibold">{{ $subscription->product_code === \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT ? '5 apartmana kadar yönetim' : $subscription->displayApartmentName() }}</dd></div>
            <div><dt class="text-slate-500">Bağlı üye / güncel yönetici</dt><dd class="mt-1 font-semibold">{{ $summary['customer']?->name ?: '—' }}</dd><dd class="text-slate-500">{{ $summary['customer']?->email }}</dd></div>
            <div><dt class="text-slate-500">Geçerli Plus kullanım dönemi</dt><dd class="mt-1">{{ $summary['current']?->started_at?->format('d.m.Y') ?? '—' }} – {{ $summary['current']?->expires_at?->format('d.m.Y') ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Kalıcı kayıt başlangıcı</dt><dd class="mt-1">{{ $subscription->started_at?->format('d.m.Y') ?? '—' }}</dd></div>
        </dl>
        @if ($subscription->apartment)<a class="mt-4 inline-block text-sm font-semibold text-emerald-700" href="{{ route('admin.apartments.show', $subscription->apartment) }}">Apartman detayına git</a>@endif
        <p class="mt-4 text-xs text-slate-500">Abonelik numarası süre sonunda korunur. Her satın alma yeni sipariş oluşturur; otomatik yenileme yapılmaz.</p>
    </section>
    <section class="mt-5 rounded-xl border border-slate-200 bg-white p-5">
        <h2 class="font-semibold">Deneme ve geçiş geçmişi</h2>
        @forelse ($subscription->items->whereIn('plan', ['trial', 'transition']) as $grant)
            <p class="mt-2 text-sm">{{ $grant->usageLabel() }} · {{ $grant->started_at?->format('d.m.Y H:i') }} – {{ $grant->expires_at?->format('d.m.Y H:i') }} · {{ $grant->isCovering() ? 'Geçerli' : 'Sona erdi' }} · Satış siparişi yok</p>
        @empty<p class="mt-2 text-sm text-slate-500">Deneme veya geçiş kaydı bulunmuyor.</p>@endforelse
    </section>
    <section class="mt-5 rounded-xl border border-slate-200 bg-white p-5">
        <h2 class="font-semibold text-slate-900">Gelecek kullanım dönemleri ve yenileme</h2>
        @forelse ($summary['future'] as $period)
            <p class="mt-3 text-sm">{{ $period->started_at->format('d.m.Y') }} – {{ $period->expires_at?->format('d.m.Y') }} · Başlangıç bekleniyor · <a class="font-semibold text-emerald-700" href="{{ route('admin.orders.show', $period->subscription) }}">{{ $period->subscription->order_number }}</a></p>
        @empty
            <p class="mt-3 text-sm text-slate-500">Ödenmiş gelecek dönem bulunmuyor.</p>
        @endforelse
        @if ($summary['pending'])
            <p class="mt-3 text-sm text-amber-800">Ödeme bekleyen sipariş: <a class="font-semibold underline" href="{{ route('admin.orders.show', $summary['pending']->subscription) }}">{{ $summary['pending']->subscription->order_number ?: 'Siparişi incele' }}</a>. Ödeme onaylanmadan kullanım hakkı oluşturmaz.</p>
        @endif
    </section>
    <section class="mt-5 overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <h2 class="p-5 font-semibold text-slate-900">Dönem geçmişi ve siparişler</h2>
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50"><tr><th class="px-4 py-3">Sipariş</th><th class="px-4 py-3">Satın alan müşteri</th><th class="px-4 py-3">Dönem</th><th class="px-4 py-3">Durum / ödeme</th><th class="px-4 py-3">İşlem</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($orders as $order)
                    @php($orderPeriod = $subscription->items->firstWhere('subscription_id', $order->id))
                    <tr class="align-top"><td class="px-4 py-4">{{ $order->order_number ?: 'Numara bekleniyor' }}<p class="mt-1 text-xs text-slate-500">{{ $order->created_at?->format('d.m.Y H:i') }}</p></td>
                        <td class="px-4 py-4">{{ $order->user?->name ?: '—' }}</td>
                        <td class="px-4 py-4">{{ $order->isPending() ? 'Ödeme onayından sonra kesinleşir' : (($orderPeriod?->started_at ?? $order->started_at)?->format('d.m.Y').' - '.($orderPeriod?->expires_at ?? $order->expires_at)?->format('d.m.Y')) }}
                            <p class="mt-1 text-xs text-slate-500">{{ $orderPeriod?->plan === 'free' ? 'Ücretsiz' : 'Ücretli' }} · {{ rtrim(rtrim(number_format((float) ($orderPeriod?->amount ?? $order->price), 2, ',', '.'), '0'), ',') }} ₺</p>
                        </td>
                        <td class="px-4 py-4">{{ match (true) { $order->trashed() => 'Pasif silinmiş', $order->isPending() => 'Ödeme bekliyor', $order->status === 'cancelled' => 'İptal', $order->started_at?->gt(now()) => 'Başlangıç bekleniyor', $order->expires_at?->lte(now()) => 'Sona erdi', default => 'Aktif' } }}</td>
                        <td class="px-4 py-4"><a class="font-semibold text-emerald-700" href="{{ route('admin.orders.show', $order) }}">Sipariş detayına git</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-slate-500">Henüz sipariş bulunmuyor.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
@endsection
