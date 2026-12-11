{{ $tx->statementLabel() }}
@if ($reference = $tx->statementReference())
    <span class="{{ $metaClass }}">({{ $reference }})</span>
@endif
@if ($dueType = $tx->statementDueType())
    <span class="{{ $metaClass }}">· {{ $dueType }}</span>
@endif
