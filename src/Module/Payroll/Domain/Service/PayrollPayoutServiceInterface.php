<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Service;

use DateTimeImmutable;

interface PayrollPayoutServiceInterface
{
    /**
     * @return array{transactionId: int, amount: int, date: DateTimeImmutable}
     */
    public function pay(
        string $sourceType,
        int $sourceId,
        int $walletId,
        ?DateTimeImmutable $date = null,
        ?int $categoryId = null,
        ?int $amount = null,
        string $description = 'Выплата ФОТ',
    ): array;
}
