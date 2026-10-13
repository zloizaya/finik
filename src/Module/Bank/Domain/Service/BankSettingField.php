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

/**
 * Описание настраиваемого поля банковского подключения.
 */
final readonly class BankSettingField
{
    public const TYPE_STRING = 'string';
    public const TYPE_PASSWORD = 'password';
    public const TYPE_URL = 'url';
    public const TYPE_BOOLEAN = 'boolean';

    public function __construct(
        private string $key,
        private string $label,
        private string $type,
        private bool $required = false,
        private bool $secret = false,
        private ?string $placeholder = null,
        private ?string $default = null,
    ) {
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function isSecret(): bool
    {
        return $this->secret;
    }

    public function getPlaceholder(): ?string
    {
        return $this->placeholder;
    }

    public function getDefault(): ?string
    {
        return $this->default;
    }
}