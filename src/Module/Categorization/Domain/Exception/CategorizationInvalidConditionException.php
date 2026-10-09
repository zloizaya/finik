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

namespace App\Module\Categorization\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class CategorizationInvalidConditionException extends RuntimeException
{
    public static function forShape(): self
    {
        return new self('Condition must be an object with "field", "operator" and "value" strings.');
    }

    public static function forListShape(): self
    {
        return new self('Conditions must be an array of condition objects.');
    }

    public static function forTooMany(int $max): self
    {
        return new self("Conditions must not contain more than {$max} items.");
    }

    public static function forField(string $field): self
    {
        return new self("Unknown condition field \"{$field}\".");
    }

    public static function forOperator(string $operator): self
    {
        return new self("Unknown condition operator \"{$operator}\".");
    }

    public static function forEmptyValue(): self
    {
        return new self('Condition value must not be empty.');
    }

    public static function forTooLongValue(int $max): self
    {
        return new self("Condition value must not be longer than {$max} characters.");
    }

    public static function forInvalidRegex(string $pattern): self
    {
        return new self("Condition value \"{$pattern}\" is not a valid regular expression.");
    }
}
