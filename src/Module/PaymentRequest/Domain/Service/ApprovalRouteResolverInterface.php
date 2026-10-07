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

namespace App\Module\PaymentRequest\Domain\Service;

use App\Module\PaymentRequest\Domain\Entity\ApprovalRoute;
use App\Module\PaymentRequest\Domain\Enum\StepMode;

/**
 * Чистый резолвер маршрутов согласования: без БД и внешних зависимостей
 * (роль → пользователи передаётся колбэком).
 */
interface ApprovalRouteResolverInterface
{
    /**
     * Совпадает ли маршрут с контекстом заявки (AND по всем заданным ключам):
     * `amount: {from, to}` (копейки, включительно), `projectId`, `categoryId`.
     * Пустое условие = маршрут подходит всем.
     */
    public function match(ApprovalRoute $route, int $amount, ?int $projectId, ?int $categoryId): bool;

    /**
     * Разворачивает шаги маршрута в плоский список строк согласования.
     *
     * @param callable(string): list<int> $userIdsForRole колбэк резолва роли в пользователей
     * @return list<array{order: int, mode: StepMode, approverId: int}> дубликаты по approverId удаляются
     */
    public function resolveSteps(ApprovalRoute $route, callable $userIdsForRole): array;
}