@if ($subscription->product_code === \App\Models\UserSubscription::PRODUCT_MULTI_APARTMENT)
    <p class="font-medium text-slate-900">5 apartmana kadar yönetim</p>
    <p class="mt-1 text-xs text-slate-500">Üye hesabınıza bağlıdır.</p>
@else
    @forelse ($subscription->items as $item)
        <p class="font-medium text-slate-900">{{ $item->apartment_name ?: 'Apartman bilgisi bulunamadı' }}</p>
        <p class="mt-1 text-xs text-slate-500">{{ $item->unit_count }} daire</p>
    @empty
        <p class="text-slate-500">Eski paket kaydı</p>
    @endforelse
@endif
