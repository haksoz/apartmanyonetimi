@if ($subscription->isPending() && ! $subscription->hasPaymentProof() && $subscription->payment_method !== 'kredi_kartı')
    <button type="button" onclick="document.getElementById('payment-info-modal-{{ $subscription->id }}').classList.remove('hidden')" class="whitespace-nowrap text-sm font-semibold text-emerald-700 hover:text-emerald-800">Ödeme Bildir</button>
@endif
@if ($subscription->payment_method === 'kredi_kartı' && $subscription->isPending())
    <a href="{{ route('subscriber.subscriptions.card-result', $subscription) }}" class="whitespace-nowrap text-sm font-semibold text-emerald-700 hover:text-emerald-800">Ödeme Durumu</a>
@endif
<a href="{{ route('subscriber.subscriptions.receipt', $subscription) }}" class="text-sm font-semibold text-slate-600 hover:text-slate-900">Detay</a>
