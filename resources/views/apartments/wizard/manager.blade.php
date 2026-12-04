@extends('layouts.apartment-setup')

@section('setup_width', '40rem')
@section('setup_description')
    {{ $apartment->name }} · {{ $apartment->unit_count }} daire
@endsection

@section('wizard_steps')
    @include('apartments.wizard._steps', ['activeStep' => 2])
@endsection

@section('content')
    <form id="manager-setup-form" method="POST" action="{{ route('apartments.wizard.manager.store', $apartment) }}" class="space-y-4 rounded-2xl bg-white p-4 shadow-sm sm:p-5">
        @csrf
        <fieldset aria-describedby="manager-type-help">
            <legend class="text-lg font-semibold text-slate-950">Bu apartmanla ilişkiniz nedir?</legend>
            <p id="manager-type-help" class="mt-1 text-sm text-slate-600">Kat maliki veya kiracıysanız daire hesabınızı üyeliğinize bağlayabilirsiniz.</p>
            <div class="mt-3 grid gap-2 sm:grid-cols-3">
                @foreach (['owner' => 'Kat malikiyim', 'tenant' => 'Kiracıyım', 'external' => 'Dışarıdan yönetiyorum'] as $value => $label)
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2.5 text-sm font-medium text-slate-900 has-checked:border-emerald-600 has-checked:bg-emerald-50">
                        <input type="radio" name="manager_type" value="{{ $value }}" @checked(old('manager_type') === $value) required class="shrink-0 accent-emerald-700">
                        {{ $label }}
                    </label>
                @endforeach
            </div>
            @error('manager_type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </fieldset>
        <fieldset id="manager-unit-fields" class="rounded-xl bg-slate-50 p-3">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="unit_id" class="text-sm font-medium text-slate-700">Daireniz</label>
                    <select id="unit_id" name="unit_id" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                        <option value="">Daire seçin</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}" @selected((string) old('unit_id') === (string) $unit->id)>Daire {{ $unit->unit_no }}</option>
                        @endforeach
                    </select>
                    @error('unit_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="started_at" id="manager-date-label" class="text-sm font-medium text-slate-700">Başlangıç tarihi</label>
                    <input type="date" id="started_at" name="started_at" min="{{ $openingDate }}" value="{{ old('started_at', $openingDate) }}" aria-describedby="manager-date-help" class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                    <p id="manager-date-help" class="mt-1 text-xs text-slate-600">En erken {{ \Illuminate\Support\Carbon::parse($openingDate)->format('d.m.Y') }} seçilebilir.</p>
                    @error('started_at')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
            <p id="manager-owner-history-note" class="mt-2 text-xs text-slate-600">Daha ileri bir tarih seçerseniz önceki malik hesabı bir gün önce kapanır ve sizin için yeni hesap açılır.</p>
        </fieldset>
        <div class="flex justify-end">
            <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Kaydet ve Devam Et</button>
        </div>
    </form>
    <script>
        (() => {
            const form = document.getElementById('manager-setup-form');
            const fields = document.getElementById('manager-unit-fields');
            function sync() {
                const type = form.elements.manager_type.value;
                const needsUnit = type === 'owner' || type === 'tenant';
                fields.hidden = !needsUnit;
                fields.disabled = !needsUnit;
                document.getElementById('unit_id').required = needsUnit;
                document.getElementById('started_at').required = needsUnit;
                document.getElementById('manager-date-label').textContent = type === 'tenant' ? 'Kiracılık başlangıç tarihi' : 'Mülkiyet başlangıç tarihi';
                document.getElementById('manager-owner-history-note').hidden = type !== 'owner';
            }
            form.elements.manager_type.forEach(input => input.addEventListener('change', sync));
            sync();
        })();
    </script>
@endsection
