@extends('layouts.app')

@section('content')
    @include('apartments._header')
    @include('apartments._settings-navigation')

    <h2 class="mb-4 text-xl font-bold text-slate-950">Veri ve Kurulum</h2>

    <div class="rounded-2xl bg-white shadow-sm">
        <div class="border-b border-slate-100 px-6 py-4">
            <h3 class="text-base font-semibold text-slate-900">Veri İçe Aktarma</h3>
            <p class="mt-0.5 text-sm text-slate-500">Toplu hesap hareketlerini Excel ile içe aktarın veya mevcut içe aktarımları yönetin.</p>
        </div>
        <div class="px-6 py-4 space-y-4">
            <div class="flex flex-col items-start gap-3 sm:flex-row sm:justify-between sm:gap-4">
                <div>
                    <p class="text-sm font-medium text-slate-700">Genel Hesap İçe Aktar</p>
                    @if ($importBlockReasons === [])
                        <p class="text-xs text-slate-500">Excel dosyası ile toplu hesap hareketlerini sisteme aktarın.</p>
                    @endif
                </div>
                @if ($importBlockReasons !== [])
                    <button type="button" disabled class="min-h-11 shrink-0 cursor-not-allowed sm:min-h-0 rounded-xl bg-slate-200 px-4 py-2 text-sm font-semibold text-slate-400">İçe Aktar</button>
                @else
                    <a href="{{ route('accounts.bulk-import') }}" class="inline-flex min-h-11 shrink-0 items-center rounded-xl sm:min-h-0 bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">İçe Aktar</a>
                @endif
            </div>

            @if ($importBlockReasons !== [])
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    <h4 class="font-semibold">İçe aktarma kapalı</h4>
                    <p class="mt-1">Bu apartmanda daha önce girilmiş şu kayıtlar var.</p>
                    <ul role="list" class="mt-2 flex flex-wrap gap-2">
                        @foreach ($importBlockReasons as $reason)
                            <li class="rounded-lg border border-amber-300 bg-white px-2.5 py-1 font-semibold">{{ $reason }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-2">Excel dosyasında aynı işlemler varsa bunları yeniden eklemek bakiyeyi hatalı gösterir.</p>
                </div>
            @endif

            @if($hasImported)
            <div class="flex flex-col items-start gap-3 sm:flex-row sm:justify-between sm:gap-4 border-t border-slate-100 pt-4">
                <div>
                    <p class="text-sm font-medium text-slate-700">İçe Aktarılanları Sil</p>
                    @if ($importDeleteReason)
                        <p class="mt-1 text-sm text-amber-800">{{ $importDeleteReason }}</p>
                    @else
                        <p class="text-xs text-slate-500">Daha önce içe aktarılmış tüm cari hareketler, aidatlar, giderler ve ödemeler silinir.</p>
                    @endif
                </div>
                @if ($importDeleteReason)
                    <button type="button" disabled class="min-h-11 shrink-0 cursor-not-allowed sm:min-h-0 rounded-xl border border-slate-200 bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-400">Sil</button>
                @else
                    <form method="POST" action="{{ route('accounts.imported.destroy-all') }}" onsubmit="return confirm('Tüm içe aktarılmış cari hareketler ve bağlı kayıtlar silinecek. Bu işlem geri alınamaz. Emin misiniz?')">
                        @csrf
                        <button type="submit" class="inline-flex min-h-11 shrink-0 items-center rounded-xl sm:min-h-0 border border-red-300 bg-white px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50">Sil</button>
                    </form>
                @endif
            </div>
            @endif
        </div>
    </div>

    <section class="mt-6 rounded-2xl bg-white shadow-sm">
        <div class="border-b border-slate-100 px-6 py-4">
            <h3 class="text-base font-semibold text-slate-900">Sıfırlama ve Kurulumu Yenileme</h3>
        </div>
        <div class="px-6 py-4 space-y-4">
            <div class="flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                <div>
                    <p class="text-sm font-medium text-slate-700">İşlem verisini sil</p>
                    <p class="text-xs text-slate-500">Aidat, gider, tahsilat, kasa hareketi ve sayaç/payölçer geçmişi silinir. Apartman, hesaplar, abonelik ve ölçüm ayarları korunur.</p>
                </div>
                <button type="button" onclick="document.getElementById('destroy-all-modal').classList.remove('hidden')" class="min-h-11 rounded-xl border border-red-300 sm:min-h-0 bg-white px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50">İşlem verisini sil</button>
            </div>

            <div class="flex items-center justify-between border-t border-slate-100 pt-4">
                <div>
                    <p class="text-sm font-medium text-slate-700">Verileri sil ve kurulumu yenile</p>
                    <p class="text-xs text-slate-500">Aynı apartmanda kurulumu baştan açar. Daire sayısı kuralı aboneliğe göre uygulanır.</p>
                </div>
                <a href="{{ route('apartments.renew-setup.create', $apartment) }}" class="inline-flex min-h-11 items-center rounded-xl border border-orange-300 sm:min-h-0 bg-white px-4 py-2 text-sm font-semibold text-orange-600 hover:bg-orange-50">Kurulumu yenile</a>
            </div>
        </div>
    </section>

    @php
        $wipeOpen = $errors->has('confirmation') || $errors->has('skip_archive_check') || $errors->has('current_password');
    @endphp

    <div id="destroy-all-modal" @class(['fixed inset-0 z-50 flex items-center justify-center bg-black/50', 'hidden' => ! $wipeOpen])>
        <form method="POST" action="{{ route('apartments.destroy-all', $apartment) }}" class="max-w-md rounded-2xl bg-white p-6 shadow-xl w-full mx-4">
            @csrf
            <div class="mb-4">
                <h3 class="text-lg font-bold text-slate-900">İşlem verisini sil</h3>
                <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm text-slate-600">
                    <li>İşlem öncesi hazırlık</li>
                    <li>Aidat, gider, tahsilat ve kasa hareketinin temizlenmesi</li>
                    <li>Sayaç ve payölçer ölçümlerinin ve dönemlerinin temizlenmesi</li>
                    <li>Sonuç bildirimi</li>
                </ol>
                <p class="mt-2 text-sm text-slate-600">{{ $apartment->name }} için hesaplar, daire sayısı ve abonelik korunur.</p>
                <label class="mt-4 flex items-start gap-2 text-sm font-medium text-slate-800">
                    <input type="checkbox" name="skip_archive_check" value="1" class="mt-1" @checked(old('skip_archive_check'))>
                    <span>Yedekleme altyapısı kontrolünü atla</span>
                </label>
                <p class="mt-2 text-sm text-amber-800">Bu işlem için henüz otomatik yedekleme ve geri yükleme altyapısı bulunmamaktadır. Devam ederseniz seçilen veriler kalıcı olarak silinebilir ve geri getirilemeyebilir. Bu işlemin öncesinde verilerin yedeği alınmayacaktır.</p>
            </div>
            <label class="mb-3 block text-sm font-medium text-slate-700">
                Şifreniz
                <input type="password" name="current_password" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-base sm:text-sm" required>
            </label>
            <label class="mb-4 block text-sm font-medium text-slate-700">
                Onay metni
                <input type="text" name="confirmation" value="{{ old('confirmation') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-base sm:text-sm" placeholder="tüm verilerin silinmesini kabul ediyorum">
                <span class="mt-1 block text-xs font-normal text-slate-500">"tüm verilerin silinmesini kabul ediyorum" yazın.</span>
            </label>
            @error('skip_archive_check') <p class="mb-3 text-sm text-red-600">{{ $message }}</p> @enderror
            @error('confirmation') <p class="mb-3 text-sm text-red-600">{{ $message }}</p> @enderror
            @error('current_password') <p class="mb-3 text-sm text-red-600">{{ $message }}</p> @enderror
            <div class="flex justify-end gap-3">
                <button type="button" onclick="document.getElementById('destroy-all-modal').classList.add('hidden')" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">İptal</button>
                <button type="submit" class="rounded-xl bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Sil</button>
            </div>
        </form>
    </div>

@endsection
