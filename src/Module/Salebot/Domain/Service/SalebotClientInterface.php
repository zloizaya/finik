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

namespace App\Module\Salebot\Domain\Service;

use App\Module\Salebot\Domain\ValueObject\SalebotClientPage;

interface SalebotClientInterface
{
    /**
     * @return array<string, mixed>
     */
    public function sendMessage(string $clientId, string $text, ?int $messageId = null, ?int $timeShift = null): array;

    /**
     * @return array<string, mixed>
     */
    public function sendPlatformMessage(string $platformId, string $text, ?string $groupId = null): array;

    /**
     * @param array<string, string> $variables
     * @return array<string, mixed>
     */
    public function saveVariables(string $clientId, array $variables): array;

    /**
     * @return array<string, mixed>
     */
    public function saveVariable(string $clientId, string $variableName, string $value): array;

    /**
     * @return array<string, mixed>
     */
    public function getVariables(string $clientId): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function getHistory(string $clientId, int $limit = 200): array;

    public function getClientsPage(?string $afterId = null, int $limit = 500): SalebotClientPage;

    public function findClientIdByPhone(string $phone): ?string;

    public function findClientIdByEmail(string $email): ?string;

    public function findClientIdByPlatformId(string $platformId, ?string $groupId = null): ?string;

    /**
     * Проверка ключа и базового доступа к клиентам.
     *
     * @return array<string, mixed>
     */
    public function checkConnection(): array;
}
