<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Repository\Contract\TransactionManagerInterface;
use Closure;

/**
 * Yarış testleri için: iş bittikten sonra, COMMIT'ten önce bekler. Bu sürede değişiklik diğer süreçlere
 * görünmez; satırı kilitlemeden okuyan bir işlem eski veriyle karar verir ve test kırılır.
 */
final class SlowCommitTransactionManager implements TransactionManagerInterface
{
    public function __construct(
        private readonly TransactionManagerInterface $inner,
        private readonly int $delayMicroseconds,
    ) {
    }

    public function run(Closure $work): mixed
    {
        return $this->inner->run(function () use ($work): mixed {
            $result = $work();
            usleep($this->delayMicroseconds);

            return $result;
        });
    }
}
