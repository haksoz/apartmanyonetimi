@forelse ($subscription->items as $item)
    <p class="font-medium text-slate-900">{{ $item->apartment_name ?: 'Apartman bilgisi bulunamadı' }}</p>
    <p class="mt-1 text-xs text-slate-500">{{ $item->unit_count }} daire</p>
@empty
    <p class="text-slate-500">Apartman bilgisi bulunamadı</p>
@endforelse
