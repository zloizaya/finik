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

namespace App\Module\CrmAutomation\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class CrmAutomationRuleValidationException extends RuntimeException
{
    /**
     * @var list<array{path: string, message: string}>
     */
    private array $errors = [];

    public static function invalidTrigger(string $event, string $entity): self
    {
        return new self(sprintf(
            'Event "%s" cannot be used with entity "%s".',
            $event,
            $entity,
        ));
    }

    public static function emptyChanges(): self
    {
        return new self('At least one rule field must be provided.');
    }

    public static function invalidConditions(): self
    {
        return new self('Field "conditions" must be a JSON array/object.');
    }

    public static function invalidActions(): self
    {
        return new self('Field "actions" must be a JSON array.');
    }

    /**
     * @param list<array{path: string, message: string}> $errors
     */
    public static function fromErrors(array $errors, string $message = 'Validation failed.'): self
    {
        $exception = new self($message);
        $exception->errors = $errors;

        return $exception;
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        $map = [];
        foreach ($this->errors as $error) {
            $map[$error['path']] = $error['message'];
        }

        return $map;
    }
}
