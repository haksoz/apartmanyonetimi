@php
    $orderApartmentNames = $order->product_code === \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT
        ? ''
        : $order->items
        ->map(fn ($item) => $item->apartment?->name ?: $item->apartment_name)
        ->filter()->unique()->join(', ');
@endphp
{{ $order->order_number ?: '—' }}@if ($orderApartmentNames !== '') <span class="font-sans text-sm font-normal text-slate-600">({{ $orderApartmentNames }})</span>@endif
<span class="block font-sans text-xs font-normal text-slate-600">{{ $order->productLabel() }}</span>
