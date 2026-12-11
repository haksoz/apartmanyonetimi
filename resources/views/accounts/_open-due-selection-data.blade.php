@php
    $balance = $due->getRelations()['lateCompensationBalance'] ?? null;
    $payable = ($balance['remaining_compensation'] ?? 0) > 0 ? $balance['total'] / 100 : $due->remaining_amount;
@endphp
data-late-compensation="{{ $due->late_compensation_applies ? '1' : '0' }}"
data-due-id="{{ $due->id }}"
data-amount="{{ $payable }}"
data-description="{{ $due->description ?: 'Aidat' }}"
