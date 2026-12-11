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

namespace App\Module\Uis\Application\Service;

use App\Module\Uis\Domain\Exception\UisApiException;
use App\Module\Uis\Domain\Exception\UisNotConfiguredException;

interface UisClientInterface
{
    /**
     * Вызов метода UIS Call API (JSON-RPC 2.0).
     *
     * @param array<array-key, mixed> $params
     *
     * @return array<array-key, mixed>
     *
     * @throws UisApiException
     * @throws UisNotConfiguredException
     */
    public function call(string $method, array $params = []): array;

    /**
     * Безопасная проверка подключения: список сотрудников, без звонка.
     *
     * @return array<array-key, mixed>
     *
     * @throws UisApiException
     * @throws UisNotConfiguredException
     */
    public function checkConnection(): array;

    /**
     * @return array<array-key, mixed>
     *
     * @throws UisApiException
     * @throws UisNotConfiguredException
     */
    public function startEmployeeCall(string $employee, string $phone): array;
}
