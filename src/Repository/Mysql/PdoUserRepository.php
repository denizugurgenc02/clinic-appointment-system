<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use App\Model\Enum\UserRole;
use App\Model\User;
use DateTimeImmutable;
use App\Repository\Contract\UserRepositoryInterface;

final class PdoUserRepository implements UserRepositoryInterface
{
    private const SELECT = 'SELECT u.id, u.name, u.email, u.password_hash, u.role, u.photo_path, u.created_at, u.password_changed_at FROM users u';

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?User
    {
        return self::hydrate($this->db->one(self::SELECT . ' WHERE u.id = ?' . $this->db->lock('u'), [$id]));
    }

    public function findByEmail(string $email): ?User
    {
        // Büyük/küçük harf farkını sütunun sıralaması (utf8mb4_unicode_ci) yok sayar
        return self::hydrate($this->db->one(self::SELECT . ' WHERE u.email = ?', [trim($email)]));
    }

    public function create(User $user): User
    {
        $user->id = UserRow::insert($this->db, $user);

        return $user;
    }

    public function updatePhoto(int $userId, ?string $photoPath): void
    {
        $this->db->execute('UPDATE users SET photo_path = ? WHERE id = ?', [$photoPath, $userId]);
    }

    public function updatePassword(int $userId, string $passwordHash, DateTimeImmutable $changedAt): void
    {
        $this->db->execute(
            'UPDATE users SET password_hash = ?, password_changed_at = ? WHERE id = ?',
            [$passwordHash, Row::formatDate($changedAt), $userId],
        );
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private static function hydrate(?array $row): ?User
    {
        return $row === null ? null : new User(
            Row::int($row, 'id'),
            Row::string($row, 'name'),
            Row::string($row, 'email'),
            Row::string($row, 'password_hash'),
            UserRole::from(Row::string($row, 'role')),
            Row::nullableString($row, 'photo_path'),
            Row::date($row, 'created_at'),
            Row::date($row, 'password_changed_at'),
        );
    }
}
