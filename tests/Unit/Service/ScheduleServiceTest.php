<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Model\Enum\SlotStatus;
use App\Model\Enum\UserRole;
use App\Model\Slot;
use App\Model\User;
use App\Repository\Contract\AppointmentRepositoryInterface;
use App\Repository\Contract\DoctorRepositoryInterface;
use App\Service\AppointmentService;
use App\Service\Exception\AccessDeniedException;
use App\Service\Exception\DomainRuleException;
use App\Service\Exception\ValidationException;
use App\Service\ScheduleService;
use App\Service\SlotService;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\AppTestCase;

final class ScheduleServiceTest extends AppTestCase
{
    private ScheduleService $schedules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->schedules = $this->get(ScheduleService::class);
    }

    public function testOverlappingRowOnTheSameDayIsRejected(): void
    {
        $doctor = $this->doctor(rows: [[1, '09:00', '12:00']]);

        // Farklı gün ve öğleden sonra satırı sorun değil
        $this->schedules->addRow($doctor->id(), 2, '09:00', '12:00', $doctor);
        $this->schedules->addRow($doctor->id(), 1, '13:00', '17:00', $doctor);

        $this->expectException(DomainRuleException::class);
        $this->expectExceptionMessage('çakışıyor');

        $this->schedules->addRow($doctor->id(), 1, '11:30', '13:30', $doctor);
    }

    public function testInvalidTimesAreReportedPerField(): void
    {
        $doctor = $this->doctor(rows: [[1, '09:00', '12:00']]);

        try {
            $this->schedules->addRow($doctor->id(), 8, '25:00', '10:00', $doctor);
            self::fail('Doğrulama hatası bekleniyordu');
        } catch (ValidationException $e) {
            self::assertEqualsCanonicalizing(['day_of_week', 'start_time'], array_keys($e->errors()));
        }
    }

    public function testAddingTimeOffReportsConflictingAppointments(): void
    {
        $doctor = $this->doctor();
        $this->get(AppointmentService::class)->book($this->patient()->id(), $doctor->id(), self::at('2026-11-18 10:00'));

        $result = $this->schedules->addTimeOff($doctor->id(), self::at('2026-11-18 00:00'), self::at('2026-11-19 00:00'), 'İzin');

        self::assertCount(1, $result['conflicts'], 'Sekreter, izne denk gelen randevu için uyarılmalı');
    }

    public function testDoctorManagesOnlyOwnSchedule(): void
    {
        $me = $this->doctor('Dr. Ben', rows: [[1, '09:00', '12:00']]);
        $other = $this->doctor('Dr. Başka', rows: [[1, '09:00', '12:00']]);
        $otherRow = $this->schedules->schedules($other->id())[0];

        $attempts = [
            'satır ekleme' => fn () => $this->schedules->addRow($other->id(), 2, '09:00', '12:00', $me),
            'satır silme' => fn () => $this->schedules->deleteRow((int) $otherRow->id, $me),
            'randevu süresi' => fn () => $this->schedules->changeSlotMinutes($other->id(), 45, $me),
        ];
        foreach ($attempts as $name => $attempt) {
            try {
                $attempt();
                self::fail($name . ' reddedilmeliydi');
            } catch (AccessDeniedException) {
            }
        }

        self::assertEquals([$otherRow], $this->schedules->schedules($other->id()), 'Diğer doktorun takvimi değişmemeli');
        self::assertSame(30, $this->get(DoctorRepositoryInterface::class)->find($other->id())?->slotMinutes);
    }

    public function testSecretaryManagesEveryDoctorButPatientManagesNone(): void
    {
        $doctor = $this->doctor(rows: [[1, '09:00', '12:00']]);
        $secretary = new User(999, 'Sekreter', 's@test.local', 'x', UserRole::Secretary);

        $this->schedules->changeSlotMinutes($doctor->id(), 20, $secretary);
        self::assertSame(20, $this->get(DoctorRepositoryInterface::class)->find($doctor->id())?->slotMinutes);

        $this->expectException(AccessDeniedException::class);
        $this->schedules->changeSlotMinutes($doctor->id(), 40, $this->patient());
    }

    public function testSlotsFollowTheDoctorsOwnScheduleChanges(): void
    {
        $doctor = $this->doctor(rows: [[2, '09:00', '10:00']]);

        $row = $this->schedules->addRow($doctor->id(), 2, '13:00', '14:00', $doctor);
        self::assertSame(['09:00', '09:30', '13:00', '13:30'], $this->tuesdayTimes($doctor->id()));

        $this->schedules->deleteRow((int) $row->id, $doctor);
        $this->schedules->changeSlotMinutes($doctor->id(), 20, $doctor);
        self::assertSame(['09:00', '09:20', '09:40'], $this->tuesdayTimes($doctor->id()));
    }

    public function testChangingSlotLengthKeepsAppointmentsAndBlocksPartlyOverlappingSlots(): void
    {
        $doctor = $this->doctor(rows: [[2, '09:00', '11:00']]);
        $appointment = $this->get(AppointmentService::class)->book($this->patient()->id(), $doctor->id(), self::at('2026-11-17 09:30'));

        $this->schedules->changeSlotMinutes($doctor->id(), 20, $doctor);

        $unchanged = $this->get(AppointmentRepositoryInterface::class)->find($appointment->id());
        self::assertSame('09:30-10:00', $unchanged?->startsAt->format('H:i') . '-' . $unchanged?->endsAt->format('H:i'));

        // 09:20-09:40 ve 09:40-10:00 slotları 09:30-10:00 randevusuyla kesişir
        $booked = array_filter($this->tuesday($doctor->id()), static fn (Slot $s): bool => $s->status === SlotStatus::Booked);
        self::assertSame(['09:20', '09:40'], array_values(array_map(static fn (Slot $s): string => $s->start->format('H:i'), $booked)));

        $this->expectException(DomainRuleException::class);
        $this->get(AppointmentService::class)->book($this->patient()->id(), $doctor->id(), self::at('2026-11-17 09:20'));
    }

    #[TestWith([4, false])]
    #[TestWith([5, true])]
    #[TestWith([120, true])]
    #[TestWith([121, false])]
    public function testSlotLengthLimits(int $minutes, bool $accepted): void
    {
        $doctor = $this->doctor();

        if (!$accepted) {
            $this->expectException(ValidationException::class);
        }

        self::assertSame($minutes, $this->schedules->changeSlotMinutes($doctor->id(), $minutes, $doctor)->slotMinutes);
    }

    /**
     * @return list<Slot>
     */
    private function tuesday(int $doctorId): array
    {
        $doctor = $this->get(DoctorRepositoryInterface::class)->find($doctorId);
        self::assertNotNull($doctor);

        return $this->get(SlotService::class)->weekGrid($doctor, self::at('2026-11-17'))['2026-11-17'];
    }

    /**
     * @return list<string>
     */
    private function tuesdayTimes(int $doctorId): array
    {
        return array_map(static fn (Slot $s): string => $s->start->format('H:i'), $this->tuesday($doctorId));
    }
}
