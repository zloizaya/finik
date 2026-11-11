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

namespace App\Module\Job\OneC\Domain\ValueObject;

/**
 * Итог импорта сделок из 1С. Контракт ответа — `{imported, updated, skipped, errors}`.
 */
final readonly class OneCDealImportResult implements \JsonSerializable
{
    /**
     * @param list<string> $errors
     */
    public function __construct(
        public int $imported = 0,
        public int $updated = 0,
        public int $skipped = 0,
        public array $errors = [],
    ) {}

    public function addImported(): self
    {
        return new self($this->imported + 1, $this->updated, $this->skipped, $this->errors);
    }

    public function addUpdated(): self
    {
        return new self($this->imported, $this->updated + 1, $this->skipped, $this->errors);
    }

    public function addSkipped(): self
    {
        return new self($this->imported, $this->updated, $this->skipped + 1, $this->errors);
    }

    public function addError(string $error): self
    {
        return new self(
            $this->imported,
            $this->updated,
            $this->skipped,
            [...$this->errors, $error],
        );
    }

    /**
     * @return array{imported: int, updated: int, skipped: int, errors: list<string>}
     */
    public function toArray(): array
    {
        return [
            'imported' => $this->imported,
            'updated' => $this->updated,
            'skipped' => $this->skipped,
            'errors' => $this->errors,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
