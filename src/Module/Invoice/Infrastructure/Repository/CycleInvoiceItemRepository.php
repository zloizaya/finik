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

namespace App\Module\Invoice\Infrastructure\Repository;

use App\Module\Invoice\Domain\Entity\InvoiceItem;
use App\Module\Invoice\Domain\Repository\InvoiceItemRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CycleInvoiceItemRepository extends AbstractCycleRepository implements InvoiceItemRepositoryInterface
{
    protected function entityClass(): string
    {
        return InvoiceItem::class;
    }

    public function findById(int $id): ?InvoiceItem
    {
        $item = $this->repository()->findByPK($id);

        return $item instanceof InvoiceItem ? $item : null;
    }

    public function findByInvoice(int $invoiceId): array
    {
        /** @var list<InvoiceItem> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('invoice_id', $invoiceId)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function maxSortOrder(int $invoiceId): int
    {
        $max = 0;
        foreach ($this->findByInvoice($invoiceId) as $item) {
            $max = max($max, $item->getSortOrder());
        }

        return $max;
    }

    public function save(InvoiceItem $item): void
    {
        $this->persist($item);
    }

    public function delete(InvoiceItem $item): void
    {
        $this->deleteEntity($item);
    }

    public function deleteByInvoice(int $invoiceId): void
    {
        foreach ($this->findByInvoice($invoiceId) as $item) {
            $this->deleteEntity($item);
        }
    }
}
