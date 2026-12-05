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

namespace App\Module\Invoice\Domain\Service;

use App\Module\Invoice\Domain\Entity\InvoiceItem;

interface InvoiceItemServiceInterface
{
    /**
     * @return list<InvoiceItem>
     */
    public function list(int $invoiceId): array;

    /**
     * @param array<array-key, mixed> $data
     */
    public function add(int $invoiceId, array $data, ?int $actorId = null): InvoiceItem;

    /**
     * @param array<array-key, mixed> $data
     */
    public function update(int $invoiceId, int $itemId, array $data, ?int $actorId = null): InvoiceItem;

    public function delete(int $invoiceId, int $itemId, ?int $actorId = null): void;

    /**
     * @param list<array<array-key, mixed>> $items
     *
     * @return list<InvoiceItem>
     */
    public function replace(int $invoiceId, array $items, ?int $actorId = null): array;

    /**
     * @param list<array<array-key, mixed>> $items
     */
    public function import(int $invoiceId, array $items, ?int $actorId = null): int;
}
