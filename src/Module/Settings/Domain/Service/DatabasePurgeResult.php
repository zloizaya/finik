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

namespace App\Module\Settings\Domain\Service;

/**
 * Результат полной очистки базы данных.
 */
final readonly class DatabasePurgeResult
{
    public function __construct(
        private int $adminId,
        private string $adminEmail,
        private ?string $adminName,
        private int $deletedRows,
        private int $deletedUsers,
        private int $clearedTables,
    ) {
    }

    public function getAdminId(): int
    {
        return $this->adminId;
    }

    public function getAdminEmail(): string
    {
        return $this->adminEmail;
    }

    public function getAdminName(): ?string
    {
        return $this->adminName;
    }

    public function getDeletedRows(): int
    {
        return $this->deletedRows;
    }

    public function getDeletedUsers(): int
    {
        return $this->deletedUsers;
    }

    public function getClearedTables(): int
    {
        return $this->clearedTables;
    }

    /**
     * @return array{
     *     admin: array{id: int, email: string, name: string|null},
     *     deletedRows: int,
     *     deletedUsers: int,
     *     clearedTables: int
     * }
     */
    public function toArray(): array
    {
        return [
            'admin' => [
                'id' => $this->adminId,
                'email' => $this->adminEmail,
                'name' => $this->adminName,
            ],
            'deletedRows' => $this->deletedRows,
            'deletedUsers' => $this->deletedUsers,
            'clearedTables' => $this->clearedTables,
        ];
    }
}
