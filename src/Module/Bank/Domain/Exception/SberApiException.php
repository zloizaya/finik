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

namespace App\Module\Bank\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

use function sprintf;
use function trim;

/**
 * Системная ошибка API СберБизнеса (429, 5xx, прочие 4xx, битый ответ).
 *
 * `code` несёт HTTP-статус ответа API, чтобы контроллер мог отдать 503
 * при лимите/недоступности сервиса и 502 в остальных случаях.
 */
#[UserException]
final class SberApiException extends BankProviderSystemException
{
    public static function forStatus(int $status, ?string $message = null): self
    {
        $message = $message !== null ? trim($message) : '';

        return new self(
            sprintf(
                'API СберБизнеса вернуло ошибку HTTP %d%s.',
                $status,
                $message !== '' ? ': ' . $message : '',
            ),
            $status,
        );
    }

    public static function forMalformedResponse(): self
    {
        return new self('API СберБизнеса вернуло некорректный ответ.');
    }
}
