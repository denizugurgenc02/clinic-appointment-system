<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Model\AppointmentFilter;
use App\Model\Enum\AppointmentStatus;
use App\Model\Enum\WaitlistStatus;
use App\Model\WaitlistEntry;
use App\Repository\Contract\AppointmentRepositoryInterface;
use App\Repository\Contract\WaitlistRepositoryInterface;
use App\Service\WaitlistService;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\AppTestCase;

/**
 * Aynı anda çalışan ayrı PHP süreçleriyle yarış durumları (gerçek MySQL kilitleri).
 * Her süreç COMMIT'ten önce 300 ms bekler; kilit eksik olsaydı diğeri eski veriyle karar verirdi.
 */
final class RaceConditionTest extends AppTestCase
{
    private const START = '2026-11-17 10:00';
    private const END = '2026-11-17 10:30';
    /** 08:00'de verilen teklifin süresi 08:30'da dolar */
    private const AFTER_EXPIRY = '2026-11-16 08:31:00';

    protected function useMysql(): bool
    {
        return true;
    }

    public function testTenSimultaneousRequestsForOneSlotProduceOneAppointment(): void
    {
        $doctorId = $this->doctor()->id();
        $jobs = [];
        for ($i = 0; $i < 10; $i++) {
            $jobs[] = ['book', $this->patient()->id(), $doctorId, self::START];
        }

        self::assertEquals(['OK' => 1, 'TAKEN' => 9], array_count_values($this->race($jobs)));
        self::assertSame(1, $this->activeAppointments());
    }

    public function testPatientCannotBookTwoDoctorsAtTheSameTime(): void
    {
        $patientId = $this->patient()->id();

        $results = $this->race([
            ['book', $patientId, $this->doctor('Dr. Bir')->id(), self::START],
            ['book', $patientId, $this->doctor('Dr. İki')->id(), self::START],
        ]);

        self::assertEqualsCanonicalizing(['OK', 'RULE'], $results, 'K7: hastanın saati çakışamaz');
        self::assertSame(1, $this->activeAppointments());
    }

    public function testAcceptingAnOfferRacesWithADirectBooking(): void
    {
        $doctorId = $this->doctor()->id();
        $waiting = $this->patient('Bekleyen Hasta')->id();
        $entryId = $this->offeredEntry($waiting, $doctorId);

        [$accept, $book] = $this->race([
            ['accept', $entryId, $waiting],
            ['book', $this->patient()->id(), $doctorId, self::START],
        ]);

        self::assertEqualsCanonicalizing(['OK', 'TAKEN'], [$accept, $book]);
        self::assertSame(1, $this->activeAppointments());
        self::assertSame(
            $accept === 'OK' ? WaitlistStatus::Accepted : WaitlistStatus::Waiting,
            $this->entry($entryId)->status,
            'Teklifi kaçıran hasta sırasını korur',
        );
    }

    /**
     * 0: ikisi aynı anda. 500 ms: kabul işlemi sürerken (kayıt kilitli, COMMIT edilmemiş) süre kontrolü gelir.
     */
    #[TestWith([0])]
    #[TestWith([500])]
    public function testOfferCannotBeBothAcceptedAndExpired(int $expireDelayMs): void
    {
        $doctorId = $this->doctor()->id();
        $patientId = $this->patient()->id();
        $entryId = $this->offeredEntry($patientId, $doctorId);

        // Sürenin dolduğu an: bir istek hâlâ süre içinde, diğeri süre sonrasında
        [$accept, $expire] = $this->race([
            ['accept', $entryId, $patientId],
            ['expire'],
        ], [static::NOW, self::AFTER_EXPIRY], [0, $expireDelayMs]);

        self::assertSame('OK', $expire);
        self::assertContains($accept, ['OK', 'RULE']);
        self::assertSame($accept === 'OK' ? WaitlistStatus::Accepted : WaitlistStatus::Expired, $this->entry($entryId)->status);
        self::assertSame($accept === 'OK' ? 1 : 0, $this->activeAppointments());
    }

    public function testSimultaneousExpiryChecksOfferTheSlotToOnlyOnePatient(): void
    {
        $doctorId = $this->doctor()->id();
        $first = $this->offeredEntry($this->patient('Birinci')->id(), $doctorId);
        $second = $this->waitingEntry($this->patient('İkinci')->id(), $doctorId);
        $third = $this->waitingEntry($this->patient('Üçüncü')->id(), $doctorId);

        $results = $this->race([['expire'], ['expire'], ['expire']], array_fill(0, 3, self::AFTER_EXPIRY));

        self::assertSame(['OK', 'OK', 'OK'], $results);
        self::assertSame(
            [WaitlistStatus::Expired, WaitlistStatus::Offered, WaitlistStatus::Waiting],
            [$this->entry($first)->status, $this->entry($second)->status, $this->entry($third)->status],
        );
    }

    /**
     * 60 ms: hasta sıradan çıkarken (COMMIT edilmemiş) boşalan slot teklif edilmeye çalışılır.
     */
    #[TestWith([0])]
    #[TestWith([60])]
    public function testPatientLeavingTheQueueIsNotOverwrittenByAnOffer(int $offerDelayMs): void
    {
        $doctorId = $this->doctor()->id();
        $leaving = $this->patient('Ayrılan')->id();
        $leavingEntry = $this->waitingEntry($leaving, $doctorId);
        $nextEntry = $this->waitingEntry($this->patient('Sıradaki')->id(), $doctorId);

        $results = $this->race([
            ['leave', $leavingEntry, $leaving],
            ['offer', $doctorId, self::START, self::END],
        ], delaysMs: [0, $offerDelayMs]);

        self::assertSame(['OK', 'OK'], $results);
        self::assertSame(WaitlistStatus::Declined, $this->entry($leavingEntry)->status);
        self::assertSame(WaitlistStatus::Offered, $this->entry($nextEntry)->status, 'Slot sıradaki hastaya geçer');
    }

    public function testDoubleClickCreatesOneWaitlistEntry(): void
    {
        $doctorId = $this->doctor()->id();
        $patientId = $this->patient()->id();

        $results = $this->race([['join', $patientId, $doctorId], ['join', $patientId, $doctorId]]);

        self::assertEqualsCanonicalizing(['OK', 'RULE'], $results);
        self::assertCount(1, $this->get(WaitlistRepositoryInterface::class)->waitingQueue($doctorId));
    }

    /**
     * İşleri ayrı süreçlerde aynı anda başlatır.
     *
     * @param list<list<int|string>> $jobs
     * @param list<string>|null      $clocks Her sürecin "şimdi"si (varsayılan: NOW)
     * @param list<int>              $delaysMs Her sürecin ortak başlama anına göre gecikmesi (varsayılan: 0)
     * @return list<string> İşlerle aynı sırada sonuçlar
     */
    private function race(array $jobs, ?array $clocks = null, array $delaysMs = []): array
    {
        $script = self::rootPath() . '/tests/Support/race-worker.php';
        $base = microtime(true) + 1.5;
        $running = [];

        foreach ($jobs as $i => $job) {
            $startAt = sprintf('%.6F', $base + ($delaysMs[$i] ?? 0) / 1000);
            $command = [PHP_BINARY, $script, $startAt, $clocks[$i] ?? static::NOW, ...array_map('strval', $job)];
            $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $running[] = [$process, $pipes[1]];
        }

        $results = [];
        foreach ($running as [$process, $output]) {
            $results[] = trim((string) stream_get_contents($output));
            fclose($output);
            proc_close($process);
        }

        return $results;
    }

    private function waitingEntry(int $patientId, int $doctorId): int
    {
        return $this->get(WaitlistService::class)->join($patientId, $doctorId, null)->id();
    }

    private function offeredEntry(int $patientId, int $doctorId): int
    {
        $entryId = $this->waitingEntry($patientId, $doctorId);
        $this->get(WaitlistService::class)->offerFreedSlot($doctorId, self::at(self::START), self::at(self::END));
        self::assertSame(WaitlistStatus::Offered, $this->entry($entryId)->status);

        return $entryId;
    }

    private function entry(int $id): WaitlistEntry
    {
        $entry = $this->get(WaitlistRepositoryInterface::class)->find($id);
        self::assertNotNull($entry);

        return $entry;
    }

    private function activeAppointments(): int
    {
        return count($this->get(AppointmentRepositoryInterface::class)->search(new AppointmentFilter(status: AppointmentStatus::Booked)));
    }
}
