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

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\Entity\DealItem;
use App\Module\Deal\Domain\Enum\DealItemSource;

interface DealItemServiceInterface
{
    /**
     * @return list<DealItem>
     */
    public function list(int $dealId): array;

    /**
     * @param array<array-key, mixed> $data
     */
    public function add(int $dealId, array $data, ?int $actorId = null): DealItem;

    /**
     * @param array<array-key, mixed> $data
     */
    public function update(int $dealId, int $itemId, array $data, ?int $actorId = null): DealItem;

    public function delete(int $dealId, int $itemId, ?int $actorId = null): void;

    /**
     * @param list<array<array-key, mixed>> $items
     *
     * @return list<DealItem>
     */
    public function replace(int $dealId, array $items, ?int $actorId = null): array;

    /**
     * Импорт позиций из внешнего источника: обновляет по externalId,
     * не удаляет ручные строки. При $syncAmounts пересчитывает сумму сделки.
     *
     * @param list<array<string, mixed>> $items
     */
    public function import(int $dealId, array $items, bool $syncAmounts = false, ?int $actorId = null): int;
}
