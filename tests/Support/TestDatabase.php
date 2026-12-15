<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Database\ConnectionFactory;
use App\Core\Database\Migrator;
use PDO;

/**
 * Testlere ayrılmış MySQL veritabanı (<DB_NAME>_test). Uygulama verisine dokunulmaz.
 */
final class TestDatabase
{
    private static bool $schemaReady = false;

    public static function name(): string
    {
        return self::env('DB_NAME', 'clinic') . '_test';
    }

    public static function connect(): PDO
    {
        return ConnectionFactory::create(
            self::env('DB_HOST', 'db'),
            (int) self::env('DB_PORT', '3306'),
            self::name(),
            self::env('DB_USER', 'clinic'),
            self::env('DB_PASSWORD', ''),
        );
    }

    public static function migrationsPath(): string
    {
        return dirname(__DIR__, 2) . '/database/migrations';
    }

    public static function migrator(PDO $pdo): Migrator
    {
        return new Migrator($pdo, self::migrationsPath());
    }

    /**
     * Boş ve güncel bir test veritabanı verir. Şema, süreç başına bir kez baştan kurulur;
     * sonraki testlerde yalnızca satırlar silinir (tabloları yeniden kurmaktan çok daha hızlıdır).
     */
    public static function reset(PDO $pdo): void
    {
        if (!self::$schemaReady) {
            self::migrator($pdo)->fresh();
            self::$schemaReady = true;

            return;
        }

        // Önce bağımlı tablolar: yabancı anahtarlar kapatılmadan silinebilir
        foreach (['waitlist', 'appointments', 'time_off', 'schedules', 'doctors', 'patients', 'users', 'departments'] as $table) {
            $pdo->exec("DELETE FROM {$table}");
        }
    }

    private static function env(string $name, string $default): string
    {
        return getenv($name) ?: $default;
    }
}
