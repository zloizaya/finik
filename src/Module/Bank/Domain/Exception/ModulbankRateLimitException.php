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

/**
 * Превышен лимит запросов к API Модульбанка (HTTP 429 после ретраев).
 *
 * Мапится в HTTP 503 «попробуйте позже» — это временная недоступность.
 */
#[UserException]
final class ModulbankRateLimitException extends BankProviderSystemException
{
    public static function limitExceeded(): self
    {
        return new self('Превышен лимит запросов к API Модульбанка. Попробуйте позже.');
    }
}
