<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Counterparty\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'counterparty_requisites')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class CounterpartyRequisite
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $counterpartyId;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $bankName = null;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $bankBik = null;

    #[Column(type: 'string(50)', nullable: true)]
    private ?string $bankAccount = null;

    #[Column(type: 'string(32)', nullable: true)]
    private ?string $bankCorrespondentAccount = null;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $isDefault = false;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $sortOrder = 0;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $counterpartyId,
        string $name = 'Основные реквизиты',
        ?string $bankName = null,
        ?string $bankBik = null,
        ?string $bankAccount = null,
        ?string $bankCorrespondentAccount = null,
        bool $isDefault = false,
        int $sortOrder = 0,
    ) {
        if ($counterpartyId < 1) {
            throw new InvalidArgumentException('Counterparty id must be positive.');
        }
        $name = trim($name);
        if ($name === '') {
            $name = 'Основные реквизиты';
        }
        if (mb_strlen($name) > 255) {
            throw new InvalidArgumentException('Requisite name is too long.');
        }

        $this->counterpartyId = $counterpartyId;
        $this->name = $name;
        $this->bankName = self::normalize($bankName, 255);
        $this->bankBik = self::normalize($bankBik, 32);
        $this->bankAccount = self::normalize($bankAccount, 50);
        $this->bankCorrespondentAccount = self::normalize($bankCorrespondentAccount, 32);
        $this->isDefault = $isDefault;
        $this->sortOrder = $sortOrder;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCounterpartyId(): int
    {
        return $this->counterpartyId;
    }

    public function changeCounterparty(int $counterpartyId): void
    {
        if ($counterpartyId < 1) {
            throw new InvalidArgumentException('Counterparty id must be positive.');
        }
        $this->counterpartyId = $counterpartyId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function changeName(string $name): void
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('Requisite name must not be empty.');
        }
        if (mb_strlen($name) > 255) {
            throw new InvalidArgumentException('Requisite name is too long.');
        }
        $this->name = $name;
    }

    public function getBankName(): ?string
    {
        return $this->bankName;
    }

    public function changeBankName(?string $bankName): void
    {
        $this->bankName = self::normalize($bankName, 255);
    }

    public function getBankBik(): ?string
    {
        return $this->bankBik;
    }

    public function changeBankBik(?string $bankBik): void
    {
        $this->bankBik = self::normalize($bankBik, 32);
    }

    public function getBankAccount(): ?string
    {
        return $this->bankAccount;
    }

    public function changeBankAccount(?string $bankAccount): void
    {
        $this->bankAccount = self::normalize($bankAccount, 50);
    }

    public function getBankCorrespondentAccount(): ?string
    {
        return $this->bankCorrespondentAccount;
    }

    public function changeBankCorrespondentAccount(?string $bankCorrespondentAccount): void
    {
        $this->bankCorrespondentAccount = self::normalize($bankCorrespondentAccount, 32);
    }

    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    public function setDefault(bool $isDefault): void
    {
        $this->isDefault = $isDefault;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function changeSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function normalize(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $maxLength) {
            throw new InvalidArgumentException('Requisite field is too long.');
        }

        return $value;
    }
}
