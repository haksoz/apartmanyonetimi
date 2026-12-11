@extends('layouts.app')

@section('content_width', 'max-w-none')

@section('content')
    @include('meters._nav', ['navigationType' => $type])

    <section class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
        <h2 class="text-lg font-semibold text-slate-950">Ölçüm Ayarları</h2>
        <nav class="mt-4 flex flex-wrap gap-2" aria-label="Tüketim türü">
            @foreach ($types as $key => $label)
                <a href="{{ route('meters.settings', ['consumption_type' => $key]) }}" @if ($type === $key) aria-current="page" @endif class="rounded-xl border px-3 py-2 text-sm font-semibold {{ $type === $key ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-300 text-slate-700 hover:bg-slate-50' }}">{{ $label }}</a>
            @endforeach
        </nav>

        @php
            $method = old('method', $setting->method);
            $isAmount = $method === \App\Models\ConsumptionSetting::EXPENSE_AMOUNT;
        @endphp
        <form method="POST" action="{{ route('meters.settings.update') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
            @csrf
            @method('PUT')
            <input type="hidden" name="consumption_type" value="{{ $type }}">

            <label class="text-sm font-medium">
                Ölçüm yöntemi
                <select name="method" id="meter-method" class="mt-1 block w-full rounded-xl border border-slate-300 p-2">
                    @foreach (\App\Models\ConsumptionSetting::methodsFor($type) as $key => $label)
                        <option value="{{ $key }}" @selected($method === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium" id="meter-unit-field" @if ($isAmount) hidden @endif>
                Ölçüm birimi
                <input id="meter-unit" name="measurement_unit" @disabled($isAmount) required maxlength="30" value="{{ old('measurement_unit', $setting->measurement_unit) }}" class="mt-1 block w-full rounded-xl border border-slate-300 p-2">
            </label>
            <p class="text-sm text-slate-600 sm:col-span-2">Ayarlar seçili tüketim türü için tüm dairelerde geçerlidir. Geçmiş ölçümler kendi birim ve yöntemleriyle korunur. Yöntem veya birim değişirse ilk endeks girişinde önceki okuma yeniden istenir.</p>
            <div class="sm:col-span-2">
                <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">Ayarları Kaydet</button>
            </div>
        </form>
    </section>

    <script>
        const meterMethod = document.getElementById('meter-method');
        const meterUnit = document.getElementById('meter-unit');
        meterMethod.addEventListener('change', () => {
            const isAmount = meterMethod.value === @json(\App\Models\ConsumptionSetting::EXPENSE_AMOUNT);
            document.getElementById('meter-unit-field').hidden = isAmount;
            meterUnit.disabled = isAmount;
            if (!isAmount && @json($setting->method === \App\Models\ConsumptionSetting::EXPENSE_AMOUNT) && meterUnit.value === 'TL') {
                meterUnit.value = 'Pay birimi';
            }
        });
    </script>
@endsection
