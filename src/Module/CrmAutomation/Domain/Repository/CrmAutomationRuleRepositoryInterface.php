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

namespace App\Module\CrmAutomation\Domain\Repository;

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRule;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface CrmAutomationRuleRepositoryInterface
{
    public function findById(int $id, bool $includeDeleted = false): ?CrmAutomationRule;

    /**
     * @return PaginatedResult<CrmAutomationRule>
     */
    public function findAll(
        ?bool $isActive = null,
        ?string $entity = null,
        ?string $event = null,
        ?string $search = null,
        ?int $legalEntityId = null,
        PaginationParams $params = new PaginationParams(),
    ): PaginatedResult;

    /**
     * Активные правила события в порядке применения: priority ASC, id ASC.
     * Правила без юрлица (глобальные) входят в выборку вместе с правилами юрлица.
     *
     * @return list<CrmAutomationRule>
     */
    public function findActiveForEvent(
        CrmAutomationEntity $entity,
        CrmAutomationEvent $event,
        ?int $legalEntityId = null,
    ): array;

    public function countActiveForEvent(
        CrmAutomationEntity $entity,
        CrmAutomationEvent $event,
        ?int $legalEntityId = null,
    ): int;

    /**
     * Активные правила в точной области юрлица (`null` — только глобальные).
     * Используется для лимита 100 правил на entity+event+юрлицо.
     */
    public function countActiveForEventExact(
        CrmAutomationEntity $entity,
        CrmAutomationEvent $event,
        ?int $legalEntityId,
        ?int $exceptId = null,
    ): int;

    /**
     * Активные правила периодических триггеров (`schedule.*`).
     *
     * @return list<CrmAutomationRule>
     */
    public function findActiveScheduleRules(): array;

    /**
     * Регистронезависимая проверка имени среди неудалённых правил.
     */
    public function nameExists(string $name, ?int $exceptId = null): bool;

    public function save(CrmAutomationRule $rule): void;

    public function delete(CrmAutomationRule $rule): void;
}
