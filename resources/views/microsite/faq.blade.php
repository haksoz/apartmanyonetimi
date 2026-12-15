@extends('layouts.landing')

@section('title', 'Sık Sorulan Sorular — AidatCep')

@section('content')

@include('microsite.partials.header')

<main class="pt-32 pb-20 px-4 sm:px-6">
    <div class="max-w-3xl mx-auto">
        <h1 class="text-3xl sm:text-4xl font-extrabold text-slate-950 mb-8">Sık sorulan sorular</h1>
        <div class="divide-y divide-slate-200 border-y border-slate-200">
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">AidatCep ücretsiz mi?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Evet. Üyelik ücretsizdir. Bir apartman için daire sayısı sınırı olmadan temel özellikleri süresiz ve ücretsiz kullanabilirsiniz. Gelişmiş özellikler için ilgili apartmana AidatCep Apartman Plus alabilirsiniz. Ayrıntılı tarife <a href="{{ route('pricing') }}" class="font-semibold text-emerald-700 hover:text-emerald-800">fiyatlandırma</a> sayfasındadır.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">AidatCep Temel ile hangi özellikleri kullanabilirim?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Aidat takibi, tahsilat, gider ve kasa, cari ekstre görüntüleme, Daire Sakini ve kullanıcı yönetimi ile temel rapor ekranları ücretsiz kullanımda açıktır.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">AidatCep Apartman Plus ne zaman gerekir?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Otomatik aidat planı, giderin dairelere dağıtılması, metrekare ve pay dağıtımı, belge yükleme, PDF/Excel dışa aktarma ve gelişmiş raporlar için ilgili apartmanda AidatCep Apartman Plus gerekir.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">AidatCep Apartman Plus bedeli nasıl belirlenir?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">AidatCep Apartman Plus bedeli apartmanın daire sayısına ve seçilen abonelik dönemine göre belirlenir. 101 ve üzeri daireli apartmanlarda birim fiyat toplam daire sayısına uygulanır. Güncel ücretler <a href="{{ route('pricing') }}" class="font-semibold text-emerald-700 hover:text-emerald-800">fiyatlandırma</a> sayfasındadır.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">Birden fazla apartman yönetebilir miyim?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Birden fazla bağımsız apartmanı tek hesapla yönetmek için <a href="{{ route('pricing') }}#coklu-apartman-yonetimi" class="font-semibold text-emerald-700 hover:text-emerald-800">AidatCep Çoklu Yönetim</a> hazırlanıyor. Henüz kullanıma açık olmayan bu abonelik, tek üyelikle toplam 5 apartmana kadar yönetim imkânı sunacak.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">AidatCep Çoklu Yönetim ile her apartman için ücretli abonelik gerekir mi?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">AidatCep Çoklu Yönetim ile AidatCep Apartman Plus birbirinden bağımsızdır. Her apartmanda temel özellikleri ücretsiz kullanabilir, gelişmiş özelliklere ihtiyaç duyduğunuz apartmanlar için ayrıca AidatCep Apartman Plus alabilirsiniz.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">Her apartman için ayrı mı ödeme yapılır?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Her apartmanın ücretli abonelik ve sipariş işlemleri ayrı yürütülür. Bir AidatCep Apartman Plus siparişi tek apartmana aittir.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">Aylık ve yıllık abonelik seçenekleri var mı?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Evet. AidatCep Apartman Plus siparişini oluştururken dönemi aylık veya yıllık olarak seçersiniz.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">AidatCep Apartman Plus aboneliğimi nasıl yenilerim?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Yenileme, aynı apartman için yeni bir sipariş oluşturularak yapılır. Ücretli dönem sürüyorsa yeni dönem, mevcut dönemin bitişinden itibaren başlar.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">Kredi kartıyla nasıl ödeme yaparım?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">AidatCep hesabınızdan apartmanı ve abonelik dönemini seçin. Siparişinizde kredi kartı seçeneği açıksa ödemeyi PayTR ekranında tamamlayabilirsiniz. Ayrıntılar için <a href="{{ route('pricing') }}#kartla-odeme" class="font-semibold text-emerald-700 hover:text-emerald-800">kartla ödeme adımlarını</a> inceleyin.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">AidatCep Apartman Plus sona erdiğinde verilerim silinir mi?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Gelişmiş özelliklere erişiminiz sona erer. Apartmanınız ve mevcut verileriniz korunur. İhtiyaç duyduğunuzda aynı apartman için yeniden AidatCep Apartman Plus başlatabilirsiniz.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">Daire Sakini sisteme nasıl eklenir?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Yönetici, apartman içinden daire hesabına kullanıcı ekler. Halka açık kayıt ekranı yönetici hesabı açar.</p>
            </details>
        </div>
    </div>
</main>

@include('microsite.partials.footer')

@endsection
