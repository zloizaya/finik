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

namespace App\Module\Transaction\Infrastructure\Repository;

use App\Module\Invoice\Domain\Repository\InvoicePaymentRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\ValueObject\TransactionInOutTotals;
use App\Module\Transaction\Domain\ValueObject\TransactionPeriodTotals;
use App\Module\Transaction\Domain\ValueObject\TransactionVatTotals;
use App\Module\Transaction\Domain\ValueObject\WalletDateTotals;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\Select;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;

final class CycleTransactionRepository extends AbstractCycleRepository implements TransactionRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly InvoicePaymentRepositoryInterface $invoicePayments,
        private readonly DatabaseInterface $database,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return Transaction::class;
    }

    public function findById(int $id): ?Transaction
    {
        $transaction = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $transaction instanceof Transaction ? $transaction : null;
    }

    public function findAll(bool $includeDeleted = false): array
    {
        $select = $this->repository()->select();

        if (!$includeDeleted) {
            $select->where('deleted_at', null);
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($select, false);

        return $transactions;
    }

    public function findPage(
        PaginationParams $params,
        ?int $walletId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $projectId = null,
        bool $includeDeleted = false,
        array|null $allowedWalletIds = null,
        array|null $legalEntityFilter = null,
    ): PaginatedResult {
        if (($allowedWalletIds !== null && $allowedWalletIds === [])
            || ($legalEntityFilter !== null && $legalEntityFilter === [])) {
            /** @var PaginatedResult<Transaction> $empty */
            $empty = PaginatedResult::empty($params->page, $params->perPage);

            return $empty;
        }

        /** @var Select<Transaction> $select */
        $select = $this->repository()->select();

        if (!$includeDeleted) {
            $select->where('deleted_at', null);
        }
        if ($walletId !== null) {
            $select->andWhere('wallet_id', $walletId);
        }
        if ($type !== null) {
            $select->andWhere('type', $type);
        }
        if ($from !== null) {
            $select->andWhere('date', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('date', '<=', $to);
        }
        if ($projectId !== null) {
            $select->andWhere('project_id', $projectId);
        }
        if ($allowedWalletIds !== null) {
            $select->andWhere('wallet_id', 'IN', $allowedWalletIds);
        }
        if ($legalEntityFilter !== null) {
            $select->andWhere('legal_entity_id', 'IN', $legalEntityFilter);
        }

        return $this->paginate($select, ['date' => 'DESC', 'id' => 'DESC'], $params);
    }

    public function findWithDeleted(int $id): ?Transaction
    {
        $transaction = $this->repository()->findByPK($id);

        return $transaction instanceof Transaction ? $transaction : null;
    }

    public function findByWallet(int $walletId, bool $includeDeleted = false): array
    {
        $select = $this->repository()
            ->select()
            ->where('wallet_id', $walletId);

        if (!$includeDeleted) {
            $select->andWhere('deleted_at', null);
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($select->fetchAll(), false);

        return $transactions;
    }

    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to, bool $includeDeleted = false): array
    {
        $select = $this->repository()
            ->select()
            ->where('date', '>=', $from)
            ->andWhere('date', '<=', $to);

        if (!$includeDeleted) {
            $select->andWhere('deleted_at', null);
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($select->fetchAll(), false);

        return $transactions;
    }

    public function findByWalletAndPeriod(
        int $walletId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        bool $includeDeleted = false,
    ): array {
        $select = $this->repository()
            ->select()
            ->where('wallet_id', $walletId)
            ->andWhere('date', '>=', $from)
            ->andWhere('date', '<=', $to);

        if (!$includeDeleted) {
            $select->andWhere('deleted_at', null);
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($select->fetchAll(), false);

        return $transactions;
    }

    public function findByWalletUpTo(int $walletId, DateTimeImmutable $asOf): array
    {
        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array(
            $this->repository()
                ->select()
                ->where('wallet_id', $walletId)
                ->andWhere('date', '<=', $asOf)
                ->andWhere('deleted_at', null)
                ->fetchAll(),
            false,
        );

        return $transactions;
    }

    public function findByCategory(int $categoryId): array
    {
        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array(
            $this->repository()
                ->select()
                ->where('category_id', $categoryId)
                ->andWhere('deleted_at', null)
                ->fetchAll(),
            false,
        );

        return $transactions;
    }

    public function findExpensesByPeriod(
        ?int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        $select = $this->repository()
            ->select()
            ->where('type', Transaction::TYPE_EXPENSE)
            ->andWhere('date', '>=', $from)
            ->andWhere('date', '<=', $to)
            ->andWhere('deleted_at', null);

        if ($categoryId !== null) {
            $select->andWhere('category_id', $categoryId);
        }

        /** @var list<Transaction> $transactions */
        $transactions = $select->fetchAll();

        return $transactions;
    }

    public function findExpensesByProject(int $projectId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $select = $this->repository()
            ->select()
            ->where('type', Transaction::TYPE_EXPENSE)
            ->andWhere('project_id', $projectId)
            ->andWhere('date', '>=', $from)
            ->andWhere('date', '<=', $to)
            ->andWhere('deleted_at', null);

        /** @var list<Transaction> $transactions */
        $transactions = $select->fetchAll();

        return $transactions;
    }

    public function findByTransferGroup(int $transferGroupId, bool $includeDeleted = false): array
    {
        $select = $this->repository()
            ->select()
            ->where('transfer_group_id', $transferGroupId);

        if (!$includeDeleted) {
            $select->andWhere('deleted_at', null);
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array($select->fetchAll(), false);

        return $transactions;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        $transactions = $this->repository()
            ->select()
            ->where('counterparty_id', $counterpartyId)
            ->andWhere('deleted_at', null)
            ->orderBy(['date' => 'ASC'])
            ->fetchAll();

        /** @var list<Transaction> $transactions */
        return $transactions;
    }

    public function findByInvoice(int $invoiceId): array
    {
        $ids = $this->invoicePayments->findTransactionIdsByInvoice($invoiceId);
        if ($ids === []) {
            return [];
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array(
            $this->repository()
                ->select()
                ->where('id', 'in', $ids)
                ->andWhere('deleted_at', null)
                ->fetchAll(),
            false,
        );

        return $transactions;
    }

    public function save(Transaction $transaction): void
    {
        $this->persist($transaction);
    }

    public function delete(Transaction $transaction): void
    {
        $transaction->markDeleted();
        $this->persist($transaction);
    }

    public function restore(Transaction $transaction): void
    {
        $transaction->restore();
        $this->persist($transaction);
    }

    /**
     * Агрегаты за период через Cycle DBAL (а не ORM-сущности): на больших объёмах
     * загрузка десятков тысяч сущностей Transaction не вмещается в лимит памяти
     * CLI/веб-воркера, поэтому тянутся готовые GROUP BY-строки. Результат — VO,
     * суммы в копейках (bigint), никаких float.
     *
     * @return list<TransactionPeriodTotals>
     */
    public function aggregatePeriodTotals(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array {
        $sql = <<<'SQL'
            SELECT t.type AS type,
                   t.category_id AS category_id,
                   c.name AS category_name,
                   w.currency AS currency,
                   DATE(t.date) AS date,
                   SUM(t.amount)::bigint AS total,
                   COUNT(*)::int AS count
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            LEFT JOIN category c ON c.id = t.category_id
            WHERE t.deleted_at IS NULL
              AND t.type IN ('income', 'expense')
              AND t.date >= :from
              AND t.date <= :to
            SQL;
        $params = [
            'from' => $from->format('Y-m-d H:i:s'),
            'to' => $to->format('Y-m-d H:i:s'),
        ];

        if ($projectId !== null) {
            $sql .= ' AND t.project_id = :projectId';
            $params['projectId'] = $projectId;
        }

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        $sql .= ' GROUP BY t.type, t.category_id, c.name, w.currency, DATE(t.date)';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new TransactionPeriodTotals(
                (string) $row['type'],
                isset($row['category_id']) ? (int) $row['category_id'] : null,
                isset($row['category_name']) ? (string) $row['category_name'] : null,
                (string) $row['currency'],
                (string) $row['date'],
                (int) $row['total'],
                (int) $row['count'],
            );
        }

        return $result;
    }

    /**
     * Агрегат НДС по операциям со ставкой за период (GROUP BY type/currency/day).
     * net/gross вычисляются в SQL по хранимым amount/vat_amount/vat_included.
     *
     * @return list<TransactionVatTotals>
     */
    public function aggregatePeriodVat(DateTimeImmutable $from, DateTimeImmutable $to, ?array $legalEntityFilter = null): array
    {
        $sql = <<<'SQL'
            SELECT t.type AS type,
                   w.currency AS currency,
                   DATE(t.date) AS date,
                   COUNT(*)::int AS count,
                   SUM(CASE WHEN t.vat_included THEN t.amount - t.vat_amount ELSE t.amount END)::bigint AS net,
                   SUM(t.vat_amount)::bigint AS vat,
                   SUM(CASE WHEN t.vat_included THEN t.amount ELSE t.amount + t.vat_amount END)::bigint AS gross
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            WHERE t.deleted_at IS NULL
              AND t.type IN ('income', 'expense')
              AND t.vat_rate IS NOT NULL
              AND t.vat_amount IS NOT NULL
              AND t.date >= :from
              AND t.date <= :to
            SQL;
        $params = ['from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')];

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        $sql .= ' GROUP BY t.type, w.currency, DATE(t.date)';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new TransactionVatTotals(
                (string) $row['type'],
                (string) $row['currency'],
                (string) $row['date'],
                (int) $row['count'],
                (int) $row['net'],
                (int) $row['vat'],
                (int) $row['gross'],
            );
        }

        return $result;
    }

    /**
     * Знаковый итог по всем операциям кошелька (income/transfer: +amount,
     * expense: −amount), опционально ограниченный периодом.
     */
    public function sumSignedByWallet(int $walletId): int
    {
        return $this->sumSignedByWalletPeriod($walletId);
    }

    public function sumSignedByWalletInPeriod(int $walletId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return $this->sumSignedByWalletPeriod($walletId, $from, $to);
    }

    private function sumSignedByWalletPeriod(int $walletId, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): int
    {
        $sql = 'SELECT COALESCE(SUM(CASE WHEN t.type = \'expense\' THEN -t.amount ELSE t.amount END), 0)::bigint AS total '
            . 'FROM transactions t WHERE t.deleted_at IS NULL AND t.wallet_id = :walletId';
        $params = ['walletId' => $walletId];

        if ($from !== null) {
            $sql .= ' AND t.date >= :from';
            $params['from'] = $from->format('Y-m-d H:i:s');
        }

        if ($to !== null) {
            $sql .= ' AND t.date <= :to';
            $params['to'] = $to->format('Y-m-d H:i:s');
        }

        /** @var array<string, int|string> $row */
        $row = $this->database->query($sql, $params)->fetch();

        return (int) $row['total'];
    }

    /**
     * Знаковые суммы по кошелькам на дату включительно: wallet_id => total.
     * Опциональный projectId ограничивает операции проектом.
     *
     * @return array<int, int>
     */
    public function sumSignedByWalletsUpTo(
        ?DateTimeImmutable $asOf,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array {
        $sql = 'SELECT t.wallet_id AS wallet_id, '
            . 'COALESCE(SUM(CASE WHEN t.type = \'expense\' THEN -t.amount ELSE t.amount END), 0)::bigint AS total '
            . 'FROM transactions t WHERE t.deleted_at IS NULL';
        $params = [];

        if ($asOf !== null) {
            $sql .= ' AND t.date <= :asOf';
            $params['asOf'] = $asOf->format('Y-m-d H:i:s');
        }

        if ($walletId !== null) {
            $sql .= ' AND t.wallet_id = :walletId';
            $params['walletId'] = $walletId;
        }

        if ($projectId !== null) {
            $sql .= ' AND t.project_id = :projectId';
            $params['projectId'] = $projectId;
        }

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        $sql .= ' GROUP BY t.wallet_id';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();
        $totals = [];

        foreach ($rows as $row) {
            $totals[(int) $row['wallet_id']] = (int) $row['total'];
        }

        return $totals;
    }

    /**
     * Знаковые суммы операций по кошельку/валюте/дню на дату включительно.
     * Опциональный projectId ограничивает операции проектом.
     *
     * @return list<WalletDateTotals>
     */
    public function aggregateSignedByWalletDateUpTo(
        DateTimeImmutable $asOf,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array {
        $sql = <<<'SQL'
            SELECT t.wallet_id AS wallet_id,
                   w.currency AS currency,
                   DATE(t.date) AS date,
                   COALESCE(SUM(CASE WHEN t.type = 'expense' THEN -t.amount ELSE t.amount END), 0)::bigint AS total,
                   COUNT(*)::int AS count
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            WHERE t.deleted_at IS NULL AND t.date <= :asOf
            SQL;

        $params = ['asOf' => $asOf->format('Y-m-d H:i:s')];

        if ($projectId !== null) {
            $sql .= ' AND t.project_id = :projectId';
            $params['projectId'] = $projectId;
        }

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        $sql .= ' GROUP BY t.wallet_id, w.currency, DATE(t.date)';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new WalletDateTotals(
                (int) $row['wallet_id'],
                (string) $row['currency'],
                (string) $row['date'],
                (int) $row['total'],
                (int) $row['count'],
            );
        }

        return $result;
    }

    /**
     * Поступления/расходы по дням за период: один SQL GROUP BY вместо
     * загрузки операций (прогноз кассовых разрывов). Границы периода
     * нормализуются к целым суткам: с 00:00:00 первого дня по 23:59:59 последнего.
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return list<TransactionInOutTotals>
     */
    public function aggregateInOutByDate(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?array $legalEntityFilter = null,
    ): array {
        $sql = <<<'SQL'
            SELECT DATE(t.date) AS date,
                   COALESCE(SUM(CASE
                       WHEN t.type = 'income' THEN t.amount
                       WHEN t.type = 'transfer' AND t.amount > 0 THEN t.amount
                       ELSE 0
                   END), 0)::bigint AS inflow,
                   COALESCE(SUM(CASE
                       WHEN t.type = 'expense' THEN t.amount
                       WHEN t.type = 'transfer' AND t.amount < 0 THEN -t.amount
                       ELSE 0
                   END), 0)::bigint AS outflow
            FROM transactions t
            WHERE t.deleted_at IS NULL
              AND t.date >= :from
              AND t.date <= :to
            SQL;

        $params = [
            'from' => $from->setTime(0, 0, 0)->format('Y-m-d H:i:s'),
            'to' => $to->setTime(23, 59, 59)->format('Y-m-d H:i:s'),
        ];

        if ($walletId !== null) {
            $sql .= ' AND t.wallet_id = :walletId';
            $params['walletId'] = $walletId;
        }

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        $sql .= ' GROUP BY DATE(t.date) ORDER BY DATE(t.date) ASC';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new TransactionInOutTotals(
                (string) $row['date'],
                (int) $row['inflow'],
                (int) $row['outflow'],
            );
        }

        return $result;
    }

    /** Разница ответа по расходам: единое SUM по периоду/категории; ограничение по проекту учитывается в хвосте SQL. */
    public function sumExpensesTotal(
        ?int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): int {
        $sql = 'SELECT COALESCE(SUM(t.amount), 0)::bigint AS total FROM transactions t '
            . 'WHERE t.deleted_at IS NULL AND t.type = \'expense\' AND t.date >= :from AND t.date <= :to';
        $params = ['from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')];

        if ($categoryId !== null) {
            $sql .= ' AND t.category_id = :categoryId';
            $params['categoryId'] = $categoryId;
        }

        if ($projectId !== null) {
            $sql .= ' AND t.project_id = :projectId';
            $params['projectId'] = $projectId;
        }

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        /** @var array<string, int|string> $row */
        $row = $this->database->query($sql, $params)->fetch();

        return (int) $row['total'];
    }

    public function sumByTypeInPeriod(
        string $type,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
    ): int {
        $sql = 'SELECT COALESCE(SUM(t.amount), 0)::bigint AS total FROM transactions t '
            . 'WHERE t.deleted_at IS NULL AND t.type = :type AND t.date >= :from AND t.date <= :to';
        $params = ['type' => $type, 'from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')];

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        /** @var array<string, int|string> $row */
        $row = $this->database->query($sql, $params)->fetch();

        return (int) $row['total'];
    }

    /**
     * SQL-хвост фильтра операций по юрлицам: ` AND t.legal_entity_id IN (:…)`.
     *
     * @param non-empty-string $sql
     * @param array<string, mixed> $params
     *
     * @return non-empty-string
     */
    private function appendLegalEntityFilter(string $sql, ?array $legalEntityFilter, array &$params): string
    {
        if ($legalEntityFilter === null) {
            return $sql;
        }

        if ($legalEntityFilter === []) {
            return $sql . ' AND FALSE';
        }

        $placeholders = [];
        foreach (array_values($legalEntityFilter) as $i => $id) {
            $key = 'legalEntity' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }

        return $sql . ' AND t.legal_entity_id IN (' . implode(', ', $placeholders) . ')';
    }
}