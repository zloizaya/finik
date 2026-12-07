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

namespace App\Module\Crm\Domain\Exception;

use RuntimeException;
use Yiisoft\Http\Status;

use function sprintf;

/**
 * Ошибка сопоставления пользователя amoCRM с сотрудником Finik.
 *
 * HTTP-статус хранится рядом с ошибкой, чтобы контроллер не разбирал текст.
 */
final class CrmUserMappingException extends RuntimeException
{
    private function __construct(
        string $message,
        private readonly int $httpStatus,
    ) {
        parent::__construct($message);
    }

    public static function amoUserNotFound(int $amoUserId): self
    {
        return new self(
            sprintf('Пользователь amoCRM #%d не найден в архиве.', $amoUserId),
            Status::NOT_FOUND,
        );
    }

    public static function finikUserNotFound(int $finikUserId): self
    {
        return new self(
            sprintf('Сотрудник Finik #%d не найден.', $finikUserId),
            Status::UNPROCESSABLE_ENTITY,
        );
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
