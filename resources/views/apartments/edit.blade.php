@extends('layouts.app')

@section('title', 'Bilgileri Düzenle')

@section('content')
    @php
        $isSubscriber = request()->routeIs('subscriber.*');
        $provinces = explode(',', 'Adana,Adıyaman,Afyonkarahisar,Ağrı,Amasya,Ankara,Antalya,Artvin,Aydın,Balıkesir,'
            . 'Bilecik,Bingöl,Bitlis,Bolu,Burdur,Bursa,Çanakkale,Çankırı,Çorum,Denizli,'
            . 'Diyarbakır,Edirne,Elazığ,Erzincan,Erzurum,Eskişehir,Gaziantep,Giresun,Gümüşhane,Hakkari,'
            . 'Hatay,Isparta,Mersin,İstanbul,İzmir,Kars,Kastamonu,Kayseri,Kırklareli,Kırşehir,'
            . 'Kocaeli,Konya,Kütahya,Malatya,Manisa,Kahramanmaraş,Mardin,Muğla,Muş,Nevşehir,'
            . 'Niğde,Ordu,Rize,Sakarya,Samsun,Siirt,Sinop,Sivas,Tekirdağ,Tokat,'
            . 'Trabzon,Tunceli,Şanlıurfa,Uşak,Van,Yozgat,Zonguldak,Aksaray,Bayburt,Karaman,'
            . 'Kırıkkale,Batman,Şırnak,Bartın,Ardahan,Iğdır,Yalova,Karabük,Kilis,Osmaniye,Düzce');
        $selectedProvince = old('province', $apartment->province);
    @endphp

    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-950 sm:text-2xl">Bilgileri Düzenle</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $apartment->name }}</p>
    </div>

    <form method="POST" action="{{ $isSubscriber ? route('subscriber.apartments.update', $apartment) : route('apartments.update', $apartment) }}" class="max-w-2xl overflow-hidden rounded-2xl bg-white shadow-sm">
        @csrf
        @method('PUT')

        <h2 class="border-b border-slate-100 px-4 py-4 text-lg font-bold text-slate-950 md:px-6">Apartman bilgileri</h2>
        <div class="space-y-4 p-4 md:px-6">
            <div>
                <label for="name" class="text-sm font-medium text-slate-700">Apartman Adı</label>
                <input id="name" name="name" value="{{ old('name', $apartment->name) }}" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" required>
                @error('name') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="province" class="text-sm font-medium text-slate-700">İl</label>
                    <select id="province" name="province" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="" @selected($selectedProvince === null || $selectedProvince === '')>İl seçin</option>
                        @if ($selectedProvince && ! in_array($selectedProvince, $provinces, true))
                            <option value="{{ $selectedProvince }}" selected>{{ $selectedProvince }}</option>
                        @endif
                        @foreach ($provinces as $province)
                            <option value="{{ $province }}" @selected($selectedProvince === $province)>{{ $province }}</option>
                        @endforeach
                    </select>
                    @error('province') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="district" class="text-sm font-medium text-slate-700">İlçe</label>
                    <input id="district" name="district" value="{{ old('district', $apartment->district) }}" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    @error('district') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                </div>
            </div>
            <div>
                <label for="address" class="text-sm font-medium text-slate-700">Adres</label>
                <textarea id="address" name="address" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" rows="2" required>{{ old('address', $apartment->address) }}</textarea>
                @error('address') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="flex flex-wrap justify-end gap-3 border-t border-slate-100 px-4 py-4 md:px-6">
            <a href="{{ $isSubscriber ? route('subscriber.apartments.show', $apartment) : route('apartments.show', $apartment) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</a>
            <button type="submit" @class([
                'rounded-xl px-4 py-2 text-sm font-semibold text-white',
                'bg-zinc-700 hover:bg-zinc-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700' => $isSubscriber,
                'bg-slate-950 hover:bg-slate-800' => ! $isSubscriber,
            ])>Kaydet</button>
        </div>
    </form>
@endsection
