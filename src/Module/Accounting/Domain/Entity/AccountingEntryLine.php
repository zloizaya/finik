<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Строка проводки: ровно одна сторона — дебет или кредит, обе суммы
 * неотрицательные. Равенство сумм по заголовку проверяет PostingService.
 */
#[Entity(table: 'accounting_entry_lines')]
class AccountingEntryLine
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $entryId;

    #[Column(type: 'bigInteger')]
    private int $accountId;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $debit = 0;

    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $credit = 0;

    #[Column(type: 'string(3)')]
    private string $currency;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $memo = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $dealId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        int $entryId,
        int $accountId,
        int $debit = 0,
        int $credit = 0,
        string $currency = 'RUB',
        ?string $memo = null,
        ?int $counterpartyId = null,
        ?int $dealId = null,
    ) {
        if ($entryId < 1 || $accountId < 1) {
            throw new InvalidArgumentException('Accounting entry line ids must be positive.');
        }
        if ($debit < 0 || $credit < 0) {
            throw new InvalidArgumentException('Accounting entry line amounts must not be negative.');
        }
        if (($debit > 0) === ($credit > 0)) {
            throw new InvalidArgumentException(
                'Accounting entry line must contain exactly one of debit or credit.',
            );
        }
        $currency = strtoupper($currency);
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('Accounting entry line currency must be a 3-letter ISO code.');
        }

        $this->entryId = $entryId;
        $this->accountId = $accountId;
        $this->debit = $debit;
        $this->credit = $credit;
        $this->currency = $currency;
        $this->memo = $memo;
        $this->counterpartyId = $counterpartyId;
        $this->dealId = $dealId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntryId(): int
    {
        return $this->entryId;
    }

    public function getAccountId(): int
    {
        return $this->accountId;
    }

    public function getDebit(): int
    {
        return $this->debit;
    }

    public function getCredit(): int
    {
        return $this->credit;
    }

    public function isDebit(): bool
    {
        return $this->debit > 0;
    }

    /** Сумма строки: дебет или кредит (вторая сторона всегда нулевая). */
    public function getAmount(): int
    {
        return max($this->debit, $this->credit);
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getMemo(): ?string
    {
        return $this->memo;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getDealId(): ?int
    {
        return $this->dealId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function changeMemo(?string $memo): void
    {
        $this->memo = $memo;
    }
}
