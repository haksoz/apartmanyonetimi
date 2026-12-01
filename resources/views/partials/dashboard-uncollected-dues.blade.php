<div class="{{ $amountClass }} font-bold tabular-nums text-amber-600">{{ number_format($uncollectedDues + $uncollectedCompensation, 2, ',', '.') }} TL</div>
<dl class="mt-1 space-y-0.5 text-xs tabular-nums text-slate-600">
    <div><dt class="inline">Gecikme tazminatı</dt> <dd class="inline whitespace-nowrap">{{ number_format($uncollectedCompensation, 2, ',', '.') }} TL</dd></div>
</dl>
