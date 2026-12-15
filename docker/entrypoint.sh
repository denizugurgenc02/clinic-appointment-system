#!/bin/sh
# Konteyner açılışı: "docker compose up" sonrası projeyi ek komut gerektirmeden çalışır hale getirir.
set -e

cd /var/www/html

# 1. PHP bağımlılıkları (ilk açılışta veya vendor/ silindiyse)
if [ ! -f vendor/autoload.php ]; then
    echo "[entrypoint] Composer bağımlılıkları kuruluyor..."
    composer install --no-interaction --prefer-dist --no-progress
fi

# 2. Çalışma klasörleri; Apache (www-data) logları ve yüklenen dosyaları yazabilmeli
mkdir -p storage/logs storage/uploads
chown -R www-data:www-data storage

# 3. Veritabanı şeması (yalnızca bekleyen migration'lar çalışır; veriye dokunulmaz)
php bin/migrate.php

# 4. Örnek veri (yalnızca veritabanı boşsa; mevcut veriye dokunulmaz)
php bin/seed.php --if-empty

echo "[entrypoint] Uygulama hazır: http://localhost:${APP_PORT:-8000}"

# 5. Asıl süreç (Apache)
exec "$@"
