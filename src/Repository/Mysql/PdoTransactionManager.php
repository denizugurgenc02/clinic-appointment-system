<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use App\Repository\Contract\TransactionManagerInterface;
use Closure;
use PDO;
use PDOException;
use Throwable;

/**
 * MySQL transaction'ı: BEGIN / COMMIT, hata olursa ROLLBACK.
 *
 * İki istek aynı slotu isterse ikisi de önce doktor satırını kilitlemek ister (SELECT ... FOR UPDATE).
 * İkincisi, birincisi COMMIT edene kadar bekler; sonra güncel veriyi okur ve slotu dolu görür.
 *
 * Deadlock: iki işlem birbirinin kilidini beklerse MySQL birini seçip tamamen geri alır (hata 1213).
 * Hiçbir şey kaydedilmediği için o iş baştan güvenle yeniden çalıştırılır.
 */
final class PdoTransactionManager implements TransactionManagerInterface
{
    private const DEADLOCK = 1213;
    private const MAX_ATTEMPTS = 3;

    private bool $running = false;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function run(Closure $work): mixed
    {
        // İç içe çağrı dıştaki işlemin parçasıdır; COMMIT/ROLLBACK kararını dıştaki verir
        if ($this->running) {
            return $work();
        }

        for ($attempt = 1;; $attempt++) {
            try {
                return $this->attempt($work);
            } catch (PDOException $e) {
                if ($attempt >= self::MAX_ATTEMPTS || ($e->errorInfo[1] ?? null) !== self::DEADLOCK) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function attempt(Closure $work): mixed
    {
        $this->pdo->beginTransaction();
        $this->running = true;

        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $e) {
            // Deadlock'ta MySQL işlemi zaten geri almış olabilir
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        } finally {
            $this->running = false;
        }
    }
}
