@extends('layouts.landing')

@section('title', 'Fiyatlandırma — AidatCep')

@section('content')

@php
    $formatTariff = function ($amount) {
        return number_format((float) $amount, 2, ',', '.').' ₺';
    };
    $publicRows = [];
    foreach ($priceBands as $band) {
        $suffix = $band->per_unit ? ' / daire' : ' / apartman';
        $publicRows[] = [
            'label' => $band->label,
            'monthly' => $band->monthly_price === null ? 'Fiyat henüz tanımlanmadı' : $formatTariff($band->monthly_price).$suffix,
            'yearly' => $band->yearly_price === null ? 'Fiyat henüz tanımlanmadı' : $formatTariff($band->yearly_price).$suffix,
        ];
    }
@endphp

@include('microsite.partials.header')

<main class="pt-32 pb-20 px-4 sm:px-6">
    <div class="max-w-4xl mx-auto">
        <h1 class="text-3xl sm:text-4xl font-extrabold text-slate-950 mb-3">Fiyatlandırma</h1>
        <p class="text-slate-600 text-lg mb-8">Bir apartmanla ücretsiz başlayın. Gelişmiş özelliklere ihtiyaç duyduğunuzda apartmanınıza uygun aylık veya yıllık aboneliği seçin.</p>

        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 sm:p-8 mb-8">
            <h2 class="text-xl font-bold text-slate-950">{{ \App\Models\UserSubscription::BASIC_LABEL }}</h2>
            <ul class="mt-4 list-disc space-y-2 pl-5 text-sm text-slate-700">
                <li>Ücretsiz üyelikle 1 apartman yönetimi</li>
                <li>Daire sayısı sınırı olmadan kullanım</li>
                <li>Süresiz ve abonelik ücreti olmadan temel kullanım</li>
                <li>Temel aidat, tahsilat, gider ve yönetim özellikleri</li>
            </ul>
            @if (\App\Models\SystemSetting::registrationEnabled())
                <a href="{{ route('register') }}" class="mt-5 inline-flex rounded-xl bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Ücretsiz Başla</a>
            @endif
        </div>

        <h2 id="ucretli-apartman-aboneligi" class="scroll-mt-24 text-2xl font-extrabold text-slate-950 mb-3">AidatCep Apartman Plus</h2>
        <p class="mb-3 text-slate-600">Gelişmiş özellikleri bir ay ücretsiz deneyebilir veya aylık ya da yıllık abonelik satın alabilirsiniz. Plus ücreti apartmanınızdaki daire sayısına ve seçtiğiniz döneme göre belirlenir.</p>
        <p class="mb-4 text-sm font-medium text-slate-600">Fiyatlara KDV dahil değildir.</p>
        @include('partials.paid-usage-benefits', ['benefitsClass' => 'mb-5 list-disc space-y-1 pl-5 text-sm text-slate-700'])
        <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
            <div class="overflow-x-auto">
                <table aria-labelledby="ucretli-apartman-aboneligi" class="w-full text-sm">
                    <thead class="bg-slate-50 text-left text-slate-500">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Daire sayısı</th>
                            <th class="px-5 py-3 font-semibold">Aylık</th>
                            <th class="px-5 py-3 font-semibold">Yıllık</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($publicRows as $row)
                            <tr>
                                <td class="px-5 py-4 font-medium text-slate-900">{{ $row['label'] }}</td>
                                <td class="px-5 py-4 text-slate-800 tabular-nums">{{ $row['monthly'] }}</td>
                                <td class="px-5 py-4 text-slate-800 tabular-nums">{{ $row['yearly'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-5 py-6 text-slate-500">Fiyat listesi şu anda görüntülenemiyor.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <ul class="mt-8 list-disc space-y-2 pl-5 text-sm text-slate-600">
            <li>101 ve üzeri daireli apartmanlarda birim fiyat toplam daire sayısına uygulanır. Özel teklif alınması gerekmez.</li>
            <li>Her apartmanın ücretli abonelik ve sipariş işlemleri ayrı yürütülür.</li>
            <li>Yenileme, yeni bir sipariş oluşturularak yapılır.</li>
            <li>Birden fazla apartman yönetiyorsanız <a href="#coklu-apartman-yonetimi" class="font-semibold text-emerald-800 underline">her apartman için aktif Plus gerekir</a>.</li>
        </ul>

        <section id="kartla-odeme" aria-labelledby="kartla-odeme-baslik" class="mt-8 scroll-mt-24 rounded-2xl border border-slate-200 bg-slate-50 p-6 sm:p-8">
            <h2 id="kartla-odeme-baslik" class="text-xl font-bold text-slate-950">PayTR ile kredi kartı ödemesi</h2>
            <p class="mt-3 text-slate-600 leading-relaxed">Hesabınıza giriş yapın, abonelik almak istediğiniz apartmanı ve dönemi seçin. Siparişinizde kredi kartı seçeneği açıksa kart bilgilerinizi PayTR ödeme ekranına girerek işlemi tamamlayabilirsiniz.</p>
            <a href="{{ route('login') }}" class="mt-5 inline-flex rounded-xl bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Hesabıma Giriş Yap</a>
        </section>

        <section id="coklu-apartman-yonetimi" aria-labelledby="coklu-apartman-baslik" class="mt-14 scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
            <h2 id="coklu-apartman-baslik" class="text-2xl font-extrabold text-slate-950 mb-4">Birden fazla apartman yönetimi</h2>
            <p class="text-slate-600 leading-relaxed">Tek hesapla birden fazla apartman yönetebilirsiniz. İkinci apartmandan itibaren ilk apartmanınız dahil her apartman için aktif Plus gerekir. Her apartmanın abonelik ücreti kendi daire sayısına ve seçtiğiniz döneme göre belirlenir.</p>
            <ul class="mt-4 list-disc space-y-2 pl-5 text-sm text-slate-600">
                <li>Yeni oluşturduğunuz apartman için bir aylık ücretsiz Plus denemesi başlar.</li>
                <li>İkinci apartmanınızı eklerken ilk apartmanınızın aktif Plus süresi devam eder. İlk apartmanınızda daha önce Plus kullanmadıysanız bir aylık deneme başlar. Plus süreniz daha önce sona erdiyse üç günlük ücretsiz geçiş süresi tanınır.</li>
                <li>Her apartmanın deneme veya geçiş süresi bittiğinde o apartmanı yönetmeye devam etmek için aylık veya yıllık Plus aboneliği alabilirsiniz.</li>
            </ul>
        </section>
    </div>
</main>

@include('microsite.partials.footer')

@endsection
