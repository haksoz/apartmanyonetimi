@extends('layouts.app')
@section('title', 'Kurallar')
@section('content')
    <h1 class="text-2xl font-bold text-slate-900">Kurallar</h1>
    <p class="mt-1 text-sm text-slate-500">AidatCep ticari ve işlevsel kararları. Bu sayfa bilgilendirme amaçlıdır; uygulama ayarlarını değiştirmez.</p>
    @foreach ([
        'Üyelik ve Yönetim Hakları' => [
            'Her üyenin bir apartman ücretsiz yönetim hakkı bulunur.',
            'Çoklu Apartman Yönetimi aboneliği toplam 5 apartman yönetim hakkı sağlar.',
            'Apartmanların daire sayısı yönetim kapasitesini etkilemez.',
            'Malik ve kiracı ilişkileri yönetim kapasitesine dahil edilmez.',
            'Mevcut owner rolündeki aktif yöneticilik ilişkileri kotaya dahildir. Ayrı yardımcı yönetici rolü ve kota istisnası sonraki çalışmada ele alınacaktır.',
        ],
        'Abonelik ve Siparişler' => [
            'Ücretli Apartman Aboneliği apartmana bağlıdır.',
            'Çoklu Apartman Yönetimi aboneliği üye hesabına bağlıdır.',
            'Abonelik numarası kalıcıdır.',
            'Her satın alma ve yenileme için yeni sipariş oluşturulur.',
            'İki abonelik ürünü birbirinden bağımsızdır.',
            'Her apartman için ücretli abonelik ayrı satın alınır.',
        ],
        'Aboneliklerin Sona Ermesi' => [
            'Ücretli Apartman Aboneliği sona erdiğinde apartman ücretsiz temel kullanıma döner.',
            'Çoklu Apartman Yönetimi sona erdiğinde yönetim kapasitesi 1 apartmana düşer; elle tanımlanan limit bu kapasiteyi artırmaz.',
            'Üye ücretsiz yönetmeye devam edeceği apartmanı seçer. Yöneticilik hakkı sürdükçe seçim değiştirilemez.',
            'Kapasite nedeniyle apartmanlar ve mali kayıtlar silinmez; apartmanlar pasife alınmaz.',
            'Kat maliki ve kiracı erişimleri korunur.',
            'Apartmanın kendi ücretli aboneliği ve otomatik aidat gibi zamanlanmış hizmetleri etkilenmez.',
        ],
        'Yönetim Devri' => [
            'Çoklu Apartman Yönetimi sona erdiğinde kapasite nedeniyle yönetim erişimi kısıtlanan apartmanlarda yönetim devri yapılamaz. Üye bu işlemler için aboneliğini yeniden başlatmalıdır.',
            'Apartman aboneliği apartmana bağlı kalır.',
            'Çoklu Apartman Yönetimi aboneliği üye hesabında kalır.',
            'Geçmiş sipariş, ödeme, fatura ve sözleşmeler satın alan müşteriye bağlı kalır.',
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
