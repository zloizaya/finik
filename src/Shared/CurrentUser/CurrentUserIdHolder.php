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

namespace App\Shared\CurrentUser;

/**
 * Хранит идентификатор текущего пользователя запроса.
 *
 * Экземпляр переиспользуется worker-ом FrankenPHP между запросами, поэтому
 * AuthenticationMiddleware обязан сбрасывать его в начале каждого запроса.
 */
final class CurrentUserIdHolder
{
    private ?int $userId = null;

    public function set(?int $userId): void
    {
        $this->userId = $userId;
    }

    public function get(): ?int
    {
        return $this->userId;
    }
}