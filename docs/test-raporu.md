# Test Raporu

Tarih: 15.12.2026 (Aşama 3, MySQL veri katmanı). Gereksinim-test eşlemesi: [`izlenebilirlik.md`](izlenebilirlik.md).
Bu belgedeki sayılar aynı gün `composer test`, `composer test:mysql`, `composer analyse` ve `composer lint` çalıştırılarak alındı.

## 1. Sonuç

| Komut | Sonuç |
| --- | --- |
| `composer test` | 150 test, 522 doğrulama, hepsi geçti |
| `composer test:mysql` | 150 test, 522 doğrulama, hepsi geçti |
| `composer analyse` | PHPStan seviye 8: hata yok |
| `composer lint` | phpcs: 0 hata, 186 uyarı (satır uzunluğu) |

## 2. Test türleri ve sayıları

Toplam 150 test çalışır. Bu sayı, veri sağlayıcılı testlerin her veri satırını ayrı saydığı çalışma sayısıdır.

| Tür | Klasör | Çalışan test |
| --- | --- | --- |
| Birim | `tests/Unit` | 116 |
| Entegrasyon (MySQL) | `tests/Integration` | 34 |

Birim testlerin yöntem sayısı 103, entegrasyon testlerinin 26'dır.

Birim testler (yöntem sayısı):

| Dosya | Sayı |
| --- | --- |
| `Unit/Service`: AppointmentService 14, WaitlistService 8, ScheduleService 8, AuthService 7, SlotGenerator 7, PasswordPolicy 5, ProfilePhotoService 4, ReportService 1 | 54 |
| `Unit/Http`: AccessControl 14, SuperAdmin 10 | 24 |
| `Unit/Core`: Router 7, Container 4, CsrfMiddleware 4, Request 3, View 3, EventDispatcher 2, Clock 1, SchemaFile 1 | 25 |

Entegrasyon testleri (yöntem sayısı):

| Dosya | Sayı | Ne sınar |
| --- | --- | --- |
| `DatabaseSchemaTest` | 7 | Migration'lar, UNIQUE ve CHECK kısıtları, yabancı anahtar |
| `PdoTransactionManagerTest` | 4 | Geri alma, kesinleştirme, kilitlenme sonrası yeniden deneme |
| `RepositoryContractTest` | 6 | Aynı senaryolar MySQL ve bellek içi uygulamada (6 x 2 = 12 çalışma) |
| `ConcurrentBookingTest` | 2 | İki eşzamanlı randevu isteği |
| `RaceConditionTest` | 7 | Yarış senaryoları (aşağıda) |

Servis testleri varsayılan olarak bellek içi sahte repository ile çalışır. `composer test:mysql` aynı testleri gerçek MySQL'de çalıştırır.
Zaman, `ClockInterface` ve `FrozenClock` ile sabitlenir. Gerçek saate bağlı test yoktur.

## 3. Nasıl çalıştırılır

Komutlar `composer.json` içindeki betiklerdir. Hepsi konteyner içinden çalışır.

```bash
docker compose exec app composer test         # PHPUnit, bellek içi
docker compose exec app composer test:mysql   # PHPUnit, MySQL (clinic_test)
docker compose exec app composer analyse      # PHPStan seviye 8
docker compose exec app composer lint         # phpcs (PSR-12)
docker compose exec app composer check        # lint + test + analyse
```

Windows Git Bash'te komutun başına `MSYS_NO_PATHCONV=1` eklenir.
Yük ölçümü için: `bin/load-login.sh`.

## 4. Yarış testi senaryoları (`RaceConditionTest`)

Her senaryo ayrı PHP süreçleriyle ve gerçek MySQL kilitleriyle çalışır.
Süreçler COMMIT'ten önce 300 ms bekler. Kilit eksik olsaydı diğer süreç eski veriyle karar verirdi.

| Test | Senaryo | Beklenen |
| --- | --- | --- |
| `testTenSimultaneousRequestsForOneSlotProduceOneAppointment` | 10 hasta aynı slotu ister | 1 kabul, 9 "dolu"; slotta 1 aktif randevu |
| `testPatientCannotBookTwoDoctorsAtTheSameTime` | Aynı hasta iki doktordan aynı saati ister | 1 kabul, 1 kural ihlali (K7) |
| `testAcceptingAnOfferRacesWithADirectBooking` | Teklif kabulü ile doğrudan randevu yarışır | Slotta tek randevu |
| `testOfferCannotBeBothAcceptedAndExpired` | Kabul ile süre dolması yarışır (2 gecikme değeri: 0 ve 500 ms) | Teklif ya kabul ya süresi dolmuş olur, ikisi birden olmaz |
| `testSimultaneousExpiryChecksOfferTheSlotToOnlyOnePatient` | Eşzamanlı süre kontrolleri | Slot yalnızca bir hastaya teklif edilir |
| `testPatientLeavingTheQueueIsNotOverwrittenByAnOffer` | Hasta sıradan çıkarken teklif üretilir (2 gecikme değeri: 0 ve 60 ms) | Çıkan hasta `Declined` kalır, slot sıradakine geçer |
| `testDoubleClickCreatesOneWaitlistEntry` | Bekleme listesine çift tıklama | Tek kayıt |

`ConcurrentBookingTest` iki süreçle çekirdek kanıtı verir:

- Kilitli: çıktılar `BOOKED` ve `TAKEN`.
- Kilitsiz (kontrol): `BOOKED` ve `TAKEN-UNIQUE`. İkinci isteği slot kontrolü değil, veritabanındaki UNIQUE kısıt durdurur. Bu son savunma hattıdır.

## 5. Bulunan hatalar ve nasıl bulundu

Kaynak: [`ai-gunlugu/006-15.12.2026.md`](ai-gunlugu/006-15.12.2026.md) ve [`ai-gunlugu/007-15.12.2026.md`](ai-gunlugu/007-15.12.2026.md).

| Hata | Nasıl bulundu | Sonuç |
| --- | --- | --- |
| Windows'ta Git dosyaları CRLF ile açtı: 1 test kırıldı, phpcs 147 hata verdi | Docker'da ilk çalıştırma (#007); kırılan testin çıktısı satır sonu farkını gösterdi | `.gitattributes` ile metin dosyaları LF yapıldı |
| Şema karşılaştırma testi örnek kayıtlar varken tablo tanımlarını karşılaştırıyordu; `AUTO_INCREMENT` farkı yüzünden yanlış yerde kırılırdı | Test yazıldıktan sonra, çalıştırmadan önce fark edildi (#006) | Test düzeltildi |
| JSON dosyalarının silinmesi yanlışlıkla MySQL sınıflarını ekleyen commit'e girdi; o commit tek başına çalışmazdı | Push edilmeden önce fark edildi (#007) | Commit'ler yeniden bölündü |
| İlk iki yarış testi yarışı şansa bırakıyordu; kilit kaldırılınca kırılmadılar | Kilit kaldırma deneyinde (#007) | Süreçler kaydırılarak başlatıldı, tehlikeli an sabitlendi |
| Parola süresi testinde çıkışın ana sayfaya döneceği varsayılmıştı; uygulama `/login`'e yönlendiriyor | Test çalıştırılınca (#007) | Test kodun doğru davranışına göre düzeltildi |
| `DateTimeImmutable::modify()` dönüş değeri `false` olabiliyordu | PHPStan (#007) | `add(DateInterval)` kullanıldı |
| Aşama 2'de satır sınırı testi 45 dk slot kullanıyordu; 3 saat 45'e bölündüğü için kuralı sınamıyordu | Kuralı bozma deneyi (M1), `izlenebilirlik.md` §5 | Test 40 dk slota çevrildi |

Aşama 3 planı sırasında bir tespit de düzeltildi: FR11'de kod, boş slot varken de bekleme listesine kayda izin veriyor. Bu fark izlenebilirlik tablosunda yoktu, SRS'te düzeltildi.

## 6. Kilit kaldırma deneyi

Amaç: kilit kaldırılınca kırılmayan bir yarış testi hiçbir şey kanıtlamaz.
Yöntem: kilitler tek tek kaldırıldı, yarış testleri çalıştırıldı. Önce testler art arda 5 kez çalıştırıldı.

| Kaldırılan kilit | Kırılan test |
| --- | --- |
| Doktor satırı | Çift tıklama (her denemede), iki eşzamanlı istek. İlk turda "kabul ile süre dolması" da kırıldı; düzeltilen testte tekrarlanmadı, nedeni incelenmedi |
| Hasta satırı | Aynı hasta iki doktor |
| Süresi dolan teklif | Kabul ile süre dolması |
| Bekleme kaydı | Sıradan çıkma ile teklif |
| Kuyruk | Hiçbiri |

Kuyruk kilidi kaldırılınca hiçbir test kırılmadı.
Beklenen, teklifin "sıradan çıktı" kaydını ezmesiydi. MySQL sorgu günlüğü bunun olmadığını gösterdi: `waitlist` güncellemesi yabancı anahtar denetimi yüzünden doktor satırını da kilitliyor.
Kuyruk kilidi, bu yan etkiye güvenmemek için kodda korundu.

Sınırlar:

- Deney elle yapıldı. Otomatik bir betik değildir.
- Kilit kaldırma sonuçları yalnızca bu 7 senaryoyu kapsar.
- "Kabul ile süre dolması" testinin ilk turdaki kırılmasının nedeni bilinmiyor.
- Yarışlar süreç başlatma kaydırmasıyla ve 300 ms bekleme ile zorlanır. Gerçek yükte olası her araya girme denenmedi.
- Kuyruk kilidinin tek başına gerekli olduğunu gösteren bir test yok.

## 7. NFR4 ölçümü (100 eşzamanlı giriş, en çok 3 sn)

Betik: `bin/load-login.sh` (100 eşzamanlı giriş, yönlendirme dâhil). Geliştirme bilgisayarında, Docker üzerinde, 5 tur.

- Başarı oranı: %100.
- 3 sn içinde biten oran: %75 ile %86. Hedef en az %90 idi. **Eşik tutmadı.**
- Ortalama süre: 2,4 ile 2,5 sn. En yavaş istek: 3,3 ile 4,6 sn.
- Aynı yükte girişsiz sayfalar 0,1 ile 0,2 sn'de döndü. Gecikme giriş sayfasına özgü görünüyor.
- Nedeni araştırılmadı. Olası nedenler: parola özeti hesabı, Apache işçi sayısı, istemci yükü. Bunlar varsayımdır, doğrulanmadı.
- Ölçüm bu makineye ve tek istemciye bağlıdır.

## 8. Bilinen sınırlar

- NFR4 eşiği tutmadı (bölüm 7).
- 375 px genişlikte görsel kontrol Aşama 2'de yapılmadı. Aşama 3'te doktor takvimi ve randevu detay ekranları 375 px'te elle denendi (#007). Diğer ekranlar yeniden denenmedi.
- FR5 (iptal öncesi onay) tarayıcıdaki `confirm()` ile sağlanır. PHPUnit testi yoktur.
- Testlerin çoğu bellek içi sahte repository ile koşar. MySQL ile aynı sonucu verdiği `composer test:mysql` ve `RepositoryContractTest` ile doğrulanır; ikisini birlikte çalıştırmak gerekir.
- Yarış testleri ayrı süreç başlattığı için en yavaş testlerdir. Süreler: `composer test` 35,6 sn, `composer test:mysql` 40,9 sn.
- Kuralı bozma deneyi (10 bozma) Aşama 2'de yapıldı. Aşama 3'te yalnızca kilit kaldırma deneyi yapıldı.
- Yük ve yarış ölçümleri tek makinede alındı.
