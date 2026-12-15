# Klinik Randevu Sistemi

PHP Programlama dersi dönem projesi. Hasta poliklinik ve doktor seçip boş saatlerden randevu alır; doktorların çalışma
takvimi ve izinleri tanımlanır; iptal olunca bekleme listesindeki ilk hastaya süreli teklif gider; sekreter paneli
randevuları yönetir.

## Ekip

| Öğrenci No | Ad Soyad |
| --- | --- |
| 2307231001 | Hatice AYVAZ |
| 2307231054 | Mehmet Efe KAYA |
| 2307231029 | Eren ÇİT |
| 2307231030 | Deniz Uğur GENÇ |

## Gereksinimler

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (Docker Compose dahil), açık ve çalışır durumda
- [Git](https://git-scm.com/)
- Boş `8000` portu

PHP, Apache, Composer veya veritabanı kurmanız gerekmez; hepsi Docker içinde gelir.

## Kurulum ve Çalıştırma

```bash
git clone https://github.com/denizugurgenc02/clinic-appointment-system.git
cd clinic-appointment-system
docker compose up -d --build
```

İlk açılışta bağımlılıklar kurulur ve örnek veri yüklenir; bu birkaç dakika sürebilir. Ardından uygulama
**<http://localhost:8000>** adresinde açılır.

Durdurmak için: `docker compose down`

Testler ve denetimler (Windows Git Bash'te komutların başına `MSYS_NO_PATHCONV=1` ekleyin):

```bash
docker compose exec app composer test         # PHPUnit, bellek içi sahte repository
docker compose exec app composer test:mysql   # aynı testler MySQL'de (clinic_test veritabanı)
docker compose exec app composer analyse      # PHPStan seviye 8
docker compose exec app composer lint         # PSR-12 (phpcs)
```

Örnek veriyi sıfırlamak için: `docker compose exec app php bin/seed.php`

## Giriş Bilgileri

**Süper yönetici:** kullanıcı adı **`admin`**, şifre **`asdf1234`**. Tüm işlemlere yetkilidir; uygulamaya gömülüdür,
veri olmasa da giriş yapılabilir.

Örnek veri hesapları (şifre: **`Klinik123!`**):

| Rol | E-posta |
| --- | --- |
| Hasta | `hasta@klinik.test` |
| Doktor | `ayse.yilmaz@klinik.test` |
| Sekreter | `sekreter@klinik.test` |

Hesapların parolası altı ay geçerlidir (süper yönetici hariç). Süresi dolan hesap yalnızca parola değiştirme
ekranını ve çıkışı kullanabilir; süre dolmadan 14 gün önce uyarı gösterilir. Örnek veri yeni yüklendiği için
demo hesapları başlangıçta süresi dolmamış durumdadır.

## Belgeler

| Belge | İçerik |
| --- | --- |
| `docs/srs.md` | Gereksinimler |
| `docs/tasarim.md` | Mimari, veri modeli, tasarım desenleri |
| `docs/izlenebilirlik.md` | Gereksinim – test eşlemesi |
| `docs/test-raporu.md` | Testler, bulunan hatalar, ölçümler |
| `docs/guvenlik.md` | Güvenlik önlemleri ve bilinen sınırlar |
| `docs/ai-gunlugu.md` | Yapay zekâ kullanım günlüğü (oturum dizini) |
| `docs/proje-dokumani.md`, `docs/surec-raporu.md` | Aşama 2 teslim belgeleri (tarihsel) |

100 eşzamanlı giriş ölçümü için: `bash bin/load-login.sh 100`
