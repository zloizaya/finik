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

namespace App\Module\MoyskladImport\Application\Dto;

use DateTimeImmutable;

final readonly class MoyskladEmployeeDto
{
    public function __construct(
        public string $externalId,
        public string $fullName,
        public string $position,
        public DateTimeImmutable $hireDate,
        public int $salary,
        public string $currency,
        public ?string $phone,
        public ?string $email,
        public string $hash,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function updateFields(): array
    {
        return [
            'fullName' => $this->fullName,
            'position' => $this->position,
            'phone' => $this->phone,
            'email' => $this->email,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function profileFields(): array
    {
        $profile = [];
        if ($this->phone !== null) {
            $profile['phone'] = $this->phone;
        }
        if ($this->email !== null) {
            $profile['email'] = $this->email;
        }

        return $profile;
    }
}
