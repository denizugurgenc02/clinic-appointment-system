<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use App\Model\Enum\WaitlistStatus;
use App\Model\WaitlistDetails;
use App\Model\WaitlistEntry;
use App\Repository\Contract\WaitlistRepositoryInterface;
use DateTimeImmutable;

final class PdoWaitlistRepository implements WaitlistRepositoryInterface
{
    private const COLUMNS = 'w.id, w.patient_id, w.doctor_id, w.desired_date, w.status, w.created_at, '
        . 'w.offered_starts_at, w.offered_ends_at, w.offer_expires_at';

    private const SELECT = 'SELECT ' . self::COLUMNS . ' FROM waitlist w';

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?WaitlistEntry
    {
        return $this->first(self::SELECT . ' WHERE w.id = ?' . $this->db->lock('w'), [$id]);
    }

    public function save(WaitlistEntry $entry): WaitlistEntry
    {
        $state = [
            $entry->status->value,
            Row::formatDate($entry->offeredStartsAt),
            Row::formatDate($entry->offeredEndsAt),
            Row::formatDate($entry->offerExpiresAt),
        ];

        if ($entry->id === null) {
            $entry->id = $this->db->insert(
                <<<'SQL'
                INSERT INTO waitlist
                    (status, offered_starts_at, offered_ends_at, offer_expires_at, patient_id, doctor_id, desired_date, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                SQL,
                [
                    ...$state,
                    $entry->patientId,
                    $entry->doctorId,
                    Row::formatDate($entry->desiredDate, Row::DATE),
                    Row::formatDate($entry->createdAt),
                ],
            );
        } else {
            $this->db->execute(
                'UPDATE waitlist SET status = ?, offered_starts_at = ?, offered_ends_at = ?, offer_expires_at = ? WHERE id = ?',
                [...$state, $entry->id],
            );
        }

        return $entry;
    }

    public function openForPatientAndDoctor(int $patientId, int $doctorId): ?WaitlistEntry
    {
        return $this->first(
            self::SELECT . " WHERE w.patient_id = ? AND w.doctor_id = ? AND w.status IN ('waiting', 'offered') LIMIT 1",
            [$patientId, $doctorId],
        );
    }

    public function waitingQueue(int $doctorId): array
    {
        // Kilit: teklif yazılırken hasta aynı anda sıradan çıkamaz. Yabancı anahtar denetimi bunu çoğu durumda
        // dolaylı olarak da engeller; doğruluk o yan etkiye bırakılmasın diye kilit burada açıkça istenir
        return $this->entries(
            self::SELECT . " WHERE w.doctor_id = ? AND w.status = 'waiting' ORDER BY w.created_at, w.id" . $this->db->lock('w'),
            [$doctorId],
        );
    }

    public function offeredForSlot(int $doctorId, DateTimeImmutable $start): ?WaitlistEntry
    {
        return $this->first(
            self::SELECT . " WHERE w.doctor_id = ? AND w.status = 'offered' AND w.offered_starts_at = ? LIMIT 1",
            [$doctorId, Row::formatDate($start)],
        );
    }

    public function expiredOffers(DateTimeImmutable $now): array
    {
        // Kilit: hasta tam bu anda kabul ediyorsa biri diğerini bekler; kabul edilmiş teklif "süresi doldu" yapılmaz
        return $this->entries(
            self::SELECT . " WHERE w.status = 'offered' AND w.offer_expires_at <= ? ORDER BY w.created_at, w.id" . $this->db->lock('w'),
            [Row::formatDate($now)],
        );
    }

    public function details(?int $patientId = null, bool $onlyOpen = false): array
    {
        $where = [];
        $params = [];
        if ($patientId !== null) {
            $where[] = 'w.patient_id = ?';
            $params[] = $patientId;
        }
        if ($onlyOpen) {
            $where[] = "w.status IN ('waiting', 'offered')";
        }

        // queue: her doktorun sırasını ayrı ayrı numaralar (1 = sıradaki)
        $rows = $this->db->all(
            'SELECT ' . self::COLUMNS . <<<'SQL'
                , pu.name AS patient_name, TRIM(CONCAT(d.title, ' ', du.name)) AS doctor_name,
                       dep.name AS department_name, queue.position
                FROM waitlist w
                JOIN users pu ON pu.id = w.patient_id
                JOIN doctors d ON d.user_id = w.doctor_id
                JOIN users du ON du.id = d.user_id
                JOIN departments dep ON dep.id = d.department_id
                LEFT JOIN (
                    SELECT id, ROW_NUMBER() OVER (PARTITION BY doctor_id ORDER BY created_at, id) AS position
                    FROM waitlist
                    WHERE status = 'waiting'
                ) queue ON queue.id = w.id
                SQL
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY w.created_at DESC, w.id DESC',
            $params,
        );

        return array_map(static fn (array $row): WaitlistDetails => new WaitlistDetails(
            self::hydrate($row),
            Row::string($row, 'patient_name'),
            Row::string($row, 'doctor_name'),
            Row::string($row, 'department_name'),
            Row::nullableInt($row, 'position'),
        ), $rows);
    }

    /**
     * @param list<int|string|null> $params
     */
    private function first(string $sql, array $params): ?WaitlistEntry
    {
        return $this->entries($sql, $params)[0] ?? null;
    }

    /**
     * @param list<int|string|null> $params
     * @return list<WaitlistEntry>
     */
    private function entries(string $sql, array $params): array
    {
        return array_map(self::hydrate(...), $this->db->all($sql, $params));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): WaitlistEntry
    {
        return new WaitlistEntry(
            Row::int($row, 'id'),
            Row::int($row, 'patient_id'),
            Row::int($row, 'doctor_id'),
            Row::nullableDate($row, 'desired_date'),
            WaitlistStatus::from(Row::string($row, 'status')),
            Row::date($row, 'created_at'),
            Row::nullableDate($row, 'offered_starts_at'),
            Row::nullableDate($row, 'offered_ends_at'),
            Row::nullableDate($row, 'offer_expires_at'),
        );
    }
}
