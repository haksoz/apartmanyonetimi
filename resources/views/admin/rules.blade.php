@extends('layouts.app')
@section('title', 'Kurallar')
@section('content')
    <h1 class="text-2xl font-bold text-slate-900">Kurallar</h1>
    <p class="mt-1 text-sm text-slate-500">AidatCep ticari ve işlevsel kararları. Bu sayfa bilgilendirme amaçlıdır; uygulama ayarlarını değiştirmez.</p>
    @foreach ([
        'Üyelik ve Yönetim Hakları' => [
            'AidatCep Temel kapsamında her üyenin bir apartman ücretsiz yönetim hakkı bulunur.',
            'AidatCep Çoklu Yönetim toplam 5 apartman yönetim hakkı sağlar.',
            'Apartmanların daire sayısı yönetim kapasitesini etkilemez.',
            'Malik ve kiracı ilişkileri yönetim kapasitesine dahil edilmez.',
            'Mevcut owner rolündeki aktif yöneticilik ilişkileri kotaya dahildir. Ayrı yardımcı yönetici rolü ve kota istisnası sonraki çalışmada ele alınacaktır.',
        ],
        'Abonelik ve Siparişler' => [
            'AidatCep Apartman Plus apartmana bağlıdır.',
            'AidatCep Çoklu Yönetim üye hesabına bağlıdır.',
            'Abonelik numarası kalıcıdır.',
            'Her satın alma ve yenileme için yeni sipariş oluşturulur.',
            'İki abonelik ürünü birbirinden bağımsızdır.',
            'AidatCep Çoklu Yönetim ve ilave apartman hakları yalnızca yönetim kapasitesi içindir; Apartman Plus özelliklerini açmaz.',
            'Her apartman için ücretli abonelik ayrı satın alınır.',
        ],
        'Aboneliklerin Sona Ermesi' => [
            'AidatCep Apartman Plus sona erdiğinde apartman AidatCep Temel kullanımına döner.',
            'AidatCep Çoklu Yönetim sona erdiğinde yönetim kapasitesi 1 apartmana düşer; elle tanımlanan limit bu kapasiteyi artırmaz.',
            'Üye ücretsiz yönetmeye devam edeceği apartmanı seçer. Yöneticilik hakkı sürdükçe seçim değiştirilemez.',
            'Kapasite nedeniyle apartmanlar ve mali kayıtlar silinmez; apartmanlar pasife alınmaz.',
            'Kat maliki ve kiracı erişimleri korunur.',
            'Apartmanın kendi ücretli aboneliği ve otomatik aidat gibi zamanlanmış hizmetleri etkilenmez.',
        ],
        'Yönetim Devri' => [
            'AidatCep Çoklu Yönetim sona erdiğinde kapasite nedeniyle yönetim erişimi kısıtlanan apartmanlarda yönetim devri yapılamaz. Üye bu işlemler için aboneliğini yeniden başlatmalıdır.',
            'Apartman aboneliği apartmana bağlı kalır.',
            'AidatCep Çoklu Yönetim üye hesabında kalır.',
            'Geçmiş sipariş, ödeme, fatura ve sözleşmeler satın alan müşteriye bağlı kalır.',
        ],
        'Özellik Erişimi' => [
            'Apartmana ait özelliklerin AidatCep Temel veya yalnızca AidatCep Apartman Plus kapsamında olması Fiyat ve özellikler ekranından belirlenir.',
            'Özellik kapsamı değişiklikleri mevcut apartmanlara da uygulanır.',
            'Plus erişimi bittiğinde geçmiş mali kayıtlar ve planlar silinmez. Mevcut planlar incelenebilir; yeni planlama ve üretim işlemleri ilgili özellik hakkını gerektirir.',
            'Raporları ekranda görüntüleme ile PDF ve Excel dışa aktarma hakları ayrı yönetilir.',
        ],
        'Sözleşme ve Belgeler' => [
            'Tek üyelik sözleşmesi bütün üyelik ve kullanım şekillerini kapsar.',
            'Üyelik belgeleri kullanıcıya bağlıdır.',
            'Apartman oluşturulması yeni bir üyelik sözleşmesi gerektirmez.',
            'Satış sözleşmesi ve ön bilgilendirme formu siparişe bağlıdır.',
        ],
    ] as $title => $rules)
        <section class="mt-5 rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-lg font-semibold text-slate-900">{{ $title }}</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-slate-700">
                @foreach ($rules as $rule)<li>{{ $rule }}</li>@endforeach
            </ul>
        </section>
    @endforeach
@endsection
