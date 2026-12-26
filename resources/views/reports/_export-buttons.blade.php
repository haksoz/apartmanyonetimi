<div class="hidden gap-2 md:flex">
    @foreach (['Excel' => $excelUrl, 'PDF' => $pdfUrl] as $format => $url)
        <a href="{{ $url }}" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
            @include('reports._export-icon')
            {{ $format }}
        </a>
    @endforeach
</div>
<details class="relative md:hidden">
    <summary class="flex min-h-11 cursor-pointer list-none items-center gap-1 whitespace-nowrap rounded-xl border border-slate-300 px-2 text-xs font-semibold text-slate-700 [&::-webkit-details-marker]:hidden">
        Çıktı al
        <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <div class="absolute right-0 z-20 mt-1 grid min-w-28 rounded-xl border border-slate-200 bg-white p-1 shadow-lg">
        @foreach (['Excel' => $excelUrl, 'PDF' => $pdfUrl] as $format => $url)
            <a href="{{ $url }}" class="flex min-h-11 items-center gap-2 rounded-lg px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                @include('reports._export-icon')
                {{ $format }}
            </a>
        @endforeach
    </div>
</details>
