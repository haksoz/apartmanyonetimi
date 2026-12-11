@if ($activeFilters !== [])
    <section aria-labelledby="active-filters-heading" class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2">
        <h2 id="active-filters-heading" class="inline-flex min-h-10 items-center rounded-lg border border-slate-200 bg-slate-100 px-3 text-sm font-semibold text-slate-800">Filtreler</h2>
        <ul role="list" class="contents">
            @foreach ($activeFilters as $label => [$value, $keys])
                <li class="inline-flex max-w-full items-center gap-1 rounded-lg border border-slate-200 bg-white pl-2.5 text-sm">
                    <span class="break-words py-1 font-semibold text-slate-900">{{ $value }}</span>
                    <a href="{{ route($indexRoute, [...request()->except([...$keys, 'page']), $keys[0] => $resetValues[$keys[0]] ?? '']) }}"
                       aria-label="{{ $label }} filtresini kaldır: {{ $value }}"
                       class="group grid size-10 shrink-0 place-items-center rounded-lg focus-visible:outline-2 focus-visible:outline-sky-600">
                        <span aria-hidden="true" class="grid size-6 place-items-center rounded-md bg-slate-100 text-base leading-none text-slate-600 group-hover:bg-sky-100 group-hover:text-sky-800">&times;</span>
                    </a>
                </li>
            @endforeach
        </ul>
        <a href="{{ route($indexRoute, [...request()->only($sortKeys), 'clear_filters' => 1]) }}"
           class="inline-flex min-h-10 items-center rounded-lg border border-sky-200 bg-white px-3 text-sm font-medium text-sky-800 hover:border-sky-300 hover:bg-sky-50 focus-visible:outline-2 focus-visible:outline-sky-600">
            Tümünü temizle
        </a>
    </section>
@endif
