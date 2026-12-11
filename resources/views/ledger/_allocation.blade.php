@if ($isPayment && $related->unallocated_amount > 0)
    <div class="mt-1 text-xs font-normal text-amber-700">
        Tahsis bekleyen: {{ number_format($related->unallocated_amount, 2, ',', '.') }} TL
    </div>
@endif
