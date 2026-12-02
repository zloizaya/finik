<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

use function is_array;

/**
 * Значение пользовательского поля конкретной сделки.
 *
 * Активной считается ровно одна типизированная колонка; неиспользуемые
 * колонки остаются `null`.
 */
#[Entity(table: 'deal_custom_field_values')]
class DealCustomFieldValue
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $fieldId;

    #[Column(type: 'integer')]
    private int $dealId;

    #[Column(type: 'text', nullable: true)]
    private ?string $valueText = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $valueNumber = null;

    #[Column(type: 'decimal', precision: 20, scale: 6, typecast: 'strval', nullable: true)]
    private ?string $valueDecimal = null;

    #[Column(type: 'boolean', nullable: true)]
    private ?bool $valueBoolean = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $valueDate = null;

    #[Column(type: 'timestamptz', typecast: 'datetime', nullable: true)]
    private ?DateTimeImmutable $valueDatetime = null;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $valueJson = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(int $fieldId, int $dealId)
    {
        $this->fieldId = $fieldId;
        $this->dealId = $dealId;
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

    public function getDealId(): int
    {
        return $this->dealId;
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
