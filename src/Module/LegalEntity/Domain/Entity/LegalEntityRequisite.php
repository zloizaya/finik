<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\LegalEntity\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'legal_entity_requisites')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class LegalEntityRequisite
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $legalEntityId;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $bankName = null;

    #[Column(type: 'string(9)', nullable: true)]
    private ?string $bankBik = null;

    #[Column(type: 'string(34)', nullable: true)]
    private ?string $bankAccount = null;

    #[Column(type: 'string(34)', nullable: true)]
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
        int $legalEntityId,
        string $name = 'Реквизиты',
        ?string $bankName = null,
        ?string $bankBik = null,
        ?string $bankAccount = null,
        ?string $bankCorrespondentAccount = null,
        bool $isDefault = false,
        int $sortOrder = 0,
    ) {
        if ($legalEntityId < 1) {
            throw new InvalidArgumentException('Legal entity id must be positive.');
        }
        $name = trim($name);
        if ($name === '') {
            $name = 'Реквизиты';
        }
        if (mb_strlen($name) > 255) {
            throw new InvalidArgumentException('Requisite name is too long.');
        }

        $this->legalEntityId = $legalEntityId;
        $this->name = $name;
        $this->bankName = self::normalize($bankName);
        $this->bankBik = self::normalize($bankBik);
        $this->bankAccount = self::normalize($bankAccount);
        $this->bankCorrespondentAccount = self::normalize($bankCorrespondentAccount);
        $this->isDefault = $isDefault;
        $this->sortOrder = $sortOrder;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLegalEntityId(): int
    {
        return $this->legalEntityId;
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
        $this->bankName = self::normalize($bankName);
    }

    public function getBankBik(): ?string
    {
        return $this->bankBik;
    }

    public function changeBankBik(?string $bankBik): void
    {
        $this->bankBik = self::normalize($bankBik);
    }

    public function getBankAccount(): ?string
    {
        return $this->bankAccount;
    }

    public function changeBankAccount(?string $bankAccount): void
    {
        $this->bankAccount = self::normalize($bankAccount);
    }

    public function getBankCorrespondentAccount(): ?string
    {
        return $this->bankCorrespondentAccount;
    }

    public function changeBankCorrespondentAccount(?string $bankCorrespondentAccount): void
    {
        $this->bankCorrespondentAccount = self::normalize($bankCorrespondentAccount);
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

    private static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
