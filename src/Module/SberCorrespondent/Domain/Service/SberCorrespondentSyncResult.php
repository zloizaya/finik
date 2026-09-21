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

namespace App\Module\SberCorrespondent\Domain\Service;

/**
 * Статистика синхронизации справочника контрагентов.
 */
final readonly class SberCorrespondentSyncResult
{
    public const STATUS_SUCCESS = 'success';
    public const STATUS_PARTIAL = 'partial';

    /**
     * @param list<string> $errors
     */
    public function __construct(
        private string $status,
        private int $created,
        private int $updated,
        private int $failed,
        private array $errors = [],
    ) {
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCreated(): int
    {
        return $this->created;
    }

    public function getUpdated(): int
    {
        return $this->updated;
    }

    public function getFailed(): int
    {
        return $this->failed;
    }

    /**
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @return array{status: string, created: int, updated: int, failed: int, errors: list<string>}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'created' => $this->created,
            'updated' => $this->updated,
            'failed' => $this->failed,
            'errors' => $this->errors,
        ];
    }
}