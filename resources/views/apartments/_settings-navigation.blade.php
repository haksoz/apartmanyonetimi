<nav aria-label="Apartman sayfaları" class="mb-6 flex gap-1.5 sm:flex-wrap sm:gap-2 border-b border-slate-200 pb-3 text-sm font-semibold">
    @foreach ([
        'apartments.index' => 'Apartman Bilgileri',
        ...($canManageLateCompensation ? ['apartments.late-compensation' => 'Gecikme Tazminatı'] : []),
        ...($isOwner ? ['apartments.data-and-setup' => 'Veri ve Kurulum'] : []),
    ] as $routeName => $label)
        @php($current = request()->routeIs($routeName) || ($routeName === 'apartments.index' && request()->routeIs('apartments.show')))
        <a href="{{ route($routeName) }}"
            @if ($current) aria-current="page" @endif
            @class([
                'flex min-h-11 min-w-0 flex-1 items-center justify-center rounded-lg px-1.5 py-2 text-center text-xs leading-tight sm:min-h-0 sm:flex-none sm:px-3 sm:text-sm',
                'bg-slate-900 text-white' => $current,
                'text-slate-700 hover:bg-slate-100' => ! $current,
            ])>{{ $label }}</a>
    @endforeach
</nav>
