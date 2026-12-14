<div class="text-xl font-bold text-slate-900">{{ $order->productLabel() }}</div>
@if ($order->product_code === \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT)
    <p class="mt-2 text-sm font-semibold text-slate-700">Üye hesabına bağlı yönetim hakkı</p>
    <p class="mt-1 text-sm text-slate-600">Apartmanların ücretli özelliklerini içermez.</p>
@else
    @forelse ($order->items as $scopeItem)
        <p class="mt-2 text-sm text-slate-700">
            {{ $scopeItem->apartment_name ?: $scopeItem->apartment?->name ?: 'Apartman kaydı bulunamadı' }}
            @if ($scopeItem->unit_count)
                · {{ $scopeItem->unit_count }} daire
            @endif
        </p>
    @empty
        <p class="mt-1 text-xs text-slate-500">{{ $order->subscription?->displayApartmentName() ?: 'Apartman bilgisi bulunamadı' }}</p>
    @endforelse
@endif
