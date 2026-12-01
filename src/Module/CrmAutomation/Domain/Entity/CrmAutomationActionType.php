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

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Справочник типов действий автоматизации.
 *
 * Синхронизируется из кода (`crm-automation:sync` / `POST /crm/automation/sync`):
 * `code` — стабильный идентификатор, `params_schema` — JSON Schema параметров
 * действия, которую фронтенд использует для рендеринга формы.
 */
#[Entity(table: 'crm_automation_action_type')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class CrmAutomationActionType
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $code;

    #[Column(type: 'string(255)')]
    private string $label;

    /** @var array<array-key, mixed> */
    #[Column(type: 'jsonb', typecast: 'json')]
    private array $paramsSchema;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isEnabled = true;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed> $paramsSchema
     */
    public function __construct(
        string $code,
        string $label,
        array $paramsSchema,
        bool $isEnabled = true,
    ) {
        $this->code = $code;
        $this->label = $label;
        $this->paramsSchema = $paramsSchema;
        $this->isEnabled = $isEnabled;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getParamsSchema(): array
    {
        return $this->paramsSchema;
    }

    public function isEnabled(): bool
    {
        return $this->isEnabled;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param array<array-key, mixed> $paramsSchema
     */
    public function update(string $label, array $paramsSchema, bool $isEnabled): void
    {
        $this->label = $label;
        $this->paramsSchema = $paramsSchema;
        $this->isEnabled = $isEnabled;
    }
}
