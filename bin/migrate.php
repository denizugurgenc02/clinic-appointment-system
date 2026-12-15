<?php

declare(strict_types=1);

/*
 * Veritabanı şemasını kurar (database/migrations/*.sql).
 *
 *   docker compose exec app php bin/migrate.php                 bekleyen migration'ları çalıştırır
 *   docker compose exec app php bin/migrate.php --fresh         TÜM tabloları siler, baştan kurar
 *   docker compose exec app php bin/migrate.php --write-schema  database/schema.sql dosyasını yeniden üretir
 */

use App\Core\Application;
use App\Core\Database\Migrator;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$option = $argv[1] ?? '';

if (!in_array($option, ['', '--fresh', '--write-schema'], true)) {
    fwrite(STDERR, "Bilinmeyen seçenek: {$option}\n");
    exit(1);
}

if ($option === '--write-schema') {
    file_put_contents($root . '/database/schema.sql', Migrator::schemaSql($root . '/database/migrations'));
    echo "database/schema.sql yazıldı.\n";
    exit(0);
}

$migrator = (new Application($root))->container()->get(Migrator::class);
$ran = $option === '--fresh' ? $migrator->fresh() : $migrator->migrate();

foreach ($ran as $name) {
    echo "  + {$name}\n";
}
echo $ran === [] ? "Şema güncel.\n" : sprintf("%d migration çalıştı.\n", count($ran));
