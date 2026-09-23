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

use App\Module\Bank\Domain\Entity\BankConnection;

interface BankConnectionServiceInterface
{
    /**
     * @return list<BankConnection>
     */
    public function findAll(): array;

    public function findById(int $id): ?BankConnection;

    /**
     * @param array<string, string> $credentials
     */
    public function create(
        string $providerCode,
        int $walletId,
        string $externalAccountNumber,
        ?string $displayName = null,
        bool $isActive = true,
        array $credentials = [],
    ): BankConnection;

    /**
     * Частичное обновление подключения. Пустые секретные значения не затирают сохранённые.
     *
     * @param array<string, string>|null $credentials null — не менять
     */
    public function update(
        int $id,
        ?int $walletId = null,
        ?string $externalAccountNumber = null,
        ?string $displayName = null,
        ?bool $isActive = null,
        ?array $credentials = null,
        bool $clearDisplayName = false,
    ): BankConnection;

    public function delete(int $id): void;

    public function decryptCredentials(BankConnection $connection): BankCredentials;
}