# Ortak kalıcı abonelikler

`subscriptions` iki ürün için kalıcı ABN kimliğidir. Apartman ürününün
`apartment_id` alanı, hesap ürününün `user_id` alanı doludur. Apartman ürününde
satın alan kişi bu kayda taşınmaz; her siparişin `user_id` alanında kalır.
`retained_user_id` geçmiş saklama amacıyla kullanılmaya devam eder.

`user_subscriptions` siparişi, `subscription_items` o siparişin dönemlerini
temsil eder. Tarihsel adı `apartment_subscription_id` olan kalem bağlantısı
artık her iki ürünün kalıcı aboneliğine gider. Mevcut apartman bağlantıları
ve numaraları değiştirilmez. Hesap ürününde `(user_id, product_code)` benzersizdir;
satın alma kullanıcı satırı kilidi altında aynı kimliği yeniden kullanır.

Kalıcı kaydın varlığı veya `status=active` olması tek başına ücretli hak vermez.
Ödeme doğrulaması, sipariş/kalem durumu ve geçerli dönem birlikte değerlendirilir.
Erken yenileme ödenmiş son dönemin bitişine eklenir; süre bitince yeniden alım
aynı ABN altında ödeme onayından itibaren yeni dönem açar.

## Yönetim kapasitesi

Hesap ürününün geçerli döneminde kapasite toplam 5'tir. Daha önce etkinleşmiş
bu ürünün geçerli dönemi kalmadığında kapasite 1'e iner; elle tanımlanan limit
bu dönüşü geçersiz kılmaz. İlk kez ödeme bekleyen/iptal edilen alım hak oluşturmaz.
Apartmanlar, kullanıcı ilişkileri, mali kayıtlar ve apartmanın ücretli özellikleri
değiştirilmez. Kullanıcıya ait mevcut owner ilişkilerinde erişim kısıtlanır.

Birden fazla owner ilişkisi varsa seçimden önce bunların yönetimi engellenir.
Ücretsiz seçim kullanıcı satırı kilitlenerek kaydedilir; geçerli owner ilişkisi
sürerken başka bir apartmana çevrilemez. Eski ilişki gerçekten sona erdiğinde
yenisi seçilebilir. Apartmanın yalnızca pasife alınması seçim kilidini kaldırmaz.
Aboneliğin yeniden etkinleşmesi erişimi açar; kalıcı seçim silinmez.

Doğrudan apartman adresleri, apartman değiştirme ve mevcut apartman oturumuyla
çalışan yönetim işlemleri sunucuda kontrol edilir. Malik/kiracı paneline erişim
bu kapasite kontrolünden muaftır. Zamanlanmış hizmetlerin apartman bazlı hak
kontrolleri değiştirilmez.

Mevcut owner rolü ve kota ayrımı korunur. Ayrı yardımcı yönetici rolü ve kota
istisnası, kullanıcı kararı doğrultusunda bu çalışmaya dahil edilmemiştir.

## Admin ve faturalar

Abonelikler `/admin/managers` adresindeki mevcut menü bağlantısını kullanır.
Ürün, durum ve arama filtreleri veritabanında uygulanır. Geçerli/gelecek/bekleyen
dönemler ile sipariş geçmişi kalıcı abonelik detayında gösterilir. Hesap ürünü
eski apartman dönemleri listesine alınmaz; gerçek eski apartman kalemleri korunur.

Yeni fatura açıklaması `Ürün adı · Aylık/Yıllık · ABN` biçimindedir. Daha önce
saklanmış fatura snapshot'ları veya kabul edilmiş belge metinleri yeniden yazılmaz.
`admin/rules` yalnızca bilgilendirme sayfasıdır; kod davranışını yönetmez.

## Migration ve doğrulama

`2026_12_14_180000_unify_permanent_subscriptions.php` ürün/hesap alanlarını ve
ücretsiz yönetim seçimini ekler. Mevcut hesap ürünü siparişleri, iptal ve pasif
silinmiş olanlar dahil, kullanıcı başına tek ABN altında bağlanır. Siparişlerin
diğer alanları ve saklanmış belgeler değiştirilmez. Geri almada yeni bağlantılar
çözülür; sipariş, ödeme ve fatura kayıtları silinmez.

Migration'ın uygulama veritabanına uygulanması kodun kullanımı için gereklidir.
Geliştirme testleri yalnızca bellek içi SQLite ve `tools/test-contracts-mysql.php`
ile açılan ayrı MySQL 8.0.45 sunucusunda çalıştırılır. Mevcut `apartman_db` test
hedefi değildir. Gerçek satır kilidi yarışı MySQL migration testinde ayrı PHP
işlemleriyle doğrulanır. Canlı dağıtım bu çalışmanın kapsamı dışındadır.
