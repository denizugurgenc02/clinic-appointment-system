<?php

declare(strict_types=1);

namespace App\Core\Database;

use PDO;
use RuntimeException;

/**
 * database/migrations/*.sql dosyalarını ad sırasıyla, her birini yalnızca bir kez çalıştırır.
 * Çalışanlar "migrations" tablosuna yazılır.
 *
 * Kural: her dosya TEK bir SQL ifadesi içerir. MySQL'de CREATE TABLE geri alınamadığı için
 * yarıda kalan bir dosya olmaz; hata veren dosya kaydedilmez ve yeniden denenebilir.
 */
final class Migrator
{
    private const CREATE_MIGRATIONS_TABLE = <<<'SQL'
        CREATE TABLE IF NOT EXISTS migrations (
            name       VARCHAR(190) NOT NULL,
            applied_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (name)
        ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_turkish_ci
        SQL;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
    ) {
    }

    /**
     * Bekleyen migration'ları çalıştırır.
     *
     * @return list<string> Bu çağrıda çalışan dosyalar
     */
    public function migrate(): array
    {
        $this->pdo->exec(self::CREATE_MIGRATIONS_TABLE);
        $applied = $this->column('SELECT name FROM migrations');
        $record = $this->pdo->prepare('INSERT INTO migrations (name) VALUES (?)');
        $ran = [];

        foreach (self::files($this->directory) as $name => $sql) {
            if (in_array($name, $applied, true)) {
                continue;
            }

            $this->pdo->exec($sql);
            $record->execute([$name]);
            $ran[] = $name;
        }

        return $ran;
    }

    /**
     * Veritabanındaki TÜM tabloları siler ve şemayı baştan kurar.
     *
     * @return list<string>
     */
    public function fresh(): array
    {
        $tables = $this->column(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'",
        );

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                $this->pdo->exec(sprintf('DROP TABLE `%s`', str_replace('`', '``', $table)));
            }
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $this->migrate();
    }

    /**
     * Tüm migration'ların birleşimi: database/schema.sql içeriği.
     * Migration kayıtlarını da ekler; schema.sql ile kurulan veritabanında migrate() hiçbir şeyi yeniden çalıştırmaz.
     */
    public static function schemaSql(string $directory): string
    {
        $files = self::files($directory);
        $sql = "-- Klinik Randevu Sistemi: tam veritabanı şeması\n"
            . "-- Bu dosya database/migrations/ klasöründen üretilir, elle düzenlenmez:\n"
            . "--   docker compose exec app php bin/migrate.php --write-schema\n"
            . "-- Boş bir veritabanına yüklenir. Örnek veri içermez.\n\n"
            . "SET NAMES utf8mb4;\n\n";

        foreach ($files as $statement) {
            $sql .= $statement . "\n\n";
        }

        $names = array_map(static fn (string $name): string => sprintf("    ('%s')", $name), array_keys($files));

        return $sql
            . "-- Çalışmış migration kayıtları\n"
            . self::CREATE_MIGRATIONS_TABLE . ";\n\n"
            . "INSERT INTO migrations (name) VALUES\n" . implode(",\n", $names) . ";\n";
    }

    /**
     * @return array<string, string> dosya adı => SQL (ada göre sıralı, satır sonları LF)
     */
    private static function files(string $directory): array
    {
        $paths = glob($directory . '/*.sql');
        if ($paths === false || $paths === []) {
            throw new RuntimeException(sprintf('Migration dosyası bulunamadı: %s', $directory));
        }

        sort($paths, SORT_STRING);
        $files = [];
        foreach ($paths as $path) {
            $sql = file_get_contents($path);
            if ($sql === false) {
                throw new RuntimeException(sprintf('Migration okunamadı: %s', $path));
            }
            $files[basename($path)] = trim(str_replace("\r\n", "\n", $sql));
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private function column(string $sql): array
    {
        $statement = $this->pdo->query($sql);
        if ($statement === false) {
            throw new RuntimeException('Sorgu çalıştırılamadı.');
        }

        return array_values(array_map(
            static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
            $statement->fetchAll(PDO::FETCH_COLUMN),
        ));
    }
}
