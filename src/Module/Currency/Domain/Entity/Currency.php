<?php

declare(strict_types=1);

namespace App\Module\Currency\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Валюта справочника (ISO 4217).
 *
 * Первичный ключ — код валюты; `minorUnits` задаёт масштаб хранения сумм
 * (0..4), поэтому смена кода запрещена.
 */
#[Entity(table: 'currencies')]
class Currency
{
    #[Column(type: 'string(3)', primary: true)]
    private string $code;

    #[Column(type: 'string(128)')]
    private string $name;

    #[Column(type: 'string(8)', nullable: true)]
    private ?string $symbol = null;

    #[Column(type: 'smallInteger', defaultValue: 2)]
    private int $minorUnits = 2;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $sortOrder = 0;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $code,
        string $name,
        ?string $symbol = null,
        int $minorUnits = 2,
        bool $isActive = true,
        int $sortOrder = 0,
    ) {
        $code = strtoupper(trim($code));
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw new InvalidArgumentException('Currency code must be a 3-letter ISO 4217 code.');
        }
        if (trim($name) === '') {
            throw new InvalidArgumentException('Currency name must not be empty.');
        }
        if ($minorUnits < 0 || $minorUnits > 4) {
            throw new InvalidArgumentException('Currency minor units must be between 0 and 4.');
        }

        $this->code = $code;
        $this->name = trim($name);
        $this->symbol = $symbol;
        $this->minorUnits = $minorUnits;
        $this->isActive = $isActive;
        $this->sortOrder = $sortOrder;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSymbol(): ?string
    {
        return $this->symbol;
    }

    public function getMinorUnits(): int
    {
        return $this->minorUnits;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeName(string $name): void
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Currency name must not be empty.');
        }

        $this->name = trim($name);
        $this->touch();
    }

    public function changeSymbol(?string $symbol): void
    {
        $this->symbol = $symbol;
        $this->touch();
    }

    public function changeMinorUnits(int $minorUnits): void
    {
        if ($minorUnits < 0 || $minorUnits > 4) {
            throw new InvalidArgumentException('Currency minor units must be between 0 and 4.');
        }

        $this->minorUnits = $minorUnits;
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

    public function changeSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
