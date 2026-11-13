<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Domain\Entity;

use App\Module\Contact\Domain\Enum\ContactStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Контакт — физлицо, с которым работает компания.
 *
 * Контакт может быть привязан к контрагенту, а может существовать
 * самостоятельно («Самостоятельный клиент»).
 */
#[Entity(table: 'contacts')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Contact
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $fullName;

    /** Должность. */
    #[Column(type: 'string(255)', nullable: true)]
    private ?string $position = null;

    /** Телефон в нормализованном виде `+7XXXXXXXXXX`. */
    #[Column(type: 'string(20)', nullable: true)]
    private ?string $phone = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $email = null;

    /** Контрагент, к которому привязан контакт (null — самостоятельный клиент). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $counterpartyId = null;

    /** Ответственный сотрудник. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $responsibleId = null;

    /** Доступен для всех пользователей (иначе — только ответственному). */
    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isAvailableForAll = true;

    /** active|archived — строка + enum. */
    #[Column(type: 'string(16)', defaultValue: 'active')]
    private string $status = 'active';

    /** @var list<string>|null */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $tags = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    /**
     * @param list<string>|null $tags
     */
    public function __construct(
        string $fullName,
        ?string $position = null,
        ?string $phone = null,
        ?string $email = null,
        ?int $counterpartyId = null,
        ?int $responsibleId = null,
        bool $isAvailableForAll = true,
        ?array $tags = null,
        ?string $notes = null,
    ) {
        $this->fullName = $fullName;
        $this->position = $position;
        $this->phone = $phone;
        $this->email = $email;
        $this->counterpartyId = $counterpartyId;
        $this->responsibleId = $responsibleId;
        $this->isAvailableForAll = $isAvailableForAll;
        $this->tags = $tags;
        $this->notes = $notes;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function getPosition(): ?string
    {
        return $this->position;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getResponsibleId(): ?int
    {
        return $this->responsibleId;
    }

    public function isAvailableForAll(): bool
    {
        return $this->isAvailableForAll;
    }

    public function changeAvailableForAll(bool $isAvailableForAll): void
    {
        $this->isAvailableForAll = $isAvailableForAll;
    }

    public function getStatus(): ContactStatus
    {
        return ContactStatus::fromNullable($this->status);
    }

    public function getStatusValue(): string
    {
        return $this->status;
    }

    /** @return list<string> */
    public function getTags(): array
    {
        return $this->tags ?? [];
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function isStandalone(): bool
    {
        return $this->counterpartyId === null;
    }

    public function changeFullName(string $fullName): void
    {
        $this->fullName = $fullName;
    }

    public function changePosition(?string $position): void
    {
        $this->position = $position;
    }

    public function changePhone(?string $phone): void
    {
        $this->phone = $phone;
    }

    public function changeEmail(?string $email): void
    {
        $this->email = $email;
    }

    public function linkCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
    }

    public function changeResponsible(?int $responsibleId): void
    {
        $this->responsibleId = $responsibleId;
    }

    /** @param list<string> $tags */
    public function changeTags(array $tags): void
    {
        $this->tags = $tags === [] ? null : $tags;
    }

    public function changeNotes(?string $notes): void
    {
        $this->notes = $notes;
    }

    public function archive(): void
    {
        $this->status = ContactStatus::Archived->value;
    }

    public function activate(): void
    {
        $this->status = ContactStatus::Active->value;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function markDeleted(): void
    {
        $this->deletedAt = new DateTimeImmutable();
    }

    public function restore(): void
    {
        $this->deletedAt = null;
    }
}
