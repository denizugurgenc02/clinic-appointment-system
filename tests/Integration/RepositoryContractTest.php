<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Appointment;
use App\Model\AppointmentFilter;
use App\Model\Department;
use App\Model\Doctor;
use App\Model\Enum\AppointmentStatus;
use App\Model\Enum\UserRole;
use App\Model\Enum\WaitlistStatus;
use App\Model\Patient;
use App\Model\Schedule;
use App\Model\TimeOff;
use App\Model\User;
use App\Model\WaitlistEntry;
use App\Repository\Contract\AppointmentRepositoryInterface;
use App\Repository\Contract\DepartmentRepositoryInterface;
use App\Repository\Contract\DoctorRepositoryInterface;
use App\Repository\Contract\PatientRepositoryInterface;
use App\Repository\Contract\ScheduleRepositoryInterface;
use App\Repository\Contract\TimeOffRepositoryInterface;
use App\Repository\Contract\UserRepositoryInterface;
use App\Repository\Contract\WaitlistRepositoryInterface;
use App\Repository\Mysql\Database;
use App\Repository\Mysql\PdoAppointmentRepository;
use App\Repository\Mysql\PdoDepartmentRepository;
use App\Repository\Mysql\PdoDoctorRepository;
use App\Repository\Mysql\PdoPatientRepository;
use App\Repository\Mysql\PdoScheduleRepository;
use App\Repository\Mysql\PdoTimeOffRepository;
use App\Repository\Mysql\PdoUserRepository;
use App\Repository\Mysql\PdoWaitlistRepository;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemory\InMemoryAppointmentRepository;
use Tests\Support\InMemory\InMemoryDatabase;
use Tests\Support\InMemory\InMemoryDepartmentRepository;
use Tests\Support\InMemory\InMemoryDoctorRepository;
use Tests\Support\InMemory\InMemoryPatientRepository;
use Tests\Support\InMemory\InMemoryScheduleRepository;
use Tests\Support\InMemory\InMemoryTimeOffRepository;
use Tests\Support\InMemory\InMemoryUserRepository;
use Tests\Support\InMemory\InMemoryWaitlistRepository;
use Tests\Support\TestDatabase;

/**
 * Sözleşme testleri: aynı senaryolar hem MySQL repository'lerine hem de testlerde kullanılan
 * bellek içi sahte repository'lere uygulanır. Servis testlerinin sahte repository ile verdiği
 * sonuçların gerçek uygulamayla aynı olduğunu güvenceye alır.
 *
 * @phpstan-type Repositories array{departments: DepartmentRepositoryInterface, doctors: DoctorRepositoryInterface, patients: PatientRepositoryInterface, users: UserRepositoryInterface, schedules: ScheduleRepositoryInterface, timeOffs: TimeOffRepositoryInterface, appointments: AppointmentRepositoryInterface, waitlist: WaitlistRepositoryInterface}
 */
final class RepositoryContractTest extends TestCase
{
    /**
     * @return array<string, array{0: callable(): Repositories}>
     */
    public static function implementations(): array
    {
        return [
            'mysql' => [static function (): array {
                $pdo = TestDatabase::connect();
                TestDatabase::reset($pdo);
                $db = new Database($pdo);

                return [
                    'departments' => new PdoDepartmentRepository($db),
                    'doctors' => new PdoDoctorRepository($db),
                    'patients' => new PdoPatientRepository($db),
                    'users' => new PdoUserRepository($db),
                    'schedules' => new PdoScheduleRepository($db),
                    'timeOffs' => new PdoTimeOffRepository($db),
                    'appointments' => new PdoAppointmentRepository($db),
                    'waitlist' => new PdoWaitlistRepository($db),
                ];
            }],
            'bellek içi' => [static function (): array {
                $db = new InMemoryDatabase();

                return [
                    'departments' => new InMemoryDepartmentRepository($db),
                    'doctors' => new InMemoryDoctorRepository($db),
                    'patients' => new InMemoryPatientRepository($db),
                    'users' => new InMemoryUserRepository($db),
                    'schedules' => new InMemoryScheduleRepository($db),
                    'timeOffs' => new InMemoryTimeOffRepository($db),
                    'appointments' => new InMemoryAppointmentRepository($db),
                    'waitlist' => new InMemoryWaitlistRepository($db),
                ];
            }],
        ];
    }

    /**
     * @param array{departments: DepartmentRepositoryInterface, doctors: DoctorRepositoryInterface, patients: PatientRepositoryInterface} $r
     * @return array{0: Doctor, 1: Patient, 2: Patient}
     */
    private static function seed(array $r): array
    {
        $department = $r['departments']->create(new Department(null, 'Kardiyoloji'));
        $doctor = $r['doctors']->create(new Doctor(null, 'Zeynep Demir', 'z@k.test', 'h', (int) $department->id, 'Doç. Dr.', 30));
        $ali = $r['patients']->create(new Patient(null, 'Ali Veli', 'ali@o.test', 'h', '0555'));
        $ayse = $r['patients']->create(new Patient(null, 'Ayşe Kaya', 'ayse@o.test', 'h', '0556'));

        return [$doctor, $ali, $ayse];
    }

    private static function at(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value);
    }

    /**
     * @param callable(): Repositories $factory
     */
    #[DataProvider('implementations')]
    public function testAppointmentRoundTripAndActiveOverlapQuery(callable $factory): void
    {
        $r = $factory();
        [$doctor, $ali] = self::seed($r);
        $now = self::at('2026-11-16 08:00');

        $a = $r['appointments']->save(Appointment::book($ali->id(), $doctor->id(), self::at('2026-11-17 10:00'), self::at('2026-11-17 10:30'), 'Not', $now));
        $b = $r['appointments']->save(Appointment::book($ali->id(), $doctor->id(), self::at('2026-11-17 11:00'), self::at('2026-11-17 11:30'), null, $now));
        $b->cancel($now);
        $r['appointments']->save($b);

        $found = $r['appointments']->find($a->id());
        self::assertSame('Not', $found?->patientNote);
        self::assertSame('2026-11-17 10:30', $found->endsAt->format('Y-m-d H:i'));
        self::assertSame(AppointmentStatus::Cancelled, $r['appointments']->find($b->id())?->status);

        $active = $r['appointments']->activeForDoctorBetween($doctor->id(), self::at('2026-11-17 00:00'), self::at('2026-11-18 00:00'));
        self::assertSame([$a->id], array_map(static fn (Appointment $x): ?int => $x->id, $active), 'İptal edilen randevu aktif sayılmaz');

        // Sınır: [10:30, 11:00) aralığı 10:00-10:30 randevusuyla kesişmez
        self::assertSame([], $r['appointments']->activeForPatientBetween($ali->id(), self::at('2026-11-17 10:30'), self::at('2026-11-17 11:00')));
    }

    /**
     * @param callable(): Repositories $factory
     */
    #[DataProvider('implementations')]
    public function testSearchJoinsNamesAndAppliesFilters(callable $factory): void
    {
        $r = $factory();
        [$doctor, $ali, $ayse] = self::seed($r);
        $now = self::at('2026-11-16 08:00');
        $r['appointments']->save(Appointment::book($ali->id(), $doctor->id(), self::at('2026-11-17 10:00'), self::at('2026-11-17 10:30'), null, $now));
        $r['appointments']->save(Appointment::book($ayse->id(), $doctor->id(), self::at('2026-11-18 10:00'), self::at('2026-11-18 10:30'), null, $now));

        $byTerm = $r['appointments']->search(new AppointmentFilter(term: 'AYŞE'));
        self::assertCount(1, $byTerm);
        self::assertSame('Doç. Dr. Zeynep Demir', $byTerm[0]->doctorName);
        self::assertSame('Kardiyoloji', $byTerm[0]->departmentName);

        $byDay = $r['appointments']->search(new AppointmentFilter(dateFrom: self::at('2026-11-17'), dateTo: self::at('2026-11-17')));
        self::assertSame(['Ali Veli'], array_map(static fn ($d): string => $d->patientName, $byDay));
    }

    /**
     * @param callable(): Repositories $factory
     */
    #[DataProvider('implementations')]
    public function testWaitlistQueueIsFifoWithIdAsTieBreaker(callable $factory): void
    {
        $r = $factory();
        [$doctor, $ali, $ayse] = self::seed($r);
        $sameTime = self::at('2026-11-16 08:00');

        $first = $r['waitlist']->save(new WaitlistEntry(null, $ali->id(), $doctor->id(), null, WaitlistStatus::Waiting, $sameTime));
        $second = $r['waitlist']->save(new WaitlistEntry(null, $ayse->id(), $doctor->id(), null, WaitlistStatus::Waiting, $sameTime));

        self::assertSame([$first->id, $second->id], array_map(static fn (WaitlistEntry $e): ?int => $e->id, $r['waitlist']->waitingQueue($doctor->id())));
        self::assertSame($first->id, $r['waitlist']->openForPatientAndDoctor($ali->id(), $doctor->id())?->id);

        $positions = [];
        foreach ($r['waitlist']->details() as $details) {
            $positions[$details->patientName] = $details->position;
        }
        self::assertSame(['Ali Veli' => 1, 'Ayşe Kaya' => 2], [ 'Ali Veli' => $positions['Ali Veli'], 'Ayşe Kaya' => $positions['Ayşe Kaya']]);
    }

    /**
     * @param callable(): Repositories $factory
     */
    #[DataProvider('implementations')]
    public function testDepartmentLookupIsCaseInsensitiveAndDoctorCarriesDepartmentName(callable $factory): void
    {
        $r = $factory();
        [$doctor] = self::seed($r);

        self::assertNotNull($r['departments']->findByName('  kardiyoloji '));
        self::assertSame('Kardiyoloji', $r['doctors']->find($doctor->id())?->departmentName);
        self::assertCount(1, $r['doctors']->all($doctor->departmentId));
        self::assertSame([], $r['doctors']->all($doctor->departmentId + 99));
    }

    /**
     * @param callable(): Repositories $factory
     */
    #[DataProvider('implementations')]
    public function testSchedulesAndTimeOffsRoundTrip(callable $factory): void
    {
        $r = $factory();
        [$doctor] = self::seed($r);
        $afternoon = $r['schedules']->add(new Schedule(null, $doctor->id(), 1, '13:00', '17:00'));
        $r['schedules']->add(new Schedule(null, $doctor->id(), 1, '09:00', '12:00'));

        $hours = array_map(static fn (Schedule $s): string => $s->startTime . '-' . $s->endTime, $r['schedules']->forDoctor($doctor->id()));
        self::assertSame(['09:00-12:00', '13:00-17:00'], $hours, 'Saat biçimi SS:DD, sıra başlangıca göre');

        $r['schedules']->delete((int) $afternoon->id);
        self::assertNull($r['schedules']->find((int) $afternoon->id));

        $r['timeOffs']->add(new TimeOff(null, $doctor->id(), self::at('2026-11-17 14:00'), self::at('2026-11-17 16:00'), 'Toplantı'));
        self::assertCount(1, $r['timeOffs']->forDoctor($doctor->id(), self::at('2026-11-17 15:30'), self::at('2026-11-17 18:00')));
        self::assertSame([], $r['timeOffs']->forDoctor($doctor->id(), self::at('2026-11-17 16:00'), self::at('2026-11-17 18:00')), 'Bitiş anı dahil değil');
    }

    /**
     * @param callable(): Repositories $factory
     */
    #[DataProvider('implementations')]
    public function testUserLookupAndPatientSearchTreatInputAsPlainText(callable $factory): void
    {
        $r = $factory();
        [, $ali] = self::seed($r);
        $r['users']->create(new User(null, 'Fatma Koç', 'sekreter@k.test', 'h', UserRole::Secretary));
        $r['users']->updatePhoto($ali->id(), 'foto.png');

        self::assertSame(UserRole::Secretary, $r['users']->findByEmail(' SEKRETER@k.test ')?->role);
        self::assertSame('foto.png', $r['patients']->find($ali->id())?->photoPath);
        self::assertNull($r['patients']->find($ali->id() + 999));

        self::assertCount(2, $r['patients']->search(null));
        self::assertCount(1, $r['patients']->search(null, 1));
        self::assertSame(['Ayşe Kaya'], array_map(static fn (Patient $p): string => $p->name, $r['patients']->search('0556')));
        self::assertSame([], $r['patients']->search('%'), '% joker değil, düz karakterdir');
        self::assertSame([], $r['patients']->search("' OR 1=1 -- "), 'SQL enjeksiyonu denemesi');
        self::assertNull($r['users']->findByEmail("' OR 1=1 -- "));
    }
}
