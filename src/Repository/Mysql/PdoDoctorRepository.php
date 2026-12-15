<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use App\Model\Doctor;
use App\Repository\Contract\DoctorRepositoryInterface;

final class PdoDoctorRepository implements DoctorRepositoryInterface
{
    private const SELECT = <<<'SQL'
        SELECT u.id, u.name, u.email, u.password_hash, u.photo_path, u.created_at,
               d.department_id, d.title, d.slot_minutes, dep.name AS department_name
        FROM doctors d
        JOIN users u ON u.id = d.user_id
        JOIN departments dep ON dep.id = d.department_id
        SQL;

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?Doctor
    {
        // Kilit: boş slotun henüz randevu satırı olmadığı için doktor satırı kilitlenir;
        // aynı doktora gelen randevu istekleri böylece sıraya girer (çekirdek problem 2)
        $row = $this->db->one(self::SELECT . ' WHERE d.user_id = ?' . $this->db->lock('d'), [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function all(?int $departmentId = null): array
    {
        $where = $departmentId === null ? '' : ' WHERE d.department_id = ?';
        $params = $departmentId === null ? [] : [$departmentId];

        return array_map(self::hydrate(...), $this->db->all(self::SELECT . $where . ' ORDER BY u.name, u.id', $params));
    }

    public function create(Doctor $doctor): Doctor
    {
        $doctor->id = UserRow::insert($this->db, $doctor);
        $this->db->execute(
            'INSERT INTO doctors (user_id, department_id, title, slot_minutes) VALUES (?, ?, ?, ?)',
            [$doctor->id, $doctor->departmentId, $doctor->title, $doctor->slotMinutes],
        );

        return $doctor;
    }

    public function updateSlotMinutes(int $doctorId, int $minutes): void
    {
        $this->db->execute('UPDATE doctors SET slot_minutes = ? WHERE user_id = ?', [$minutes, $doctorId]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Doctor
    {
        return new Doctor(
            Row::int($row, 'id'),
            Row::string($row, 'name'),
            Row::string($row, 'email'),
            Row::string($row, 'password_hash'),
            Row::int($row, 'department_id'),
            Row::string($row, 'title'),
            Row::int($row, 'slot_minutes'),
            Row::nullableString($row, 'photo_path'),
            Row::date($row, 'created_at'),
            Row::string($row, 'department_name'),
        );
    }
}
