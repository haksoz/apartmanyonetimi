<nav aria-label="Apartman sayfaları" class="mb-6 flex flex-wrap gap-2 border-b border-slate-200 pb-3 text-sm font-semibold">
    @foreach ([
        'apartments.index' => 'Apartman Bilgileri',
        ...($canManageLateCompensation ? ['apartments.late-compensation' => 'Gecikme Tazminatı'] : []),
        ...($isOwner ? ['apartments.data-and-setup' => 'Veri ve Kurulum'] : []),
    ] as $routeName => $label)
        @php($current = request()->routeIs($routeName) || ($routeName === 'apartments.index' && request()->routeIs('apartments.show')))
        <a href="{{ route($routeName) }}"
            @if ($current) aria-current="page" @endif
            @class([
                'rounded-lg px-3 py-2',
                'bg-slate-900 text-white' => $current,
                'text-slate-700 hover:bg-slate-100' => ! $current,
            ])>{{ $label }}</a>
    @endforeach
</nav>
