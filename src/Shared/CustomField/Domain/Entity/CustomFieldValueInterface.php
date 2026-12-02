<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Entity;

use DateTimeImmutable;

interface CustomFieldValueInterface
{
    public function getId(): ?int;

    public function getFieldId(): int;

    /**
     * Идентификатор сущности-владельца (deal/contact/counterparty).
     */
    public function getEntityId(): int;

    public function getValueText(): ?string;

    public function getValueNumber(): ?int;

    public function getValueDecimal(): ?string;

    public function getValueBoolean(): ?bool;

    public function getValueDate(): ?DateTimeImmutable;

    public function getValueDatetime(): ?DateTimeImmutable;

    /**
     * @return array<array-key, mixed>|null
     */
    public function getValueJson(): ?array;

    public function isEmpty(): bool;

    public function setText(?string $value): void;

    public function setNumber(?int $value): void;

    public function setDecimal(?string $value): void;

    public function setBoolean(?bool $value): void;

    public function setDate(?DateTimeImmutable $value): void;

    public function setDatetime(?DateTimeImmutable $value): void;

    /**
     * @param array<array-key, mixed>|null $value
     */
    public function setJson(?array $value): void;

    public function touch(): void;
}
