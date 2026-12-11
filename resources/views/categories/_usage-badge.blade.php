<li data-usage-badge="{{ $usage }}" @if (! ($visible ?? true)) hidden @endif class="rounded-full px-2.5 py-1 text-xs font-semibold {{ match ($usage) {
    'allow_aidat' => 'bg-sky-100 text-sky-800',
    'allow_malik_payi' => 'bg-violet-100 text-violet-800',
    'aidat' => 'bg-amber-100 text-amber-800',
    'malik_payi' => 'bg-emerald-100 text-emerald-800',
    'allow_expense' => 'bg-slate-100 text-slate-700',
} }}">{{ $label }}</li>
