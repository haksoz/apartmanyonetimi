@include('components.period-picker', [
    'periodPickerId' => 'assessment-start',
    'periodPickerTitle' => 'Başlangıç Ayını Seç',
    'periodPickerMinimum' => $apartment->account_opening_date?->format('Y-m'),
    'periodPickerAllowClear' => false,
    'periodPickerReplaceMonthInput' => true,
])
