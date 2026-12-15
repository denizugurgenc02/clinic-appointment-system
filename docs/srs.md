# Yazılım Gereksinim Belgesi (SRS) — Klinik Randevu Sistemi

| | |
| --- | --- |
| **Sürüm** | 2.0 (Aşama 3) — 15.12.2026 |
| **Önceki sürüm** | 1.0 (Aşama 1, 11–14.10.2026): [`Klinik Yönetim Sistemi SRS.pdf`](<Klinik Yönetim Sistemi SRS.pdf>) |
| **Hazırlayanlar** | Hatice AYVAZ (2307231001), Mehmet Efe KAYA (2307231054), Eren ÇİT (2307231029), Deniz Uğur GENÇ (2307231030) |

Güncel gereksinimler bu dosyadadır; PDF, Aşama 1'deki ilk halin kaydı olarak saklanır. Anlamı değişen maddeler
**(değişti)** ile işaretlidir, eski ve yeni halleri [§5](#5-sürüm-10dan-farklar)'tedir. Diğer maddelerde yalnızca
yazım düzeltilmiştir. Gereksinimlerin hangi testle doğrulandığı ve güncel durumu
[`izlenebilirlik.md`](izlenebilirlik.md) dosyasındadır.

## 1. Giriş

### 1.1 Amaç

Bu belge, Klinik Randevu Sistemi'nin fonksiyonel ve fonksiyonel olmayan gereksinimlerini tanımlar.

### 1.2 Kapsam

Sistem; hastaların randevu oluşturmasını, doktorların randevularını görüntülemesini ve çalışma takvimlerini
yönetmesini, sekreterlerin randevu işlemlerini yürütmesini ve iptal edilen randevuların bekleme listesindeki
hastalara teklif edilmesini sağlar.

**Kapsam dışı:** SMS, e-posta, ödeme ve tıbbi kayıt. Bekleme listesi teklifi uygulama içinde gösterilir.

### 1.3 Tanımlar ve kısaltmalar

| Terim | Açıklama |
| --- | --- |
| FR / NFR | Fonksiyonel / fonksiyonel olmayan gereksinim |
| Slot | Doktorun çalışma takviminden üretilen, randevu alınabilir zaman aralığı |
| Çalışma satırı | Haftanın bir günündeki kesintisiz çalışma aralığı. Öğle arası, aynı günün iki satırı arasındaki boşluktur |
| Teklif | İptal edilen slotun bekleme listesindeki hastaya 30 dakikalığına sunulması |
| Süper yönetici | Uygulamaya gömülü `admin` hesabı; veritabanında kaydı yoktur |

### 1.4 Kaynaklar

- IEEE Std 830-1998
- Dersin proje isterleri
- Tasarım belgesi: [`tasarim.md`](tasarim.md)

## 2. Genel açıklama

### 2.1 Ürün perspektifi

Hastalar ile sağlık personeli arasındaki randevu süreçlerini yürüten bir web uygulamasıdır. Her kullanıcı yalnızca
kendi rolüne uygun işlemleri yapar.

### 2.2 Roller ve kullanım senaryoları

| Rol | Yapabildikleri | Gereksinimler |
| --- | --- | --- |
| **Hasta** | Kayıt olur; slot arar; randevu alır, görüntüler, değiştirir, iptal eder; bekleme listesine girer; teklifi kabul veya reddeder | FR1, FR2, FR4, FR5, FR9, FR11–FR13, FR19 |
| **Doktor** | Kendi randevu listesini görür; kendi çalışma takvimini ve randevu süresini yönetir | FR6, FR17, FR18 |
| **Sekreter** | Randevuları, doktor takvimlerini ve izinlerini yönetir; bekleme kuyruğunu ve günlük raporu görür | FR8, FR14–FR16 |
| **Süper yönetici** | Doktor ve sekreter hesabı ile poliklinik oluşturur; tüm panellere erişir | FR3, FR7 |

Hasta, doktor ve sekreter için use case diyagramları sürüm 1.0'ın (PDF) §2.2.1–2.2.3 bölümlerindedir. Bu sürümde
FR3 ve FR7'nin aktörü süper yöneticidir.

## 3. Fonksiyonel gereksinimler

### FR1 — Randevu arama ve filtreleme

- **Tanım:** Sistem, hastanın poliklinik, doktor ve tarih filtreleriyle uygun randevu saatlerini aramasını sağlar.
- **Gerekçe:** Hasta, ihtiyacına uygun randevuyu kolayca bulabilmelidir.
- **Kabul ölçütü:** Seçilen filtrelere uyan randevu seçenekleri listelenir.
- **Bağımlılık:** FR2, FR6

### FR2 — Randevu alma

- **Tanım:** Sistem, hastanın uygun görünen bir tarih ve saate randevu almasını sağlar.
- **Gerekçe:** Hasta, hizmetten kendisine uygun zamanda yararlanabilmelidir.
- **Kabul ölçütü:** Seçilen slot doğrulanır ve randevu oluşturulur. Slot doluysa randevu oluşturulmaz.
- **Bağımlılık:** FR1

### FR3 — Doktor hesabının oluşturulması (değişti)

- **Tanım:** Doktor hesabını süper yönetici oluşturur; doktor bu hesapla giriş yapar.
- **Gerekçe:** Doktor sisteme kendi hesabıyla erişmelidir. Herkesin kendisini doktor olarak kaydedebilmesi ise
  hasta bilgilerine yetkisiz erişim demektir.
- **Kabul ölçütü:** Bilgiler eksiksiz ve hatasızsa hesap oluşur ve başarı mesajı gösterilir. Eksik, hatalı veya
  kullanımda olan e-posta reddedilir. Diğer roller doktor hesabı oluşturamaz.
- **Bağımlılık:** —

### FR4 — Randevu iptali

- **Tanım:** Hasta kendi randevusunu, başlangıcından en az bir saat öncesine kadar iptal edebilir.
- **Gerekçe:** İptal edilen slotun başka hastalara sunulabilmesi gerekir.
- **Kabul ölçütü:** Başlangıca en az 60 dakika varsa iptal kabul edilir, daha az varsa reddedilir.
- **Bağımlılık:** —

### FR5 — İptal onayı

- **Tanım:** Sistem, randevuyu iptal etmeden önce hastadan onay alır.
- **Gerekçe:** Yanlışlıkla iptali önlemek.
- **Kabul ölçütü:** İptal düğmesine basıldığında onay mesajı gösterilir. Onaylanırsa randevu iptal edilir,
  onaylanmazsa randevu değişmez.
- **Bağımlılık:** FR4

### FR6 — Doktor çalışma takviminin tanımlanması (değişti)

- **Tanım:** Doktorun çalışma günleri, saatleri, öğle arası ve randevu süresi tanımlanabilir. Doktor bunları yalnızca
  kendisi için, sekreter tüm doktorlar için tanımlar.
- **Gerekçe:** Hastalara yalnızca doktorun çalışma programına uyan saatler sunulmalıdır.
- **Kabul ölçütü:**
  - Tanımlı çalışma saatlerinin dışında ve öğle arasında slot gösterilmez.
  - Randevu süresi 5–120 dakika arasındadır; bu aralığın dışındaki değer reddedilir.
  - Randevu süresinin değişmesi alınmış randevuları değiştirmez. Alınmış bir randevuyla kısmen çakışan yeni slotlar
    dolu görünür.
- **Bağımlılık:** FR1

### FR7 — Sekreter hesabının oluşturulması (değişti)

- **Tanım:** Sekreter hesabını süper yönetici oluşturur; sekreter bu hesapla giriş yapar.
- **Gerekçe:** FR3 ile aynıdır: sekreter tüm hastaların randevularını görür, bu yetki kişinin kendisine bırakılamaz.
- **Kabul ölçütü:** Bilgiler eksiksiz ve hatasızsa hesap oluşur ve başarı mesajı gösterilir. Eksik, hatalı veya
  kullanımda olan e-posta reddedilir. Diğer roller sekreter hesabı oluşturamaz.
- **Bağımlılık:** —

### FR8 — Sekreter yetkilendirmesi

- **Tanım:** Klinik yönetim işlemlerini yalnızca yetkili kullanıcılar yapabilir.
- **Gerekçe:** Yetkisiz erişim önlenmelidir.
- **Kabul ölçütü:** Sekreter randevu yönetimi işlemlerini yapabilir; yetkisi olmayan bir işlem engellenir.
- **Bağımlılık:** FR7

### FR9 — Bekleme listesindeki hastaya teklif

- **Tanım:** Bir randevu iptal edildiğinde, boşalan slot bekleme listesindeki sıradaki uygun hastaya teklif edilir.
- **Gerekçe:** Boşalan randevular değerlendirilmelidir.
- **Kabul ölçütü:** İptalden sonra teklif kuyruktaki ilk uygun hastaya gider. Hasta kabul ettiğinde slot hâlâ
  boşsa randevu oluşur.
- **Bağımlılık:** FR4, FR6

### FR10 — Eşzamanlı randevu çakışmasının önlenmesi

- **Tanım:** Aynı doktorun aynı slotuna aynı anda birden fazla istek gelirse yalnızca biri başarılı olur.
- **Gerekçe:** Randevu kayıtları tutarlı olmalıdır.
- **Kabul ölçütü:** Bir istek kabul edilir, diğerleri slotun artık boş olmadığı gerekçesiyle reddedilir.
- **Bağımlılık:** FR2, FR6

### FR11 — Bekleme listesine kayıt (değişti)

- **Tanım:** Kendisine uygun slot bulamayan hasta, seçtiği doktorun bekleme listesine girebilir. Tercih ettiği bir
  gün belirtebilir.
- **Gerekçe:** Boş slotlar olsa bile hiçbiri hastanın zamanına uymayabilir. Slotun uygun olup olmadığına sistem değil
  hasta karar verir.
- **Kabul ölçütü:** Hasta kuyruğun sonuna eklenir ve bilgilendirilir. Aynı doktor için ikinci bir açık kayıt
  reddedilir.
- **Bağımlılık:** FR1

### FR12 — Randevu tarih ve saatini değiştirme

- **Tanım:** Hasta mevcut randevusunu başka bir boş tarih ve saate taşıyabilir.
- **Gerekçe:** Hasta, randevusunu tamamen kaybetmeden programını değiştirebilmelidir.
- **Kabul ölçütü:** Yeni randevu oluşur ve eskisi iptal edilir. İşlem başarısız olursa eski randevu aynen kalır.
- **Bağımlılık:** FR1, FR2, FR10

### FR13 — Randevu detayı

- **Tanım:** Hasta, geçmiş ve iptal edilenler dâhil kendi randevularının ayrıntılarını görüntüleyebilir.
- **Gerekçe:** Hasta, randevusuna ilişkin bilgilere sonradan da ihtiyaç duyabilir.
- **Kabul ölçütü:** "Detay" düğmesine basıldığında randevu ayrıntıları gösterilir.
- **Bağımlılık:** FR2

### FR14 — Sekreterin doktor müsaitliğini yönetmesi

- **Tanım:** Sekreter, doktorların çalışma takvimini ve izinlerini görüntüler ve günceller.
- **Gerekçe:** Randevu planlamasını kolaylaştırmak.
- **Kabul ölçütü:** Sekreterin yaptığı değişiklikler slotlara yansır.
- **Bağımlılık:** FR6, FR8

### FR15 — Sekreterin bekleme kuyruğunu görüntülemesi

- **Tanım:** Sekreter, bekleyen hastaların kuyruğunu görüntüler.
- **Gerekçe:** Randevu süreçlerini daha etkin yönetmek.
- **Kabul ölçütü:** Kuyruk, 100 denemenin tamamında doğru ve eksiksiz görüntülenir.
- **Bağımlılık:** FR8, FR9, FR11

### FR16 — Günlük randevu raporu

- **Tanım:** Sekreter, seçtiği güne ait randevuları rapor olarak görüntüler.
- **Gerekçe:** Günlük randevu yoğunluğu takip edilmelidir.
- **Kabul ölçütü:** Seçilen günün randevuları saat, hasta, doktor ve durum bilgileriyle listelenir.
- **Bağımlılık:** FR2, FR6, FR8

### FR17 — Doktorun randevu listesi

- **Tanım:** Doktor, kendisine ait randevuları tarih ve saatleriyle görüntüler.
- **Gerekçe:** Doktorun günlük hasta takibini sağlamak.
- **Kabul ölçütü:** Doktor, kendi randevularının saat, hasta ve durum bilgilerini doğru görür.
- **Bağımlılık:** FR6, FR9

### FR18 — Doktorun çalışma takvimini güncellemesi (değişti)

- **Tanım:** Doktor, kendi çalışma satırlarını ekleyip silebilir ve randevu süresini değiştirebilir. İzinleri sekreter
  yönetir (FR14).
- **Gerekçe:** Takvimdeki değişiklikler randevu saatlerine yansımalıdır.
- **Kabul ölçütü:** Slotlar yeni takvime göre hesaplanır. Doktorun başka bir doktorun takvimini değiştirme isteği
  reddedilir.
- **Bağımlılık:** FR6, FR17

### FR19 — Hasta kaydı

- **Tanım:** Hasta; ad, e-posta ve parola bilgileriyle kendi hesabını oluşturur.
- **Gerekçe:** Hasta, randevularını kendi hesabından yönetmeli; başkaları bu bilgilere erişememelidir.
- **Kabul ölçütü:** Bilgiler eksiksiz ve hatasızsa hesap oluşur ve başarı mesajı gösterilir. Aynı e-postayla ikinci
  kayıt veya boş bırakılan zorunlu alan, nedeni belirtilerek reddedilir.
- **Bağımlılık:** —

## 4. Fonksiyonel olmayan gereksinimler

| | NFR1 — Rol tabanlı yetkilendirme | NFR2 — Parola saklama | NFR3 — HTTP durum kodları |
| --- | --- | --- | --- |
| **Tür** | Güvenlik | Güvenlik | Birlikte çalışabilirlik |
| **Özet** | Hasta, doktor ve sekreterin erişim sınırları ayrılır | Parolalar açık metin saklanmaz, güvenli bir algoritmayla özetlenir | Yanıtlar, işlemin sonucunu doğru yansıtan standart HTTP kodlarını kullanır |
| **Ölçek** | Engellenen yetkisiz erişim oranı | Özetlenmiş parola oranı | Doğru durum kodu oranı |
| **Ölçüm** | Yetki matrisi testleri | `users` tablosunun denetimi | API ve sayfa isteklerinin testleri |
| **Zorunlu** | %100 | Açık metin parola sayısı sıfır | En az %95 |
| **Planlanan** | Kontroller tüm rollere uygulanır | %100 bcrypt veya Argon2id | En az %99 |
| **İstenen** | İhlaller anında tespit edilip kaydedilir | Periyodik yeniden özetleme | %100 |

| | NFR4 — Giriş performansı | NFR5 — Parola geçerlilik süresi (değişti) |
| --- | --- | --- |
| **Tür** | Performans | Güvenlik |
| **Özet** | Giriş isteği, yönlendirme dâhil belirlenen sürede tamamlanır | Parola altı ay geçerlidir. Süresi dolan kullanıcı, yeni parola belirleyene kadar sisteme tam erişemez |
| **Ölçek** | Aynı anda 100 kullanıcının giriş denemesi | Parolası altı aydan eski hesaplardan erişimi kısıtlananların oranı |
| **Ölçüm** | Yük testi ve sunucu kayıtları | Zamanı ilerleten otomatik testler |
| **Zorunlu** | En fazla 3 sn, en az %90 başarı | %100: yalnızca parola değiştirme ekranı ve çıkış kullanılabilir |
| **Planlanan** | En fazla 2 sn, en az %95 başarı | Parola değiştirilince erişim hemen açılır; yeni parola eskisiyle aynı olamaz |
| **İstenen** | En fazla 1 sn, en az %99 başarı | Süre dolmadan önce kullanıcı uyarılır |

NFR5, süper yöneticiyi kapsamaz: veritabanında kaydı yoktur, parolası `.env` dosyasından değiştirilir.

## 5. Sürüm 1.0'dan farklar

| No | Eski hali (özet) | Yeni hali (özet) | Neden |
| --- | --- | --- | --- |
| FR3 | Doktor kendisi kayıt olur | Hesabı süper yönetici açar | Herkesin kendisini doktor yapabilmesi güvenlik açığıdır |
| FR6 | Doktor takvimini tanımlar | Doktor kendisi, sekreter herkes için tanımlar; süre sınırı ve süre değişikliğinin etkisi eklendi | FR14 ile tutarlılık; kabul ölçütü test edilebilir değildi |
| FR7 | Sekreter kendisi kayıt olur | Hesabı süper yönetici açar | FR3 ile aynı |
| FR11 | Uygun slot **bulunmayan** hasta kaydolur | Kendisine uygun slot **bulamayan** hasta kaydolur; doktor başına tek açık kayıt | Boş slot olması, hastaya uyduğu anlamına gelmez |
| FR18 | Doktor takvimini günceller | Yalnızca kendi takvimini; izinler sekreterde kalır | Yetki sınırı belirsizdi |
| NFR5 | Ölçütler giriş süresini ölçüyordu | Ölçütler parola süresini ölçer; süper yönetici kapsam dışı | Ölçütler NFR4'ten kopyalanmıştı, gereksinimi sınamıyordu |

Kaldırılan veya eklenen gereksinim yoktur.
