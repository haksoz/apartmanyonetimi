@extends('layouts.apartment-setup')

@section('setup_width', '44rem')
@section('setup_description', 'Apartman bilgilerini girerek kuruluma başlayın.')

@section('wizard_steps')
        @include('apartments.wizard._steps', ['activeStep' => 1])
@endsection

@section('content')
    @if ($quotaBlocked ?? false)
        <div class="max-w-2xl rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            {{ \App\Support\UserApartmentQuota::LIMIT_MESSAGE }}
        </div>
        <a href="{{ request()->routeIs('subscriber.*') ? route('subscriber.dashboard') : route('apartments.index') }}" class="mt-4 inline-flex rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold">Geri dön</a>
    @else
        <form method="POST" action="{{ request()->routeIs('subscriber.*') ? route('subscriber.apartments.store') : route('apartments.store') }}" class="rounded-2xl bg-white p-3 shadow-sm sm:p-4">
            @csrf
            <div class="grid grid-cols-6 gap-x-3 gap-y-2.5">
                <div class="col-span-4 min-w-0">
                    <label for="apartment-name" class="block text-sm font-medium text-slate-700">Apartman Adı</label>
                    <input id="apartment-name" name="name" value="{{ old('name') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm" required>
                    @error('name') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                </div>
                <div class="col-span-2 min-w-0">
                    <label for="unit-count" class="block text-sm font-medium text-slate-700">Daire sayısı</label>
                    <input type="number" id="unit-count" name="unit_count" value="{{ old('unit_count') }}" min="1" aria-describedby="unit-count-help" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm" required>
                    @error('unit_count') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                </div>
                <p id="unit-count-help" class="col-span-full text-xs leading-relaxed text-slate-600">Daireler ve hesapları otomatik oluşturulur. Temel kullanım ücretsizdir. 101 ve üzeri daireli apartmanlarda ücretli abonelik daire başına hesaplanır.</p>
                @php
                    $provinces = explode(',', 'Adana,Adıyaman,Afyonkarahisar,Ağrı,Amasya,Ankara,Antalya,Artvin,Aydın,Balıkesir,'
                        . 'Bilecik,Bingöl,Bitlis,Bolu,Burdur,Bursa,Çanakkale,Çankırı,Çorum,Denizli,'
                        . 'Diyarbakır,Edirne,Elazığ,Erzincan,Erzurum,Eskişehir,Gaziantep,Giresun,Gümüşhane,Hakkari,'
                        . 'Hatay,Isparta,Mersin,İstanbul,İzmir,Kars,Kastamonu,Kayseri,Kırklareli,Kırşehir,'
                        . 'Kocaeli,Konya,Kütahya,Malatya,Manisa,Kahramanmaraş,Mardin,Muğla,Muş,Nevşehir,'
                        . 'Niğde,Ordu,Rize,Sakarya,Samsun,Siirt,Sinop,Sivas,Tekirdağ,Tokat,'
                        . 'Trabzon,Tunceli,Şanlıurfa,Uşak,Van,Yozgat,Zonguldak,Aksaray,Bayburt,Karaman,'
                        . 'Kırıkkale,Batman,Şırnak,Bartın,Ardahan,Iğdır,Yalova,Karabük,Kilis,Osmaniye,Düzce');
                    $provinces = array_merge(['İstanbul', 'Ankara'], array_values(array_diff($provinces, ['İstanbul', 'Ankara'])));
                @endphp
                <div class="col-span-3 min-w-0 sm:col-span-2">
                    <label for="apartment-province" class="block text-sm font-medium text-slate-700">İl</label>
                    <select id="apartment-province" name="province" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm">
                        <option value="" disabled {{ old('province') ? '' : 'selected' }}>İl seçin</option>
                        @foreach ($provinces as $province)
                            <option value="{{ $province }}" {{ old('province') == $province ? 'selected' : '' }}>{{ $province }}</option>
                        @endforeach
                    </select>
                    @error('province') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                </div>
                <div class="col-span-3 min-w-0 sm:col-span-2">
                    <label for="apartment-district" class="block text-sm font-medium text-slate-700">İlçe</label>
                    <input id="apartment-district" name="district" value="{{ old('district') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm">
                    @error('district') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                </div>
                <div class="col-span-full min-w-0 sm:col-span-2">
                    <label for="apartment-opening-date" class="block text-sm font-medium text-slate-700">Hesap açılış tarihi</label>
                    <input id="apartment-opening-date" type="date" name="account_opening_date" value="{{ old('account_opening_date', now()->toDateString()) }}" class="mt-1 block w-full min-w-0 rounded-lg border border-slate-300 px-2.5 py-2 text-sm" required>
                    @error('account_opening_date') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                </div>
                <div class="col-span-full">
                    <label for="apartment-address" class="block text-sm font-medium text-slate-700">Adres</label>
                    <textarea id="apartment-address" name="address" class="mt-1 block w-full resize-y rounded-lg border border-slate-300 px-2.5 py-2 text-sm" rows="2" required>{{ old('address') }}</textarea>
                    @error('address') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                </div>
                <div id="resident-consent" class="col-span-full border-t border-slate-200 pt-2.5">
                    @include('partials.accept-resident-data')
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-3">
                <a href="{{ request()->routeIs('subscriber.*') ? route('subscriber.dashboard') : route('apartments.index') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold">Vazgeç</a>
                <button id="create-apartment-submit" type="submit" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-semibold text-white">Oluştur</button>
            </div>
        </form>
    @endif
@endsection
