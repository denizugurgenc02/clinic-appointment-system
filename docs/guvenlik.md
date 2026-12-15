# Güvenlik Notları

Bu belge hangi güvenlik önleminin **nerede** olduğunu ve **hangi testin** sınadığını listeler. Her satır koddan
doğrulanmıştır. Sınırlar en altta açıkça yazılıdır.

## Önlemler

| Konu | Ne yapılıyor | Nerede | Test |
| --- | --- | --- | --- |
| SQL enjeksiyonu | Tüm sorgular hazırlıklı ifadedir; sahte hazırlama kapalıdır (`ATTR_EMULATE_PREPARES => false`) | `src/Core/Database/ConnectionFactory.php`, `src/Repository/Mysql/*` | `RepositoryContractTest` |
| Parola saklama | `password_hash` ile özetlenir, `password_verify` ile doğrulanır; düz parola saklanmaz | `AuthService` | `AuthServiceTest::testRegisterHashesPasswordAndLogsPatientIn` |
| Parola süresi (NFR5) | 6 ay sonra süre dolar; süresi dolan hesap yalnızca parola ekranını ve çıkışı kullanır. Denetim global middleware'dedir | `PasswordPolicy`, `EnforcePasswordExpiry` | `PasswordPolicyTest`, `AccessControlTest::testExpiredPasswordLimitsEveryRoleToThePasswordPageAndLogout` |
| Parola kuralı | En az 8 karakter, harf ve rakam; değiştirirken mevcut parola doğrulanır, yeni parola eskisiyle aynı olamaz | `PasswordPolicy::isStrong`, `AuthService::changePassword` | `AuthServiceTest::testInvalidPasswordChangesAreRejectedPerField` |
| Hesap sızıntısı | Giriş hatasında e-posta var mı yok mu ayırt edilmez; tek mesaj döner | `AuthService::attempt` | `AuthServiceTest::testLoginRejectsWrongPasswordWithGenericMessage` |
| Oturum sabitleme | Girişte ve parola değişiminde `session_regenerate_id`; `use_strict_mode = 1` | `Session::regenerate`, `docker/php.ini` | — (yapılandırma) |
| Oturum çerezi | `HttpOnly`, `SameSite=Lax`; HTTPS'te `Secure` | `src/Core/Session/Session.php` | — (yapılandırma) |
| CSRF | Durum değiştiren her istekte jeton doğrulanır (form alanı veya `X-CSRF-Token`) | `CsrfMiddleware` (global) | `CsrfMiddlewareTest`, `AccessControlTest::testPostWithoutCsrfTokenIsRejected` |
| Çıktı kaçışı | Tüm değişkenler `e()` (`htmlspecialchars`) ile yazılır | `views/**` | `AccessControlTest::testPatientOpensDetailsOfActiveAndCancelledAppointments` (`<b>` kaçışlanır) |
| Yetki: rol | Her rotada rol middleware'i; giriş yoksa `/login` veya 401 JSON | `src/Middleware/Require*` | `AccessControlTest::testEachRoleIsLimitedToItsOwnPanels` |
| Yetki: sahiplik | Hasta yalnızca kendi randevusunu görür/iptal eder; doktor yalnızca kendi takvimini değiştirir. Denetim serviste yapılır, controller'a bırakılmaz | `AppointmentService`, `ScheduleService` | `AppointmentServiceTest::testPatientCannotCancelSomeoneElsesAppointment`, `ScheduleServiceTest::testDoctorManagesOnlyOwnSchedule` |
| Numara tahmini | Başkasının randevusu ile olmayan randevu aynı 404 yanıtını verir | `AppointmentController::show` | `AccessControlTest::testDetailsOfSomeoneElsesAppointmentLookLikeAMissingPage` |
| Dosya yükleme | Boyut sınırı, içeriğe bakarak MIME (`finfo`), `getimagesize`, beyaz listeden uzantı, rastgele ad, `public/` dışında saklama, yetkili uçtan sunum (`nosniff`) | `ProfilePhotoService`, `ProfileController::photo` | `ProfilePhotoServiceTest` |
| Eşzamanlılık | Transaction + `SELECT ... FOR UPDATE` + UNIQUE `(doctor_id, active_starts_at)`; deadlock'ta en çok 3 deneme | `PdoTransactionManager`, `Database::lock` | `RaceConditionTest`, `ConcurrentBookingTest` |
| Hata sayfaları | Kullanıcıya ayrıntı gösterilmez (`display_errors = Off`); yığın izi `storage/logs/app.log` içindedir | `Application`, `docker/php.ini` | `RouterTest::testUnknownPathThrows404WithoutEchoingThePath` |
| Gizli bilgiler | Veritabanı ve yönetici parolası `.env` içindedir, depoya girmez | `.gitignore`, `.env.example` | — |

## Bilinen sınırlar

- **Giriş denemesi sınırı yok.** Yanlış parola denemesi sayısı kısıtlanmaz (kaba kuvvet engeli yok).
- **Güvenlik başlıkları sınırlı.** `Content-Security-Policy`, `X-Frame-Options` gibi başlıklar eklenmedi;
  `X-Content-Type-Options: nosniff` yalnızca fotoğraf yanıtında var.
- **Süper yönetici parolası `.env` dosyasındadır** ve uygulama içinden değiştirilemez. Varsayılan örnek değer
  (`asdf1234`) yalnızca demo içindir; gerçek kullanımda değiştirilmelidir.
- **Parola süresi eski hesapları da kapsar.** Parola tarihi yoksa oluşturulma tarihi esas alınır.
- **HTTPS bu projede kurulu değildir.** `Secure` çerezi yalnızca HTTPS arkasında devreye girer.
