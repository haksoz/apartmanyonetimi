<header class="mb-6">
    <h1 class="text-2xl font-bold text-slate-950">{{ $apartment->name }}</h1>
    <p class="mt-1 text-sm text-slate-500">{{ $apartment->address ?: 'Adres girilmedi' }}</p>
    <p class="mt-1 text-xs text-slate-500">
        Apartman ID: <strong class="font-semibold">{{ $apartment->code }}ID{{ $apartment->id }}</strong>
        @if ($subscriptionNumber)
            <span class="mx-1" aria-hidden="true">·</span>
            Abonelik No: <strong class="font-semibold">{{ $subscriptionNumber }}</strong>
        @endif
    </p>
    @forelse ($management as $manager)
        <p class="mt-1 text-xs text-emerald-700">
            Yönetici: <strong class="font-semibold">{{ $manager['name'] }}</strong>
            @if ($manager['unitNo'] !== null)
                · {{ str_pad($manager['unitNo'], 2, '0', STR_PAD_LEFT) }} No.lu Daire
            @endif
            @if ($manager['role'])
                · {{ $manager['role'] }}
            @endif
        </p>
    @empty
        <p class="mt-1 text-xs text-slate-500">Yönetici bilgisi bulunamadı.</p>
    @endforelse
</header>
