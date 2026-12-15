<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Model\Enum\UserRole;
use App\Service\AuthService;
use App\Service\Exception\DomainRuleException;
use App\Service\Exception\ValidationException;
use Tests\Support\AppTestCase;

final class AuthServiceTest extends AppTestCase
{
    private AuthService $auth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->auth = $this->get(AuthService::class);
    }

    public function testRegisterHashesPasswordAndLogsPatientIn(): void
    {
        $patient = $this->auth->register('Ayşe Kaya', 'AYSE@ornek.test', 'Sifre1234', 'Sifre1234', '0555 111 22 33');

        self::assertSame('ayse@ornek.test', $patient->email);
        self::assertNotSame('Sifre1234', $patient->passwordHash);
        self::assertTrue(password_verify('Sifre1234', $patient->passwordHash));
        self::assertSame(UserRole::Patient, $this->auth->user()?->role);
        self::assertSame($patient->id, $_SESSION['user_id']);
    }

    public function testInvalidRegistrationReportsEachField(): void
    {
        try {
            $this->auth->register('A', 'gecersiz', 'kisa', 'farkli', '12');
            self::fail('Doğrulama hatası bekleniyordu');
        } catch (ValidationException $e) {
            self::assertEqualsCanonicalizing(['name', 'email', 'password', 'phone'], array_keys($e->errors()));
        }
    }

    public function testEmailMustBeUnique(): void
    {
        $this->auth->register('Ayşe Kaya', 'ayse@ornek.test', 'Sifre1234', 'Sifre1234', '0555 111 22 33');

        $this->expectException(ValidationException::class);

        $this->auth->register('Başka Ayşe', 'ayse@ornek.test', 'Sifre1234', 'Sifre1234', '0555 111 22 34');
    }

    public function testLoginRejectsWrongPasswordWithGenericMessage(): void
    {
        $this->auth->register('Ayşe Kaya', 'ayse@ornek.test', 'Sifre1234', 'Sifre1234', '0555 111 22 33');
        $this->auth->logout();

        try {
            $this->auth->attempt('ayse@ornek.test', 'YanlisSifre1');
            self::fail('Giriş reddedilmeliydi');
        } catch (DomainRuleException $e) {
            self::assertSame('E-posta veya şifre hatalı.', $e->getMessage());
        }

        self::assertNull($this->auth->user());
        self::assertSame('Ayşe Kaya', $this->auth->attempt('ayse@ornek.test', 'Sifre1234')->name);
    }

    private function registered(): \App\Model\Patient
    {
        return $this->auth->register('Ayşe Kaya', 'ayse@ornek.test', 'Sifre1234', 'Sifre1234', '0555 111 22 33');
    }

    public function testChangingThePasswordRestartsTheSixMonthPeriod(): void
    {
        $patient = $this->registered();
        $this->clock->set(self::at('2027-04-01 09:00:00'));

        $this->auth->changePassword($patient, 'Sifre1234', 'YeniSifre99', 'YeniSifre99');

        $stored = $this->get(\App\Repository\Contract\UserRepositoryInterface::class)->find($patient->id());
        self::assertNotNull($stored);
        self::assertTrue(password_verify('YeniSifre99', $stored->passwordHash));
        self::assertSame('2027-04-01 09:00:00', $stored->passwordChangedAt?->format('Y-m-d H:i:s'));
        self::assertSame('2027-10-01 09:00:00', $this->get(\App\Service\PasswordPolicy::class)->expiresAt($stored)?->format('Y-m-d H:i:s'));
        self::assertSame(UserRole::Patient, $this->auth->attempt('ayse@ornek.test', 'YeniSifre99')->role);
    }

    /**
     * @param array<string, string> $input
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rejectedChanges')]
    public function testInvalidPasswordChangesAreRejectedPerField(array $input, string $field): void
    {
        $patient = $this->registered();

        try {
            $this->auth->changePassword($patient, $input['current'], $input['new'], $input['confirm']);
            self::fail('Doğrulama hatası bekleniyordu');
        } catch (ValidationException $e) {
            self::assertSame([$field], array_keys($e->errors()));
        }

        $stored = $this->get(\App\Repository\Contract\UserRepositoryInterface::class)->find($patient->id());
        self::assertTrue(password_verify('Sifre1234', $stored->passwordHash ?? ''), 'Parola değişmemeli');
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function rejectedChanges(): array
    {
        return [
            'mevcut parola yanlış' => [['current' => 'Yanlis1234', 'new' => 'YeniSifre99', 'confirm' => 'YeniSifre99'], 'current_password'],
            'yeni parola eskisiyle aynı' => [['current' => 'Sifre1234', 'new' => 'Sifre1234', 'confirm' => 'Sifre1234'], 'password'],
            'yeni parola zayıf' => [['current' => 'Sifre1234', 'new' => 'kisa', 'confirm' => 'kisa'], 'password'],
            'tekrar eşleşmiyor' => [['current' => 'Sifre1234', 'new' => 'YeniSifre99', 'confirm' => 'Baska12345'], 'password_confirmation'],
        ];
    }

    public function testSuperAdminPasswordCannotBeChangedHere(): void
    {
        $admin = $this->auth->attempt('admin', 'asdf1234');

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('.env');

        $this->auth->changePassword($admin, 'asdf1234', 'YeniSifre99', 'YeniSifre99');
    }
}
