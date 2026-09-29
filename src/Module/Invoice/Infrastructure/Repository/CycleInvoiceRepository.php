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

use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\ORM\Select;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleInvoiceRepository extends AbstractCycleRepository implements InvoiceRepositoryInterface
{
    protected function entityClass(): string
    {
        return Invoice::class;
    }

    public function findById(int $id): ?Invoice
    {
        $invoice = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $invoice instanceof Invoice ? $invoice : null;
    }

    public function findWithDeleted(int $id): ?Invoice
    {
        $invoice = $this->repository()->findByPK($id);

        return $invoice instanceof Invoice ? $invoice : null;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        /** @var list<Invoice> $invoices */
        $invoices = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', $counterpartyId)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $invoices;
    }

    public function findOverdue(DateTimeImmutable $asOf): array
    {
        $invoices = $this->repository()
            ->select()
            ->where('deleted_at', null)
            ->andWhere('due_at', '<', $asOf)
            ->andWhere('status', '!=', 'paid')
            ->andWhere('status', '!=', 'cancelled')
            ->orderBy('id', 'ASC')
            ->fetchAll();

        /** @var list<Invoice> $invoices */
        return $invoices;
    }

    public function findUnpaid(): array
    {
        /** @var list<Invoice> $invoices */
        $invoices = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deleted_at', null)
                ->andWhere('status', 'not in', ['paid', 'cancelled'])
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $invoices;
    }

    public function findByContract(int $contractId): array
    {
        /** @var list<Invoice> $invoices */
        $invoices = iterator_to_array(
            $this->repository()
                ->select()
                ->where('contract_id', $contractId)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $invoices;
    }

    public function findAll(
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?int $contractId = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
    ): array {
        $select = $this->criteriaSelect($kind, $status, $counterpartyId, $contractId, $from, $to, $includeDeleted);

        $select->orderBy('id', 'ASC');

        /** @var list<Invoice> $invoices */
        $invoices = iterator_to_array($select->fetchAll(), false);

        return $invoices;
    }

    public function findPage(
        PaginationParams $params,
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?int $contractId = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
    ): PaginatedResult {
        return $this->paginate(
            $this->criteriaSelect($kind, $status, $counterpartyId, $contractId, $from, $to, $includeDeleted),
            ['id' => 'ASC'],
            $params,
        );
    }

    /**
     * @return Select<Invoice>
     */
    private function criteriaSelect(
        ?string $kind,
        ?string $status,
        ?int $counterpartyId,
        ?int $contractId,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        bool $includeDeleted,
    ): Select {
        /** @var Select<Invoice> $select */
        $select = $includeDeleted
            ? $this->repository()->select()
            : $this->repository()->select()->where('deleted_at', null);

        if ($kind !== null) {
            $select->andWhere('kind', $kind);
        }
        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($counterpartyId !== null) {
            $select->andWhere('counterparty_id', $counterpartyId);
        }
        if ($contractId !== null) {
            $select->andWhere('contract_id', $contractId);
        }
        if ($from !== null) {
            $select->andWhere('issued_at', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('issued_at', '<=', $to);
        }

        return $select;
    }

    public function existsNumber(int $counterpartyId, string $number, ?int $exceptId = null): bool
    {
        $select = $this->repository()->select()
            ->where('deleted_at', null)
            ->andWhere('counterparty_id', $counterpartyId)
            ->andWhere('number', $number);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function save(Invoice $invoice): void
    {
        $this->persist($invoice);
    }

    public function delete(Invoice $invoice): void
    {
        $invoice->markDeleted();
        $this->persist($invoice);
    }

    public function restore(Invoice $invoice): void
    {
        $invoice->restore();
        $this->persist($invoice);
    }
}