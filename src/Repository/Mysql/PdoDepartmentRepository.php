<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use App\Model\Department;
use App\Repository\Contract\DepartmentRepositoryInterface;

final class PdoDepartmentRepository implements DepartmentRepositoryInterface
{
    private const SELECT = 'SELECT dep.id, dep.name, dep.description FROM departments dep';

    public function __construct(private readonly Database $db)
    {
    }

    public function all(): array
    {
        return array_map(self::hydrate(...), $this->db->all(self::SELECT . ' ORDER BY dep.name'));
    }

    public function find(int $id): ?Department
    {
        $row = $this->db->one(self::SELECT . ' WHERE dep.id = ?' . $this->db->lock('dep'), [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function findByName(string $name): ?Department
    {
        // Büyük/küçük harf farkını sütunun Türkçe sıralaması (utf8mb4_turkish_ci) yok sayar
        $row = $this->db->one(self::SELECT . ' WHERE dep.name = ?', [trim($name)]);

        return $row === null ? null : self::hydrate($row);
    }

    public function create(Department $department): Department
    {
        $department->id = $this->db->insert(
            'INSERT INTO departments (name, description) VALUES (?, ?)',
            [$department->name, $department->description],
        );

        return $department;
    }

    public function update(Department $department): Department
    {
        $this->db->execute(
            'UPDATE departments SET name = ?, description = ? WHERE id = ?',
            [$department->name, $department->description, $department->id],
        );

        return $department;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Department
    {
        return new Department(Row::int($row, 'id'), Row::string($row, 'name'), Row::string($row, 'description'));
    }
}
