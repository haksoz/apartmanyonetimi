@extends('layouts.apartment-setup')

@section('setup_width', '56rem')
@section('setup_description')
    {{ $apartment->name }}
@endsection

@section('wizard_steps')
    @include('apartments.wizard._steps', ['activeStep' => 4])
@endsection

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-slate-950">Daire Bilgileri</h1>
        <p class="mt-1 text-sm text-slate-600">Metrekare ve pay katsayısı bilgileri isteğe bağlıdır. Bunları daha sonra <a href="{{ route('units.index') }}" class="font-medium text-slate-800 underline">Daireler</a> sayfasından düzenleyebilirsiniz.</p>
        <p id="unit-decimal-help" class="mt-1 text-xs text-slate-500">Ondalık değerleri elle, virgül veya noktayla yazabilirsiniz. Örnek: 125,50 m² ve 0,1250 pay katsayısı.</p>
    </div>

    <form id="setup-units-form" method="POST" action="{{ route('apartments.wizard.units.store', $apartment) }}" class="rounded-2xl bg-white p-3 shadow-sm sm:p-6">
        @csrf
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold text-slate-700">Daire No</th>
                        <th class="px-4 py-3 text-left font-semibold text-slate-700">m²</th>
                        <th class="px-4 py-3 text-left font-semibold text-slate-700">Pay Katsayısı</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($units as $unit)
                        <tr>
                            <th scope="row" class="px-3 py-2 text-left font-medium text-slate-900">{{ $unit->unit_no }}</th>
                            <td class="px-2 py-2 sm:px-4">
                                <input type="text" inputmode="decimal" pattern="([0-9]*[.,][0-9]{1,2}|[0-9]+)" aria-describedby="unit-decimal-help" aria-label="Daire {{ $unit->unit_no }} metrekare" name="units[{{ $unit->id }}][square_meters]" value="{{ old('units.'.$unit->id.'.square_meters', $unit->square_meters) }}" class="w-full rounded-lg border border-slate-300 px-2 py-2 text-sm focus:border-slate-950 focus:outline-none">
                            </td>
                            <td class="px-2 py-2 sm:px-4">
                                <input type="text" inputmode="decimal" pattern="([0-9]*[.,][0-9]{1,4}|[0-9]+)" aria-describedby="unit-decimal-help" aria-label="Daire {{ $unit->unit_no }} pay katsayısı" name="units[{{ $unit->id }}][share_coefficient]" value="{{ old('units.'.$unit->id.'.share_coefficient', $unit->share_coefficient) }}" class="w-full rounded-lg border border-slate-300 px-2 py-2 text-sm focus:border-slate-950 focus:outline-none">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

    </form>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <form method="POST" action="{{ route('apartments.wizard.units.skip', $apartment) }}">
            @csrf
            <button type="submit" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Bu adımı atla</button>
        </form>
        <button type="submit" form="setup-units-form" class="rounded-xl bg-slate-950 px-4 py-3 text-sm font-semibold text-white hover:bg-slate-800">Kaydet ve Devam Et</button>
    </div>
@endsection
