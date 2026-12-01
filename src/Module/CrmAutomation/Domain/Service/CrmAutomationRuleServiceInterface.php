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

namespace App\Module\CrmAutomation\Domain\Service;

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRule;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface CrmAutomationRuleServiceInterface
{
    /**
     * @return PaginatedResult<CrmAutomationRule>
     */
    public function list(
        ?bool $isActive = null,
        ?string $entity = null,
        ?string $event = null,
        ?string $search = null,
        ?int $legalEntityId = null,
        PaginationParams $params = new PaginationParams(),
    ): PaginatedResult;

    public function get(int $id): CrmAutomationRule;

    /**
     * @param array<array-key, mixed> $conditions
     * @param array<array-key, mixed> $actions
     * @param array<array-key, mixed>|null $targetFilter
     */
    public function create(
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
    ): CrmAutomationRule;

    /**
     * Частичное обновление: ключ присутствует — поле меняется, отсутствует —
     * остаётся как было.
     *
     * @param array<string, mixed> $changes
     */
    public function update(int $id, array $changes): CrmAutomationRule;

    public function delete(int $id): void;

    public function activate(int $id): CrmAutomationRule;

    public function deactivate(int $id): CrmAutomationRule;

    /**
     * Копия правила с суффиксом «(копия)». Копия создаётся выключенной:
     * автоматизация не должна включиться случайно.
     */
    public function duplicate(int $id, int $createdByUserId): CrmAutomationRule;

    /**
     * @param list<array{id: int, priority: int}> $items
     */
    public function reorder(array $items): void;
}
