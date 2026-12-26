@extends('layouts.app')

@section('content_width', 'max-w-none')
@section('content')
@include('meters._nav', ['navigationType' => isset($setting) ? $filters['consumption_type'] : null])
<div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
@foreach($tabs as $type => $label)
<a href="{{ route('meters.index', ['consumption_type' => $type]) }}" @if($filters['consumption_type'] === $type) aria-current="page" @endif class="rounded-2xl border p-4 font-semibold {{ $filters['consumption_type'] === $type ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-white text-slate-700 hover:border-emerald-400' }}">{{ $label }}</a>
@endforeach
<a href="{{ route('meters.types.index') }}" class="rounded-2xl border border-dashed border-emerald-400 bg-white p-4 font-semibold text-emerald-800">Yeni Tüketim Türü Ekle</a>
</div>
@if(! \App\Models\ConsumptionSetting::enabledFor($filters['consumption_type']))
<p class="rounded-xl bg-white p-4 text-sm text-slate-700">Bu özellik geliştirme aşamasındadır.</p>
@else
@php
    $isAmount = $setting->method === \App\Models\ConsumptionSetting::EXPENSE_AMOUNT;
@endphp
<p class="mb-4 text-sm text-slate-500">{{ $apartment->name }} · Kullanım dönemini seçip dairelerin değerlerini girin.</p>
<p class="mb-4 text-sm text-slate-500">{{ \App\Models\ConsumptionSetting::METHODS[$setting->method] }} · {{ $setting->measurement_unit }}</p>
<form method="POST" action="{{ route('meters.readings.store') }}">
@csrf @foreach($filters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
<input type="hidden" name="method" value="{{ $setting->method }}"><input type="hidden" name="measurement_unit" value="{{ $setting->measurement_unit }}">
<div class="mb-3 space-y-3 rounded-2xl border border-slate-200 bg-white px-4 py-3">
    <div>
        <h2 class="text-sm font-semibold text-slate-950">{{ $tabs[$filters['consumption_type']] }}</h2>
        <p class="mt-1 text-xs text-slate-600">Boş alan kaydedilmez. {{ $isAmount ? 'Sıfır tutar' : 'Sıfır tüketim' }} için 0 girin.</p>
    </div>
    <div class="grid w-full max-w-sm grid-cols-2 gap-2 sm:w-fit sm:gap-3">
        <label class="min-w-0 text-xs font-medium text-slate-700">
            Başlangıç tarihi
            <input type="date" id="reading-start-date" name="start_date" @if($minimumStart) min="{{ $minimumStart }}" @endif required value="{{ $startDate }}" aria-describedby="reading-period-hint" class="mt-1 block w-full min-h-11 min-w-0 rounded-lg border border-slate-300 px-2 py-1.5 text-base sm:min-h-0 sm:w-40 sm:text-sm">
        </label>
        <label class="min-w-0 text-xs font-medium text-slate-700">
            Bitiş tarihi
            <input type="date" name="end_date" required value="{{ old('end_date', now()->format('Y-m-d')) }}" class="mt-1 block w-full min-h-11 min-w-0 rounded-lg border border-slate-300 px-2 py-1.5 text-base sm:min-h-0 sm:w-40 sm:text-sm">
        </label>
        <p id="reading-period-hint" class="col-span-2 text-xs text-slate-600">Başlangıç, son okuma döneminin bitişinden önce olamaz.</p>
    </div>
</div>
<div class="rounded-2xl sm:max-h-[65vh] sm:overflow-auto border border-slate-200 bg-white">
<table class="w-full table-fixed text-left text-xs sm:min-w-[480px] sm:table-auto sm:text-sm">
<thead class="bg-slate-50 sm:sticky sm:top-0 sm:z-10 text-slate-600"><tr>
<th scope="col" class="break-words px-1.5 py-3 font-semibold sm:whitespace-nowrap sm:px-3">Daire</th>
@if($setting->method === 'index')
<th scope="col" class="break-words px-1.5 py-3 font-semibold sm:whitespace-nowrap sm:px-3">Önceki Okuma</th>
<th scope="col" class="break-words px-1.5 py-3 font-semibold sm:whitespace-nowrap sm:px-3">Yeni Okuma</th>
@endif
<th scope="col" class="break-words px-1.5 py-3 font-semibold sm:whitespace-nowrap sm:px-3">{{ $isAmount ? 'Gider Paylaşım Tutarı' : ($setting->method === 'index' ? 'Endeks Farkı' : 'Dönemsel Tüketim') }} ({{ $setting->measurement_unit }})</th>
</tr></thead>
<tbody class="divide-y divide-slate-100">
@forelse($units as $unit)
@php
$unitRecords = $records->get($unit->id, collect());
$prior = $unitRecords->filter(fn ($r) => $r->readingPeriod->end_date->format('Y-m-d') <= $startDate);
$previous = \App\Services\MeterReadingService::previous($prior, $setting);
$priorReadings = $unitRecords->map(fn ($r) => ['end' => $r->readingPeriod->end_date->format('Y-m-d'), 'method' => $r->method, 'unit' => $r->measurement_unit, 'value' => $r->value])->values();
@endphp
<tr class="hover:bg-slate-50" data-reading-row data-method="{{ $setting->method }}" data-unit="{{ $setting->measurement_unit }}">
<th scope="row" class="break-words px-1.5 py-2 font-medium sm:whitespace-nowrap sm:px-3 text-slate-800">Daire {{ $unit->unit_no }}@if($unit->block)<span class="block text-xs font-normal sm:ml-2 sm:inline text-slate-500">Blok {{ $unit->block }}</span>@endif</th>
@if($setting->method === 'index')
<td class="px-1 py-2 sm:px-3">
<input type="number" inputmode="decimal" name="initials[{{ $unit->id }}]" value="{{ $previous ?? old('initials.'.$unit->id) }}" @readonly($previous !== null) min="0" max="999999999999.9999" step="0.0001" placeholder="İlk okuma" aria-label="Daire {{ $unit->unit_no }} önceki okuma" class="block min-h-11 w-full min-w-0 rounded-lg border border-slate-300 px-1.5 py-2 text-base tabular-nums sm:min-w-28 sm:px-3 sm:text-sm read-only:bg-slate-100" data-previous-input data-auto="{{ $previous !== null ? '1' : '0' }}">
<script type="application/json" data-prior-readings>@json($priorReadings)</script>
</td>
@endif
<td class="px-1 py-2 sm:px-3"><input aria-label="Daire {{ $unit->unit_no }} {{ $setting->method === 'index' ? 'yeni okuma' : ($isAmount ? 'gider paylaşım tutarı' : 'tüketim') }}" type="number" inputmode="decimal" step="{{ $isAmount ? '0.01' : '0.0001' }}" min="0" max="{{ $isAmount ? '9999999999.99' : '999999999999.9999' }}" name="values[{{ $unit->id }}]" value="{{ old('values.'.$unit->id) }}" class="block min-h-11 w-full min-w-0 rounded-lg border border-slate-300 px-1.5 py-2 text-base tabular-nums sm:min-w-28 sm:px-3 sm:text-sm" data-reading-input></td>
@if($setting->method === 'index')<td class="break-words px-1.5 py-2 font-semibold tabular-nums sm:whitespace-nowrap sm:px-3" aria-live="polite"><span data-consumption>—</span></td>@endif
</tr>
@empty<tr><td colspan="{{ $setting->method === 'index' ? 4 : 2 }}" class="p-6 text-center text-slate-500">Bu apartmanda daire bulunmuyor. Mevcut Daireler ekranından daire ekleyebilirsiniz.</td></tr>@endforelse
</tbody></table>
</div>
@if($isAmount)<p class="mt-4 text-sm font-semibold">Toplam Gider Paylaşım Tutarı <output id="expense-amount-total" aria-live="polite">0,00 TL</output></p>@endif
@if($units->isNotEmpty())<button class="mt-5 w-full rounded-xl bg-emerald-600 px-5 py-3 font-semibold text-white sm:w-auto">{{ $isAmount ? 'Tutarları Kaydet' : 'Okumaları Kaydet' }}</button>@endif
</form>
<script>
const expenseTotal = document.getElementById('expense-amount-total');
if (expenseTotal) {
    const inputs = Array.from(document.querySelectorAll('[data-reading-input]'));
    const updateTotal = () => {
        const cents = inputs.reduce((total, input) => {
            const match = input.value.match(/^(\d{1,10})(?:\.(\d{1,2}))?$/);
            return match ? total + Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0')) : total;
        }, 0);
        expenseTotal.value = (cents / 100).toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' TL';
    };
    inputs.forEach(input => input.addEventListener('input', updateTotal));
    updateTotal();
}
document.querySelectorAll('[data-reading-row]').forEach(row => {
    const input = row.querySelector('[data-reading-input]');
    if (!input) return;
    const previous = row.querySelector('[data-previous-input]');
    const refresh = () => {
        let result = '—';
        if (input.value !== '' && (row.dataset.method !== 'index' || previous.value !== '')) {
            const value = Number(input.value) - (row.dataset.method === 'index' ? Number(previous.value) : 0);
            result = value < 0 ? 'Geçersiz endeks' : value.toLocaleString('tr-TR', {maximumFractionDigits: 4});
        }
        const output = row.querySelector('[data-consumption]');
        if (output) output.textContent = result;
    };
    input.addEventListener('input', refresh);
    previous?.addEventListener('input', refresh);
    const start = document.getElementById('reading-start-date');
    if (start && previous) {
        const records = JSON.parse(row.querySelector('[data-prior-readings]').textContent);
        start.addEventListener('change', () => {
            const prior = records.find(record => record.end <= start.value);
            const automatic = prior && prior.method === 'index' && prior.unit === row.dataset.unit;
            if (automatic) previous.value = prior.value;
            else if (previous.dataset.auto === '1') previous.value = '';
            previous.readOnly = Boolean(automatic);
            previous.dataset.auto = automatic ? '1' : '0';
            refresh();
        });
    }
    refresh();
});
</script>
@endif
@endsection
