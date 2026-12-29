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
use App\Module\Invoice\Domain\ValueObject\CounterpartyOutstandingAggregate;
use App\Module\Invoice\Domain\ValueObject\InvoicePeriodTotals;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleInvoiceRepository extends AbstractCycleRepository implements InvoiceRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
    ) {
        parent::__construct($orm, $entityManager);
    }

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

    public function findByIdForUpdate(int $id): ?Invoice
    {
        /** @var Invoice|null $invoice */
        $invoice = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->forUpdate()
            ->fetchOne();

        return $invoice;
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

    public function findByDealId(int $dealId): array
    {
        /** @var list<Invoice> $invoices */
        $invoices = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deal_id', $dealId)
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
        ?int $departmentId = null,
        ?int $dealId = null,
    ): array {
        $select = $this->criteriaSelect($kind, $status, $counterpartyId, $contractId, $from, $to, $includeDeleted, null, null, $departmentId, $dealId);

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
        ?array $legalEntityFilter = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
        ?string $q = null,
        array $counterpartyIds = [],
        array $contactIds = [],
        ?string $sort = null,
        ?string $order = null,
    ): PaginatedResult {
        if (($allowedProjectIds !== null && $allowedProjectIds === [])
            || ($legalEntityFilter !== null && $legalEntityFilter === [])) {
            /** @var PaginatedResult<Invoice> $empty */
            $empty = PaginatedResult::empty($params->page, $params->perPage);

            return $empty;
        }

        $dir = strtolower((string) $order) === 'asc' ? 'ASC' : 'DESC';
        $sortMap = [
            'number' => 'number',
            'issuedAt' => 'issued_at',
            'amount' => 'amount',
            'dueAt' => 'due_at',
            'status' => 'status',
            'id' => 'id',
        ];
        $orderColumns = ($sort !== null && isset($sortMap[$sort]))
            ? [$sortMap[$sort] => $dir, 'id' => $dir]
            : ['id' => 'ASC'];

        return $this->paginate(
            $this->criteriaSelect($kind, $status, $counterpartyId, $contractId, $from, $to, $includeDeleted, $legalEntityFilter, $allowedProjectIds, $departmentId, null, $q, $counterpartyIds, $contactIds),
            $orderColumns,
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
        ?array $legalEntityFilter = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
        ?int $dealId = null,
        ?string $q = null,
        array $counterpartyIds = [],
        array $contactIds = [],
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
        if ($dealId !== null) {
            $select->andWhere('deal_id', $dealId);
        }
        if ($legalEntityFilter !== null) {
            $select->andWhere('legal_entity_id', 'IN', $legalEntityFilter);
        }
        if ($departmentId !== null) {
            $select->andWhere('department_id', $departmentId);
        }
        if ($allowedProjectIds !== null) {
            // Счета без проекта (project_id IS NULL) видны всем — как в транзакциях.
            $select->andWhere(static function (QueryBuilder $q) use ($allowedProjectIds): void {
                $q->where('project_id', null)->orWhere('project_id', 'IN', $allowedProjectIds);
            });
        }
        if ($from !== null) {
            $select->andWhere('issued_at', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('issued_at', '<=', $to);
        }
        $term = trim((string) $q);
        if ($term !== '') {
            $like = '%' . $term . '%';
            $select->andWhere(static function (QueryBuilder $builder) use ($like, $counterpartyIds, $contactIds): void {
                $builder->where('number', 'LIKE', $like)->orWhere('description', 'LIKE', $like);
                if ($counterpartyIds !== []) {
                    $builder->orWhere('counterparty_id', 'IN', $counterpartyIds);
                }
                if ($contactIds !== []) {
                    $builder->orWhere('contact_id', 'IN', $contactIds);
                }
            });
        }

        return $select;
    }

    public function existsNumber(
        ?int $counterpartyId,
        string $number,
        ?int $exceptId = null,
        ?int $contactId = null,
    ): bool {
        $select = $this->repository()->select()
            ->where('deleted_at', null)
            ->andWhere('number', $number);

        if ($counterpartyId !== null) {
            $select->andWhere('counterparty_id', $counterpartyId);
        } else {
            $select->andWhere('counterparty_id', null);
            if ($contactId !== null) {
                $select->andWhere('contact_id', $contactId);
            }
        }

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

    /**
     * Агрегаты по неоплаченным счетам заданного типа за дату отчёта:
     * остаток к оплате и бакеты просрочки, свёрнутые по (counterparty, валюте).
     * Запрос идёт через Cycle DBAL (не ORM): инвойсы не гидратируются, GROUP BY
     * считает сразу в SQL — счётчики и суммы в копейках, см. комментарий выше
     * в Transaction-репозитории про лимит памяти.
     *
     * @return list<CounterpartyOutstandingAggregate>
     */
    public function aggregateOutstandingByCounterparty(
        DateTimeImmutable $asOf,
        string $kind,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $asOfString = $asOf->format('Y-m-d');
        $sql = <<<'SQL'
            SELECT i.counterparty_id AS counterparty_id,
                   i.currency AS currency,
                   COUNT(*)::int AS count,
                   SUM(i.amount - i.paid_amount)::bigint AS total,
                   SUM(CASE WHEN i.due_at IS NOT NULL AND i.due_at < :asOf
                            THEN i.amount - i.paid_amount ELSE 0 END)::bigint AS overdue,
                   SUM(CASE WHEN i.due_at IS NOT NULL AND i.due_at < :asOf AND i.due_at >= :d30
                            THEN i.amount - i.paid_amount ELSE 0 END)::bigint AS d0_30,
                   SUM(CASE WHEN i.due_at IS NOT NULL AND i.due_at < :d30 AND i.due_at >= :d60
                            THEN i.amount - i.paid_amount ELSE 0 END)::bigint AS d31_60,
                   SUM(CASE WHEN i.due_at IS NOT NULL AND i.due_at < :d60 AND i.due_at >= :d90
                            THEN i.amount - i.paid_amount ELSE 0 END)::bigint AS d61_90,
                   SUM(CASE WHEN i.due_at IS NOT NULL AND i.due_at < :d90
                            THEN i.amount - i.paid_amount ELSE 0 END)::bigint AS d90plus
            FROM invoices i
            WHERE i.deleted_at IS NULL
              AND i.kind = :kind
              AND i.status NOT IN ('draft', 'paid', 'cancelled')
              AND (i.amount - i.paid_amount) > 0
            SQL;

        $params = [
            'asOf' => $asOfString,
            'd30' => $asOf->modify('-30 days')->format('Y-m-d'),
            'd60' => $asOf->modify('-60 days')->format('Y-m-d'),
            'd90' => $asOf->modify('-90 days')->format('Y-m-d'),
            'kind' => $kind,
        ];

        if ($projectId !== null) {
            $sql .= ' AND i.project_id = :projectId';
            $params['projectId'] = $projectId;
        }

        if ($legalEntityFilter === []) {
            $sql .= ' AND FALSE';
        } elseif ($legalEntityFilter !== null) {
            $placeholders = [];
            foreach (array_values($legalEntityFilter) as $index => $legalEntityId) {
                $key = 'legalEntity' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $legalEntityId;
            }

            $sql .= ' AND i.legal_entity_id IN (' . implode(', ', $placeholders) . ')';
        }

        if ($departmentId !== null) {
            $sql .= ' AND i.department_id = :departmentId';
            $params['departmentId'] = $departmentId;
        }

        $sql .= ' GROUP BY i.counterparty_id, i.currency';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new CounterpartyOutstandingAggregate(
                (int) $row['counterparty_id'],
                (string) $row['currency'],
                (int) $row['count'],
                (int) $row['total'],
                (int) $row['overdue'],
                (int) $row['d0_30'],
                (int) $row['d31_60'],
                (int) $row['d61_90'],
                (int) $row['d90plus'],
            );
        }

        return $result;
    }

    /**
     * Остаток к оплате по неоплаченным счетам kind со сроком до `$dueUpTo`
     * включительно, свёрнутый по валюте (резерв кредиторки дашборда
     * собственника, горизонт 30 дней от даты состояния).
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<array{currency: string, total: int, count: int}>
     */
    public function aggregateOutstandingDueUpTo(
        DateTimeImmutable $dueUpTo,
        string $kind,
        ?array $legalEntityFilter = null,
    ): array {
        $sql = <<<'SQL'
            SELECT i.currency AS currency,
                   SUM(i.amount - i.paid_amount)::bigint AS total,
                   COUNT(*)::int AS count
            FROM invoices i
            WHERE i.deleted_at IS NULL
              AND i.kind = :kind
              AND i.status NOT IN ('draft', 'paid', 'cancelled')
              AND (i.amount - i.paid_amount) > 0
              AND i.due_at IS NOT NULL
              AND i.due_at <= :dueUpTo
            SQL;

        $params = [
            'kind' => $kind,
            'dueUpTo' => $dueUpTo->format('Y-m-d'),
        ];

        if ($legalEntityFilter === []) {
            $sql .= ' AND FALSE';
        } elseif ($legalEntityFilter !== null) {
            $placeholders = [];
            foreach ($legalEntityFilter as $index => $legalEntityId) {
                $key = 'legalEntity' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $legalEntityId;
            }

            $sql .= ' AND i.legal_entity_id IN (' . implode(', ', $placeholders) . ')';
        }

        $sql .= ' GROUP BY i.currency';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'currency' => (string) $row['currency'],
                'total' => (int) $row['total'],
                'count' => (int) $row['count'],
            ];
        }

        return $result;
    }

    public function aggregateIssuedByPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $sql = <<<'SQL'
            SELECT i.kind AS kind,
                   i.currency AS currency,
                   DATE(i.issued_at) AS date,
                   COUNT(*)::int AS count,
                   SUM(i.amount)::bigint AS total
            FROM invoices i
            WHERE i.deleted_at IS NULL
              AND i.status NOT IN ('draft', 'cancelled')
              AND i.issued_at >= :from
              AND i.issued_at <= :to
            SQL;
        $params = [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
        ];

        if ($projectId !== null) {
            $sql .= ' AND i.project_id = :projectId';
            $params['projectId'] = $projectId;
        }

        if ($legalEntityFilter === []) {
            $sql .= ' AND FALSE';
        } elseif ($legalEntityFilter !== null) {
            $placeholders = [];
            foreach (array_values($legalEntityFilter) as $index => $legalEntityId) {
                $key = 'legalEntity' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $legalEntityId;
            }

            $sql .= ' AND i.legal_entity_id IN (' . implode(', ', $placeholders) . ')';
        }

        if ($departmentId !== null) {
            $sql .= ' AND i.department_id = :departmentId';
            $params['departmentId'] = $departmentId;
        }

        $sql .= ' GROUP BY i.kind, i.currency, DATE(i.issued_at)
                  ORDER BY i.kind, i.currency, DATE(i.issued_at)';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new InvoicePeriodTotals(
                (string) $row['kind'],
                (string) $row['currency'],
                (string) $row['date'],
                (int) $row['count'],
                (int) $row['total'],
            );
        }

        return $result;
    }
}