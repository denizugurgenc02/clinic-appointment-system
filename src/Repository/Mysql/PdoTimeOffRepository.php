<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use App\Model\TimeOff;
use App\Repository\Contract\TimeOffRepositoryInterface;
use DateTimeImmutable;

final class PdoTimeOffRepository implements TimeOffRepositoryInterface
{
    private const SELECT = 'SELECT t.id, t.doctor_id, t.starts_at, t.ends_at, t.reason FROM time_off t';

    public function __construct(private readonly Database $db)
    {
    }

    public function forDoctor(int $doctorId, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array
    {
        $where = ' WHERE t.doctor_id = ?';
        $params = [$doctorId];

        if ($from !== null && $to !== null) {
            // İki aralık, her biri diğeri bitmeden başlıyorsa kesişir
            $where .= ' AND t.starts_at < ? AND t.ends_at > ?';
            $params[] = Row::formatDate($to);
            $params[] = Row::formatDate($from);
        }

        return array_map(self::hydrate(...), $this->db->all(self::SELECT . $where . ' ORDER BY t.starts_at, t.id', $params));
    }

    public function find(int $id): ?TimeOff
    {
        $row = $this->db->one(self::SELECT . ' WHERE t.id = ?' . $this->db->lock('t'), [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function add(TimeOff $timeOff): TimeOff
    {
        $timeOff->id = $this->db->insert(
            'INSERT INTO time_off (doctor_id, starts_at, ends_at, reason) VALUES (?, ?, ?, ?)',
            [$timeOff->doctorId, Row::formatDate($timeOff->startsAt), Row::formatDate($timeOff->endsAt), $timeOff->reason],
        );

        return $timeOff;
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM time_off WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): TimeOff
    {
        return new TimeOff(
            Row::int($row, 'id'),
            Row::int($row, 'doctor_id'),
            Row::date($row, 'starts_at'),
            Row::date($row, 'ends_at'),
            Row::string($row, 'reason'),
        );
    }
}
