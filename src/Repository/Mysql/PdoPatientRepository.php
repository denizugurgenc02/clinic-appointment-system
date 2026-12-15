<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use App\Model\Patient;
use App\Repository\Contract\PatientRepositoryInterface;

final class PdoPatientRepository implements PatientRepositoryInterface
{
    private const SELECT = <<<'SQL'
        SELECT u.id, u.name, u.email, u.password_hash, u.photo_path, u.created_at, p.phone
        FROM patients p
        JOIN users u ON u.id = p.user_id
        SQL;

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?Patient
    {
        // Kilit: aynı hastanın aynı saate iki farklı doktordan randevu almasını (K7) sıraya sokar
        $row = $this->db->one(self::SELECT . ' WHERE p.user_id = ?' . $this->db->lock('p'), [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function create(Patient $patient): Patient
    {
        $patient->id = UserRow::insert($this->db, $patient);
        $this->db->execute('INSERT INTO patients (user_id, phone) VALUES (?, ?)', [$patient->id, $patient->phone]);

        return $patient;
    }

    public function search(?string $term, int $limit = 50): array
    {
        $term = trim((string) $term);
        $where = '';
        $params = [];

        if ($term !== '') {
            $where = ' WHERE (u.name LIKE ? OR u.email LIKE ? OR p.phone LIKE ?)';
            $params = [Row::contains($term), Row::contains($term), Row::contains($term)];
        }

        $params[] = $limit;

        return array_map(self::hydrate(...), $this->db->all(self::SELECT . $where . ' ORDER BY u.name, u.id LIMIT ?', $params));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Patient
    {
        return new Patient(
            Row::int($row, 'id'),
            Row::string($row, 'name'),
            Row::string($row, 'email'),
            Row::string($row, 'password_hash'),
            Row::string($row, 'phone'),
            Row::nullableString($row, 'photo_path'),
            Row::date($row, 'created_at'),
        );
    }
}
