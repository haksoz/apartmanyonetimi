<div class="rounded-xl bg-slate-50 p-3" @if ($switchable ?? false) id="assessment-target-summary" @endif>
    <p class="mb-1 text-xs font-medium text-slate-500">Borçlanacak Kişiler</p>
    @if ($targetType === 'aidat' || ($switchable ?? false))
        <div data-debt-audience="aidat" @if ($targetType !== 'aidat') hidden @endif>
            <strong class="block text-sm text-slate-900">Daire Sakinleri</strong>
            <p class="mt-1 text-sm text-slate-700">İlgili dönemde dairede kiracı varsa borç kiracıya, yoksa kat malikine yazılır.</p>
        </div>
    @endif
    @if ($targetType !== 'aidat' || ($switchable ?? false))
        <div data-debt-audience="malik_payi" @if ($targetType === 'aidat') hidden @endif>
            <strong class="block text-sm text-slate-900">Kat Malikleri</strong>
            <p class="mt-1 text-sm text-slate-700">Borç yalnızca kat maliklerine yazılır.</p>
        </div>
    @endif
</div>
