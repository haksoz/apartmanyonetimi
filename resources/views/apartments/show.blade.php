@extends('layouts.app')

@section('content')
    {{-- Başlık --}}
    <div class="mb-8">
        <div>
            <h1 class="text-2xl font-bold text-slate-950">{{ $apartment->name }} — Ayarlar</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $apartment->address ?: 'Adres girilmedi' }}</p>
            <p class="mt-1 text-xs text-slate-500">
                Apartman ID: <strong class="font-semibold">{{ $apartment->code }}ID{{ $apartment->id }}</strong>
                @if ($subscriptionNumber)
                    <span class="mx-1" aria-hidden="true">·</span>
                    Abonelik No: <strong class="font-semibold">{{ $subscriptionNumber }}</strong>
                @endif
            </p>
            @forelse ($management as $manager)
                <p class="mt-1 text-xs text-emerald-700">
                    Yönetici: <strong class="font-semibold">{{ $manager['name'] }}</strong>
                    @if ($manager['unitNo'] !== null)
                        · {{ str_pad($manager['unitNo'], 2, '0', STR_PAD_LEFT) }} No.lu Daire
                    @endif
                    @if ($manager['role'])
                        · {{ $manager['role'] }}
                    @endif
                </p>
            @empty
                <p class="mt-1 text-xs text-slate-500">Yönetici bilgisi bulunamadı.</p>
            @endforelse
        </div>
    </div>

    {{-- Özet Kartları --}}
    <div class="grid gap-4 md:grid-cols-3 mb-8">
        <div class="rounded-2xl bg-white p-5 shadow-sm"><div class="text-sm text-slate-500">Daire Sayısı</div><div class="mt-2 text-2xl font-bold">{{ $apartment->units->count() }}</div></div>
        <div class="rounded-2xl bg-white p-5 shadow-sm"><div class="text-sm text-slate-500">Hesap Sayısı</div><div class="mt-2 text-2xl font-bold">{{ $apartment->accounts->count() }}</div></div>
        <div class="rounded-2xl bg-white p-5 shadow-sm"><div class="text-sm text-slate-500">Durum</div><div class="mt-2 text-2xl font-bold">{{ $apartment->is_active ? 'Aktif' : 'Pasif' }}</div></div>
    </div>

    @isset($lateCompensationPolicies)
        <form method="POST" action="{{ route('apartments.late-compensation.update', $apartment) }}" class="mb-8 space-y-3">
            @csrf
            @method('PUT')
            @include('late-compensation._settings')
        </form>
        @if ($lateCompensationEnrollments->isNotEmpty())
            @include('late-compensation._enrollment-history')
        @endif
    @endisset

    @if ($isOwner)
        <div class="mb-8 rounded-2xl bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Hizmet geçmişi</h2>
                <p class="mt-0.5 text-sm text-slate-500">Bu apartman için satın alınan hizmetler. Sipariş, satın alan müşteride kalır.</p>
            </div>
            <div class="px-6 py-4">
                @if ($serviceHistory->isEmpty())
                    <p class="text-sm text-slate-500">Henüz hizmet kaydı yok.</p>
                @else
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-slate-500">
                                <th class="py-2 pr-4 font-medium">Dönem</th>
                                <th class="py-2 pr-4 font-medium">Ödeyen</th>
                                <th class="py-2 pr-4 text-right font-medium">Tutar</th>
                                <th class="py-2 font-medium">Durum</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($serviceHistory as $item)
                                @php
                                    $period = $item->subscription;
                                    $payer = $period?->user;
                                    $canOpenReceipt = auth()->user()->isAdmin() || auth()->id() === $payer?->id;
                                @endphp
                                <tr>
                                    <td class="py-3 pr-4">
                                        <div class="font-medium text-slate-900">{{ $period?->started_at?->format('Y') ?? '—' }}</div>
                                        <div class="text-xs text-slate-500">{{ $period?->started_at?->format('d.m.Y') ?? '—' }} – {{ $period?->expires_at?->format('d.m.Y') ?? '—' }}</div>
                                    </td>
                                    <td class="py-3 pr-4">
                                        <div>{{ $payer?->name ?? '—' }}</div>
                                        @if ($period?->isCovering())
                                            <p class="mt-1 text-xs text-slate-500">Bu hizmet {{ $apartment->name }} için {{ $payer?->name ?? 'müşteri' }} tarafından satın alınmıştır.</p>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4 text-right">{{ number_format($item->amount, 0, ',', '.') }} ₺</td>
                                    <td class="py-3">
                                        @if ($period?->isPending())
                                            Ödeme bekliyor
                                        @elseif ($period?->isCovering())
                                            Aktif
                                        @elseif ($period?->isCancelled())
                                            İptal
                                        @else
                                            Tamamlandı
                                        @endif
                                        @if ($canOpenReceipt && $period?->receipt_path)
                                            <a href="{{ Storage::url($period->receipt_path) }}" target="_blank" class="mt-1 block text-xs font-semibold text-emerald-700">Dekont</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif

                @if (auth()->user()->isAdmin())
                    <form method="POST" action="{{ route('admin.apartments.price', $apartment) }}" class="mt-6 grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-3">
                        @csrf
                        @method('PATCH')
                        <label class="text-xs font-medium text-slate-600">
                            Aylık teklif (₺)
                            <input type="number" step="0.01" min="0" name="custom_monthly_price" value="{{ $apartment->custom_monthly_price }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        </label>
                        <label class="text-xs font-medium text-slate-600">
                            Yıllık teklif (₺)
                            <input type="number" step="0.01" min="0" name="custom_yearly_price" value="{{ $apartment->custom_yearly_price }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        </label>
                        <div class="flex items-end">
                            <button class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white">Teklif fiyatını kaydet</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @endif

    {{-- Ayar Bölümleri --}}
    <div class="space-y-6">

        {{-- Veri İçe Aktarma --}}
        @if($isOwner)
        <div class="rounded-2xl bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-base font-semibold text-slate-900">Veri İçe Aktarma</h2>
                <p class="mt-0.5 text-sm text-slate-500">Toplu hesap hareketlerini Excel ile içe aktarın veya mevcut içe aktarımları yönetin.</p>
            </div>
            <div class="px-6 py-4 space-y-4">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-sm font-medium text-slate-700">Genel Hesap İçe Aktar</p>
                        @if ($importBlockReason)
                            <p class="mt-1 text-sm text-amber-800">{{ $importBlockReason }}</p>
                        @else
                            <p class="text-xs text-slate-500">Excel dosyası ile toplu hesap hareketlerini sisteme aktarın.</p>
                        @endif
                    </div>
                    @if ($importBlockReason)
                        <button type="button" disabled class="shrink-0 cursor-not-allowed rounded-xl bg-slate-200 px-4 py-2 text-sm font-semibold text-slate-400">İçe Aktar</button>
                    @else
                        <a href="{{ route('accounts.bulk-import') }}" class="shrink-0 rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">İçe Aktar</a>
                    @endif
                </div>

                @if($hasImported)
                <div class="flex items-start justify-between gap-4 border-t border-slate-100 pt-4">
                    <div>
                        <p class="text-sm font-medium text-slate-700">İçe Aktarılanları Sil</p>
                        @if ($importDeleteReason)
                            <p class="mt-1 text-sm text-amber-800">{{ $importDeleteReason }}</p>
                        @else
                            <p class="text-xs text-slate-500">Daha önce içe aktarılmış tüm cari hareketler, aidatlar, giderler ve ödemeler silinir.</p>
                        @endif
                    </div>
                    @if ($importDeleteReason)
                        <button type="button" disabled class="shrink-0 cursor-not-allowed rounded-xl border border-slate-200 bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-400">Sil</button>
                    @else
                        <form method="POST" action="{{ route('accounts.imported.destroy-all') }}" onsubmit="return confirm('Tüm içe aktarılmış cari hareketler ve bağlı kayıtlar silinecek. Bu işlem geri alınamaz. Emin misiniz?')">
                            @csrf
                            <button type="submit" class="shrink-0 rounded-xl border border-red-300 bg-white px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50">Sil</button>
                        </form>
                    @endif
                </div>
                @endif

                <div class="flex items-center justify-between border-t border-slate-100 pt-4">
                    <div>
                        <p class="text-sm font-medium text-slate-700">İşlem verisini sil</p>
                        <p class="text-xs text-slate-500">Aidat, gider, tahsilat ve kasa hareketi silinir. Apartman, hesaplar ve abonelik durur.</p>
                    </div>
                    <button type="button" onclick="document.getElementById('destroy-all-modal').classList.remove('hidden')" class="rounded-xl border border-red-300 bg-white px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50">İşlem verisini sil</button>
                </div>

                <div class="flex items-center justify-between border-t border-slate-100 pt-4">
                    <div>
                        <p class="text-sm font-medium text-slate-700">Verileri sil ve kurulumu yenile</p>
                        <p class="text-xs text-slate-500">Aynı apartmanda kurulumu baştan açar. Daire sayısı kuralı aboneliğe göre uygulanır.</p>
                    </div>
                    <a href="{{ route('apartments.renew-setup.create', $apartment) }}" class="rounded-xl border border-orange-300 bg-white px-4 py-2 text-sm font-semibold text-orange-600 hover:bg-orange-50">Kurulumu yenile</a>
                </div>
            </div>
        </div>
        @endif

    </div>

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
                <input type="password" name="current_password" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" required>
            </label>
            <label class="mb-4 block text-sm font-medium text-slate-700">
                Onay metni
                <input type="text" name="confirmation" value="{{ old('confirmation') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="tüm verilerin silinmesini kabul ediyorum">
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
