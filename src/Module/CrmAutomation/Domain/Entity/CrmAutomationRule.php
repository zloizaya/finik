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

namespace App\Module\CrmAutomation\Domain\Entity;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function in_array;
use function sprintf;
use function trim;

/**
 * Правило автоматизации CRM.
 *
 * `entity` + `event` определяют точку входа, `conditions` и `actions` —
 * JSON-массивы (структура проверяется движком условий/действий). Имя уникально без учёта
 * регистра среди неудалённых правил. `version` — для оптимистической
 * блокировки в конструкторе (409 при конфликте).
 *
 * Периодические события `schedule.*` не привязаны к сущности-источнику:
 * для них `entity` задаёт набор объектов, который сканирует планировщик.
 */
#[Entity(table: 'crm_automation_rule')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class CrmAutomationRule
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /** deal|invoice|contract|counterparty|scheduled_payment — см. CrmAutomationEntity. */
    #[Column(type: 'string(32)')]
    private string $entity;

    /** deal.created|invoice.paid|schedule.daily|… — см. CrmAutomationEvent. */
    #[Column(type: 'string(64)')]
    private string $event;

    /** @var array<array-key, mixed> */
    #[Column(type: 'jsonb', typecast: 'json')]
    private array $conditions = [];

    /** @var array<array-key, mixed> */
    #[Column(type: 'jsonb', typecast: 'json')]
    private array $actions = [];

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    /** Меньше — раньше применяется. */
    #[Column(type: 'integer', defaultValue: 100)]
    private int $priority = 100;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $stopOnMatch = false;

    #[Column(type: 'boolean', defaultValue: false)]
    private bool $runOnce = false;

    #[Column(type: 'integer', nullable: true)]
    private ?int $legalEntityId = null;

    #[Column(type: 'integer')]
    private int $createdByUserId;

    #[Column(type: 'integer', defaultValue: 1)]
    private int $version = 1;

    /** @var array<array-key, mixed>|null */
    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $targetFilter = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    /**
     * @param array<array-key, mixed> $conditions
     * @param array<array-key, mixed> $actions
     * @param array<array-key, mixed>|null $targetFilter
     */
    public function __construct(
        string $name,
        string $entity,
        string $event,
        array $conditions,
        array $actions,
        int $createdByUserId,
        ?string $description = null,
        bool $isActive = true,
        int $priority = 100,
        bool $stopOnMatch = false,
        bool $runOnce = false,
        ?int $legalEntityId = null,
        ?array $targetFilter = null,
    ) {
        $this->name = self::normalizeName($name);
        $this->entity = self::assertEntity($entity);
        $this->event = self::assertEvent($event, $this->entity);
        $this->conditions = $conditions;
        $this->actions = $actions;
        $this->createdByUserId = $createdByUserId;
        $this->description = $description;
        $this->isActive = $isActive;
        $this->priority = self::assertPriority($priority);
        $this->stopOnMatch = $stopOnMatch;
        $this->runOnce = $runOnce;
        $this->legalEntityId = $legalEntityId;
        $this->targetFilter = $targetFilter;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getEntity(): CrmAutomationEntity
    {
        return CrmAutomationEntity::from($this->entity);
    }

    public function getEvent(): CrmAutomationEvent
    {
        return CrmAutomationEvent::from($this->event);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getConditions(): array
    {
        return $this->conditions;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getActions(): array
    {
        return $this->actions;
    }

    public function isActive(): bool
    {
        return $this->isActive && !$this->isDeleted();
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function isStopOnMatch(): bool
    {
        return $this->stopOnMatch;
    }

    public function isRunOnce(): bool
    {
        return $this->runOnce;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function getCreatedByUserId(): int
    {
        return $this->createdByUserId;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getTargetFilter(): ?array
    {
        return $this->targetFilter;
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

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function changeName(string $name): void
    {
        $this->name = self::normalizeName($name);
    }

    public function changeDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function changeTrigger(string $entity, string $event): void
    {
        $this->entity = self::assertEntity($entity);
        $this->event = self::assertEvent($event, $this->entity);
    }

    /**
     * @param array<array-key, mixed> $conditions
     */
    public function changeConditions(array $conditions): void
    {
        $this->conditions = $conditions;
    }

    /**
     * @param array<array-key, mixed> $actions
     */
    public function changeActions(array $actions): void
    {
        $this->actions = $actions;
    }

    public function changePriority(int $priority): void
    {
        $this->priority = self::assertPriority($priority);
    }

    public function changeFlags(bool $stopOnMatch, bool $runOnce): void
    {
        $this->stopOnMatch = $stopOnMatch;
        $this->runOnce = $runOnce;
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
    }

    /**
     * @param array<array-key, mixed>|null $targetFilter
     */
    public function changeTargetFilter(?array $targetFilter): void
    {
        $this->targetFilter = $targetFilter;
    }

    public function activate(): void
    {
        $this->isActive = true;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }

    /**
     * Мягкое удаление: правило исчезает из выборок, но журнал срабатываний
     * и история сохраняются. Уникальное имя освобождается.
     */
    public function softDelete(): void
    {
        $this->deletedAt = new DateTimeImmutable();
        $this->isActive = false;
    }

    /**
     * Фиксирует изменение для оптимистической блокировки.
     */
    public function bumpVersion(): void
    {
        ++$this->version;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('Rule name must not be empty.');
        }

        return $name;
    }

    private static function assertEntity(string $entity): string
    {
        if (!in_array($entity, CrmAutomationEntity::values(), true)) {
            throw new InvalidArgumentException(sprintf('Unknown automation entity "%s".', $entity));
        }

        return $entity;
    }

    private static function assertEvent(string $event, string $entity): string
    {
        if (!in_array($event, CrmAutomationEvent::values(), true)) {
            throw new InvalidArgumentException(sprintf('Unknown automation event "%s".', $event));
        }

        $source = CrmAutomationEvent::from($event)->entity();
        if ($source !== null && $source->value !== $entity) {
            throw new InvalidArgumentException(sprintf(
                'Event "%s" cannot be used with entity "%s".',
                $event,
                $entity,
            ));
        }

        return $event;
    }

    private static function assertPriority(int $priority): int
    {
        if ($priority < 0) {
            throw new InvalidArgumentException('Rule priority must be greater than or equal to zero.');
        }

        return $priority;
    }
}
