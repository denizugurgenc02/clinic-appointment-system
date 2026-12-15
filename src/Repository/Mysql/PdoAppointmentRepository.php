<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use App\Model\Appointment;
use App\Model\AppointmentDetails;
use App\Model\AppointmentFilter;
use App\Model\Enum\AppointmentStatus;
use App\Repository\Contract\AppointmentRepositoryInterface;
use App\Service\Exception\SlotAlreadyTakenException;
use DateTimeImmutable;
use PDOException;

final class PdoAppointmentRepository implements AppointmentRepositoryInterface
{
    private const COLUMNS = 'a.id, a.patient_id, a.doctor_id, a.starts_at, a.ends_at, a.status, a.patient_note, '
        . 'a.created_at, a.cancelled_at';

    private const DUPLICATE_KEY = 1062;

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?Appointment
    {
        $row = $this->db->one(
            'SELECT ' . self::COLUMNS . ' FROM appointments a WHERE a.id = ?' . $this->db->lock('a'),
            [$id],
        );

        return $row === null ? null : self::hydrate($row);
    }

    public function save(Appointment $appointment): Appointment
    {
        if ($appointment->id === null) {
            $appointment->id = $this->insert($appointment);
        } else {
            // Randevunun yalnızca durumu değişebilir; diğer alanlar modelde salt okunurdur
            $this->db->execute(
                'UPDATE appointments SET status = ?, cancelled_at = ? WHERE id = ?',
                [$appointment->status->value, Row::formatDate($appointment->cancelledAt), $appointment->id],
            );
        }

        return $appointment;
    }

    public function activeForDoctorBetween(int $doctorId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->active('a.doctor_id = ?', $doctorId, $from, $to);
    }

    public function activeForPatientBetween(int $patientId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->active('a.patient_id = ?', $patientId, $from, $to);
    }

    public function search(AppointmentFilter $filter): array
    {
        $where = [];
        $params = [];

        $term = trim((string) $filter->term);
        if ($term !== '') {
            $where[] = '(pu.name LIKE ? OR pu.email LIKE ?)';
            $params = [Row::contains($term), Row::contains($term)];
        }

        $conditions = [
            'a.id = ?' => $filter->appointmentId,
            'a.patient_id = ?' => $filter->patientId,
            'a.doctor_id = ?' => $filter->doctorId,
            'd.department_id = ?' => $filter->departmentId,
            'a.status = ?' => $filter->status?->value,
            'a.starts_at >= ?' => Row::formatDate($filter->dateFrom?->setTime(0, 0)),
            'a.starts_at < ?' => Row::formatDate($filter->dateTo?->setTime(0, 0)->modify('+1 day')),
        ];
        foreach ($conditions as $condition => $value) {
            if ($value !== null) {
                $where[] = $condition;
                $params[] = $value;
            }
        }

        $rows = $this->db->all(
            'SELECT ' . self::COLUMNS . <<<'SQL'
                , pu.name AS patient_name, pu.email AS patient_email, p.phone AS patient_phone,
                       TRIM(CONCAT(d.title, ' ', du.name)) AS doctor_name,
                       dep.id AS department_id, dep.name AS department_name
                FROM appointments a
                JOIN patients p ON p.user_id = a.patient_id
                JOIN users pu ON pu.id = p.user_id
                JOIN doctors d ON d.user_id = a.doctor_id
                JOIN users du ON du.id = d.user_id
                JOIN departments dep ON dep.id = d.department_id
                SQL
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY a.starts_at, a.id',
            $params,
        );

        return array_map(static fn (array $row): AppointmentDetails => new AppointmentDetails(
            self::hydrate($row),
            Row::string($row, 'patient_name'),
            Row::string($row, 'patient_email'),
            Row::string($row, 'patient_phone'),
            Row::string($row, 'doctor_name'),
            Row::int($row, 'department_id'),
            Row::string($row, 'department_name'),
        ), $rows);
    }

    private function insert(Appointment $appointment): int
    {
        try {
            return $this->db->insert(
                <<<'SQL'
                INSERT INTO appointments
                    (patient_id, doctor_id, starts_at, ends_at, status, patient_note, created_at, cancelled_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                SQL,
                [
                    $appointment->patientId,
                    $appointment->doctorId,
                    Row::formatDate($appointment->startsAt),
                    Row::formatDate($appointment->endsAt),
                    $appointment->status->value,
                    $appointment->patientNote,
                    Row::formatDate($appointment->createdAt),
                    Row::formatDate($appointment->cancelledAt),
                ],
            );
        } catch (PDOException $e) {
            // Son savunma: kilit atlansa bile uq_appointments_active_slot ikinci aktif randevuyu reddeder (K6)
            if (($e->errorInfo[1] ?? null) === self::DUPLICATE_KEY) {
                throw new SlotAlreadyTakenException('Seçtiğiniz saat az önce doldu. Lütfen başka bir saat seçin.', 0, $e);
            }
            throw $e;
        }
    }

    /**
     * @param 'a.doctor_id = ?'|'a.patient_id = ?' $owner
     * @return list<Appointment>
     */
    private function active(string $owner, int $id, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->db->all(
            'SELECT ' . self::COLUMNS . ' FROM appointments a WHERE ' . $owner
            . " AND a.status = 'booked' AND a.starts_at < ? AND a.ends_at > ? ORDER BY a.starts_at",
            [$id, Row::formatDate($to), Row::formatDate($from)],
        );

        return array_map(self::hydrate(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Appointment
    {
        return new Appointment(
            Row::int($row, 'id'),
            Row::int($row, 'patient_id'),
            Row::int($row, 'doctor_id'),
            Row::date($row, 'starts_at'),
            Row::date($row, 'ends_at'),
            AppointmentStatus::from(Row::string($row, 'status')),
            Row::nullableString($row, 'patient_note'),
            Row::date($row, 'created_at'),
            Row::nullableDate($row, 'cancelled_at'),
        );
    }
}
