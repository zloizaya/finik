<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Contract\Domain\Entity;

use App\Module\Contract\Domain\Enum\ContractStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

#[Entity(table: 'contracts')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Contract
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $number;

    /** Справочный id контрагента (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    /** Справочный id контактного лица (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $contactId = null;

    #[Column(type: 'date')]
    private DateTimeImmutable $signedAt;

    #[Column(type: 'date')]
    private DateTimeImmutable $validFrom;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $validTo = null;

    /** Сумма договора в копейках. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $amount = null;

    #[Column(type: 'string(3)', defaultValue: 'RUB')]
    private string $currency = 'RUB';

    #[Column(type: 'text')]
    private string $subject;

    #[Column(type: 'string(16)', defaultValue: 'draft')]
    private string $status = 'draft';

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /** Справочный id проекта (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    /** Справочный id юрлица (группа компаний). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    /** Выбранные реквизиты юрлица (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityRequisiteId = null;

    /** Выбранные банковские реквизиты контрагента (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyRequisiteId = null;

    /** Подразделение (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $departmentId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $number,
        ?int $counterpartyId,
        DateTimeImmutable $signedAt,
        DateTimeImmutable $validFrom,
        ?DateTimeImmutable $validTo = null,
        ?int $amount = null,
        string $currency = 'RUB',
        string $subject = '',
        ?string $description = null,
        ?int $projectId = null,
        ?int $legalEntityId = null,
        ?int $contactId = null,
        ?int $legalEntityRequisiteId = null,
        ?int $counterpartyRequisiteId = null,
    ) {
        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('Contract requires a counterparty or a contact.');
        }

        $this->number = $number;
        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
        $this->signedAt = $signedAt;
        $this->validFrom = $validFrom;
        $this->validTo = $validTo;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->subject = $subject;
        $this->description = $description;
        $this->projectId = $projectId;
        $this->legalEntityId = $legalEntityId;
        $this->legalEntityRequisiteId = $legalEntityRequisiteId;
        $this->counterpartyRequisiteId = $counterpartyRequisiteId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getContactId(): ?int
    {
        return $this->contactId;
    }

    public function getSignedAt(): DateTimeImmutable
    {
        return $this->signedAt;
    }

    public function getValidFrom(): DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getValidTo(): ?DateTimeImmutable
    {
        return $this->validTo;
    }

    public function getAmount(): ?int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function changeRecipient(?int $counterpartyId, ?int $contactId): void
    {
        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('Contract requires a counterparty or a contact.');
        }

        $this->counterpartyId = $counterpartyId;
        $this->contactId = $contactId;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
    }

    public function getLegalEntityRequisiteId(): ?int
    {
        return $this->legalEntityRequisiteId;
    }

    public function changeLegalEntityRequisiteId(?int $legalEntityRequisiteId): void
    {
        $this->legalEntityRequisiteId = $legalEntityRequisiteId;
    }

    public function getCounterpartyRequisiteId(): ?int
    {
        return $this->counterpartyRequisiteId;
    }

    public function changeCounterpartyRequisiteId(?int $counterpartyRequisiteId): void
    {
        $this->counterpartyRequisiteId = $counterpartyRequisiteId;
    }

    public function changeDetails(
        DateTimeImmutable $signedAt,
        DateTimeImmutable $validFrom,
        ?DateTimeImmutable $validTo,
        ?int $amount,
        string $currency,
        string $subject,
        ?string $description,
    ): void {
        $this->signedAt = $signedAt;
        $this->validFrom = $validFrom;
        $this->validTo = $validTo;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->subject = $subject;
        $this->description = $description;
    }

    public function changeNumber(string $number): void
    {
        $this->number = $number;
    }

    public function activate(): void
    {
        $this->status = ContractStatus::ACTIVE->value;
    }

    public function terminate(): void
    {
        $this->status = ContractStatus::TERMINATED->value;
    }

    public function changeStatus(ContractStatus $status): void
    {
        $this->status = $status->value;
    }

    public function isTerminated(): bool
    {
        return $this->status === ContractStatus::TERMINATED->value;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function markDeleted(): void
    {
        $this->deletedAt = new DateTimeImmutable();
    }

    public function restore(): void
    {
        $this->deletedAt = null;
    }
    public function getDepartmentId(): ?int
    {
        return $this->departmentId;
    }

    public function changeDepartment(?int $departmentId): void
    {
        $this->departmentId = $departmentId;
    }

}