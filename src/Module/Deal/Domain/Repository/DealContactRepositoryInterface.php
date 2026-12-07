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

namespace App\Module\Deal\Domain\Repository;

/**
 * Связь many-to-many `deal_contacts` (без отдельной сущности).
 *
 * `deals.contact_id` остаётся основным контактом для старых сценариев;
 * полный набор связей хранится здесь.
 */
interface DealContactRepositoryInterface
{
    /**
     * Идемпотентно добавляет связи сделки с контактами и выставляет основной
     * контакт. Уже существующие связи не дублируются.
     *
     * @param list<array{contactId: int, isMain: bool}> $contacts
     * @return int|null id основного контакта Finik
     */
    public function syncForDeal(int $dealId, array $contacts): ?int;

    /**
     * @return list<array{contactId: int, isMain: bool}>
     */
    public function findByDeal(int $dealId): array;

    public function countAll(): int;

    /**
     * @return list<int>
     */
    public function findDealIdsWithoutContacts(int $limit = 100): array;

    /**
     * @return list<int>
     */
    public function findContactIdsWithoutDeals(int $limit = 100): array;
}
