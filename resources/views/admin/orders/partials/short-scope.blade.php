@if ($order->product_code === \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT)
    5 apartmana kadar yönetim
@else
    {{ $order->items->pluck('apartment_name')->filter()->unique()->join(', ') ?: $order->subscription?->displayApartmentName() ?: '—' }}
@endif
