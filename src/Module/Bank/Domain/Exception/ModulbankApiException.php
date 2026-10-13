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

/**
 * Прочая ошибка API Модульбанка (непредвиденный 4xx/5xx, битый ответ,
 * transport-сбой HTTP-клиента).
 *
 * `code` несёт HTTP-статус ответа API (для transport-сбоя — 0), чтобы
 * контроллер мог отдельно отдать 503 при сервисных работах банка.
 * Мапится в HTTP 502 (или 503 при коде 503).
 */
#[UserException]
final class ModulbankApiException extends BankProviderSystemException
{
    public static function forStatus(int $status): self
    {
        return new self(
            sprintf('API Модульбанка вернуло ошибку HTTP %d.', $status),
            $status,
        );
    }

    public static function forMalformedResponse(): self
    {
        return new self('API Модульбанка вернуло некорректный ответ (не JSON).');
    }

    public static function forTransport(string $reason, ?\Throwable $previous = null): self
    {
        return new self('Не удалось обратиться к API Модульбанка: ' . $reason, 0, $previous);
    }
}
