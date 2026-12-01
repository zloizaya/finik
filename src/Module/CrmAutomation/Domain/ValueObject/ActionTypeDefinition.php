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

namespace App\Module\CrmAutomation\Domain\ValueObject;

/**
 * Метаданные типа действия из кодового реестра.
 *
 * `paramsSchema` — финальная JSON Schema параметров действия.
 */
final readonly class ActionTypeDefinition
{
    /**
     * @param array<array-key, mixed> $paramsSchema
     */
    public function __construct(
        public string $code,
        public string $label,
        public array $paramsSchema,
        public bool $isEnabled = true,
    ) {}

    /**
     * @return array{code: string, label: string, paramsSchema: array<array-key, mixed>, isEnabled: bool}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'label' => $this->label,
            'paramsSchema' => $this->paramsSchema,
            'isEnabled' => $this->isEnabled,
        ];
    }
}
