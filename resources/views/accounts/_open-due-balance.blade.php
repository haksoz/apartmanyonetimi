@php
    $balance = $due->relationLoaded('lateCompensationBalance') ? $due->getRelation('lateCompensationBalance') : null;
    $compensation = $balance['remaining_compensation'] ?? 0;
    $remaining = $compensation > 0 ? $balance['total'] / 100 : $due->remaining_amount;
@endphp
<div class="font-semibold tabular-nums text-slate-900">{{ number_format($remaining, 2, ',', '.') }} TL</div>
@if ($compensation > 0)
    <div class="text-xs font-normal tabular-nums text-slate-600">Gecikme {{ number_format($compensation / 100, 2, ',', '.') }} TL</div>
@endif
