<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Database\Migrator;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

final class SchemaFileTest extends TestCase
{
    /**
     * Teslim edilen schema.sql ile migration'lar aynı şemayı anlatmalı.
     */
    public function testSchemaFileIsInSyncWithMigrations(): void
    {
        $file = (string) file_get_contents(dirname(__DIR__, 3) . '/database/schema.sql');

        self::assertSame(
            Migrator::schemaSql(TestDatabase::migrationsPath()),
            str_replace("\r\n", "\n", $file),
            'Çözüm: php bin/migrate.php --write-schema',
        );
    }
}
