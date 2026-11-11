<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Service;

use App\Module\Accounting\Domain\ValueObject\TrialBalanceRow;
use DateTimeImmutable;

interface TrialBalanceServiceInterface
{
    /**
     * Обороты и остатки по счетам за период.
     *
     * @return list<TrialBalanceRow>
     */
    public function getTrialBalance(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $currency = null,
    ): array;
}
