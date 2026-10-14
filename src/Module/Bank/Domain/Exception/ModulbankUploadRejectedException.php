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

use function implode;

/**
 * Модульбанк отклонил загрузку платежных поручений: банк вернул список
 * ошибок по отдельным документам (необработанные поручения в файле).
 */
#[UserException]
final class ModulbankUploadRejectedException extends \RuntimeException
{
    /**
     * @param list<string> $errors
     */
    public static function withErrors(array $errors): self
    {
        return new self('Модульбанк не загрузил платежи: ' . implode('; ', $errors));
    }

    /**
     * @return list<string>
     */
    public function errors(): array
    {
        $message = $this->getMessage();
        $prefix = 'Модульбанк не загрузил платежи: ';

        if (str_starts_with($message, $prefix)) {
            $rest = substr($message, strlen($prefix));

            return $rest === '' ? [] : explode('; ', $rest);
        }

        return [];
    }
}
