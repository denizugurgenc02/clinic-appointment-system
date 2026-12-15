<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use App\Model\User;
use App\Service\Exception\ValidationException;
use DateTimeImmutable;
use PDOException;

/**
 * users tablosuna ekleme. Hasta, doktor ve sekreter aynı tabloyu paylaştığı için üç repository de kullanır.
 */
final class UserRow
{
    private const DUPLICATE_KEY = 1062;

    public static function insert(Database $db, User $user): int
    {
        $created = $user->createdAt ?? new DateTimeImmutable();

        try {
            return $db->insert(
                'INSERT INTO users (name, email, password_hash, role, photo_path, created_at, password_changed_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $user->name,
                    $user->email,
                    $user->passwordHash,
                    $user->role->value,
                    $user->photoPath,
                    Row::formatDate($created),
                    Row::formatDate($user->passwordChangedAt ?? $created),
                ],
            );
        } catch (PDOException $e) {
            // Aynı e-postayla aynı anda iki kayıt: servis kontrolünü ikisi de geçse de UNIQUE birini durdurur
            if (($e->errorInfo[1] ?? null) === self::DUPLICATE_KEY) {
                throw new ValidationException(['email' => 'Bu e-posta adresiyle kayıtlı bir hesap var.']);
            }
            throw $e;
        }
    }
}
