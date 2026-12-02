<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use DateTimeImmutable;

/**
 * Общие типизированные колонки значения пользовательского поля.
 *
 * Конкретные сущности (`deal_custom_field_values`,
 * `contact_custom_field_values`, `counterparty_custom_field_values`)
 * добавляют только FK на владельца. Активной считается ровно одна
 * типизированная колонка; остальные остаются `null`.
 */
abstract class AbstractCustomFieldValue implements CustomFieldValueInterface
{
    #[Column(type: 'primary')]
    protected ?int $id = null;

    #[Column(type: 'integer')]
    protected int $fieldId;

    #[Column(type: 'text', nullable: true)]
    protected ?string $valueText = null;

    #[Column(type: 'bigInteger', nullable: true)]
    protected ?int $valueNumber = null;

    #[Column(type: 'decimal', precision: 20, scale: 6, typecast: 'strval', nullable: true)]
    protected ?string $valueDecimal = null;

    #[Column(type: 'boolean', nullable: true)]
    protected ?bool $valueBoolean = null;

    #[Column(type: 'date', nullable: true)]
    protected ?DateTimeImmutable $valueDate = null;

    #[Column(type: 'timestamptz', typecast: 'datetime', nullable: true)]
    protected ?DateTimeImmutable $valueDatetime = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    protected ?array $valueJson = null;

    #[Column(type: 'datetime')]
    protected DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    protected ?DateTimeImmutable $updatedAt = null;

    public function __construct(int $fieldId)
    {
        $this->fieldId = $fieldId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFieldId(): int
    {
        return $this->fieldId;
    }

    public function getValueText(): ?string
    {
        return $this->valueText;
    }

    public function getValueNumber(): ?int
    {
        return $this->valueNumber;
    }

    public function getValueDecimal(): ?string
    {
        return $this->valueDecimal;
    }

    public function getValueBoolean(): ?bool
    {
        return $this->valueBoolean;
    }

    public function getValueDate(): ?DateTimeImmutable
    {
        return $this->valueDate;
    }

    public function getValueDatetime(): ?DateTimeImmutable
    {
        return $this->valueDatetime;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getValueJson(): ?array
    {
        return $this->valueJson;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setText(?string $value): void
    {
        $this->clearValues();
        $this->valueText = $value;
        $this->touch();
    }

    public function setNumber(?int $value): void
    {
        $this->clearValues();
        $this->valueNumber = $value;
        $this->touch();
    }

    public function setDecimal(?string $value): void
    {
        $this->clearValues();
        $this->valueDecimal = $value;
        $this->touch();
    }

    public function setBoolean(?bool $value): void
    {
        $this->clearValues();
        $this->valueBoolean = $value;
        $this->touch();
    }

    public function setDate(?DateTimeImmutable $value): void
    {
        $this->clearValues();
        $this->valueDate = $value;
        $this->touch();
    }

    public function setDatetime(?DateTimeImmutable $value): void
    {
        $this->clearValues();
        $this->valueDatetime = $value;
        $this->touch();
    }

    /**
     * @param array<array-key, mixed>|null $value
     */
    public function setJson(?array $value): void
    {
        $this->clearValues();
        $this->valueJson = $value;
        $this->touch();
    }

    public function isEmpty(): bool
    {
        return $this->valueText === null
            && $this->valueNumber === null
            && $this->valueDecimal === null
            && $this->valueBoolean === null
            && $this->valueDate === null
            && $this->valueDatetime === null
            && ($this->valueJson === null || $this->valueJson === []);
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private function clearValues(): void
    {
        $this->valueText = null;
        $this->valueNumber = null;
        $this->valueDecimal = null;
        $this->valueBoolean = null;
        $this->valueDate = null;
        $this->valueDatetime = null;
        $this->valueJson = null;
    }
}
