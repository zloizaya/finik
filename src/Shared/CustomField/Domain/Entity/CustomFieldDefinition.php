<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Entity;

use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Enum\CustomFieldReferenceTarget;
use App\Shared\CustomField\Domain\Enum\CustomFieldType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

use function is_array;
use function is_string;
use function preg_match;
use function trim;

/**
 * Определение пользовательского поля сущности (deal/contact/counterparty).
 *
 * `code` — стабильный слаг, уникальный в рамках `entity_type`. В
 * CRM-автоматизации поле сделки доступно как `custom.<code>`. Код после
 * создания не меняется.
 */
#[Entity(table: 'custom_field_definitions')]
class CustomFieldDefinition
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(32)')]
    private string $entityType;

    #[Column(type: 'string(64)')]
    private string $code;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(32)')]
    private string $type;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /**
     * Для `select`/`multiselect` — список `{value, label}`; для `reference` —
     * `{target: user|contact|counterparty|project|contract|legal_entity}`.
     *
     * @var array<array-key, mixed>|null
     */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $options = null;

    /** @var mixed JSON-совместимое значение по умолчанию */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private mixed $defaultValue = null;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $isRequired = false;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $showInCard = true;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $showInForm = true;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $sortOrder = 0;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $archivedAt = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $createdByUserId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed>|null $options
     */
    public function __construct(
        CustomFieldEntityType $entityType,
        string $code,
        string $name,
        CustomFieldType $type,
        ?string $description = null,
        ?array $options = null,
        mixed $defaultValue = null,
        bool $isRequired = false,
        bool $isActive = true,
        bool $showInCard = true,
        bool $showInForm = true,
        int $sortOrder = 0,
        ?int $createdByUserId = null,
    ) {
        $code = trim($code);
        if ($code === '' || preg_match('/^[a-z][a-z0-9_]*$/', $code) !== 1) {
            throw new InvalidArgumentException('Custom field code must be a lowercase slug.');
        }
        if (trim($name) === '') {
            throw new InvalidArgumentException('Custom field name must not be empty.');
        }
        if ($sortOrder < 0) {
            throw new InvalidArgumentException('Custom field sort order must not be negative.');
        }

        $this->entityType = $entityType->value;
        $this->code = $code;
        $this->name = trim($name);
        $this->type = $type->value;
        $this->description = $description === null || trim($description) === '' ? null : trim($description);
        $this->options = $options;
        $this->defaultValue = $defaultValue;
        $this->isRequired = $isRequired;
        $this->isActive = $isActive;
        $this->showInCard = $showInCard;
        $this->showInForm = $showInForm;
        $this->sortOrder = $sortOrder;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntityType(): CustomFieldEntityType
    {
        return CustomFieldEntityType::from($this->entityType);
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getType(): CustomFieldType
    {
        return CustomFieldType::from($this->type);
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getOptions(): ?array
    {
        return $this->options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getSelectOptions(): array
    {
        if (!$this->getType()->isSelect() || !is_array($this->options)) {
            return [];
        }

        $result = [];
        foreach ($this->options as $option) {
            if (!is_array($option) || !isset($option['value'])) {
                continue;
            }

            $value = (string) $option['value'];
            $label = isset($option['label']) && is_string($option['label']) ? $option['label'] : $value;
            $result[] = ['value' => $value, 'label' => $label];
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    public function getSelectOptionValues(): array
    {
        $values = [];
        foreach ($this->getSelectOptions() as $option) {
            $values[] = $option['value'];
        }

        return $values;
    }

    public function getReferenceTarget(): ?CustomFieldReferenceTarget
    {
        if ($this->getType() !== CustomFieldType::Reference || !is_array($this->options)) {
            return null;
        }

        $target = $this->options['target'] ?? null;

        return is_string($target) ? CustomFieldReferenceTarget::tryFrom($target) : null;
    }

    public function getDefaultValue(): mixed
    {
        return $this->defaultValue;
    }

    public function isRequired(): bool
    {
        return $this->isRequired;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function isShowInCard(): bool
    {
        return $this->showInCard;
    }

    public function isShowInForm(): bool
    {
        return $this->showInForm;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function getArchivedAt(): ?DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function isArchived(): bool
    {
        return $this->archivedAt !== null;
    }

    public function getCreatedByUserId(): ?int
    {
        return $this->createdByUserId;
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
            throw new InvalidArgumentException('Custom field name must not be empty.');
        }

        $this->name = trim($name);
        $this->touch();
    }

    public function changeType(CustomFieldType $type): void
    {
        $this->type = $type->value;
        $this->touch();
    }

    public function changeDescription(?string $description): void
    {
        $this->description = $description === null || trim($description) === '' ? null : trim($description);
        $this->touch();
    }

    /**
     * @param array<array-key, mixed>|null $options
     */
    public function changeOptions(?array $options): void
    {
        $this->options = $options;
        $this->touch();
    }

    public function changeDefaultValue(mixed $defaultValue): void
    {
        $this->defaultValue = $defaultValue;
        $this->touch();
    }

    public function setRequired(bool $isRequired): void
    {
        $this->isRequired = $isRequired;
        $this->touch();
    }

    public function setActive(bool $isActive): void
    {
        $this->isActive = $isActive;
        $this->touch();
    }

    public function setShowInCard(bool $showInCard): void
    {
        $this->showInCard = $showInCard;
        $this->touch();
    }

    public function setShowInForm(bool $showInForm): void
    {
        $this->showInForm = $showInForm;
        $this->touch();
    }

    public function changeSortOrder(int $sortOrder): void
    {
        if ($sortOrder < 0) {
            throw new InvalidArgumentException('Custom field sort order must not be negative.');
        }

        $this->sortOrder = $sortOrder;
        $this->touch();
    }

    public function archive(): void
    {
        if ($this->archivedAt === null) {
            $this->archivedAt = new DateTimeImmutable();
        }
        $this->isActive = false;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
