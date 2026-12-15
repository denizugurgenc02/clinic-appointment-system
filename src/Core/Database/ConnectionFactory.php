<?php

declare(strict_types=1);

namespace App\Core\Database;

use PDO;

/**
 * MySQL bağlantısını tek yerde kurar.
 *
 * - Gerçek hazırlıklı ifadeler (EMULATE_PREPARES kapalı): SQL ve değerler sunucuya ayrı gider.
 * - READ COMMITTED: kilidi bekleyen işlem, kilidi aldıktan sonra güncel veriyi görür. Varsayılan
 *   REPEATABLE READ'de işlem, bekleme öncesindeki eski görüntüyü okumaya devam edebilirdi.
 * - time_zone: CURRENT_TIMESTAMP, PHP ile aynı saati (Europe/Istanbul) üretir.
 */
final class ConnectionFactory
{
    public static function create(string $host, int $port, string $database, string $user, string $password): PDO
    {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database),
            $user,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ],
        );

        $pdo->exec(sprintf("SET time_zone = '%s'", date('P')));
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        return $pdo;
    }
}
