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

namespace App\Module\Vat\Infrastructure\Repository;

use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Module\Vat\Domain\Repository\VatInvoiceRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleVatInvoiceRepository extends AbstractCycleRepository implements VatInvoiceRepositoryInterface
{
    protected function entityClass(): string
    {
        return VatInvoice::class;
    }

    public function findById(int $id): ?VatInvoice
    {
        $invoice = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $invoice instanceof VatInvoice ? $invoice : null;
    }

    public function findWithDeleted(int $id): ?VatInvoice
    {
        $invoice = $this->repository()->findByPK($id);

        return $invoice instanceof VatInvoice ? $invoice : null;
    }

    public function findPage(
        PaginationParams $params,
        ?string $kind = null,
        ?string $status = null,
        ?int $counterpartyId = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        bool $includeDeleted = false,
    ): PaginatedResult {
        return $this->paginate(
            $this->criteriaSelect($kind, $status, $counterpartyId, $from, $to, $includeDeleted),
            ['id' => 'ASC'],
            $params,
        );
    }

    public function findByPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $kind = null,
    ): array {
        $select = $this->repository()
            ->select()
            ->where('deleted_at', null)
            ->andWhere('issued_at', '>=', $from)
            ->andWhere('issued_at', '<=', $to)
            ->orderBy('id', 'ASC');

        if ($kind !== null) {
            $select->andWhere('kind', $kind);
        }

        /** @var list<VatInvoice> $invoices */
        $invoices = iterator_to_array($select->fetchAll(), false);

        return $invoices;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        /** @var list<VatInvoice> $invoices */
        $invoices = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deleted_at', null)
                ->where('counterparty_id', $counterpartyId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $invoices;
    }

    public function existsNumber(string $number, ?int $exceptId = null): bool
    {
        $select = $this->repository()
            ->select()
            ->where('number', $number);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function save(VatInvoice $invoice): void
    {
        $this->persist($invoice);
    }

    public function delete(VatInvoice $invoice): void
    {
        $invoice->markDeleted();
        $this->persist($invoice);
    }

    public function restore(VatInvoice $invoice): void
    {
        $invoice->restore();
        $this->persist($invoice);
    }

    /**
     * @return Select<VatInvoice>
     */
    private function criteriaSelect(
        ?string $kind,
        ?string $status,
        ?int $counterpartyId,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        bool $includeDeleted,
    ): Select {
        /** @var Select<VatInvoice> $select */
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
        if ($from !== null) {
            $select->andWhere('issued_at', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('issued_at', '<=', $to);
        }

        return $select;
    }
}
