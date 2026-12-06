<div @class([
    'rounded-xl px-3 py-2.5',
    'border border-sky-200 bg-sky-50' => $emphasized ?? false,
    'bg-slate-50' => ! ($emphasized ?? false),
]) @if ($switchable ?? false) id="assessment-target-summary" @endif>
    @if ($emphasized ?? false)
        <h3 class="text-sm font-semibold text-sky-950">Borç kime yazılır?</h3>
    @else
        <p class="mb-1 text-xs font-medium text-slate-500">Borçlanacak Kişiler</p>
    @endif
    @if ($targetType === 'aidat' || ($switchable ?? false))
        <div data-debt-audience="aidat" @if ($targetType !== 'aidat') hidden @endif>
            @unless ($emphasized ?? false)<strong class="block text-sm text-slate-900">Daire Sakinleri</strong>@endunless
            <p class="mt-1 text-sm text-slate-700">İlgili dönemde dairede kiracı varsa borç kiracıya, yoksa kat malikine yazılır.</p>
        </div>
    @endif
    @if ($targetType !== 'aidat' || ($switchable ?? false))
        <div data-debt-audience="malik_payi" @if ($targetType === 'aidat') hidden @endif>
            @unless ($emphasized ?? false)<strong class="block text-sm text-slate-900">Kat Malikleri</strong>@endunless
            <p class="mt-1 text-sm text-slate-700">Borç yalnızca kat maliklerine yazılır.</p>
        </div>
    @endif
</div>
