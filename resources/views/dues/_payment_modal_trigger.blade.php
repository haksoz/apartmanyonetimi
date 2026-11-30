data-due-id="{{ $due->id }}"
data-amount="{{ $due->remaining_amount }}"
data-description="{{ $paymentDescription ?? ($due->description ?: 'Aidat') }}"
data-account="{{ $due->account?->name }}"
data-unit="{{ $due->unit?->unit_no ? str_pad($due->unit->unit_no, 2, '0', STR_PAD_LEFT) : '' }}"
@if ($due->late_compensation_applies)
    data-quote-url="{{ route('dues.payment.create', $due) }}"
@endif
onclick="openDuePaymentModal(this)"
