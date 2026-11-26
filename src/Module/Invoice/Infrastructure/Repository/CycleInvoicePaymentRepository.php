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

use App\Module\Invoice\Domain\Entity\InvoicePayment;
use App\Module\Invoice\Domain\Repository\InvoicePaymentRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function array_map;
use function iterator_to_array;

final class CycleInvoicePaymentRepository extends AbstractCycleRepository implements InvoicePaymentRepositoryInterface
{
    protected function entityClass(): string
    {
        return InvoicePayment::class;
    }

    public function findByInvoice(int $invoiceId): array
    {
        /** @var list<InvoicePayment> $payments */
        $payments = iterator_to_array(
            $this->repository()->findAll(['invoice_id' => $invoiceId], ['id' => 'ASC']),
            false,
        );

        return $payments;
    }

    public function findByInvoiceIds(array $invoiceIds): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        /** @var list<InvoicePayment> $payments */
        $payments = iterator_to_array(
            $this->repository()
                ->select()
                ->where('invoice_id', 'IN', $invoiceIds)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $payments;
    }

    public function findByTransaction(int $transactionId): array
    {
        /** @var list<InvoicePayment> $payments */
        $payments = iterator_to_array(
            $this->repository()->findAll(['transaction_id' => $transactionId], ['id' => 'ASC']),
            false,
        );

        return $payments;
    }

    public function findTransactionIdsByInvoice(int $invoiceId): array
    {
        $payments = $this->findByInvoice($invoiceId);

        /** @var list<int> $ids */
        $ids = array_map(
            static fn(InvoicePayment $payment): int => $payment->getTransactionId(),
            $payments,
        );

        return $ids;
    }

    public function save(InvoicePayment $payment): void
    {
        $this->persist($payment);
    }

    public function delete(InvoicePayment $payment): void
    {
        $this->deleteEntity($payment);
    }
}