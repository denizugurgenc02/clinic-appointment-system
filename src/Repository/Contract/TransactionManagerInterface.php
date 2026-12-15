<?php

declare(strict_types=1);

namespace App\Repository\Contract;

use Closure;

/**
 * "Kontrol et + kaydet" işlemlerini atomik çalıştırır.
 *
 * Kural: işlem içinde find() ile okunan satır, işlem bitene kadar kilitli kalır. Aynı satırı isteyen
 * ikinci işlem bekler ve sonra güncel veriyi görür. MySQL uygulaması: PdoTransactionManager.
 *
 * $work, deadlock durumunda baştan yeniden çalıştırılabilir; içinde veritabanı dışında yan etki olmamalıdır.
 *
 * İç içe çağrılar tek bir dış işlemin parçası sayılır.
 */
interface TransactionManagerInterface
{
    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function run(Closure $work): mixed;
}
