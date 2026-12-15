# Gereksinim – Test İzlenebilirlik Tablosu

> **Durum (15.12.2026, Aşama 3 — MySQL veri katmanı):** 150 test / 522 doğrulama, **hem bellek içi hem MySQL'de başarılı**.
> PHPStan seviye 8: **hata yok**. PHP_CodeSniffer PSR-12: **0 hata** (yalnızca satır uzunluğu uyarıları).
>
> ```bash
> docker compose exec app composer test           # tüm testler (servis testleri bellek içi)
> docker compose exec app composer test:mysql     # aynı testler MySQL'de (clinic_test)
> docker compose exec app composer analyse        # PHPStan seviye 8
> docker compose exec app composer lint           # PSR-12 (phpcs)
> docker compose exec app composer check          # lint + test + analyse
> ```

Gereksinim numaraları [`srs.md`](srs.md) (sürüm 2.0) belgesinden alınmıştır. İş kuralı numaraları
(K1–K12) `docs/tasarim.md` §1.6'dadır.

## Test altyapısı (tekrarlanabilirlik)

| Konu | Nasıl sağlandı |
| --- | --- |
| Zaman | Servisler "şimdi"yi `ClockInterface`'ten alır; testlerde `FrozenClock` (16.11.2026 Pzt 08:00) elle ilerletilir. Gerçek saate bağlı test yoktur. |
| Veri | Servis testleri varsayılan olarak **bellek içi sahte repository**'lerle çalışır (`tests/Support/InMemory`), veritabanına dokunmaz. `composer test:mysql` (`TEST_STORAGE=mysql`) aynı testleri gerçek MySQL'de (`clinic_test` veritabanı) çalıştırır. |
| Sahte repository'nin doğruluğu | `RepositoryContractTest` aynı senaryoları hem MySQL hem bellek içi uygulamada çalıştırır (6 senaryo, 2 uygulama). |
| Eşzamanlılık | `ConcurrentBookingTest` (2 test) ve `RaceConditionTest` (7 test) **ayrı PHP süreçleriyle gerçek MySQL**'de çalışır; süreçlerin aynı veriyi ve aynı satır kilitlerini görmesi gerekir. |
| Rastgelelik | Seed sabit tohumla (`mt_srand(2026)`) üretilir; testlerde rastgelelik yoktur (yalnızca dosya adı üretimi, sonucu kurala göre doğrulanır). |

## 1. Fonksiyonel gereksinimler (SRS §3)

| FR | Gereksinim (özet) | Durum | Testler |
| --- | --- | --- | --- |
| FR1 | Poliklinik / doktor / tarihe göre randevu arama ve filtreleme | ✅ | `AccessControlTest::testSlotApiReturnsJsonGridForPatient` (haftalık ızgara), `RepositoryContractTest::testSearchJoinsNamesAndAppliesFilters`, `SlotGeneratorTest::testDaysWithoutScheduleProduceNoSlots` |
| FR2 | Uygun saate randevu alma; dolu ise oluşturmama | ✅ | `AppointmentServiceTest::testPatientCanBookAnAvailableSlot`, `testSameSlotCannotBeBookedTwice`, `testCannotBookDuringLunchBreakOrOutsideSchedule`, `testCannotBookPastSlot` |
| FR3 | Doktor hesabını süper yöneticinin açması | ✅ | Herkesin kendini "doktor" olarak kaydedebilmesi güvenlik açığı olduğu için doktor hesabını **süper yönetici** açar. `SuperAdminTest::testAdminCreatesDoctorThatCanBeBookedAfterScheduleIsAdded`, `testStaffAccountValidation`. |
| FR4 | Hasta randevusunu başlangıçtan **en az 1 saat önce** iptal edebilir | ✅ | `AppointmentServiceTest::testPatientMustCancelAtLeastOneHourBeforeStart` (**sınır: 60 dk kabul, 59 dk red**), `testPatientCannotRescheduleWithinOneHourButSecretaryCanCancel`, `testCancelFreesTheSlotAndSecretaryCanCancel` |
| FR5 | İptal öncesi onay | ✅ (arayüz) | İptal formlarında `confirm()` onayı; onay verilmezse istek gönderilmez. Tarayıcı davranışı olduğu için PHPUnit testi yok, elle doğrulandı. |
| FR6 | Doktor çalışma günleri, saatleri, öğle arası, randevu süresi | ✅ | Doktor kendi takvimini (FR18), sekreter tüm takvimleri düzenler. Slot kuralları: `SlotGeneratorTest` (7 test). Takvim ve süre: `ScheduleServiceTest::testOverlappingRowOnTheSameDayIsRejected`, `testInvalidTimesAreReportedPerField`, `testSlotLengthLimits` (**sınır: 5 ve 120 kabul, 4 ve 121 red**), `testChangingSlotLengthKeepsAppointmentsAndBlocksPartlyOverlappingSlots` |
| FR7 | Sekreter hesabını süper yöneticinin açması | ✅ | FR3 ile aynı gerekçe: sekreter hesabını süper yönetici açar. `SuperAdminTest::testStaffAccountValidation`, `testAdminUsernameIsReservedInTheDecoratedRepository`. |
| FR8 | Sekreter yetkilendirme ve erişim kontrolü | ✅ | `AccessControlTest::testEachRoleIsLimitedToItsOwnPanels`, `testGuestIsRedirectedToLoginAndApiReturns401`, `SuperAdminTest::testOtherRolesCannotUseAdminEndpoints` |
| FR9 | İptalde bekleme listesindeki sıradaki hastaya teklif; kabulde slot hâlâ boşsa randevu | ✅ | `WaitlistServiceTest::testCancellationOffersTheSlotToFirstPatientInQueue`, `testAcceptingOfferCreatesAppointment`, `testAcceptWhenSlotWasTakenMeanwhileKeepsPatientInQueue`, `testDeclinedOfferMovesToNextPatient`, `testExpiredOfferMovesToNextPatientAfter30Minutes` (**sınır: 29. dk geçerli, 31. dk düşer**), `testOfferRespectsDesiredDate`, `testNoOfferWhenQueueIsEmpty` |
| FR10 | Eşzamanlı isteklerden yalnızca biri başarılı | ✅ | `ConcurrentBookingTest::testOnlyOneOfTwoSimultaneousRequestsIsAccepted` (iki ayrı PHP süreci), `testWithoutLockingTheUniqueConstraintStillRejectsTheSecondRequest` (kontrol: kilitsiz ikinciyi UNIQUE kısıt durdurur), `RaceConditionTest::testTenSimultaneousRequestsForOneSlotProduceOneAppointment`, `testPatientCannotBookTwoDoctorsAtTheSameTime`, `AppointmentServiceTest::testSameSlotCannotBeBookedTwice` |
| FR11 | Bekleme listesine kayıt | ✅ | `WaitlistServiceTest::testPatientCannotJoinSameDoctorsQueueTwice`, `RepositoryContractTest::testWaitlistQueueIsFifoWithIdAsTieBreaker` |
| FR12 | Randevu tarih/saatini değiştirme (tutarlı güncelleme) | ✅ | `AppointmentServiceTest::testRescheduleBooksNewSlotAndCancelsOldOne`, `testFailedRescheduleKeepsOriginalAppointment`, `PdoTransactionManagerTest::testFailureRollsBackEverythingIncludingNestedWork` |
| FR13 | "Detay" düğmesiyle randevu ayrıntıları | ✅ | Detay sayfası (`/appointments/{id}`), geçmiş ve iptal edilen randevular dâhil. `AccessControlTest::testPatientOpensDetailsOfActiveAndCancelledAppointments`, `testDetailsOfSomeoneElsesAppointmentLookLikeAMissingPage`, `testPatientSeesOnlyOwnAppointments` |
| FR14 | Sekreterin doktor takvim/müsaitlik yönetimi | ✅ | `ScheduleServiceTest`, `SlotGeneratorTest::testNoSlotsOnAFullDayTimeOff`, `testPartialDayExceptionRemovesOnlyOverlappingSlots` |
| FR15 | Sekreterin bekleme kuyruğunu görüntülemesi | ✅ | `AccessControlTest::testEachRoleIsLimitedToItsOwnPanels` (`/secretary/waitlist`), `RepositoryContractTest::testWaitlistQueueIsFifoWithIdAsTieBreaker` (sıra numaraları) |
| FR16 | Günlük randevu raporu | ✅ | `ReportServiceTest::testDailyReportCountsStatusesAndRates` |
| FR17 | Doktorun kendi randevu listesi | ✅ | `AccessControlTest::testEachRoleIsLimitedToItsOwnPanels` (`/doctor`), `AppointmentServiceTest::testDoctorCanMarkOutcomeOnlyAfterAppointmentStarts`, `testDoctorCannotMarkAnotherDoctorsAppointment` |
| FR18 | Doktorun çalışma takvimini güncellemesi | ✅ | "Takvimim" ekranı (`/doctor/schedule`). `ScheduleServiceTest::testSlotsFollowTheDoctorsOwnScheduleChanges`, `testDoctorManagesOnlyOwnSchedule`, `testSecretaryManagesEveryDoctorButPatientManagesNone`, `AccessControlTest::testDoctorEditsOwnScheduleOverHttpButNotAnothers` |
| FR19 | Hasta kaydı; aynı e-posta ve eksik alan reddi | ✅ | `AuthServiceTest::testRegisterHashesPasswordAndLogsPatientIn`, `testInvalidRegistrationReportsEachField`, `testEmailMustBeUnique` |

## 2. Fonksiyonel olmayan gereksinimler (SRS §4)

| NFR | Gereksinim | Durum | Testler / kanıt |
| --- | --- | --- | --- |
| NFR1 | Rol tabanlı yetkilendirme, yetkisiz erişim %100 engellenir | ✅ | `AccessControlTest` (6 test: 11 rol/sayfa kombinasyonu, URL'deki id ile başkasının randevusu, CSRF), `SuperAdminTest::testOtherRolesCannotUseAdminEndpoints`, `AppointmentServiceTest::testPatientCannotCancelSomeoneElsesAppointment` |
| NFR2 | Parolalar açık metin saklanmaz (bcrypt/Argon2id) | ✅ | `AuthServiceTest::testRegisterHashesPasswordAndLogsPatientIn` (`password_hash` / `password_verify`); süper yönetici şifresi de koda yalnızca hash olarak yazılır |
| NFR3 | Doğru HTTP durum kodları | ✅ | `RouterTest::testUnknownPathThrows404WithoutEchoingThePath` (404), `testWrongMethodThrows405WithAllowHeader` (405), `AccessControlTest` (302/401/403), `SuperAdminTest::testAdminCreatesDepartmentViaJsonAndDuplicateIsRejected` (201/422) |
| NFR4 | 100 eşzamanlı girişte ≤ 3 sn | ⚠️ Ölçüldü, eşik tutmadı | `bin/load-login.sh` (100 eşzamanlı giriş, yönlendirme dâhil), geliştirme bilgisayarında Docker üzerinde, 5 tur: **başarı %100**; 3 sn içinde biten oran **%75–86** (hedef en az %90); ortalama 2,4–2,5 sn, en yavaş 3,3–4,6 sn. Aynı yükte girişsiz sayfalar 0,1–0,2 sn'de döndüğü için gecikmenin giriş sayfasına özgü olduğu görülüyor; nedeni (parola özeti hesabı, Apache işçi sayısı, istemci yükü) araştırılmadı. Ölçüm bu makineye ve tek istemciye bağlıdır. |
| NFR5 | Parola 6 ayda bir süresi dolar | ✅ | Süre dolunca yalnızca parola ekranı ve çıkış açılır; süre dolmadan 14 gün önce uyarı verilir; süper yönetici kapsam dışı (`.env`). `PasswordPolicyTest::testPasswordExpiresExactlySixMonthsAfterItWasSet` (**sınır: 1 sn kala geçerli, 6. ayın dolduğu an süresi bitmiş**), `testCreationDateIsUsedWhenPasswordWasNeverChanged`, `testSuperAdminAndAccountsWithoutDatesNeverExpire`, `testWarningStartsTwoWeeksBeforeExpiry`, `AuthServiceTest::testChangingThePasswordRestartsTheSixMonthPeriod`, `testInvalidPasswordChangesAreRejectedPerField`, `AccessControlTest::testExpiredPasswordLimitsEveryRoleToThePasswordPageAndLogout`, `testExpiredPasswordBlocksStateChangingRequestsToo`, `testChangingTheExpiredPasswordOverHttpRestoresAccess`, `testWarningShowsOnlyInTheLastTwoWeeks`, `testSuperAdminPasswordNeverExpires` |

## 3. Çekirdek problem — sunumda kanıtlanacaklar

| Kanıt | Test | Sınır / ayrıntı |
| --- | --- | --- |
| İzin gününde slot üretilmemesi | `SlotGeneratorTest::testNoSlotsOnAFullDayTimeOff`, `testPartialDayExceptionRemovesOnlyOverlappingSlots`, `AppointmentServiceTest::testCannotBookOnDoctorsDayOff` | 14:00–15:30 istisnası: 13:30 var, 14:00 ve 15:00 yok, 15:30 var |
| Öğle arasının atlanması | `SlotGeneratorTest::testLunchBreakIsSkipped`, `testSlotNeverCrossesTheEndOfAWorkingBlock` | 40 dk slot: 11:00 son slot, 11:40 (12:20'ye taşar) üretilmez |
| İptalde sıradaki hastaya teklif | `WaitlistServiceTest` (8 test) | 30 dk teklif: 29. dk geçerli, 31. dk düşer ve sıradakine geçer |
| İki eşzamanlı istekten yalnızca birinin kabulü | `ConcurrentBookingTest` (2 test), `RaceConditionTest` (7 test) | Kayıt 300 ms geciktirilir; kilitli: `BOOKED`+`TAKEN`, kilitsiz: `BOOKED`+`TAKEN-UNIQUE` (ikincisini slot kontrolü değil UNIQUE kısıt durdurur) |

## 4. İş kuralları (docs/tasarim.md §1.6)

| Kural | Testler |
| --- | --- |
| K1 slot süresi doktora özgü | `AppointmentServiceTest::testPatientCanBookAnAvailableSlot`, `SuperAdminTest::testAdminCreatesDoctorThatCanBeBookedAfterScheduleIsAdded` (20 dk) |
| K2 öğle arası / satır sınırı | `SlotGeneratorTest::testLunchBreakIsSkipped`, `testSlotNeverCrossesTheEndOfAWorkingBlock`, `testSlotsAreSortedChronologicallyEvenIfScheduleRowsAreNot` |
| K3 takvim satırları çakışamaz | `ScheduleServiceTest::testOverlappingRowOnTheSameDayIsRejected` |
| K4 izin / istisna | `SlotGeneratorTest::testNoSlotsOnAFullDayTimeOff`, `testPartialDayExceptionRemovesOnlyOverlappingSlots`, `ScheduleServiceTest::testAddingTimeOffReportsConflictingAppointments` |
| K5 geçmiş slot alınamaz | `SlotGeneratorTest::testBookedAndPastSlotsAreMarked`, `AppointmentServiceTest::testCannotBookPastSlot` |
| K6 slotta tek aktif randevu | `AppointmentServiceTest::testSameSlotCannotBeBookedTwice`, `ConcurrentBookingTest` |
| K7 hastanın çakışan randevusu olamaz | `AppointmentServiceTest::testPatientCannotHaveTwoAppointmentsAtTheSameTime` |
| K8 sahiplik | `AccessControlTest::testPatientSeesOnlyOwnAppointments`, `testPatientCannotCancelAnotherPatientsAppointmentViaHttp` |
| K9 iptal koşulları (+FR4) | `AppointmentServiceTest::testPatientMustCancelAtLeastOneHourBeforeStart` |
| K10 doktor başına tek açık bekleme kaydı | `WaitlistServiceTest::testPatientCannotJoinSameDoctorsQueueTwice` |
| K11 FIFO, tercih edilen gün, slot başına tek teklif | `WaitlistServiceTest::testCancellationOffersTheSlotToFirstPatientInQueue`, `testOfferRespectsDesiredDate` |
| K12 teklif süresi 30 dk | `WaitlistServiceTest::testExpiredOfferMovesToNextPatientAfter30Minutes` |

## 5. Testlerin gerçekten ölçtüğünün kontrolü (kuralı bozma deneyi)

Her satırda üretim kodundaki tek bir kural geçici olarak bozuldu, tüm test paketi çalıştırıldı, ardından dosya geri
yüklendi (10.11.2026). Temel durumda tüm testler geçiyor; **10 bozmanın 10'u da en az bir testi kırdı**.

| # | Bozulan kural | Değişiklik | Kırılan testler |
| --- | --- | --- | --- |
| M1 | K2 slot satır sınırını aşamaz | `SlotGenerator`: `if ($end > $blockEnd)` → `if (false)` | `SlotGeneratorTest::testSlotNeverCrossesTheEndOfAWorkingBlock` |
| M2 | K4 izinli saatte slot yok | `SlotGenerator`: izin kontrolü kaldırıldı | `SlotGeneratorTest::testNoSlotsOnAFullDayTimeOff`, `testPartialDayExceptionRemovesOnlyOverlappingSlots`, `AppointmentServiceTest::testCannotBookOnDoctorsDayOff` |
| M3 | K5 geçmiş slot | `SlotGenerator`: `$start <= $now` kontrolü kaldırıldı | `SlotGeneratorTest::testBookedAndPastSlotsAreMarked`, `AppointmentServiceTest::testCannotBookPastSlot` |
| M4 | K6 dolu slot | `SlotService`: dolu slot için istisna yerine slot döndürüldü | `AppointmentServiceTest::testSameSlotCannotBeBookedTwice`, `testFailedRescheduleKeepsOriginalAppointment`, `ConcurrentBookingTest::testOnlyOneOfTwoSimultaneousRequestsIsAccepted`, `WaitlistServiceTest::testAcceptWhenSlotWasTakenMeanwhileKeepsPatientInQueue` |
| M5 | K7 hasta çakışması | `AppointmentService`: hasta çakışma kontrolü kapatıldı | `AppointmentServiceTest::testPatientCannotHaveTwoAppointmentsAtTheSameTime` |
| M6 | K8 sahiplik | `AppointmentService`: `UserRole::Patient => true` | `AccessControlTest::testPatientCannotCancelAnotherPatientsAppointmentViaHttp`, `AppointmentServiceTest::testPatientCannotCancelSomeoneElsesAppointment` |
| M7 | K11 FIFO | `WaitlistService`: kuyruk ters çevrildi | `WaitlistServiceTest::testCancellationOffersTheSlotToFirstPatientInQueue`, `testDeclinedOfferMovesToNextPatient`, `testExpiredOfferMovesToNextPatientAfter30Minutes` |
| M8 | K12 30 dk teklif | `WaitlistService`: `+60 minutes` | `WaitlistServiceTest::testCancellationOffersTheSlotToFirstPatientInQueue`, `testExpiredOfferMovesToNextPatientAfter30Minutes` |
| M9 | Observer | `WaitlistListener::handle()` boşaltıldı | `WaitlistServiceTest` içinde 6 test |
| M10 | Rol yetkilendirmesi | `RoleMiddleware`: rol kontrolü kaldırıldı | `AccessControlTest::testEachRoleIsLimitedToItsOwnPanels`, `SuperAdminTest::testOtherRolesCannotUseAdminEndpoints` |

**Bu deneyin yakaladığı test hatası:** M1'in ilk denemesinde hiçbir test kırılmadı. Satır sınırı testi 45 dakikalık
slot kullanıyordu; 3 saat 45'e tam bölündüğü için taşan slot hiç oluşmuyor, yani test kuralı sınamıyordu. Test
40 dakikalık slota çevrildi (11:40 → 12:20 taşması) ve M1 artık yakalanıyor.

Sunumda tekrarlamak için (ör. M1): `src/Service/SlotGenerator.php` içinde `if ($end > $blockEnd) {` satırını
`if (false) {` yapın → `vendor/bin/phpunit --filter SlotGenerator` kırmızı → değişikliği geri alın.

## 6. Ortak asgari şartlar ve güvenlik

| Şart | Testler / doğrulama |
| --- | --- |
| CSRF | `CsrfMiddlewareTest` (4), `AccessControlTest::testPostWithoutCsrfTokenIsRejected` |
| Çıktı kaçışı (XSS) | `ViewTest::testOutputIsEscapedAndWrappedInLayout`, `RouterTest::testUnknownPathThrows404WithoutEchoingThePath` |
| Güvenli dosya yükleme | `ProfilePhotoServiceTest` (4: içerik kontrolü, 2 MB sınırı, rastgele ad, yetki) |
| Transaction / rollback | `PdoTransactionManagerTest` (4: `testFailureRollsBackEverythingIncludingNestedWork`, `testSuccessIsCommittedAndResultReturned`, `testDeadlockVictimIsRetriedFromTheBeginning`, `testRetriesAreLimitedAndOtherErrorsAreNotRetried`) |
| Veritabanı şeması | `DatabaseSchemaTest` (7: tek seferlik migration, UNIQUE ile slotta tek aktif randevu, CHECK ve yabancı anahtar kısıtları), `SchemaFileTest` (`schema.sql` migration'larla aynı) |
| Yerleşik süper yönetici | `SuperAdminTest` (10) |
| Altyapı | `ContainerTest` (4), `RouterTest` (7), `RequestTest` (3), `ViewTest` (3), `ClockTest` (1), `EventDispatcherTest` (2) |

> Not: Bu deney Aşama 2'de (JSON katmanı, 93 test) yapıldı; kural kodu (servisler) Aşama 3'te değişmedi. Aşama 3'teki
> kilit kaldırma deneyi için bkz. [`test-raporu.md`](test-raporu.md).

## 7. Elle (HTTP) yapılan uçtan uca kontroller — 10.11.2026 (Aşama 2, JSON katmanı)

Docker'daki Apache üzerinde `curl` ile, seed verisiyle:

- Üç rol ve süper yönetici ile giriş → rolün ana sayfası; yetkisiz paneller 403, ziyaretçi → `/login`, ziyaretçi API → 401.
- Hatalı kayıt formu: alan hataları gösterildi, girilen ad korundu; geçerli kayıt → randevu sayfası (PRG).
- Aynı slotu ikinci hasta alamadı ("Seçtiğiniz saat az önce doldu"); başka hastanın randevusu iptal edilemedi.
- Sekreter iptali → bekleme listesindeki ilk hastaya teklif → hasta kabulü → randevu oluştu.
- (Aşama 2) Bozuk JSON veri dosyası → kullanıcıya yalnızca "Beklenmeyen bir hata oluştu" (500); yığın izi `storage/logs/app.log`'da.
- Profil fotoğrafı: PHP içerikli `.png` reddedildi; gerçek PNG rastgele adla kaydedildi; başka hasta 403.
- JSON ile poliklinik oluşturma: 201, aynı ad 422, CSRF jetonsuz 403.

**Yapılmayanlar:** 375 px genişlikte görsel kontrol bir tarayıcıda yapılmadı (Bootstrap grid ile mobil öncelikli
yazıldı; tablolar `table-responsive` içinde). NFR4 ölçüldü ama eşik tutmadı (yukarıdaki tabloya bakın).
