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

namespace App\Module\Bank\Domain\Service;

use function array_change_key_case;

use const CASE_LOWER;

/**
 * Набор учётных данных банковского провайдера.
 *
 * Хранится в зашифрованном виде в подключении; расшифровывается только
 * на время выполнения операций синхронизации/проверки.
 */
final readonly class BankCredentials
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(
        private array $values,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $values = [];
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $values[$key] = $value;
            }
        }

        return new self($values);
    }

    public function get(string $key): ?string
    {
        return $this->values[$key] ?? null;
    }

    /**
     * Возвращает true, если задано хотя бы одно из указанных значений.
     */
    public function hasAny(string ...$keys): bool
    {
        foreach ($keys as $key) {
            $value = $this->values[$key] ?? null;
            if ($value !== null && trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return $this->values;
    }

    /**
     * Возвращает значения с ключами в нижнем регистре (для поиска по полям провайдера).
     *
     * @return array<string, string>
     */
    public function allLowercased(): array
    {
        return array_change_key_case($this->values, CASE_LOWER);
    }
}