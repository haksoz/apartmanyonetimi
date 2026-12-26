<div class="{{ $priceClass }}">
    <dl class="grid grid-cols-2 gap-4 text-sm">
        @foreach (['monthly' => 'Aylık abonelik', 'yearly' => 'Yıllık abonelik'] as $period => $label)
            @php($quote = $apartment->{$period.'_quote'})
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-1 break-words text-lg font-bold text-emerald-800">{{ isset($quote['amount']) ? number_format($quote['amount'], 2, ',', '.').' TL' : 'Fiyat tanımlanmalı' }}<span class="ml-1 text-xs font-normal text-slate-500">/ {{ $period === 'monthly' ? 'ay' : 'yıl' }}</span></dd></div>
        @endforeach
    </dl>
    <p class="mt-3 text-xs text-slate-500">
        KDV dahil
        @if (isset($apartment->monthly_quote['amount']) || isset($apartment->yearly_quote['amount']))
            · {{ now('Europe/Istanbul')->format('d.m.Y') }} itibarıyla güncel fiyatlar
        @endif
    </p>
</div>
