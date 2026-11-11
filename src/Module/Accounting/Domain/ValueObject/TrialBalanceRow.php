<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\ValueObject;

use App\Module\Accounting\Domain\Enum\AccountType;

/**
 * Строка оборотно-сальдовой ведомости по счёту и валюте.
 *
 * Все суммы — в минорных единицах указанной валюты.
 */
final readonly class TrialBalanceRow
{
    public function __construct(
        public int $accountId,
        public string $code,
        public string $name,
        public AccountType $accountType,
        public string $currency,
        public int $openingDebit,
        public int $openingCredit,
        public int $turnoverDebit,
        public int $turnoverCredit,
        public int $closingDebit,
        public int $closingCredit,
    ) {}

    /**
     * @return array{
     *     accountId: int,
     *     code: string,
     *     name: string,
     *     accountType: string,
     *     currency: string,
     *     openingDebit: int,
     *     openingCredit: int,
     *     turnoverDebit: int,
     *     turnoverCredit: int,
     *     closingDebit: int,
     *     closingCredit: int
     * }
     */
    public function toArray(): array
    {
        return [
            'accountId' => $this->accountId,
            'code' => $this->code,
            'name' => $this->name,
            'accountType' => $this->accountType->value,
            'currency' => $this->currency,
            'openingDebit' => $this->openingDebit,
            'openingCredit' => $this->openingCredit,
            'turnoverDebit' => $this->turnoverDebit,
            'turnoverCredit' => $this->turnoverCredit,
            'closingDebit' => $this->closingDebit,
            'closingCredit' => $this->closingCredit,
        ];
    }
}
