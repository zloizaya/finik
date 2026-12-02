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

namespace App\Module\CrmAutomation\Domain\Condition;

/**
 * Описание поля сущности для конструктора условий.
 */
final readonly class FieldDefinition
{
    /**
     * @param list<string> $operators
     * @param list<string>|null $enumValues
     * @param list<array{value: string, label: string}>|null $options
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $type,
        public array $operators,
        public bool $isNullable = true,
        public ?array $enumValues = null,
        public ?array $options = null,
        public ?string $referenceTarget = null,
    ) {}

    /**
     * @return array{name: string, label: string, type: string, operators: list<string>, nullable: bool, enumValues: list<string>|null, options: list<array{value: string, label: string}>|null, referenceTarget: string|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'type' => $this->type,
            'operators' => $this->operators,
            'nullable' => $this->isNullable,
            'enumValues' => $this->enumValues,
            'options' => $this->options,
            'referenceTarget' => $this->referenceTarget,
        ];
    }
}
