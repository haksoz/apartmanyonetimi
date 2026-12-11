<div class="text-sm text-slate-700 tabular-nums">{{ $due->record_date?->format('d.m.Y') ?? '—' }}</div>
@if ($due->due_date)
    <div class="text-xs text-slate-500 tabular-nums">Son Ödeme {{ $due->due_date->format('d.m.Y') }}</div>
@endif
