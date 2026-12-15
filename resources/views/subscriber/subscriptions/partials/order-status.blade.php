@php
    $orderLabel = match ($subscription->status) {
        'active' => 'Onaylandı', 'pending' => 'Bekliyor', 'cancelled' => 'İptal edildi', default => '—',
    };
    $paymentLabel = $subscription->list_payment_state['title'] ?? match (true) {
        $subscription->payments->isNotEmpty() && $subscription->status === 'active' => 'Ödeme onaylandı',
        $subscription->payments->isNotEmpty() => 'Ödeme kaydı var',
        $subscription->isPending() && $subscription->hasPaymentProof() => 'Onay bekliyor',
        $subscription->isPending() => 'Ödeme bekliyor',
        $subscription->status === 'cancelled' => 'Ödenmedi',
        default => 'Ödeme kaydı bulunmuyor',
    };
    if (($subscription->list_payment_state['state'] ?? null) === 'ready') $paymentLabel = 'Ödeme bekliyor';
@endphp
<div class="space-y-1.5">
    <p class="text-xs text-slate-500">Sipariş: <span class="font-semibold text-slate-800">{{ $orderLabel }}</span></p>
    <span @class(['inline-flex rounded-full px-2.5 py-1 text-xs font-semibold',
        'bg-emerald-50 text-emerald-800' => in_array($paymentLabel, ['Ödeme onaylandı', 'Ödemeniz onaylandı'], true),
        'bg-amber-50 text-amber-800' => ! in_array($paymentLabel, ['Ödeme onaylandı', 'Ödemeniz onaylandı'], true),
    ])>Ödeme: {{ $paymentLabel }}</span>
    @if ($subscription->status === 'active' && $subscription->started_at?->isFuture())
        <p class="text-xs text-slate-500">Kullanım {{ $subscription->started_at->format('d.m.Y') }} tarihinde başlayacak.</p>
    @elseif ($subscription->status === 'active' && $subscription->expires_at?->lte(now()))
        <p class="text-xs text-slate-500">Bu siparişin kullanım dönemi sona erdi.</p>
    @endif
</div>
