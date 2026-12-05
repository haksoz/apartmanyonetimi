@extends('layouts.app')

@section('content')
@include('meters._nav')

<form method="POST" action="{{ route('meters.types.store') }}" class="mb-6 space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
    @csrf
    <h2 class="text-lg font-semibold text-slate-900">Yeni Tüketim Türü Ekle</h2>
    <div class="grid gap-4 md:grid-cols-3">
        <label class="text-sm font-medium">Tüketim türü adı
            <input name="name" required maxlength="80" value="{{ old('name') }}" class="mt-1 block w-full rounded-xl border border-slate-300 p-2">
            @error('name')<span class="mt-1 block text-red-700">{{ $message }}</span>@enderror
        </label>
        <label class="text-sm font-medium">Ölçü birimi
            <input name="measurement_unit" list="consumption-measurement-units" required maxlength="30" value="{{ old('measurement_unit') }}" aria-describedby="measurement-unit-help" class="mt-1 block w-full rounded-xl border border-slate-300 p-2">
            <datalist id="consumption-measurement-units">
                <option value="kWh">Kilovatsaat</option>
                <option value="Wh">Vatsaat</option>
                <option value="m³">Metreküp</option>
                <option value="L">Litre</option>
                <option value="kg">Kilogram</option>
                <option value="saat">Saat</option>
                <option value="adet">Adet</option>
                <option value="pay">Pay</option>
            </datalist>
            <span id="measurement-unit-help" class="mt-1 block text-xs text-slate-500">Listeden seçin veya ölçü birimini yazın.</span>
            @error('measurement_unit')<span class="mt-1 block text-red-700">{{ $message }}</span>@enderror
        </label>
        <label class="text-sm font-medium">Veri giriş yöntemi
            <select name="method" required class="mt-1 block w-full rounded-xl border border-slate-300 p-2">
                @foreach(\App\Models\ConsumptionSetting::methodsFor('custom') as $method => $label)
                    <option value="{{ $method }}" @selected(old('method') === $method)>{{ $label }}</option>
                @endforeach
            </select>
            @error('method')<span class="mt-1 block text-red-700">{{ $message }}</span>@enderror
        </label>
    </div>
    <button class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">Tüketim Türünü Ekle</button>
</form>

@if($types->isNotEmpty())
    <section class="rounded-2xl border border-slate-200 bg-white p-5">
        <h2 class="mb-3 text-lg font-semibold text-slate-900">Tanımlanan Tüketim Türleri</h2>
        @error('type')<p role="alert" class="mb-3 text-sm text-red-700">{{ $message }}</p>@enderror
        @error('is_active')<p role="alert" class="mb-3 text-sm text-red-700">{{ $message }}</p>@enderror
        <ul class="divide-y divide-slate-100">
            @foreach($types as $type)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p class="font-semibold">{{ $type->name }}</p>
                        <p class="text-sm text-slate-600">{{ $type->measurement_unit }} · {{ \App\Models\ConsumptionSetting::METHODS[$type->method] }} · {{ $type->is_active ? 'Aktif' : 'Pasif' }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        @if($type->is_active)
                            <a class="font-semibold text-emerald-700" href="{{ route('meters.index', ['consumption_type' => $type->consumption_type]) }}">Ayarlar ve Okumalar</a>
                        @endif
                        @if($typesWithHistory->contains($type->consumption_type))
                            <a class="font-semibold text-emerald-700" href="{{ route('meters.history', ['consumption_type' => $type->consumption_type]) }}">Geçmiş</a>
                        @endif
                        <form method="POST" action="{{ route('meters.types.status', $type->consumption_type) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $type->is_active ? 0 : 1 }}">
                            <button class="rounded-xl border border-slate-300 px-3 py-2 font-semibold">{{ $type->is_active ? 'Pasife Al' : 'Aktifleştir' }}</button>
                        </form>
                        @unless($typesWithHistory->contains($type->consumption_type))
                            <form method="POST" action="{{ route('meters.types.destroy', $type->consumption_type) }}" onsubmit="return confirm('Bu tüketim türü silinsin mi?')">
                                @csrf
                                @method('DELETE')
                                <button class="rounded-xl border border-red-200 px-3 py-2 font-semibold text-red-700">Sil</button>
                            </form>
                        @endunless
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
@endsection
