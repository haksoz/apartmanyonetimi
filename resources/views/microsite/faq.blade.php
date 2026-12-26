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
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Evet. Üyelik ücretsizdir. Bir apartman için daire sayısı sınırı olmadan temel özellikleri süresiz ve ücretsiz kullanabilirsiniz. Gelişmiş özelliklere ihtiyaç duyduğunuzda Apartman Plus’ı bir ay ücretsiz deneyebilir veya abonelik satın alabilirsiniz. Ayrıntılı tarife <a href="{{ route('pricing') }}" class="font-semibold text-emerald-700 hover:text-emerald-800">fiyatlandırma</a> sayfasındadır.</p>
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
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Evet. Tek hesapla birden fazla apartman yönetebilirsiniz. Bu durumda ilk apartmanınız dahil her apartmanın aktif Plus hakkı olması gerekir. <a href="{{ route('pricing') }}#coklu-apartman-yonetimi" class="font-semibold text-emerald-700 hover:text-emerald-800">Birden fazla apartman yönetimi</a> bölümünde geçiş koşullarını inceleyebilirsiniz.</p>
            </details>
            <details class="group py-4">
                <summary class="cursor-pointer font-semibold text-slate-900">İkinci apartmanı eklediğimde ne zaman ödeme yaparım?</summary>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Yeni oluşturduğunuz apartman bir aylık ücretsiz Plus denemesiyle başlar. İlk apartmanınızda aktif Plus varsa süresi korunur. Daha önce Plus kullanmadıysanız ilk apartmanınıza da bir aylık deneme tanınır. Daha önceki Plus süreniz bittiyse ilk apartmanınız için üç günlük ücretsiz geçiş süresi başlar. Her apartman için ücretli aboneliği ayrı başlatırsınız.</p>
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
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">Apartmanınız ve verileriniz korunur. Tek apartman yönetiyorsanız Temel özellikleri ücretsiz kullanmaya devam edersiniz. Birden fazla apartman yönetiyorsanız yalnızca Plus süresi dolan apartmanın yönetimi kısıtlanır. Yeni bir apartman eklemek veya devralmak için Plus süresi dolan tüm apartmanları yenilemeniz gerekir.</p>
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
