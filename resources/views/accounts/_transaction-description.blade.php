@if ($transaction->late_compensation_allocation_id)
    <a href="{{ $detailUrl }}" class="focus-visible:underline" onclick="event.stopPropagation()">Gecikme Tazminatı</a>
@else
    @php($description = $transaction->description ?: ucfirst($transaction->type))
    @if ($compact ?? false)
        <div class="truncate">{{ \Illuminate\Support\Str::limit($description, 30) }}</div>
    @else
        {{ $description }}
    @endif
@endif
