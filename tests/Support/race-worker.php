<?php

declare(strict_types=1);

/*
 * Yarış testlerinin alt süreci: ayrı bir HTTP isteği gibi, kendi veritabanı bağlantısıyla tek bir işlem yapar.
 *
 * Kullanım: php race-worker.php <başlama-zamanı(unix)> <şimdi> <işlem> <parametreler...>
 *   book   <hasta-id> <doktor-id> <başlangıç>
 *   join   <hasta-id> <doktor-id>
 *   accept <kayıt-id> <hasta-id>
 *   leave  <kayıt-id> <hasta-id>
 *   offer  <doktor-id> <başlangıç> <bitiş>
 *   expire
 * Çıktı:    OK | TAKEN (slot dolu) | RULE (iş kuralı reddetti) | ERROR:<mesaj>
 */

use App\Core\Application;
use App\Core\Clock\FrozenClock;
use App\Model\User;
use App\Repository\Contract\TransactionManagerInterface;
use App\Repository\Contract\UserRepositoryInterface;
use App\Repository\Mysql\PdoTransactionManager;
use App\Service\AppointmentService;
use App\Service\Exception\SlotAlreadyTakenException;
use App\Service\WaitlistService;
use Tests\Support\SlowCommitTransactionManager;
use Tests\Support\TestDatabase;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

[, $startAt, $now, $action] = $argv + array_fill(0, 4, '');
$args = array_slice($argv, 4);

$app = new Application(dirname(__DIR__, 2), ['database' => ['name' => TestDatabase::name()]], FrozenClock::at($now));
$c = $app->container();
$c->singleton(TransactionManagerInterface::class, static fn ($c): TransactionManagerInterface => new SlowCommitTransactionManager(
    new PdoTransactionManager($c->get(PDO::class)),
    300_000,
));

$user = static fn (string $id): User => $c->get(UserRepositoryInterface::class)->find((int) $id)
    ?? throw new RuntimeException('Kullanıcı yok');
$at = static fn (string $value): DateTimeImmutable => new DateTimeImmutable($value);
$appointments = $c->get(AppointmentService::class);
$waitlist = $c->get(WaitlistService::class);

time_sleep_until((float) $startAt);

try {
    match ($action) {
        'book' => $appointments->book((int) $args[0], (int) $args[1], $at($args[2])),
        'join' => $waitlist->join((int) $args[0], (int) $args[1], null),
        'accept' => $waitlist->accept((int) $args[0], $user($args[1])),
        'leave' => $waitlist->leave((int) $args[0], $user($args[1])),
        'offer' => $waitlist->offerFreedSlot((int) $args[0], $at($args[1]), $at($args[2])),
        'expire' => $waitlist->expireStale(),
        default => throw new InvalidArgumentException('Bilinmeyen işlem: ' . $action),
    };
    echo 'OK';
} catch (SlotAlreadyTakenException) {
    echo 'TAKEN';
} catch (DomainException) {
    echo 'RULE';
} catch (Throwable $e) {
    echo 'ERROR:' . $e->getMessage();
}
