<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Entity;

use App\Module\Accounting\Domain\Enum\AccountingEventType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Правило автоматической проводки по событию.
 *
 * `apply_vat` включает отдельную НДС-строку; ставка задаётся в базисных
 * пунктах (2000 = 20%).
 */
#[Entity(table: 'accounting_rules')]
class AccountingRule
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(32)')]
    private string $eventType;

    #[Column(type: 'bigInteger')]
    private int $debitAccountId;

    #[Column(type: 'bigInteger')]
    private int $creditAccountId;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $vatAccountId = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $vatRateBp = null;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $applyVat = false;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        AccountingEventType $eventType,
        int $debitAccountId,
        int $creditAccountId,
        ?int $vatAccountId = null,
        ?int $vatRateBp = null,
        bool $applyVat = false,
        bool $isActive = true,
    ) {
        if ($debitAccountId < 1 || $creditAccountId < 1) {
            throw new InvalidArgumentException('Accounting rule account ids must be positive.');
        }
        if ($vatRateBp !== null && $vatRateBp < 0) {
            throw new InvalidArgumentException('Accounting rule VAT rate must not be negative.');
        }

        $this->eventType = $eventType->value;
        $this->debitAccountId = $debitAccountId;
        $this->creditAccountId = $creditAccountId;
        $this->vatAccountId = $vatAccountId;
        $this->vatRateBp = $vatRateBp;
        $this->applyVat = $applyVat;
        $this->isActive = $isActive;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEventType(): AccountingEventType
    {
        return AccountingEventType::from($this->eventType);
    }

    public function getDebitAccountId(): int
    {
        return $this->debitAccountId;
    }

    public function getCreditAccountId(): int
    {
        return $this->creditAccountId;
    }

    public function getVatAccountId(): ?int
    {
        return $this->vatAccountId;
    }

    public function getVatRateBp(): ?int
    {
        return $this->vatRateBp;
    }

    public function isApplyVat(): bool
    {
        return $this->applyVat;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeAccounts(int $debitAccountId, int $creditAccountId): void
    {
        if ($debitAccountId < 1 || $creditAccountId < 1) {
            throw new InvalidArgumentException('Accounting rule account ids must be positive.');
        }

        $this->debitAccountId = $debitAccountId;
        $this->creditAccountId = $creditAccountId;
        $this->touch();
    }

    public function changeVat(?int $vatAccountId, ?int $vatRateBp, bool $applyVat): void
    {
        if ($vatRateBp !== null && $vatRateBp < 0) {
            throw new InvalidArgumentException('Accounting rule VAT rate must not be negative.');
        }

        $this->vatAccountId = $vatAccountId;
        $this->vatRateBp = $vatRateBp;
        $this->applyVat = $applyVat;
        $this->touch();
    }

    public function setActive(bool $isActive): void
    {
        $this->isActive = $isActive;
        $this->touch();
    }

    public function activate(): void
    {
        $this->setActive(true);
    }

    public function deactivate(): void
    {
        $this->setActive(false);
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
