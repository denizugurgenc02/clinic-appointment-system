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

    private static function env(string $name, string $default): string
    {
        return getenv($name) ?: $default;
    }
}
