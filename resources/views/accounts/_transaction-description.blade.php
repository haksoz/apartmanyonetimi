@if ($transaction->late_compensation_allocation_id)
    <a href="{{ $detailUrl }}" class="focus-visible:underline" onclick="event.stopPropagation()">Gecikme Tazminatı</a>
@else
    {{ $transaction->description ?: ucfirst($transaction->type) }}
@endif
