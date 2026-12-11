<dl class="mt-3 grid gap-x-5 gap-y-3 rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-950 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
    <div class="min-w-0 sm:col-span-2 lg:col-span-1">
        <dt class="font-semibold">Borç kime yazılır?</dt>
        <dd class="mt-0.5 leading-relaxed">
            @if ($billingType === \App\Enums\DueType::MalikPayi)
                Borç <strong>kat malikine</strong> yazılır.
            @else
                Dönemde kiracı varsa borç <strong>kiracıya</strong>, yoksa <strong>kat malikine</strong> yazılır.
            @endif
        </dd>
    </div>
    <div class="min-w-0">
        <dt class="text-xs font-medium text-sky-800">Borç Türü</dt>
        <dd class="mt-0.5 font-medium">{{ $billingType->label() }}</dd>
    </div>
    <div class="min-w-0">
        <dt class="text-xs font-medium text-sky-800">Kategori</dt>
        <dd class="mt-0.5 break-words font-medium">{{ $billingCategory ?? 'Tanımlı değil' }}</dd>
    </div>
</dl>
