@php
    [$stepNumber, $stepLabel] = match ($nextStep) {
        'manager' => [2, 'Apartmanla ilişkiniz'],
        'cash-box' => [3, 'Kasa oluşturma'],
        'units' => [4, 'Daire bilgileri'],
        'categories' => [5, 'Kategoriler'],
    };
@endphp

<div class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-950">
    <p class="font-semibold">Kurulum devam ediyor</p>
    <p class="mt-1">Sıradaki adım · {{ $stepNumber }}/5 — {{ $stepLabel }}</p>
</div>
