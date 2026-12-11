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
use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Тело webhook'а не разобрано провайдером (422).
 */
#[UserException]
final class CrmInvalidWebhookException extends RuntimeException
{
    public static function forMessage(string $message): self
    {
        return new self($message);
    }

    public static function forMissingField(string $field): self
    {
        return new self(sprintf('В webhook\'е отсутствует обязательное поле «%s».', $field));
    }

    public static function forUnknownEventType(string $type): self
    {
        return new self(sprintf('Тип события «%s» не поддерживается.', $type));
    }

    public static function forAmount(): self
    {
        return new self('Некорректная сумма сделки в webhook\'е.');
    }
}
