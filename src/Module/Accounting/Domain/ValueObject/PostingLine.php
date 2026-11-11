<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Одна сторона будущей проводки: счёт, сумма, валюта и аналитика.
 *
 * Ровно одна из сумм `debit`/`credit` положительна; суммы — в минорных
 * единицах валюты, float запрещён.
 */
final readonly class PostingLine
{
    public string $currency;

    public function __construct(
        public int $accountId,
        public int $debit = 0,
        public int $credit = 0,
        string $currency = 'RUB',
        public ?string $memo = null,
        public ?int $counterpartyId = null,
        public ?int $dealId = null,
    ) {
        if ($accountId < 1) {
            throw new InvalidArgumentException('Posting line account id must be positive.');
        }
        if ($debit < 0 || $credit < 0) {
            throw new InvalidArgumentException('Posting line amounts must not be negative.');
        }
        if (($debit > 0) === ($credit > 0)) {
            throw new InvalidArgumentException('Posting line must contain exactly one of debit or credit.');
        }
        $currency = strtoupper($currency);
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('Posting line currency must be a 3-letter ISO code.');
        }

        $this->currency = $currency;
    }

    public function isDebit(): bool
    {
        return $this->debit > 0;
    }

    public function getAmount(): int
    {
        return max($this->debit, $this->credit);
    }
}
