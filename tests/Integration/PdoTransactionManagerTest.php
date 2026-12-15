<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Repository\Mysql\PdoTransactionManager;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TestDatabase;

final class PdoTransactionManagerTest extends TestCase
{
    private PDO $pdo;
    private PdoTransactionManager $tx;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::connect();
        TestDatabase::reset($this->pdo);
        $this->tx = new PdoTransactionManager($this->pdo);
    }

    public function testFailureRollsBackEverythingIncludingNestedWork(): void
    {
        try {
            $this->tx->run(function (): string {
                $this->insert('Dış');
                $this->tx->run(fn () => $this->insert('İç'));
                return $this->failLater();
            });
            self::fail('İstisna dışarı iletilmeli');
        } catch (RuntimeException $e) {
            self::assertSame('Sonraki adımda hata', $e->getMessage());
        }

        self::assertSame([], $this->names(), 'İç işlem tek başına kaydedilmemeli');
    }

    public function testSuccessIsCommittedAndResultReturned(): void
    {
        $result = $this->tx->run(function (): string {
            $this->insert('Dahiliye');

            return 'tamam';
        });

        self::assertSame('tamam', $result);
        self::assertSame(['Dahiliye'], $this->names());
    }

    public function testDeadlockVictimIsRetriedFromTheBeginning(): void
    {
        $attempts = 0;

        $this->tx->run(function () use (&$attempts): void {
            $attempts++;
            $this->insert('Dahiliye');
            if ($attempts === 1) {
                throw self::mysqlError(1213);
            }
        });

        self::assertSame(2, $attempts);
        self::assertSame(['Dahiliye'], $this->names(), 'İlk denemenin kaydı geri alınmış olmalı');
    }

    public function testRetriesAreLimitedAndOtherErrorsAreNotRetried(): void
    {
        foreach ([1213 => 3, 1062 => 1] as $code => $expectedAttempts) {
            $attempts = 0;
            try {
                $this->tx->run(static function () use (&$attempts, $code): void {
                    $attempts++;
                    throw self::mysqlError($code);
                });
            } catch (PDOException) {
            }
            self::assertSame($expectedAttempts, $attempts, "MySQL hatası {$code}");
        }
    }

    private function failLater(): string
    {
        throw new RuntimeException('Sonraki adımda hata');
    }

    private static function mysqlError(int $code): PDOException
    {
        $e = new PDOException("MySQL hatası {$code}");
        $e->errorInfo = ['40001', $code, 'test'];

        return $e;
    }

    private function insert(string $name): void
    {
        $this->pdo->prepare('INSERT INTO departments (name) VALUES (?)')->execute([$name]);
    }

    /**
     * Başka bir bağlantıdan okur: yalnızca COMMIT edilmiş kayıtlar görünür.
     *
     * @return list<mixed>
     */
    private function names(): array
    {
        $statement = TestDatabase::connect()->query('SELECT name FROM departments');
        self::assertNotFalse($statement);

        return array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }
}
