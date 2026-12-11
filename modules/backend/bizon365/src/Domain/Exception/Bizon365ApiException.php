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

namespace App\Module\Bizon365\Domain\Exception;

use function mb_substr;
use function sprintf;

final class Bizon365ApiException extends Bizon365Exception
{
    public static function authentication(): self
    {
        return new self('Bizon365 отклонил токен доступа.');
    }

    public static function rateLimit(): self
    {
        return new self('Bizon365 временно ограничил частоту запросов.');
    }

    public static function transport(string $message): self
    {
        return new self('Не удалось связаться с Bizon365: ' . $message);
    }

    public static function malformedResponse(): self
    {
        return new self('Bizon365 вернул ответ в неизвестном формате.');
    }

    public static function forStatus(int $status, ?string $body = null): self
    {
        $message = sprintf('Bizon365 вернул HTTP %d.', $status);
        if ($body !== null && $body !== '') {
            $message .= ' ' . mb_substr($body, 0, 300);
        }

        return new self($message);
    }
}
