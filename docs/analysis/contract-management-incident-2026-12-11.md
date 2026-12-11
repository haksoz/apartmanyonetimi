# Sözleşme entegrasyonu sırasında yerel veritabanı olayı

## Durum

Kullanıcının açık onayıyla yerel `apartman_db` geri yüklendi. 72 tablonun tamamının
kayıt sayıları ve içerik özetleri doğrulanmış kurtarma dosyasıyla eşleşti.
Sözleşme testleri tamamlandı: SQLite :memory: üzerinde 28 test / 335 assertion,
ayrı MySQL 8.0.45 sunucusunda 29 test / 471 assertion başarılı.
Testlerden sonra yerel 72 tablonun kayıt sayıları ve içerik özetleri salt okunur
olarak yeniden karşılaştırıldı; kurtarma raporuyla eşleşiyor.
Paylaşılan `contract-management` ve
`contract-management-filament` repolarına yazılmadı. Sözleşme kodu henüz
tamamlanmış veya yayına hazır kabul edilmemelidir.

## Olay

İlk PHP test denemesinde geliştirme ortamının `bootstrap/cache/config.php`
dosyası test veritabanı ayarlarının önüne geçti. PHPUnit komutu MySQL üzerindeki
yerel `apartman_db` tablolarını yenilemeye başladı. Bu, AGENTS.md kurallarına
aykırı bir ajan hatasıdır. İşlem durduruldu. Binary logda ilk toplu DROP TABLE
olayı 11 Aralık 2026 11:39:39 (Europe/Istanbul), ikinci olay 11:40:02 olarak
doğrulandı. Kaynak sunucu: yerel MySQL 8.0.45. Sonradan çalıştırılan izole
MySQL test denemesi 240 saniye sonunda zaman aşımına uğradı; yalnız kendisinin
oluşturduğu `aidatcep_contract_test_*` veritabanını kaldırdı.

## Koruma

`phpunit.xml` artık `tests/bootstrap.php` kullanır. Test bootstrap'i geliştirme
config ve route cache dosyalarını değiştirmeden farklı, mevcut olmayan cache
yolları seçer. SQLite `:memory:` veya açıkça adlandırılmış
`aidatcep_*_test_*` MySQL veritabanları dışındaki bağlantıları Laravel
başlatılmadan reddeder. Sözleşme MySQL runner'i ayrıca ayrı veritabanı üretir;
eşzamanlılık worker'i bağlantı adını yeniden doğrular.

## Kurtarma

Kullanıcı, `Documents/dumps/apartmanyonetimi-11122026.sql` dosyasının canlı
sistemden alınmış yedek olduğunu belirtti; yerel kurtarmada kullanılmadı.

Kullanılan yerel yedek:
`storage/app/private/backups/apartman_db-pre-heating-20261204-153815-a29b4c.sql`
(4 Aralık 2026 15:38:16'da tamamlanmış).

Üç binary log, iki yedek ve analiz çıktıları git tarafından dışlanan şu özel
klasörde korunuyor:
`storage/app/private/contract-recovery-20261211-084759-3539f5/`.

`DESKTOP-HJKM5UL-bin.000042` içindeki ilk yedek sonrası transaction
`3455991` pozisyonunda (4 Aralık 15:38:17); ilk yıkıcı transaction
`27330272` pozisyonunda başlıyor. İlk yıkıcı transaction hariç olacak şekilde
replay uygulandı. Kaynakta son dahil edilen transaction 11 Aralık 11:25:31'de
tamamlanmış.

Kurtarma, orijinal sunucuya bağlanmayan; ayrı port, ayrı veri dizini ve
`--no-defaults` ile başlatılmış geçici MySQL 8.0.45 sürecinde yapıldı.
4 Aralık yerel yedeği ve binary log replay'i başarıyla uygulandı.
Sonuç: **72 tablo, 6 kullanıcı, 4 apartman**.

Kurtarılan dosya:
`recovered-apartman_db-before-20261211-113939.sql`.
`recovery-report.json` kayıt sayılarını ve SHA-256 dosya özetini içerir.
Bu dosya aynı izole MySQL ortamına yeniden yüklendi; 72 tablonun tamamında
önceki/sonraki kayıt sayıları ve CHECKSUM TABLE değerleri eşleşti.
Sonuç `verification-report.json` dosyasında kayıtlıdır. Geçici sunucular kapatıldı.

İlk analizde ikinci DROP sınırında üretilen boş aday geçersiz olarak
`INVALID-empty-candidate-114002.sql` ve `INVALID-empty-candidate-report.json`
isimleriyle işaretlendi. **Bu dosyalar geri yüklemede kullanılmamalıdır.**

Kullanıcı geri yüklemeyi açıkça onayladı. Önce mevcut yerel durum ayrıca
yedeklendi; doğrulanmış 11:39:39 öncesi SQL dosyası yalnız yerel
`127.0.0.1:3306/apartman_db` hedefine yüklendi. 72 tablonun kayıt sayıları ve
checksum değerleri doğrulama raporuyla birebir eşleşti.
Sonuç `local-restoration-report.json` dosyasında kayıtlıdır.
Sözleşme migration'ı bu geri yüklemenin parçası değildir; uygulanmadı.

Test runner'i artık uygulamanın `.env` dosyasını okumaz. Farklı port ve ayrı
veri dizininde geçici MySQL 8.0.45 süreci başlatır. Bootstrap, Laravel
TestCase::createApplication ve eşzamanlılık worker'i bağlantı izolasyonunu
kontrol eder. Yerel uygulama sunucusu test için kullanılmaz. Kurtarmada kullanılan
yedi tek seferlik script, aynı özel kurtarma klasöründeki `incident-tools`
altında SHA-256 karşılaştırmasıyla doğrulanmış `.php.txt` arşivleri olarak
saklanmıştır; uygulamanın aktif araçları arasında bırakılmamıştır.

Yöntem referansı: [MySQL 8.0 mysqlbinlog belgesi](https://dev.mysql.com/doc/refman/8.0/en/mysqlbinlog.html).

## Sözleşme çalışmasının kaldığı yer

Proje içi modül `packages/contract-management`, yönetim ekranları
`resources/views/admin/contracts` altında hazırlandı. Beş belge türü için
düz metin taslak, değişken seçimi, önizleme, sürüm geçmişi ve açık yayınlama
akışı eklendi. Mevcut `LegalDocumentVersion` ve `LegalAcceptance` bağlantısı
korundu. SQLite üzerinde 28 ilgili test, ayrı MySQL 8.0.45 sunucusunda 29 test
geçti. MySQL kontrolünde eski `2026_10_21_110000` migration'ının, InnoDB yabancı
anahtarının ihtiyaç duyduğu indeksi yeni indeks oluşturulmadan kaldırdığı
görüldü. Yeni indeksin önce oluşturulması sağlandı; migration'ın ileri/geri
indeks sıralaması düzeltildi. Bu dosya değişikliği yerel/canlı veritabanında
çalıştırılmadı. Mevcut iki sözleşme reposuna dokunulmadı.

Yerel paneli kullanıma açmak için yalnız yeni sözleşme migration'ının uygulanması
bekleniyor. Kullanıcının geri yükleme onayı, yeni sözleşme kayıtlarını ana
veritabanına uygulama onayı olarak genişletilmedi.
