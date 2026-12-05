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

use App\Module\Salebot\Domain\Entity\SalebotClient;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface SalebotClientServiceInterface
{
    public function get(int $id): SalebotClient;

    /**
     * @param array<string, mixed> $client
     */
    public function upsertFromWebhook(array $client): SalebotClient;

    public function matchOrCreate(SalebotClient $client): SalebotClient;

    public function syncClient(string $externalClientId): SalebotClient;

    /**
     * @return int число обработанных страниц
     */
    public function syncClients(?string $afterId = null, int $limit = 500, int $maxPages = 20): int;

    /** @return PaginatedResult<SalebotClient> */
    public function page(?string $search, ?bool $unmatched, PaginationParams $params): PaginatedResult;

    /**
     * @return list<SalebotClient>
     */
    public function listForCounterparty(int $counterpartyId): array;
}
