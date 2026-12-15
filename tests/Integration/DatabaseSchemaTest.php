<?php

declare(strict_types=1);

namespace Tests\Integration;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

/**
 * Şemanın kurulabildiğini ve iş kurallarının son savunmasının veritabanında olduğunu kanıtlar.
 */
final class DatabaseSchemaTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::connect();
        TestDatabase::migrator($this->pdo)->fresh();

        $this->pdo->exec("INSERT INTO departments (id, name) VALUES (1, 'Dahiliye')");
        $this->pdo->exec(
            "INSERT INTO users (id, name, email, password_hash, role) VALUES
                (1, 'Doktor', 'doktor@klinik.test', 'x', 'doctor'),
                (2, 'Hasta', 'hasta@klinik.test', 'x', 'patient')",
        );
        $this->pdo->exec('INSERT INTO doctors (user_id, department_id, slot_minutes) VALUES (1, 1, 30)');
        $this->pdo->exec("INSERT INTO patients (user_id, phone) VALUES (2, '0555 000 00 00')");
    }

    public function testMigrationsRunOnlyOnce(): void
    {
        self::assertSame([], TestDatabase::migrator($this->pdo)->migrate());
    }

    public function testSchemaFileBuildsTheSameTables(): void
    {
        // Boş tablolarla karşılaştır: örnek satırlar AUTO_INCREMENT değerini tanıma ekler
        TestDatabase::migrator($this->pdo)->fresh();
        $fromMigrations = $this->tableDefinitions();

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (array_keys($fromMigrations) as $table) {
            $this->pdo->exec("DROP TABLE `{$table}`");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $schema = (string) file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
        foreach (preg_split('/;\s*$/m', $schema) ?: [] as $statement) {
            if (trim($statement) !== '') {
                $this->pdo->exec($statement);
            }
        }

        self::assertCount(9, $fromMigrations, '8 tablo + migrations');
        self::assertSame($fromMigrations, $this->tableDefinitions());
        self::assertSame([], TestDatabase::migrator($this->pdo)->migrate(), 'schema.sql sonrası bekleyen migration olmamalı');
    }

    public function testActiveSlotCanBeBookedOnlyOnce(): void
    {
        $this->insertAppointment('booked');

        $this->expectViolation(1062);
        $this->insertAppointment('booked');
    }

    public function testCancelledAppointmentsDoNotBlockTheSlot(): void
    {
        $this->insertAppointment('cancelled');
        $this->insertAppointment('cancelled');
        $this->insertAppointment('booked');

        self::assertSame(3, (int) $this->scalar('SELECT COUNT(*) FROM appointments'));
    }

    public function testScheduleMustEndAfterItStarts(): void
    {
        $this->expectViolation(3819);
        $this->pdo->exec("INSERT INTO schedules (doctor_id, day_of_week, start_time, end_time) VALUES (1, 1, '12:00', '09:00')");
    }

    public function testOfferedEntryMustHaveAnOffer(): void
    {
        $this->expectViolation(3819);
        $this->pdo->exec("INSERT INTO waitlist (patient_id, doctor_id, status) VALUES (2, 1, 'offered')");
    }

    public function testAppointmentNeedsAnExistingPatient(): void
    {
        $this->expectViolation(1452);
        $this->insertAppointment('booked', patientId: 999);
    }

    private function insertAppointment(string $status, int $patientId = 2): void
    {
        $this->pdo->prepare(
            "INSERT INTO appointments (patient_id, doctor_id, starts_at, ends_at, status)
             VALUES (?, 1, '2026-11-17 10:00:00', '2026-11-17 10:30:00', ?)",
        )->execute([$patientId, $status]);
    }

    /**
     * Beklenen MySQL hata kodu: 1062 UNIQUE, 1452 FOREIGN KEY, 3819 CHECK.
     */
    private function expectViolation(int $mysqlErrorCode): void
    {
        $this->expectException(PDOException::class);
        $this->expectExceptionMessage((string) $mysqlErrorCode);
    }

    /**
     * @return array<string, string> tablo => CREATE TABLE ifadesi
     */
    private function tableDefinitions(): array
    {
        $tables = $this->pdo->query('SHOW TABLES');
        self::assertNotFalse($tables);

        $definitions = [];
        foreach ($tables->fetchAll(PDO::FETCH_COLUMN) as $table) {
            self::assertIsString($table);
            $row = $this->pdo->query("SHOW CREATE TABLE `{$table}`");
            self::assertNotFalse($row);
            $definition = $row->fetchColumn(1);
            self::assertIsString($definition);
            $definitions[$table] = $definition;
        }
        ksort($definitions);

        return $definitions;
    }

    private function scalar(string $sql): mixed
    {
        $statement = $this->pdo->query($sql);
        self::assertNotFalse($statement);

        return $statement->fetchColumn();
    }
}
