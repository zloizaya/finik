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

namespace App\Module\Job\Domain\Service;

use App\Module\Job\Domain\Enum\JobType;
use Throwable;

/**
 * Обработчик отложенной операции. Вызывается воркером (`queue:listen`,
 * `queue:run`) вне HTTP-запроса, поэтому обработчики не должны зависеть от
 * контекста пользователя.
 */
interface JobHandlerInterface
{
    public function getType(): JobType;

    /**
     * Выполнить задачу. Возвращаемое значение сохраняется в `jobs.result` и
     * отдаётся в API очереди.
     *
     * @param array<array-key, mixed> $payload Аргументы из `jobs.payload`.
     * @return array<string, mixed>
     * @throws Throwable Ошибка фиксируется воркером, задача уходит в retry/failed.
     */
    public function handle(array $payload): array;
}
