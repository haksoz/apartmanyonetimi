<div class="text-xl font-bold text-slate-900">{{ $order->productLabel() }}</div>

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
