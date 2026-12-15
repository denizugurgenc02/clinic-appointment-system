# Klinik Randevu Sistemi Tasarım Belgesi

> **Sürüm:** Aşama 3 revizyonu (15.12.2026). Veri katmanı PDO + MySQL 8'dir; test durumu `docs/izlenebilirlik.md`.
> Aşama 2 (JSON) ve Sunum 1 sürümleri git geçmişindedir (bkz. `docs/ai-gunlugu/004-10.11.2026.md`,
> `docs/ai-gunlugu/007-15.12.2026.md`).
>
> **Aşama 3 kapsamı:** Veriler MySQL 8'de tutulur (`database/migrations/*.sql`, örnek veri `bin/seed.php`). Aşama 2'nin
> JSON veri katmanı (`storage/data`, `JsonStore`, `FileLockTransactionManager`, `Json*Repository`) **silindi**; yerine
> `src/Repository/Mysql/` geldi. Geçişte servisler ve controller'lar değişmedi, yalnızca `config/services.php`
> bağlamaları değişti. Testler varsayılan olarak bellek içi sahte repository'lerle (`tests/Support/InMemory`)
> çalışır; `composer test:mysql` aynı testleri gerçek MySQL'de (`clinic_test`) çalıştırır.

## Sunum 1 anlatım dağılımı

| Bölüm | Anlatan |
| --- | --- |
| Proje, çekirdek problem, roller, mimari, 4. ER diyagramı, 7. Riskler, 8. Plan | Hatice |
| 2. Sınıf diyagramı, 5. Tasarım desenleri, 3. Sıralama diyagramı, 6. Arayüz | Efe |

## 0. Kapsam ve Roller

Sistemde **3 rol** ve bir **yerleşik süper yönetici** vardır:

| Rol | Yapabildikleri |
| --- | --- |
| **Hasta** (`patient`) | Kayıt olur; poliklinik → doktor seçip haftalık ızgaradan boş slot alır; **yalnızca kendi** randevularını görür, iptal eder, tarihini değiştirir; bekleme listesine girer, teklifi kabul/ret eder; profil fotoğrafı yükler. |
| **Doktor** (`doctor`) | Kendi günlük randevu listesini görür; geçmiş randevuyu `Completed` veya `NoShow` olarak işaretler. |
| **Sekreter** (`secretary`) | Tüm randevuları arar/filtreler, hasta adına randevu alır/iptal eder; doktorların çalışma takvimini ve izinlerini yönetir; bekleme listesini izler; günlük randevu raporunu görür. |
| **Süper Yönetici** (`super_admin`) | Yerleşik hesap (`admin`). Hiçbir rol veya sahiplik kısıtına tabi değildir: tüm panellere girer, her randevuyu iptal eder/değiştirir/sonuçlandırır. Ek olarak poliklinik ekler/günceller, doktor ve sekreter hesabı açar. |

**Yerleşik süper yönetici (değişiklik notu, 10.11.2026):** Veri kaynağında kaydı yoktur; `SuperAdminUserRepository`
Decorator'ı, hangi `UserRepositoryInterface` uygulaması kullanılırsa kullanılsın (MySQL, testlerde bellek içi) bu hesabı ekler
(ayrılmış `id = 0`). Kullanıcı adı ve şifre hash'i `config/app.php` → `super_admin` içindedir; koda düz şifre yazılmaz,
`SUPER_ADMIN_PASSWORD_HASH` ortam değişkeniyle değiştirilebilir. Yetki kontrolleri "rol uygun mu **veya**
`User::hasFullAccess()`" biçimindedir: rol middleware'i ve servislerdeki sahiplik kontrolleri tek noktadan atlanır.

**Kapsam dışı:** SMS, e-posta, ödeme, tıbbi kayıt, denetim kaydı (audit log), acil blok (blocked slots), poliklinik silme.
Bekleme listesi teklifi uygulama içinde (hasta panelinde) gösterilir.

---

## 1. Mimari

### 1.1 Katmanlar

Bağımlılık yönü **yukarıdan aşağıya** doğrudur; alt katman üst katmanı bilmez.

| Katman | Klasör | Sorumluluk | Yasak |
| --- | --- | --- | --- |
| **Router** | `public/index.php`, `src/Core/Router` | Tek giriş noktası; yol + yönteme göre controller'ı bulur, middleware'leri (CSRF, oturum, rol) çalıştırır | İş mantığı |
| **Controller** | `src/Controller` | Girdiyi alır ve biçimsel doğrular, servisi çağırır, görünümü seçer, `Response` döndürür (HTML, JSON veya yönlendirme) | İş kuralı, veri erişimi |
| **Service** | `src/Service` | Tüm iş kuralları: slot üretimi, çakışma önleme, bekleme listesi, yetki/sahiplik, rapor hesapları; transaction sınırı | SQL erişimi, `$_POST`, HTML |
| **Repository** | `src/Repository` | Veri erişimi. `Contract/` arayüzler, `Mysql/` PDO uygulaması, `BuiltIn/` yerleşik hesap (Decorator) | İş kuralı |
| **Model** | `src/Model` | Varlıklar (entity), enum'lar, olaylar (event), değer nesneleri (`Slot`) | Altyapıya bağımlılık |
| **View** | `views/` | Yalnızca gösterim; tüm çıktılar `e()` (`htmlspecialchars`) ile kaçışlanır | İş mantığı |
| **Core** | `src/Core` | Framework yerine kendi yazdığımız altyapı: Router, Request/Response, DI Container, View, Session, CSRF, Clock, EventDispatcher | Projeye özgü iş kuralı |

### 1.2 Katman Şeması

```
┌──────────────────────────────────────────────────────────────────┐
│  TARAYICI   views/*.php · Bootstrap 5 · public/assets/js (fetch) │
└───────────────┬──────────────────────────────────▲───────────────┘
                │ HTTP (form / fetch)               │ HTML | JSON | 302
┌───────────────▼──────────────────────────────────┴───────────────┐
│  public/index.php → Application → Router                         │
│  Global: Csrf → ShareCurrentUser → EnforcePasswordExpiry         │
│  Rota: Require* (rol)                                            │
├──────────────────────────────────────────────────────────────────┤
│  CONTROLLER  Home · Auth · Appointment · Api · Waitlist ·        │
│              DoctorPanel · DoctorSchedule · Secretary · Schedule │
│              Report · Profile · Admin · Health                   │
└───────────────┬──────────────────────────────────────────────────┘
                │ servis çağrısı
┌───────────────▼──────────────────────────────────────────────────┐
│  SERVICE  SlotGenerator (saf)   SlotService   AppointmentService │
│           WaitlistService   AuthService   ScheduleService        │
│           ReportService   ProfilePhotoService   PasswordPolicy   │
│                │ dispatch(AppointmentCancelled)                  │
│                ▼                                                 │
│           EventDispatcher ──► WaitlistListener ──► WaitlistService│
└───────────────┬──────────────────────────────────────────────────┘
                │ arayüz üzerinden (…RepositoryInterface, TransactionManagerInterface)
┌───────────────▼──────────────────────────────────────────────────┐
│  REPOSITORY  Contract/  ◄── Mysql/ (Pdo*)   BuiltIn/ (Decorator) │
└───────────────┬──────────────────────────────────────────────────┘
                │
┌───────────────▼──────────────────────────────────────────────────┐
│  VERİ   MySQL 8 (InnoDB; transaction + FOR UPDATE + UNIQUE)      │
│         Testlerde: tests/Support/InMemory (bellek içi)           │
└──────────────────────────────────────────────────────────────────┘
Yan bileşenler (her katman kullanabilir): Model (entity, enum, event), ClockInterface
```

### 1.3 Klasör Yapısı

```
clinic-appointment-system/
├── bin/
│   ├── migrate.php                  # Bekleyen migration'ları çalıştırır (--write-schema: schema.sql üretir)
│   ├── seed.php                     # Veritabanını sıfırdan kurar, örnek veriyi yükler
│   ├── load-login.sh                # NFR4: eşzamanlı giriş ölçümü
│   └── process-waitlist.php         # Süresi dolan teklifleri işler (demo / elle)
├── config/
│   ├── app.php                      # Saat dilimi, teklif süresi (30 dk), yollar, yükleme kuralları
│   ├── services.php                 # DI bağlamaları: PDO bağlantısı, arayüz → Pdo* (MySQL) uygulaması
│   ├── events.php                   # Observer kayıtları: olay → dinleyiciler
│   └── routes.php                   # URL → Controller::metot (+ middleware)
├── database/                        # migrations/*.sql (001-008) ve bunlardan üretilen schema.sql
├── docker/php.ini
├── docs/                            # tasarim.md, SRS, ai-gunlugu/, UI/, test raporu
├── public/                          # DocumentRoot (dışarıya açık TEK klasör)
│   ├── .htaccess · index.php
│   └── assets/{css,js}              # app.css, app.js, slots.js (AJAX ızgara)
├── src/                             # Namespace: App\
│   ├── Core/                        # Application, Container, Config, helpers.php
│   │   ├── Clock/                   # ClockInterface, SystemClock, FrozenClock
│   │   ├── Database/                # ConnectionFactory (PDO ayarları), Migrator
│   │   ├── Event/                   # EventDispatcher, EventListenerInterface
│   │   ├── Exception/               # HttpException, ContainerException
│   │   ├── Http/                    # Request, Response
│   │   ├── Middleware/              # MiddlewareInterface, CsrfMiddleware
│   │   ├── Router/                  # Router, Route
│   │   ├── Session/                 # Session (flash, eski girdi), Csrf
│   │   └── View/                    # View
│   ├── Controller/                  # *Controller.php
│   ├── Middleware/                  # ShareCurrentUser, EnforcePasswordExpiry, RoleMiddleware ve Require* türevleri
│   ├── Service/                     # *Service.php, SlotGenerator.php, Exception/
│   ├── Repository/
│   │   ├── Contract/                # *RepositoryInterface.php, TransactionManagerInterface.php
│   │   ├── BuiltIn/                 # SuperAdminUserRepository (Decorator)
│   │   └── Mysql/                   # Database, Row, UserRow, PdoTransactionManager, 8 Pdo*Repository
│   └── Model/                       # Entity, Enum, Event, Slot
├── storage/                         # Tarayıcıdan erişilemez, git'e girmez
│   ├── uploads/                     # Profil fotoğrafları (rastgele adlı)
│   └── logs/
├── tests/
│   ├── Unit/                        # Saf testler (Core, SlotGenerator, servisler; bellek içi repository)
│   ├── Integration/                 # MySQL: şema, repository sözleşmesi, PdoTransactionManager, yarış testleri (ayrı PHP süreçleri)
│   ├── Support/                     # AppTestCase, TestDatabase, InMemory/ sahte repository'ler, yarış işçileri
│   └── Fixtures/
├── views/{layouts,partials,errors,home,auth,patient,doctor,secretary}/
├── Dockerfile · docker-compose.yml · .env.example
├── composer.json · phpunit.xml · phpstan.neon
└── README.md
```

### 1.4 İstek Yaşam Döngüsü

1. Apache, var olmayan her yolu `.htaccess` ile `public/index.php`'ye yönlendirir.
2. `Application` kurulur: `config/app.php` → çekirdek servisler → `config/services.php` → `config/events.php` → `config/routes.php`.
3. Oturum başlatılır; önceki istekten kalan **flash mesajları**, **eski form girdisi** ve **CSRF jetonu** görünümlere paylaştırılır.
4. `Router` rotayı bulur (`/appointments/{id}/cancel` gibi parametreli yollar desteklenir); bulamazsa 404, yöntem yanlışsa 405.
5. Middleware zinciri: global `CsrfMiddleware` (GET dışı her istekte) → `ShareCurrentUser` → `EnforcePasswordExpiry` (NFR5, bkz. §1.9), ardından rotaya bağlı `Require*` rol middleware'i (`RequireAuthenticated`, `RequirePatient`, `RequireDoctor`, `RequireSecretary`, `RequirePatientOrSecretary`, `RequireSuperAdmin`).
6. Controller servisi çağırır ve `Response` döndürür. `HttpException` → hata sayfası veya JSON hata; beklenmeyen hata → `storage/logs/app.log` + 500 (ayrıntı yalnızca `APP_DEBUG=1`).

### 1.5 Örnek Akışlar

**Randevu alma**
1. Hasta poliklinik ve doktor seçer; `slots.js`, `GET /api/slots?doctor_id=3&week=2026-11-16` isteğini `fetch` ile atar.
2. `ApiController::slots()` → `SlotService::weekGrid()`; servis `ScheduleRepository`, `TimeOffRepository`, `AppointmentRepository`'den veriyi alır ve saf `SlotGenerator`'a verir. Sonuç **JSON** döner, JS ızgarayı çizer.
3. Hasta boş slotu seçer, isteğe bağlı not yazar → `POST /appointments` → `AppointmentService::book()`.
4. Servis `TransactionManager::run()` içinde: slot geçerli mi (takvimden üretilebiliyor mu, gelecekte mi), doktorun o saatte aktif randevusu var mı, hastanın aynı saatte başka randevusu var mı? Hepsi geçerse kaydeder. Dolu ise `SlotAlreadyTakenException` → "Seçtiğiniz saat az önce doldu" mesajı.

**İptal ve bekleme listesi**
1. `AppointmentService::cancel()` sahipliği ve durumu kontrol eder (yalnızca `Booked` ve gelecekteki randevu), durumu `Cancelled` yapar.
2. Transaction **tamamlandıktan sonra** `AppointmentCancelled` olayı yayınlanır.
3. `WaitlistListener` → `WaitlistService::offerFreedSlot()`: o doktor için uygun ilk `Waiting` kaydına (FIFO) 30 dakikalık teklif verir (`Offered`, `offered_starts_at`, `offer_expires_at`).
4. Teklif süresince slot **herkese açık kalır**. Hasta kabul ederse (`POST /waitlist/{id}/accept`) servis transaction içinde slotun hâlâ boş olduğunu kontrol eder:
   - Boşsa randevu oluşur, kayıt `Accepted` olur.
   - Başkası almışsa teklif düşer, kayıt sıradaki yerini kaybetmeden `Waiting`'e döner ve hastaya "slot dolmuş" denir.
5. Ret (`Declined`) veya süre dolumu (`Expired`) → aynı slot sıradaki uygun hastaya teklif edilir.
6. Süre dolumları cron gerektirmez: hasta/sekreter panelleri ve slot uçları açılırken `WaitlistService::expireStale(now)` çalışır. Demo için `bin/process-waitlist.php` aynı metodu çağırır.

**Tarih/saat değiştirme**
`AppointmentService::reschedule()` tek transaction içinde yeni slotu alır ve eskisini `Cancelled` yapar; commit sonrası eski slot için `AppointmentCancelled` yayınlanır, bekleme listesi tetiklenir.

**Doktorun durum güncellemesi**
`POST /doctor/appointments/{id}/status`: yalnızca kendi randevusu ve başlangıç saati geçmişse `Booked → Completed | NoShow`.

### 1.6 İş Kuralları

| No | Kural |
| --- | --- |
| K1 | Slot süresi doktora özgüdür (`doctors.slot_minutes`). |
| K2 | Bir gün birden fazla çalışma satırından oluşabilir (09:00–12:00, 13:00–17:00). **Öğle arası iki satır arasındaki boşluktur**; slot satır sınırını aşamaz (11:45'te başlayan 30 dk'lık slot üretilmez). |
| K3 | Aynı doktorun aynı gündeki çalışma satırları çakışamaz (kayıt sırasında doğrulanır). |
| K4 | `time_off` bir tarih-saat aralığıdır; tam gün izin veya gün içi istisna (ör. 14:00–16:00 toplantı) olabilir. Aralıkla **kesişen** slot üretilmez. |
| K5 | Geçmiş slotlar alınamaz; ızgarada gösterilmez veya pasif görünür. |
| K6 | Bir doktorun bir slotunda en fazla **bir aktif** (`Booked`) randevu olabilir. Transaction + `FOR UPDATE` (doktor satırı kilidi) ve `UNIQUE (doctor_id, active_starts_at)` ile garanti edilir (bkz. §1.8). |
| K7 | Bir hastanın aynı saatte çakışan iki aktif randevusu olamaz. |
| K8 | Hasta yalnızca kendi randevularını görür/değiştirir; doktor yalnızca kendi listesini görür. Sahiplik kontrolü **serviste** yapılır. |
| K9 | İptal yalnızca `Booked` ve başlangıcı gelecekte olan randevuda yapılabilir. **FR4:** hasta için başlangıçtan en az 60 dk önce (`cancellation_notice_minutes`); sekreter ve yönetici için bu süre yoktur. |
| K10 | Bir hastanın bir doktor için en fazla bir açık (`Waiting`/`Offered`) bekleme kaydı olabilir. |
| K11 | Teklif sırası: aynı doktor, `desired_date` boş veya slot tarihine eşit, `created_at` (eşitlikte `id`) en eski. Aynı slot için aynı anda tek teklif vardır. |
| K12 | Teklif süresi `config/app.php` → `waitlist_offer_minutes` (30). |

### 1.7 Tasarım Kararları ve Gerekçeleri

**Neden katmanlı ve katman bazlı klasör?** Hocanın zorunlu yapısı `Controller/Service/Repository/Model`'dir. Çekirdek problemler (slot, çakışma, kuyruk) saf iş mantığıdır ve serviste tek yerde durduğu için doğrudan birim testlerle kanıtlanır.

**Neden Repository arayüzü?** Servisler somut sınıfa değil arayüze bağımlıdır. Aşama 2'den Aşama 3'e geçerken (JSON → MySQL) servisler ve controller'lar değişmedi; yalnızca `config/services.php` bağlamaları ve repository uygulamaları yenilendi. Aynı arayüz testlerde bellek içi sahte uygulamayla da sağlanır.

**Neden `TransactionManagerInterface`?** "Kontrol et + kaydet" tek atomik iş kuralıdır, sınırı serviste olmalıdır. Servis yalnızca `$tx->run(fn () => ...)` çağırır:
- `PdoTransactionManager`: `beginTransaction/commit/rollBack`; iç içe `run()` çağrısı dıştaki işlemin parçasıdır (COMMIT/ROLLBACK kararını dıştaki verir). Deadlock'ta (MySQL hata 1213) iş en çok 3 deneme yapılır (ayrıntı §1.8).
- `InMemoryTransactionManager` (`tests/Support/InMemory`): varsayılan testlerde kullanılır; gerçek kilit davranışı `composer test:mysql` ile MySQL'de sınanır.
- Aşama 2'deki `FileLockTransactionManager` (`flock`) JSON katmanıyla birlikte silindi.

**Neden olaylar commit'ten sonra yayınlanır?** Dinleyici (bekleme listesi) kendi transaction'ını açar. İptal geri alınırsa (rollback) teklif gönderilmemelidir.

**Neden `SlotGenerator` saf sınıf?** Girdi: takvim satırları, izinler, dolu randevular, hafta, slot süresi, "şimdi". Çıktı: `Slot` listesi. Dosya/DB'ye dokunmadığı için deterministiktir; "izinde slot yok" ve "öğle arası atlanıyor" testleri milisaniyede çalışır.

**Neden `ClockInterface`?** "Şimdi" dışarıdan verilir. Testte `FrozenClock` ile zaman 31 dakika ileri alınıp teklifin düştüğü kanıtlanır.

**Neden AJAX'ta JSON?** Ortak şart "en az bir JSON döndüren uç nokta ve onu kullanan JavaScript" ister. Slot ızgarası `GET /api/slots` ile JSON olarak gelir, `slots.js` DOM'u oluşturur (değerler `textContent` ile basılır, XSS yok).

**Neden middleware?** CSRF ve rol kontrolü rota seviyesinde merkezi uygulanır; controller'larda dağınık `if` olmaz. Kaynak sahipliği (K8) ise iş kuralı olduğu için serviste kontrol edilir.

**Neden `public/` tek giriş?** Apache'nin DocumentRoot'u `public/`'tir; `src/`, `config/`, `storage/` (fotoğraflar, günlükler) dışarıdan erişilemez.

**Neden teklif süresince slot açık?** Ekip kararı: akış basit kalır, iptal edilen slot boşta beklemez. Bedeli: kabulde slotun hâlâ boş olduğu transaction içinde yeniden kontrol edilir (K6).

### 1.8 Eşzamanlılık ve Kilitleme (MySQL)

Kod: `src/Core/Database/ConnectionFactory.php`, `src/Repository/Mysql/Database.php`, `PdoTransactionManager.php`, `PdoAppointmentRepository.php`. Davranış `tests/Integration/RaceConditionTest.php` ve `PdoTransactionManagerTest.php` ile sınanır.

| Parça | Nasıl çalışır |
| --- | --- |
| **READ COMMITTED** | `ConnectionFactory` her bağlantıda `SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED` verir. Varsayılan REPEATABLE READ'de kilidi bekleyen işlem bekleme öncesi eski görüntüyü okumayı sürdürebilirdi; READ COMMITTED'de kilidi aldıktan sonra güncel veriyi görür. |
| **`Database::lock($alias)`** | Transaction **içindeyse** sorguya `FOR UPDATE OF <alias>` ekler, dışındaysa boş döner. `find()` türü okumalar bu sayede transaction içinde kilitli, yalnızca gösterim yapan sayfalarda kilitsizdir. JOIN'li sorguda yalnızca ilgili tablonun satırı kilitlenir. |
| **Doktor satırı kilidi** | `AppointmentService::book()` önce `doctors->find()` ile doktor satırını kilitler. Boş bir slotta kilitlenecek randevu satırı yoktur; doktor satırı o doktorun slotları için muteks görevi görür. İkinci istek birincinin `COMMIT`'ini bekler, sonra slotu dolu görür ve `SlotAlreadyTakenException` alır. |
| **Hasta satırı kilidi** | `patients->find()` hasta satırını kilitler; aynı hastanın iki doktordan aynı saate eşzamanlı randevu alması (K7) engellenir. |
| **Bekleme listesi kilitleri** | `find`, `waitingQueue` ve `expiredOffers` sorguları da `lock()` kullanır. Teklif kabulü `book()`'u aynı transaction içinde çağırdığı için doktor kilidini de alır. |
| **UNIQUE son savunma** | `UNIQUE KEY uq_appointments_active_slot (doctor_id, active_starts_at)`. INSERT'te MySQL hata kodu **1062** gelirse repository `SlotAlreadyTakenException` fırlatır; kilit bir yerde atlansa bile ikinci aktif randevu kaydedilemez. |
| **Deadlock** | `PdoTransactionManager`: iş MySQL hata **1213** ile (kurban işlem geri alındı, hiçbir şey kaydedilmedi) düşerse en çok **3 deneme** yapılır; başka hata ya da 3. başarısızlık olduğu gibi yukarı atılır. |

**Yarış testi bulguları** (`docs/ai-gunlugu/007-15.12.2026.md`, Etkileşim 3): `RaceConditionTest`, her biri `COMMIT`'ten önce 300 ms bekleyen ayrı PHP süreçleriyle 7 senaryo çalıştırır (10 hasta tek slot → 1 kabul, 9 ret; aynı hasta iki doktor; teklif kabulü ↔ doğrudan randevu; kabul ↔ süre dolumu; eşzamanlı süre kontrolü; sıradan çıkma ↔ teklif; çift tıklama). Kilitler tek tek kaldırılarak testlerin gerçekten kırıldığı denendi: doktor satırı kilidi kalkınca çift tıklama ve eşzamanlı istek testleri, hasta kilidi kalkınca "aynı hasta iki doktor", süresi dolan teklif kilidi kalkınca "kabul ↔ süre dolumu", bekleme kaydı kilidi kalkınca "sıradan çıkma ↔ teklif" kırıldı. Kuyruk kilidi kalkınca hiçbir test kırılmadı: `waitlist` güncellemesi yabancı anahtar denetimi nedeniyle doktor satırını da kilitliyor; kilit bu yan etkiye güvenmemek için korunuyor.

### 1.9 Aşama 3 ile eklenen özellikler

**Doktorun "Takvimim" ekranı (FR18).** `GET /doctor/schedule` → `DoctorScheduleController`. Doktor kendi çalışma satırlarını ekler/siler ve randevu süresini (`slot_minutes`) değiştirir (`POST /doctor/schedule/rows`, `/doctor/schedule/rows/{id}/delete`, `/doctor/schedule/slot-minutes`); izinleri yalnızca görür. Doktor kimliği formdan değil oturumdan alınır. Yetki `ScheduleService::assertCanManage()` içindedir: doktor yalnızca kendi `id`'sini, sekreter ve tam erişimli süper yönetici herhangi bir doktoru yönetebilir; aksi `AccessDeniedException`. Süper yönetici bu ekrana girerse kendi takvimi olmadığı için `/secretary/doctors`'a yönlendirilir.

**Randevu detayı (FR13).** `GET /appointments/{id}` → `AppointmentController::show()` (`RequirePatientOrSecretary`). `AppointmentService::detailsFor()` sahipliği serviste kontrol eder (K8). Başkasının randevusu ile var olmayan randevu **aynı 404** yanıtını verir; böylece id denenerek bilgi edinilemez.

**Parola süresi (NFR5).** `PasswordPolicy`: yeni parola en az 8 karakter, harf ve rakam içermeli; geçerlilik 6 ay (`users.password_changed_at`, yoksa `created_at` baz alınır), bitimine 14 gün kala uyarı. Süper yönetici kapsam dışıdır (`hasFullAccess()`; parolası `.env`'den değişir). `EnforcePasswordExpiry` **global** middleware'dir: süresi dolmuş kullanıcıyı `/profile/password` ve `/logout` dışındaki her rotadan o ekrana yönlendirir (JSON isteklerde 403); yeni eklenen bir sayfa kuralı atlayamaz. Uyarı aralığında kalan gün sayısı görünümlere `passwordDaysLeft` olarak paylaşılır. `GET/POST /profile/password` → `ProfileController::changePassword()` → `AuthService::changePassword()`: mevcut parola doğrulanır, kullanıcı satırı transaction içinde kilitli okunur (eşzamanlı iki değişiklik aynı eski parolayla geçemez), yeni `password_hash` ve `password_changed_at` yazılır, oturum kimliği yenilenir. Saat `ClockInterface`'ten alındığı için testler zamanı ilerleterek süreyi sınar.

---

## 2. Sınıf Diyagramı

Okunabilirlik için iki parçaya bölünmüştür.

**Şekil 2.1: Model (varlıklar, enum'lar, olay)**

```mermaid
classDiagram
    direction LR

    class UserRole {
        <<enumeration>>
        Patient
        Doctor
        Secretary
    }
    class AppointmentStatus {
        <<enumeration>>
        Booked
        Completed
        Cancelled
        NoShow
        +isActive() bool
        +label() string
    }
    class WaitlistStatus {
        <<enumeration>>
        Waiting
        Offered
        Accepted
        Declined
        Expired
        +isOpen() bool
    }

    class User {
        +int id
        +string name
        +string email
        +string passwordHash
        +UserRole role
        +?string photoPath
    }
    class Patient {
        +string phone
    }
    class Doctor {
        +int departmentId
        +string title
        +int slotMinutes
    }
    User <|-- Patient
    User <|-- Doctor

    class Department {
        +int id
        +string name
        +string description
    }
    class Schedule {
        +int id
        +int doctorId
        +int dayOfWeek
        +string startTime
        +string endTime
    }
    class TimeOff {
        +int id
        +int doctorId
        +DateTimeImmutable startsAt
        +DateTimeImmutable endsAt
        +string reason
        +overlaps(start, end) bool
    }
    class Appointment {
        +int id
        +int patientId
        +int doctorId
        +DateTimeImmutable startsAt
        +DateTimeImmutable endsAt
        +AppointmentStatus status
        +?string patientNote
        +cancel(now) void
    }
    class WaitlistEntry {
        +int id
        +int patientId
        +int doctorId
        +?DateTimeImmutable desiredDate
        +WaitlistStatus status
        +DateTimeImmutable createdAt
        +?DateTimeImmutable offeredStartsAt
        +?DateTimeImmutable offerExpiresAt
        +offer(start, expiresAt) void
        +isOfferExpired(now) bool
    }
    class Slot {
        <<value object>>
        +DateTimeImmutable start
        +DateTimeImmutable end
        +bool available
    }
    class AppointmentCancelled {
        <<event>>
        +int appointmentId
        +int doctorId
        +DateTimeImmutable startsAt
        +DateTimeImmutable endsAt
    }

    User --> UserRole
    Appointment --> AppointmentStatus
    WaitlistEntry --> WaitlistStatus
    Department "1" --> "0..*" Doctor : barındırır
    Doctor "1" *-- "1..*" Schedule : çalışma satırları
    Doctor "1" *-- "0..*" TimeOff : izinler
    Patient "1" --> "0..*" Appointment : alır
    Doctor "1" --> "0..*" Appointment : muayene eder
    Patient "1" --> "0..*" WaitlistEntry : sıraya girer
    Doctor "1" --> "0..*" WaitlistEntry : bekleyenler
```

**Şekil 2.2: Katmanlar, Repository ve Observer**

```mermaid
classDiagram
    direction TB

    class AppointmentController {
        +store(Request) Response
        +cancel(Request) Response
        +reschedule(Request) Response
    }
    class ApiController {
        +slots(Request) Response
    }
    class WaitlistController {
        +join(Request) Response
        +accept(Request) Response
        +decline(Request) Response
    }

    class SlotGenerator {
        +generate(schedules, timeOffs, booked, weekStart, slotMinutes, now) Slot[]
    }
    class SlotService {
        +weekGrid(doctor, anyDayOfWeek) array
        +isBookable(doctorId, start) bool
    }
    class AppointmentService {
        +book(patientId, doctorId, start, note) Appointment
        +cancel(appointmentId, actor) void
        +reschedule(appointmentId, newStart, actor) Appointment
        +markStatus(appointmentId, status, doctor) void
    }
    class WaitlistService {
        +join(patientId, doctorId, desiredDate) WaitlistEntry
        +offerFreedSlot(doctorId, start, end) void
        +accept(entryId, patientId) Appointment
        +decline(entryId, patientId) void
        +expireStale() int
    }

    class EventDispatcher {
        +listen(eventClass, listener) void
        +dispatch(event) void
    }
    class EventListenerInterface {
        <<interface>>
        +handle(object event) void
    }
    class WaitlistListener {
        +handle(object event) void
    }
    class ClockInterface {
        <<interface>>
        +now() DateTimeImmutable
    }
    class TransactionManagerInterface {
        <<interface>>
        +run(callable work) mixed
    }
    class PdoTransactionManager
    class AppointmentRepositoryInterface {
        <<interface>>
        +find(id) ?Appointment
        +findActiveForDoctorBetween(doctorId, from, to) Appointment[]
        +findActiveByDoctorAndStart(doctorId, start) ?Appointment
        +findForPatient(patientId) Appointment[]
        +search(AppointmentFilter) Appointment[]
        +save(Appointment) Appointment
    }
    class PdoAppointmentRepository
    class WaitlistRepositoryInterface {
        <<interface>>
        +find(id) ?WaitlistEntry
        +nextEligible(doctorId, date) ?WaitlistEntry
        +findExpiredOffers(now) WaitlistEntry[]
        +save(WaitlistEntry) WaitlistEntry
    }
    class PdoWaitlistRepository
    class ScheduleRepositoryInterface {
        <<interface>>
        +forDoctor(doctorId) Schedule[]
    }
    class TimeOffRepositoryInterface {
        <<interface>>
        +forDoctorBetween(doctorId, from, to) TimeOff[]
    }

    AppointmentController ..> AppointmentService
    ApiController ..> SlotService
    WaitlistController ..> WaitlistService

    SlotService --> SlotGenerator
    SlotService --> ScheduleRepositoryInterface
    SlotService --> TimeOffRepositoryInterface
    SlotService --> AppointmentRepositoryInterface
    AppointmentService --> SlotService
    AppointmentService --> AppointmentRepositoryInterface
    AppointmentService --> TransactionManagerInterface
    AppointmentService --> EventDispatcher : AppointmentCancelled
    AppointmentService --> ClockInterface
    WaitlistService --> WaitlistRepositoryInterface
    WaitlistService --> AppointmentRepositoryInterface
    WaitlistService --> TransactionManagerInterface
    WaitlistService --> ClockInterface

    EventDispatcher o--> EventListenerInterface : dinleyiciler
    WaitlistListener ..|> EventListenerInterface
    WaitlistListener --> WaitlistService

    PdoTransactionManager ..|> TransactionManagerInterface
    PdoAppointmentRepository ..|> AppointmentRepositoryInterface
    PdoWaitlistRepository ..|> WaitlistRepositoryInterface
```

Diyagramda yer kazanmak için gösterilmeyen sınıflar: `UserRepositoryInterface`, `DepartmentRepositoryInterface`, `DoctorRepositoryInterface`, `PatientRepositoryInterface`, `ScheduleRepositoryInterface`/`TimeOffRepositoryInterface` uygulamaları ve diğer `Pdo*Repository` sınıfları (toplam 8); `AuthService`, `ScheduleService`, `ReportService`, `ProfilePhotoService`, `PasswordPolicy`; `HomeController`, `AuthController`, `DoctorPanelController`, `DoctorScheduleController`, `SecretaryController`, `ScheduleController`, `ReportController`, `ProfileController`, `AdminController`. Testlerde her arayüzün `tests/Support/InMemory` altında bellek içi uygulaması vardır.

---

## 3. Sıralama Diyagramları

**Şekil 3.1: Slot listeleme (AJAX) ve randevu alma, eşzamanlı çakışma dalı**

```mermaid
sequenceDiagram
    autonumber
    actor H as Hasta (Tarayıcı)
    participant C as Controller
    participant SS as SlotService
    participant G as SlotGenerator
    participant AS as AppointmentService
    participant TX as TransactionManager
    participant R as Repository'ler

    H->>C: GET /api/slots?doctor_id=3&week=2026-11-16 (fetch)
    C->>SS: weekGrid(doktor, 2026-11-16)
    SS->>R: schedules, timeOffs, aktif randevular
    R-->>SS: veri
    SS->>G: generate(..., now)
    G-->>SS: Slot[]
    SS-->>C: Slot[]
    C-->>H: 200 JSON → JS ızgarayı çizer

    H->>C: POST /appointments (doctor_id, starts_at, note, _csrf)
    C->>AS: book(patientId, 3, start, note)
    AS->>TX: run(iş)
    activate TX
    Note over TX: BEGIN + doktor satırı FOR UPDATE<br/>(UNIQUE: son savunma, 1062)
    AS->>SS: isBookable(3, start)
    AS->>R: findActiveByDoctorAndStart(3, start)
    alt slot boş
        AS->>R: save(Appointment Booked)
        TX-->>AS: commit
        AS-->>C: Appointment
        C-->>H: 302 /appointments + "Randevunuz oluşturuldu"
    else slot dolu (eşzamanlı ikinci istek)
        TX-->>AS: rollback
        AS-->>C: SlotAlreadyTakenException
        C-->>H: 302 geri + "Seçtiğiniz saat az önce doldu"
    end
    deactivate TX
```

**Şekil 3.2: İptal → Observer → bekleme listesi teklifi → kabul**

```mermaid
sequenceDiagram
    autonumber
    actor A as Hasta A
    actor B as Hasta B (sırada ilk)
    participant AS as AppointmentService
    participant D as EventDispatcher
    participant L as WaitlistListener
    participant WS as WaitlistService
    participant R as Repository'ler

    A->>AS: cancel(appointmentId)
    AS->>R: status = Cancelled (transaction)
    AS->>D: dispatch(AppointmentCancelled) [commit sonrası]
    D->>L: handle(event)
    L->>WS: offerFreedSlot(doctorId, start, end)
    WS->>R: nextEligible(doctorId, date)
    R-->>WS: B'nin kaydı (FIFO)
    WS->>R: Offered, offer_expires_at = now + 30 dk

    B->>WS: accept(entryId) [30 dk içinde]
    WS->>WS: expireStale(now)
    alt teklif geçerli ve slot hâlâ boş
        WS->>R: Appointment(Booked) + kayıt Accepted (tek transaction)
        WS-->>B: "Randevunuz oluşturuldu"
    else slot bu arada başkası tarafından alındı
        WS->>R: kayıt tekrar Waiting
        WS-->>B: "Slot dolmuş, sıranız korunuyor"
    else süre dolmuş
        WS->>R: kayıt Expired
        WS->>WS: offerFreedSlot → sıradaki hasta
        WS-->>B: "Teklifin süresi doldu"
    end
```

---

## 4. ER Diyagramı

Veritabanı MySQL 8 / InnoDB'dir (`utf8mb4`, `utf8mb4_turkish_ci`; e-posta sütunu `utf8mb4_unicode_ci`). Tanımlar `database/migrations/001-008_*.sql` dosyalarındadır; `database/schema.sql` bunlardan `php bin/migrate.php --write-schema` ile üretilir. Bu bölüm o şemayı anlatır.

### 4.1 Sınıflardan tablolara

| Sınıf | Tablo | Açıklama |
| --- | --- | --- |
| User | `users` | Ortak hesap bilgileri; `role`: patient, doctor, secretary |
| Patient | `patients` | User'dan kalıtım; birincil anahtarı `users.id` |
| Doctor | `doctors` | User'dan kalıtım; birincil anahtarı `users.id` |
| (Sekreter) | — | Ek özniteliği yok; `users.role = 'secretary'` |
| Department | `departments` | Poliklinikler |
| Schedule | `schedules` | Doktorun haftalık çalışma satırları |
| TimeOff | `time_off` | İzin ve istisna aralıkları |
| Appointment | `appointments` | Randevular |
| WaitlistEntry | `waitlist` | Bekleme listesi ve teklif bilgisi |
| Slot | — | Kaydedilmez; `SlotGenerator` anlık hesaplar |

### 4.2 ER diyagramı (Chen gösterimi)

`ISA` ("is a"), Patient ve Doctor'un birer User olduğunu (kalıtım) gösterir.

**Şekil 4.1: Kullanıcılar, doktor ve çalışma planı**

```mermaid
flowchart TB
    USER[User]:::varlik
    PATIENT[Patient]:::varlik
    DOCTOR[Doctor]:::varlik
    DEPT[Department]:::varlik
    SCHED[Schedule]:::varlik
    TOFF[TimeOff]:::varlik

    ISA{ISA}:::iliski
    R_CAL{çalıştırır}:::iliski
    R_ICR{çalışır}:::iliski
    R_IZN{izin_alır}:::iliski

    USER --- ISA
    ISA --- PATIENT
    ISA --- DOCTOR
    DEPT ---|1| R_CAL ---|N| DOCTOR
    DOCTOR ---|1| R_ICR ---|N| SCHED
    DOCTOR ---|1| R_IZN ---|N| TOFF

    USER --- u1(["<u>id</u>"]):::oznitelik
    USER --- u2(["name"]):::oznitelik
    USER --- u3(["email"]):::oznitelik
    USER --- u4(["password_hash"]):::oznitelik
    USER --- u7(["password_changed_at"]):::oznitelik
    USER --- u5(["role"]):::oznitelik
    USER --- u6(["photo_path"]):::oznitelik
    PATIENT --- p1(["phone"]):::oznitelik
    DOCTOR --- d1(["title"]):::oznitelik
    DOCTOR --- d2(["slot_minutes"]):::oznitelik
    DEPT --- y1(["<u>id</u>"]):::oznitelik
    DEPT --- y2(["name"]):::oznitelik
    DEPT --- y3(["description"]):::oznitelik
    SCHED --- s1(["<u>id</u>"]):::oznitelik
    SCHED --- s2(["day_of_week"]):::oznitelik
    SCHED --- s3(["start_time"]):::oznitelik
    SCHED --- s4(["end_time"]):::oznitelik
    TOFF --- t1(["<u>id</u>"]):::oznitelik
    TOFF --- t2(["starts_at"]):::oznitelik
    TOFF --- t3(["ends_at"]):::oznitelik
    TOFF --- t4(["reason"]):::oznitelik

    classDef varlik fill:#dbeafe,stroke:#1d4ed8,stroke-width:2px,color:#111
    classDef iliski fill:#fef3c7,stroke:#b45309,stroke-width:2px,color:#111
    classDef oznitelik fill:#f1f5f9,stroke:#64748b,color:#111
```

**Şekil 4.2: Randevu ve bekleme listesi** (Patient ve Doctor öznitelikleri Şekil 4.1'de)

```mermaid
flowchart TB
    PATIENT[Patient]:::varlik
    DOCTOR[Doctor]:::varlik
    APPT[Appointment]:::varlik
    WAIT[WaitlistEntry]:::varlik

    R_RAN{randevu_alır}:::iliski
    R_MUA{muayene_eder}:::iliski
    R_SIR{sıraya_girer}:::iliski
    R_BEK{bekleyenler}:::iliski

    PATIENT ---|1| R_RAN ---|N| APPT
    APPT ---|N| R_MUA ---|1| DOCTOR
    PATIENT ---|1| R_SIR ---|N| WAIT
    WAIT ---|N| R_BEK ---|1| DOCTOR

    APPT --- a1(["<u>id</u>"]):::oznitelik
    APPT --- a2(["starts_at"]):::oznitelik
    APPT --- a3(["ends_at"]):::oznitelik
    APPT --- a4(["status"]):::oznitelik
    APPT --- a5(["patient_note"]):::oznitelik
    APPT --- a6(["created_at"]):::oznitelik
    WAIT --- w1(["<u>id</u>"]):::oznitelik
    WAIT --- w2(["desired_date"]):::oznitelik
    WAIT --- w3(["status"]):::oznitelik
    WAIT --- w4(["created_at"]):::oznitelik
    WAIT --- w5(["offered_starts_at"]):::oznitelik
    WAIT --- w6(["offered_ends_at"]):::oznitelik
    WAIT --- w7(["offer_expires_at"]):::oznitelik

    classDef varlik fill:#dbeafe,stroke:#1d4ed8,stroke-width:2px,color:#111
    classDef iliski fill:#fef3c7,stroke:#b45309,stroke-width:2px,color:#111
    classDef oznitelik fill:#f1f5f9,stroke:#64748b,color:#111
```

### 4.3 Tablolar, anahtarlar ve kısıtlar

| Tablo | Sütunlar | Anahtar / kısıt |
| --- | --- | --- |
| `users` | id, name, email, password_hash, password_changed_at, role, photo_path NULL, created_at | PK id · UNIQUE email · role ∈ {patient, doctor, secretary} |
| `patients` | user_id, phone | PK/FK user_id → users.id |
| `departments` | id, name, description | PK id · UNIQUE name |
| `doctors` | user_id, department_id, title, slot_minutes | PK/FK user_id → users.id · FK department_id → departments.id · slot_minutes > 0 |
| `schedules` | id, doctor_id, day_of_week, start_time, end_time | FK doctor_id · day_of_week 1–7 (ISO, 1 = Pazartesi) · end_time > start_time · aynı gün satırları çakışamaz (K3) |
| `time_off` | id, doctor_id, starts_at, ends_at, reason | FK doctor_id · ends_at > starts_at |
| `appointments` | id, patient_id, doctor_id, starts_at, ends_at, status, patient_note NULL, created_at, cancelled_at NULL, active_starts_at (üretilmiş) | FK patient_id, doctor_id · status ∈ {booked, completed, cancelled, no_show} · ends_at > starts_at (CHECK) · **UNIQUE (doctor_id, active_starts_at)** |
| `waitlist` | id, patient_id, doctor_id, desired_date NULL, status, created_at, offered_starts_at NULL, offered_ends_at NULL, offer_expires_at NULL | FK patient_id, doctor_id · status ∈ {waiting, offered, accepted, declined, expired} · INDEX (doctor_id, status, created_at) |

**Çift randevuyu veritabanında engellemek:** MySQL'de kısmi UNIQUE indeks yoktur. İptal edilen satırın slotu kilitlememesi için üretilmiş (generated) sütun kullanılır (`database/migrations/007_create_appointments.sql`):

```sql
active_starts_at DATETIME GENERATED ALWAYS AS (IF(status = 'booked', starts_at, NULL)) STORED,
UNIQUE KEY uq_appointments_active_slot (doctor_id, active_starts_at)
```

Yalnızca `booked` randevuda `active_starts_at` dolu, diğer durumlarda `NULL`'dır. MySQL UNIQUE'te birden fazla `NULL`'a izin verdiği için iptal/tamamlanmış randevular çakışmaz, ama aynı doktorun aynı başlangıç saatinde iki `booked` satırı olamaz. Ana savunma transaction + doktor satırı kilididir; bu kısıt son savunmadır (bkz. §1.8).

### 4.4 3NF kontrolü

| Kural | Bu tasarımda nasıl sağlandı? |
| --- | --- |
| 1NF | Her hücre tek değer. Çalışma saatleri tek metin değil, her aralık ayrı `schedules` satırı; izinler ayrı `time_off` satırları. |
| 2NF | Tüm tablolarda birincil anahtar tek sütun; kısmi bağımlılık oluşamaz. |
| 3NF | `appointments` içinde hasta/doktor adı veya poliklinik tutulmaz; doktorun polikliniği `doctors.department_id`, adı `users` üzerinden gelir. `appointments.ends_at` saklanır, çünkü `slot_minutes` sonradan değişebilir ve geçmiş randevunun süresi o anki değere bağlı olmamalıdır. Bu sütun başka bir anahtar olmayan sütundan türetilmiş değil, randevuya ait bir olgudur. |

### 4.5 Gerekçe

Hasta, doktor ve sekreterin ortak bilgileri (ad, e-posta, parola özeti, rol, fotoğraf) `users`'ta toplanır; hastaya ve doktora özel alanlar kendi tablolarında durur ve aynı `id` ile `users`'a bağlanır. Böylece sınıf diyagramındaki kalıtım tabloya birebir yansır ve giriş/yetki kontrolü tek tablodan yürür. Boş randevu saatleri tabloya yazılmaz; çalışma planından ve izinlerden anlık hesaplanır. Randevu ve bekleme kaydı, hasta ile doktor arasındaki N-M ilişkiyi kuran ara tablolardır.

---

## 5. Tasarım Desenleri

### 5.1 Repository

**Nerede:** `src/Repository/Contract/*RepositoryInterface`; uygulamalar `src/Repository/Mysql/Pdo*Repository` (üretim) ve `tests/Support/InMemory/InMemory*Repository` (testler).

**Nasıl:** Servisler yalnızca arayüzü bilir. Hangi uygulamanın verileceği `config/services.php`'de belirlenir:

```php
$repositories = [
    AppointmentRepositoryInterface::class => PdoAppointmentRepository::class,
    // ...
];
foreach ($repositories as $contract => $implementation) {
    $c->singleton($contract, fn (Container $c) => new $implementation($c->get(Database::class)));
}
```

**Neden:**
- Dönem planı veri katmanını JSON'dan MySQL'e değiştirmeyi şart koşuyordu; Repository sayesinde geçişte servisler ve controller'lar değişmedi.
- Testler gerçek veri katmanına bağlı kalmaz: varsayılan testler bellek içi sahte repository ile çalışır; `composer test:mysql` aynı testleri MySQL'de çalıştırır, böylece iki uygulama aynı davranışı sergilemek zorunda kalır (`RepositoryContractTest`).
- Kilit ve sorgu ayrıntıları (`FOR UPDATE`, JOIN) tek yerde toplanır, servisler okunaklı kalır.

### 5.2 Observer

**Nerede:** `src/Core/Event/EventDispatcher` (özne), `EventListenerInterface` (gözlemci), `src/Model/Event/AppointmentCancelled` (olay), `src/Service/WaitlistListener` (somut gözlemci), kayıtlar `config/events.php`.

**Nasıl:**

```php
// config/events.php
return [
    AppointmentCancelled::class => [WaitlistListener::class],
];

// AppointmentService::cancel()
$this->tx->run(fn () => /* durumu Cancelled yap */);
$this->events->dispatch(new AppointmentCancelled($id, $doctorId, $startsAt, $endsAt));
```

**Neden:**
- Proje isteri açıkça "iptal olayı bekleme listesini tetikler" der.
- `AppointmentService` bekleme listesini tanımaz; yalnızca "iptal oldu" der. Randevu değiştirme (reschedule) de aynı olayı yayınladığı için bekleme listesi ikinci kez kodlanmaz.
- Yeni bir tepki (ör. ileride rapor önbelleğini temizlemek) mevcut servisi değiştirmeden yeni dinleyiciyle eklenir (açık/kapalı ilkesi).

### 5.3 Destekleyici desenler

| Desen | Nerede | Neden |
| --- | --- | --- |
| **Front Controller** | `public/index.php` → `Application` | Tüm istekler tek noktadan geçer; güvenlik ve hata yönetimi merkezi |
| **Decorator** | `SuperAdminUserRepository` herhangi bir `UserRepositoryInterface`'i sarar | Yerleşik yönetici, `PdoUserRepository`'ye dokunmadan eklenir (open-closed) |
| **Chain of Responsibility** | `MiddlewareInterface` zinciri (CSRF → ShareCurrentUser → EnforcePasswordExpiry → Require*) | Her halka isteği ya durdurur ya `$next` ile iletir; yetki kontrolleri controller'dan ayrılır |
| **Dependency Injection** | `src/Core/Container` | Servisler bağımlılıklarını yapıcıdan alır; testte sahte nesne verilebilir |
| **Strategy** | `TransactionManagerInterface` (Pdo / InMemory), `ClockInterface` (System / Frozen) | Aynı servis kodu farklı ortamlarda farklı stratejiyle çalışır |

---

## 6. Arayüz

Taslak ekranlar `docs/UI/` altındadır (anasayfa, giriş, kayıt, randevu paneli, sekreter paneli). Tüm ekranlar 375 px genişlikte yatay kaydırmasız çalışır (Bootstrap 5 grid), hatalı form gönderiminde girilen değerler korunur, başarı/hata mesajları flash ile gösterilir.

| Ekran | Rol | Önemli öğeler |
| --- | --- | --- |
| Giriş / Kayıt | Herkes | CSRF, hatalı girişte e-posta korunur |
| Randevu al | Hasta | Poliklinik → doktor seçimi, **haftalık slot ızgarası (AJAX/JSON)**, hafta ileri/geri, not alanı, "Bekleme listesine gir" |
| Randevularım | Hasta | Aktif/geçmiş sekmeleri, iptal, tarih değiştirme, bekleyen teklif kartı (kalan süre, kabul/ret) |
| Randevu detayı | Hasta (kendi), Sekreter | Randevu bilgileri, iptal/değiştirme düğmeleri; başkasının randevusu 404 |
| Profil | Herkes | Profil fotoğrafı yükleme |
| Parola değiştir | Giriş yapmış kullanıcı | Mevcut + yeni parola; süresi dolan kullanıcı yalnızca bu ekrana girebilir (NFR5) |
| Doktor paneli | Doktor | Günlük liste (tarih seçici), Completed / NoShow işaretleme |
| Takvimim | Doktor | Çalışma satırları ekle/sil, randevu süresi, izinleri görme (`/doctor/schedule`) |
| Sekreter paneli | Sekreter | Randevu arama (hasta adı/e-posta) + filtre (poliklinik, doktor, durum, tarih), hasta adına randevu, takvim ve izin yönetimi, bekleme listesi görünümü |
| Günlük rapor | Sekreter | Seçilen gün için randevu listesi (JOIN), durum bazında toplamlar, iptal oranı, doluluk oranı |

**Uç noktalar** (tam liste: `config/routes.php`)

| Yöntem | Yol | Rol (middleware) |
| --- | --- | --- |
| GET/POST | `/login`, `/register`; POST `/logout` | Herkes |
| GET | `/api/doctors?department_id=` → JSON | Hasta, Sekreter |
| GET | `/api/slots?doctor_id=&week=` → JSON | Hasta, Sekreter |
| GET | `/appointments`, `/appointments/book`; POST `/appointments` | Hasta |
| GET | `/appointments/{id}` (detay) | Hasta (kendi), Sekreter |
| GET/POST | `/appointments/{id}/reschedule`; POST `/appointments/{id}/cancel` | Hasta (kendi), Sekreter |
| POST | `/waitlist`, `/waitlist/{id}/accept`, `/waitlist/{id}/decline`, `/waitlist/{id}/leave` | Hasta |
| GET | `/doctor?date=`; POST `/doctor/appointments/{id}/status` | Doktor |
| GET | `/doctor/schedule`; POST `/doctor/schedule/rows`, `/doctor/schedule/rows/{id}/delete`, `/doctor/schedule/slot-minutes` | Doktor |
| GET | `/secretary` (arama + filtre), `/secretary/appointments/new`, `/secretary/waitlist`; POST `/secretary/appointments` | Sekreter |
| GET | `/secretary/doctors`, `/secretary/doctors/{id}` | Sekreter |
| POST | `/secretary/doctors/{id}/schedules`, `/secretary/schedules/{id}/delete`, `/secretary/doctors/{id}/time-off`, `/secretary/time-off/{id}/delete` | Sekreter |
| GET | `/reports/daily?date=&department_id=` | Sekreter |
| GET | `/profile`, `/profile/password`, `/users/{id}/photo`; POST `/profile/photo`, `/profile/password` | Giriş yapmış kullanıcı |
| GET | `/admin`, `/api/departments` → JSON | Süper yönetici |
| POST | `/admin/departments`, `/admin/departments/{id}`, `/admin/doctors`, `/admin/secretaries` (form **veya** JSON: başarı 201, hata 422 + alan hataları) | Süper yönetici |

Süper yönetici yukarıdaki **tüm** rotalara da erişir.

GET dışındaki tüm isteklerde CSRF jetonu zorunludur (formlarda `_csrf`, AJAX'ta `X-CSRF-Token`); geçersizse 403.

**Güvenli dosya yükleme (profil fotoğrafı):** `UPLOAD_ERR_OK` kontrolü → boyut ≤ 2 MB → `finfo` ile gerçek MIME türü (jpeg/png/webp beyaz listesi) → `getimagesize` ile görüntü doğrulaması → `bin2hex(random_bytes(16))` + uzantı ile rastgele ad → `storage/uploads/` (public dışı) → `GET /users/{id}/photo` ile doğru `Content-Type` ve `X-Content-Type-Options: nosniff` başlığıyla sunulur.

---

## 7. Riskler

| Risk | Olasılık | Etki | Önlem |
| --- | --- | --- | --- |
| Aynı doktora aynı slotta birden fazla randevu | Orta | Yüksek | READ COMMITTED + transaction + doktor satırı `FOR UPDATE` + `UNIQUE (doctor_id, active_starts_at)` (hata 1062 → `SlotAlreadyTakenException`); deadlock'ta en çok 3 deneme; ayrı PHP süreçleriyle `RaceConditionTest` (MySQL'de) |
| İzin, istisna veya öğle arasının takvime yanlış yansıması | Orta | Yüksek | Saf `SlotGenerator` için tam gün izin, gün içi istisna, öğle boşluğu, satır sınırı senaryolarını kapsayan birim testleri |
| Bekleme listesinde teklifin yanlış hastaya gitmesi | Orta | Yüksek | FIFO kuralı (K11) açıkça tanımlı; sıra ve eşitlik durumları test edilir |
| Teklif süresinin dolmasına rağmen sıradakine geçilmemesi | Orta | Yüksek | `ClockInterface` + `FrozenClock` ile 30 dk sınırı testi; süre dolumu istek anında ve CLI betiğiyle işlenir |
| Teklif kabul edilirken slotun başkası tarafından alınmış olması | Orta | Orta | Kabul işlemi transaction içinde slotu yeniden kontrol eder; hasta sırasını kaybetmez |
| Hastanın başka hastanın randevusuna erişmesi | Düşük | Yüksek | Rol middleware'i + servis katmanında sahiplik kontrolü (K8); erişim testleri |
| İptal/değişiklikte veri tutarsızlığı | Orta | Yüksek | Tek transaction; olaylar commit sonrası yayınlanır |
| Deadlock veya bağlantı hatasıyla işlemin yarım kalması | Düşük | Yüksek | Hata olursa `ROLLBACK`; deadlock (1213) tüm işlemi geri aldığından iş baştan çalıştırılır (en çok 3 deneme); olaylar commit sonrası yayınlanır |
| Süresi dolmuş parolayla sisteme erişim | Düşük | Orta | Global `EnforcePasswordExpiry` middleware'i (6 ay, yalnızca `/profile/password` ve `/logout` açık); `PasswordPolicy` testleri |
| Kapsamın genişlemesi | Yüksek | Orta | Admin, audit log, acil blok kapsamdan çıkarıldı; yeni istekler önce bu belgeye işlenir |

---

## 8. Plan

- Proje panosu (backlog): https://github.com/users/denizugurgenc02/projects/2
- Sunum 1: 15.10.2026 (tamamlandı). Sunum 2 ve Sunum 3 tarihleri: **netleştirilecek**.

| Faz | İçerik | Durum |
| --- | --- | --- |
| 0 | Tasarım belgesinin netleştirilmesi (bu belge) | ✅ |
| 1 | Altyapı: Apache Docker, Router (parametreli yol, middleware), DI Container, Request/Response, Session/Flash/CSRF, View, Clock, EventDispatcher, PHPUnit/PHPStan | ✅ |
| 2 | Model: varlıklar, enum'lar, `AppointmentCancelled` | ✅ |
| 3 | `SlotGenerator` (önce test): izin, öğle boşluğu, satır sınırı, geçmiş, dolu | ✅ |
| 4 | Repository arayüzleri + JSON uygulamaları, `FileLockTransactionManager`, `bin/seed.php` (5 poliklinik, 7 doktor); Aşama 3'te JSON katmanı silindi | ✅ |
| 5 | `AppointmentService` (alma/iptal/değiştirme), Observer, `WaitlistService`; eşzamanlılık testi | ✅ |
| 6 | Kayıt/giriş/çıkış, rol middleware'leri, profil fotoğrafı yükleme | ✅ |
| 7 | Ekranlar: hasta, doktor, sekreter, günlük rapor | ✅ |
| 8 | Kalite: PHPStan seviye 8 hatasız, izlenebilirlik tablosu (`docs/izlenebilirlik.md`) → **Sunum 2** | ✅ |
| 9 | Süper yönetici (yerleşik, kısıtsız) + poliklinik/doktor/sekreter oluşturma (form + JSON POST) | ✅ |
| Aşama 3 | MySQL migration (`database/migrations`) + seed (`bin/seed.php`), `Pdo*Repository`, `PdoTransactionManager`, yarış testleri (`RaceConditionTest`), Takvimim, randevu detayı, parola süresi (NFR5) → **Final** | 🔄 Kod hazır; NFR4 eşiği tutmuyor, belgeler ve temiz kurulum denemesi sürüyor |
