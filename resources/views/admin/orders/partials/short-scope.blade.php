{{ $order->items->pluck('apartment_name')->filter()->unique()->join(', ') ?: $order->subscription?->displayApartmentName() ?: '—' }}
