<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock\ClockInterface;
use App\Model\User;
use DateInterval;
use DateTimeImmutable;

/**
 * NFR5: parola kuralları. Parola belirli süre (varsayılan 6 ay) geçerlidir; süresi dolan kullanıcı yeni
 * parola belirleyene kadar yalnızca parola değiştirme ekranını ve çıkışı kullanabilir.
 *
 * Süper yönetici kapsam dışındadır: veritabanında kaydı yoktur, parolası .env dosyasından değiştirilir.
 * Saat dışarıdan (ClockInterface) alınır; testler zamanı ilerleterek süreyi sınar.
 */
final class PasswordPolicy
{
    public function __construct(
        private readonly ClockInterface $clock,
        private readonly int $validMonths = 6,
        private readonly int $warningDays = 14,
    ) {
    }

    /**
     * En az 8 karakter, en az bir harf ve bir rakam.
     */
    public static function isStrong(string $password): bool
    {
        return mb_strlen($password) >= 8
            && preg_match('/[A-Za-z]/', $password) === 1
            && preg_match('/\d/', $password) === 1;
    }

    /**
     * Parolanın geçerliliğinin biteceği an; süresi olmayan hesap için null.
     */
    public function expiresAt(User $user): ?DateTimeImmutable
    {
        if ($user->hasFullAccess()) {
            return null;
        }

        $since = $user->passwordChangedAt ?? $user->createdAt;

        return $since?->add(new DateInterval('P' . $this->validMonths . 'M'));
    }

    public function isExpired(User $user): bool
    {
        $expires = $this->expiresAt($user);

        return $expires !== null && $this->clock->now() >= $expires;
    }

    /**
     * Süre dolmadan önceki uyarı aralığında mı? (süresi dolmuş hesap için false: o durumda erişim kapanır)
     */
    public function shouldWarn(User $user): bool
    {
        $expires = $this->expiresAt($user);

        return $expires !== null
            && !$this->isExpired($user)
            && $expires->getTimestamp() - $this->clock->now()->getTimestamp() <= $this->warningDays * 86400;
    }

    /**
     * Süre dolana kalan gün (yukarı yuvarlanır); süresi olmayan hesap için null.
     */
    public function daysLeft(User $user): ?int
    {
        $expires = $this->expiresAt($user);

        return $expires === null ? null : (int) ceil(($expires->getTimestamp() - $this->clock->now()->getTimestamp()) / 86400);
    }
}
