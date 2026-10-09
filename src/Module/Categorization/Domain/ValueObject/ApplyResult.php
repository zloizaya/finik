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

namespace App\Module\Categorization\Domain\ValueObject;

final readonly class ApplyResult
{
    /**
     * @param list<array{transactionId:int, message:string}> $errors
     */
    public function __construct(
        private int $applied,
        private int $skipped,
        private array $errors,
    ) {
    }

    public function getApplied(): int
    {
        return $this->applied;
    }

    public function getSkipped(): int
    {
        return $this->skipped;
    }

    /**
     * @return list<array{transactionId:int, message:string}>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @return array{applied:int, skipped:int, errors:list<array{transactionId:int, message:string}>}
     */
    public function toArray(): array
    {
        return [
            'applied' => $this->applied,
            'skipped' => $this->skipped,
            'errors' => $this->errors,
        ];
    }
}
