# Proje içi sözleşme yönetimi

Bu modül, şirketin `contract-management` 3.x sürümündeki sözleşme/sürüm/servis
ayrımı ve `contract-management-filament` yönetim akışları örnek alınarak bu
uygulamaya uyarlanmıştır. Kaynak repolar değiştirilmez. Bu klasör ortak paketin
birebir kopyası değildir; burada yapılan geliştirmeler ortak repodan otomatik alınmaz.

Filament, Livewire ve Spatie Permission bağımlılığı yoktur. Namespace ana
uygulamanın Composer PSR-4 ayarından yüklenir; ekranlar `resources/views/admin/contracts`
altındadır. Çalışması için `2026_12_11_120000_create_contract_management_tables`
migration'ı uygulanmalıdır. Kurulum ana/canlı veritabanına otomatik uygulanmaz.

Beş uygulama belgesi yönetilir: üyelik, mesafeli satış, ön bilgilendirme,
kat maliki/kiracı verileri ve gizlilik/KVKK. Taslak kaydetme ve yayınlama ayrıdır.
İçerik mevcut uygulama gibi düz metindir; HTML çalıştırılmaz. Sipariş alanları
`LegalPlaceholders` listesinden seçilir. Genel belgeler sipariş alanı içeremez.
Şirketin genel model/resolver ve tablo tanımlama ekranları taşınmamıştır;
bu uygulamanın fatura ve sipariş snapshot alanları kullanılır.

Yayınlama, contract satırını transaction içinde kilitler; revision kontrolü eski
sekmeden kaydetmeyi veya çift yayınlamayı reddeder. Yeni immutable
`LegalDocumentVersion` kaydı aynı transaction içinde oluşturulur; mevcut
`LegalConsent`, checkout fiyat imzası ve kabul edilen metin saklama akışları bu
kaydı kullanmaya devam eder. Eski belge ve kabul ID'leri değişmez. Önceki sürümler
yerinde değiştirilmez veya silinmez. Taslak oluşturulduktan sonra içerik değişse
de kullanıcıya yayınlanan içerik ancak açık yayınlama işlemiyle değişir.

İlk sürüm `1.0.0`; sonraki sürümler major/minor/patch ile artar. Eski `1`, `2`
gibi sayısal sürümler de desteklenir. Otomatik artırılamayan özel eski sürüm
adlarında işlem durdurulur, mevcut yayın korunur.

İlgili testler: `ContractManagementTest`, `ContractPublicationConcurrencyTest`,
`LegalDocumentVersionTest`, `LegalPlaceholderTest`, `LegalConsentTest`,
`PublishedSaleDocumentsTest`. MySQL doğrulaması için proje kökünden
`php tools/test-contracts-mysql.php` çalıştırılır. Araç ayrı port ve veri
dizininde geçici bir MySQL 8.0.45 süreci başlatır; bu süreçte rastgele isimli
bir test veritabanı oluşturur. `.env` dosyasını okumaz ve uygulamanın MySQL
sunucusuna bağlanmaz. Bootstrap ve worker bağlantıdan önce portu, veritabanı
adını ve veri dizinini doğrular. Test bitince geçici sunucu kapatılır; test
çıktıları `storage/framework/testing/contracts-mysql-*` altında korunur.
MySQL'in kurulu ikili dosyalarının yolu test aracında belirtilmiştir.

DDL/geri alma testi `ContractManagementMigrationTest` içinde, MySQL'in implicit
commit davranışından dolayı transaction dışında çalışır. Eşzamanlı yayınlama
testi iki ayrı PHP işlemiyle gerçek InnoDB satır kilidini doğrular.

İç yönetim hesapları (`isAdminPanelUser`) üyelik belgelerinden muaftır.
Üyelerde rol, apartman ve üründen bağımsız olarak yalnızca üyelik sözleşmesi ve
gizlilik/KVKK aydınlatması izlenir. Aydınlatma kaydı açık rıza değildir. Yalnızca
eksik kullanıcı belgeleri istenir; yeni yayın mevcut üyelerden otomatik tekrar
onay istemez. Apartman işlemleri ayrıca belge kaydı oluşturmaz; mevcut apartman
belgeleri ve geçmişleri silinmez. Hesabım yalnızca kullanıcıya bağlı iki belgeyi,
sipariş detayı ise ilgili siparişin satış belgelerini gösterir.

Üyelik formunda görüntülenen sürüm, aynı snapshot'tan üretilen şifreli belge
belirteciyle oturuma ve kullanıcıya bağlanır. Kayıtta güncel sürüm yerine bu
sürüm kullanılır. Form yeniden gösterildiğinde kutular yeniden işaretlenmelidir.
`MembershipDocumentFlowTest` bu akışı doğrular; MySQL aracı üyelik, davet,
apartman ve satış belgeleriyle ilgili testleri bağımsız sunucuda çalıştırır.

Satış belgelerinde `product_name`, `service_scope` ve `service_details` alanları
iki ürünün kapsamını ayırır. Apartman ürününde ayrıntılar sipariş satırındaki
apartman adı ve daire sayısından, çoklu yönetimde ürünün hesaba bağlı yönetim
hakkından üretilir. PHP önizlemesi ve tarayıcı aynı ürün açıklamalarını kullanır;
kabul edilen son metin mevcut `accepted_content` alanında saklanır. Ürün
açıklamaları checkout imzasına dahildir; açık formdaki açıklama değişmişse
onaydan önce yeniden inceleme istenir. Yeni tablo veya geçmiş kayıt dönüşümü yoktur.

Ortak satış sözleşmesi inceleme taslağı:
`docs/legal/aidatcep-mesafeli-satis-sozlesmesi-taslak.txt`.
Dosya kendiliğinden taslağa aktarılmaz veya yayımlanmaz; MERSİS bilgisi
tamamlanmalı ve cayma, fesih, temsil yetkisi ile kalıcı nüsha sunumu yayımdan
önce değerlendirilmelidir.

Ortak ön bilgilendirme formu inceleme taslağı:
`docs/legal/aidatcep-on-bilgilendirme-formu-taslak.txt`.
Aynı ürün alanlarını kullanır; isteğe bağlı cayma bildirimi örneği içerir.
Dosya yönetim paneline otomatik aktarılmaz veya yayımlanmaz. MERSİS bilgisi,
şirket iletişim bilgileri, teknik koşullar ve cayma istisnasının uygulanma
biçimi yayımdan önce kontrol edilmelidir. Kaynaklar: Mesafeli Sözleşmeler
Yönetmeliği (https://mevzuat.adalet.gov.tr/mevzuat/107645) ve Ticaret Bakanlığı
bilgilendirmesi (https://tuketici.ticaret.gov.tr/yayinlar/tuketici-bilgi-rehberi/mesafeli-sozlesmeler-hakkinda-bilgilendirme).
