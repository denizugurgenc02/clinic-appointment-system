<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use PDO;
use PDOStatement;

/**
 * PDO üzerinde ince bir katman: tüm repository'ler SQL'i buradan, hazırlıklı ifadeyle çalıştırır.
 * Değerler SQL metnine hiçbir zaman eklenmez, "?" yerlerine ayrı gönderilir.
 *
 * @phpstan-type Params list<int|string|null>
 */
final class Database
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param Params $params
     * @return list<array<string, mixed>>
     */
    public function all(string $sql, array $params = []): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->execute($sql, $params)->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @param Params $params
     * @return array<string, mixed>|null
     */
    public function one(string $sql, array $params = []): ?array
    {
        return $this->all($sql, $params)[0] ?? null;
    }

    /**
     * @param Params $params
     */
    public function execute(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);

        foreach ($params as $index => $value) {
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            };
            $statement->bindValue($index + 1, $value, $type);
        }

        $statement->execute();

        return $statement;
    }

    /**
     * INSERT çalıştırır ve AUTO_INCREMENT id'yi döndürür.
     *
     * @param Params $params
     */
    public function insert(string $sql, array $params): int
    {
        $this->execute($sql, $params);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Kilitleme kuralı: transaction içinde okunan satır " FOR UPDATE" ile kilitlenir, dışında kilitlenmez.
     * Böylece "oku, kontrol et, kaydet" adımları arasında satırı başka bir işlem değiştiremez;
     * yalnızca gösterim yapan sayfalar ise hiç kilit beklemez.
     *
     * @param string $alias JOIN'li sorguda yalnızca bu tablonun satırı kilitlenir
     */
    public function lock(string $alias): string
    {
        return $this->pdo->inTransaction() ? ' FOR UPDATE OF ' . $alias : '';
    }
}
