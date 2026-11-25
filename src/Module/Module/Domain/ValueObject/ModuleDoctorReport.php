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

namespace App\Module\Module\Domain\ValueObject;

use function array_filter;
use function array_values;

/**
 * Результат проверки реестра модулей, их состояния и архитектурных границ.
 */
final readonly class ModuleDoctorReport
{
    /**
     * @param list<ModuleDoctorIssue> $issues
     */
    public function __construct(
        public array $issues,
    ) {
    }

    /**
     * @return list<ModuleDoctorIssue>
     */
    public function errors(): array
    {
        return array_values(array_filter(
            $this->issues,
            static fn (ModuleDoctorIssue $issue): bool => $issue->isError(),
        ));
    }

    /**
     * @return list<ModuleDoctorIssue>
     */
    public function warnings(): array
    {
        return array_values(array_filter(
            $this->issues,
            static fn (ModuleDoctorIssue $issue): bool => !$issue->isError(),
        ));
    }

    public function hasErrors(): bool
    {
        return $this->errors() !== [];
    }
}
