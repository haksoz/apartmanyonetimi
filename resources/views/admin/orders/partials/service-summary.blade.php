@php
    $cycle = match ($order->period) {
        \App\Models\UserSubscription::PERIOD_MONTHLY => 'Aylık',
        \App\Models\UserSubscription::PERIOD_YEARLY => 'Yıllık',
        default => null,
    };
    $subscriptionNumber = $order->items->first()?->apartmentSubscription?->subscription_no
        ?: $order->subscription?->subscription_no;
@endphp
{{ collect([$order->productLabel(), $cycle, $subscriptionNumber])->filter()->join(' · ') }}
