<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\ValueObject;

/**
 * Сумма и количество сделок колонки kanban в разрезе валюты.
 *
 * Суммы хранятся в минорных единицах валюты `currency`; смешивать валюты
 * в одном значении нельзя — конвертация выполняется отдельно.
 */
final readonly class DealStageTotals
{
    public function __construct(
        public int $stageId,
        public string $currency,
        public int $amount,
        public int $count,
    ) {
    }

    /**
     * @return array{stageId: int, currency: string, amount: int, count: int}
     */
    public function toArray(): array
    {
        return [
            'stageId' => $this->stageId,
            'currency' => $this->currency,
            'amount' => $this->amount,
            'count' => $this->count,
        ];
    }
}
