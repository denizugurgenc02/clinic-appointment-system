<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use App\Model\Schedule;
use App\Repository\Contract\ScheduleRepositoryInterface;

final class PdoScheduleRepository implements ScheduleRepositoryInterface
{
    /** TIME sütunu "09:00:00" döner; model "09:00" bekler */
    private const SELECT = <<<'SQL'
        SELECT s.id, s.doctor_id, s.day_of_week,
               TIME_FORMAT(s.start_time, '%H:%i') AS start_time,
               TIME_FORMAT(s.end_time, '%H:%i') AS end_time
        FROM schedules s
        SQL;

    public function __construct(private readonly Database $db)
    {
    }

    public function forDoctor(int $doctorId): array
    {
        return array_map(self::hydrate(...), $this->db->all(
            self::SELECT . ' WHERE s.doctor_id = ? ORDER BY s.day_of_week, s.start_time',
            [$doctorId],
        ));
    }

    public function find(int $id): ?Schedule
    {
        $row = $this->db->one(self::SELECT . ' WHERE s.id = ?' . $this->db->lock('s'), [$id]);

        return $row === null ? null : self::hydrate($row);
    }

    public function add(Schedule $schedule): Schedule
    {
        $schedule->id = $this->db->insert(
            'INSERT INTO schedules (doctor_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)',
            [$schedule->doctorId, $schedule->dayOfWeek, $schedule->startTime, $schedule->endTime],
        );

        return $schedule;
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM schedules WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Schedule
    {
        return new Schedule(
            Row::int($row, 'id'),
            Row::int($row, 'doctor_id'),
            Row::int($row, 'day_of_week'),
            Row::string($row, 'start_time'),
            Row::string($row, 'end_time'),
        );
    }
}
