<div class="font-semibold text-slate-900">
    @if ($order->user && ! $order->user->isAdminPanelUser())
        <a href="{{ route('admin.customers.show', $order->user) }}" class="hover:text-emerald-700">{{ $order->user->name }}</a>
    @else
        {{ $order->user?->name ?: 'Üye kaydı bulunamadı' }}
    @endif
</div>
<div class="break-all text-xs text-slate-500">{{ $order->user?->email ?: 'E-posta bulunamadı' }}</div>
