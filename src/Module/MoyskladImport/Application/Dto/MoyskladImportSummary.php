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

use function sprintf;

final class MoyskladImportSummary
{
    private int $imported = 0;
    private int $updated = 0;
    private int $skipped = 0;
    private int $errors = 0;

    /** @var list<string> */
    private array $warnings = [];

    public function addImported(): void
    {
        $this->imported++;
    }

    public function addUpdated(): void
    {
        $this->updated++;
    }

    public function addSkipped(): void
    {
        $this->skipped++;
    }

    public function addError(): void
    {
        $this->errors++;
    }

    public function addWarning(string $warning): void
    {
        $this->warnings[] = $warning;
    }

    public function getImported(): int
    {
        return $this->imported;
    }

    public function getUpdated(): int
    {
        return $this->updated;
    }

    public function getSkipped(): int
    {
        return $this->skipped;
    }

    public function getErrors(): int
    {
        return $this->errors;
    }

    /** @return list<string> */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function format(): string
    {
        return sprintf(
            'Imported: %d, Updated: %d, Skipped: %d, Errors: %d',
            $this->imported,
            $this->updated,
            $this->skipped,
            $this->errors,
        );
    }
}
