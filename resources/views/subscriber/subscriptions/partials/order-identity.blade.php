<a href="{{ route('subscriber.subscriptions.receipt', $subscription) }}" class="font-mono font-semibold text-emerald-700 hover:text-emerald-800">{{ $subscription->order_number ?: '—' }}</a>
<p class="mt-1 font-medium text-slate-900">{{ $subscription->productLabel() }}</p>
@php
    $numbers = $subscription->items->pluck('apartmentSubscription.subscription_no')
        ->push($subscription->subscription?->subscription_no)->filter()->unique();
@endphp
<p class="mt-1 text-xs text-slate-500">{{ $subscription->period === 'yearly' ? 'Yıllık' : 'Aylık' }}@if ($numbers->isNotEmpty()) · {{ $numbers->join(', ') }} @endif</p>
