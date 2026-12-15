<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Core\Clock\FrozenClock;
use App\Model\Enum\UserRole;
use App\Model\User;
use App\Service\PasswordPolicy;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * NFR5: parola altı ay geçerlidir; süre dolmadan 14 gün önce uyarı verilir.
 */
final class PasswordPolicyTest extends TestCase
{
    private FrozenClock $clock;
    private PasswordPolicy $policy;

    protected function setUp(): void
    {
        $this->clock = FrozenClock::at('2026-11-16 12:00:00');
        $this->policy = new PasswordPolicy($this->clock, 6, 14);
    }

    private function user(?string $changedAt, ?string $createdAt = null, UserRole $role = UserRole::Patient): User
    {
        return new User(
            1,
            'Test',
            't@test.local',
            'x',
            $role,
            null,
            $createdAt === null ? null : new DateTimeImmutable($createdAt),
            $changedAt === null ? null : new DateTimeImmutable($changedAt),
        );
    }

    public function testPasswordExpiresExactlySixMonthsAfterItWasSet(): void
    {
        $user = $this->user('2026-05-16 12:00:00');

        self::assertSame('2026-11-16 12:00:00', $this->policy->expiresAt($user)?->format('Y-m-d H:i:s'));

        $this->clock->set(new DateTimeImmutable('2026-11-16 11:59:59'));
        self::assertFalse($this->policy->isExpired($user), 'Bir saniye kala geçerli');

        $this->clock->set(new DateTimeImmutable('2026-11-16 12:00:00'));
        self::assertTrue($this->policy->isExpired($user), 'Altı ay dolunca süresi bitmiş sayılır');
    }

    public function testCreationDateIsUsedWhenPasswordWasNeverChanged(): void
    {
        $user = $this->user(null, '2026-05-01 09:00:00');

        self::assertSame('2026-11-01 09:00:00', $this->policy->expiresAt($user)?->format('Y-m-d H:i:s'));
        self::assertTrue($this->policy->isExpired($user));
    }

    public function testSuperAdminAndAccountsWithoutDatesNeverExpire(): void
    {
        $this->clock->set(new DateTimeImmutable('2036-01-01'));

        self::assertFalse($this->policy->isExpired($this->user('2020-01-01 00:00:00', null, UserRole::SuperAdmin)));
        self::assertNull($this->policy->expiresAt($this->user('2020-01-01 00:00:00', null, UserRole::SuperAdmin)));
        self::assertFalse($this->policy->isExpired($this->user(null, null)));
    }

    #[TestWith(['2026-11-30 12:00:00', 14, true])]
    #[TestWith(['2026-12-01 12:00:00', 15, false])]
    #[TestWith(['2026-11-16 18:00:00', 1, true])]
    #[TestWith(['2026-11-16 12:00:00', 0, false])]
    public function testWarningStartsTwoWeeksBeforeExpiry(string $expiresAt, int $daysLeft, bool $warn): void
    {
        $user = $this->user((new DateTimeImmutable($expiresAt))->modify('-6 months')->format('Y-m-d H:i:s'));

        self::assertSame($warn, $this->policy->shouldWarn($user));
        if ($warn) {
            self::assertSame($daysLeft, $this->policy->daysLeft($user));
        }
    }

    #[TestWith(['Sifre1234', true])]
    #[TestWith(['Sifre123', true])]
    #[TestWith(['Sifre12', false])]
    #[TestWith(['sadeceharfler', false])]
    #[TestWith(['12345678', false])]
    public function testStrengthRule(string $password, bool $strong): void
    {
        self::assertSame($strong, PasswordPolicy::isStrong($password));
    }
}
