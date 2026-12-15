<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\UserRole;
use DateTimeImmutable;

final class Doctor extends User
{
    /** FR6: izin verilen randevu süresi (dakika). Veritabanında da CHECK ile denetlenir */
    public const MIN_SLOT_MINUTES = 5;
    public const MAX_SLOT_MINUTES = 120;

    public function __construct(
        ?int $id,
        string $name,
        string $email,
        string $passwordHash,
        public int $departmentId,
        public string $title,
        /** Randevu (slot) süresi, dakika (K1) */
        public int $slotMinutes,
        ?string $photoPath = null,
        ?DateTimeImmutable $createdAt = null,
        /** Okuma kolaylığı için doldurulur (JOIN karşılığı); kaydedilmez */
        public string $departmentName = '',
    ) {
        parent::__construct($id, $name, $email, $passwordHash, UserRole::Doctor, $photoPath, $createdAt);
    }

    public static function isValidSlotLength(int $minutes): bool
    {
        return $minutes >= self::MIN_SLOT_MINUTES && $minutes <= self::MAX_SLOT_MINUTES;
    }

    public function displayName(): string
    {
        return trim($this->title . ' ' . $this->name);
    }
}
