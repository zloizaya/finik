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
use App\Module\Transaction\Domain\ValueObject\ExpenseCandidateRow;
use App\Module\Transaction\Domain\ValueObject\ExpenseDailyCount;
use App\Module\Transaction\Domain\ValueObject\ExpenseGroupStats;
use App\Module\Transaction\Domain\ValueObject\TransactionInOutTotals;
use App\Module\Transaction\Domain\ValueObject\TransactionPeriodTotals;
use App\Module\Transaction\Domain\ValueObject\TransactionVatTotals;
use App\Module\Transaction\Domain\ValueObject\AccountCardEntry;
use App\Module\Transaction\Domain\ValueObject\CategoryBalanceAggregate;
use App\Module\Transaction\Domain\ValueObject\CategoryTurnoverAggregate;
use App\Module\Transaction\Domain\ValueObject\CounterpartyPeriodAggregate;
use App\Module\Transaction\Domain\ValueObject\CounterpartyTurnoverRow;
use App\Module\Transaction\Domain\ValueObject\VatRetroCandidateRow;
use App\Module\Transaction\Domain\ValueObject\WalletDateTotals;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;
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

    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<Transaction> $transactions */
        $transactions = iterator_to_array(
            $this->repository()
                ->select()
                ->where('id', 'IN', $ids)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $transactions;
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
        ?int $departmentId = null,
        ?int $amountFrom = null,
        ?int $amountTo = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?int $employeeId = null,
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
        if ($departmentId !== null) {
            $select->andWhere('department_id', $departmentId);
        }
        if ($categoryId !== null) {
            $select->andWhere('category_id', $categoryId);
        }
        if ($counterpartyId !== null) {
            $select->andWhere('counterparty_id', $counterpartyId);
        }
        if ($employeeId !== null) {
            $select->andWhere('employee_id', $employeeId);
        }
        if ($amountFrom !== null || $amountTo !== null) {
            $select->andWhere(static function (QueryBuilder $query) use ($amountFrom, $amountTo): void {
                $query
                    ->where(static function (QueryBuilder $positive) use ($amountFrom, $amountTo): void {
                        if ($amountFrom !== null) {
                            $positive->andWhere('amount', '>=', $amountFrom);
                        }
                        if ($amountTo !== null) {
                            $positive->andWhere('amount', '<=', $amountTo);
                        }
                    })
                    ->orWhere(static function (QueryBuilder $negative) use ($amountFrom, $amountTo): void {
                        if ($amountFrom !== null) {
                            $negative->andWhere('amount', '<=', -$amountFrom);
                        }
                        if ($amountTo !== null) {
                            $negative->andWhere('amount', '>=', -$amountTo);
                        }
                    });
            });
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
        bool $unlinkedOnly = false,
        ?int $departmentId = null,
    ): array {
        $sql = <<<'SQL'
            SELECT t.type AS type,
                   t.category_id AS category_id,
                   c.name AS category_name,
                   t.article_id AS article_id,
                   a.name AS article_name,
                   w.currency AS currency,
                   DATE(t.date) AS date,
                   SUM(t.amount)::bigint AS total,
                   COUNT(*)::int AS count
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            LEFT JOIN category c ON c.id = t.category_id
            LEFT JOIN articles a ON a.id = t.article_id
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

        if ($departmentId !== null) {
            $sql .= ' AND t.department_id = :departmentId';
            $params['departmentId'] = $departmentId;
        }

        if ($unlinkedOnly) {
            // Метод начисления: оплата по счёту уже учитана через выставление
            // счёта (Invoice.issuedAt) — привязанная операция не нужна.
            $sql .= <<<'SQL'

                AND NOT EXISTS (
                    SELECT 1 FROM invoice_payments ip WHERE ip.transaction_id = t.id
                )
                SQL;
        }

        $sql .= ' GROUP BY t.type, t.category_id, c.name, t.article_id, a.name, w.currency, DATE(t.date)';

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
                isset($row['article_id']) ? (int) $row['article_id'] : null,
                isset($row['article_name']) ? (string) $row['article_name'] : null,
            );
        }

        return $result;
    }

    /**
     * Расходные операции категории типа `$categoryType`, свёрнутые по валюте:
     * одна строка на валюту (дашборд собственника — выплаченные дивиденды).
     * Суммы в копейках; курс на дату операции применяет вызывающая сторона.
     *
     * @param string          $categoryType
     * @param list<int>|null  $legalEntityFilter
     *
     * @return list<array{currency: string, total: int, count: int}>
     */
    public function aggregateExpenseByCategoryType(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        string $categoryType,
        ?array $legalEntityFilter = null,
    ): array {
        $sql = <<<'SQL'
            SELECT w.currency AS currency,
                   SUM(t.amount)::bigint AS total,
                   COUNT(*)::int AS count
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            JOIN category c ON c.id = t.category_id
            WHERE t.deleted_at IS NULL
              AND t.type = 'expense'
              AND c.type = :categoryType
              AND t.date >= :from
              AND t.date <= :to
            SQL;
        $params = [
            'categoryType' => $categoryType,
            'from' => $from->format('Y-m-d H:i:s'),
            'to' => $to->format('Y-m-d H:i:s'),
        ];

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);
        $sql .= ' GROUP BY w.currency';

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

    /**
     * Знаковый остаток по категориям на дату включительно (доход +, расход −).
     *
     * @return list<CategoryBalanceAggregate>
     */
    public function aggregateCategoryBalanceAsOf(
        DateTimeImmutable $asOf,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $sql = <<<'SQL'
            SELECT c.id AS category_id,
                   c.name AS category_name,
                   c.type AS type,
                   w.currency AS currency,
                   SUM(CASE WHEN c.type = 'income' THEN t.amount ELSE -t.amount END)::bigint AS balance
            FROM transactions t
            JOIN category c ON c.id = t.category_id
            JOIN wallet w ON w.id = t.wallet_id
            WHERE t.deleted_at IS NULL
              AND t.transfer_group_id IS NULL
              AND t.date < :asOfExclusive
            SQL;
        $params = [
            'asOfExclusive' => $asOf->modify('+1 day')->format('Y-m-d 00:00:00'),
        ];

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        if ($departmentId !== null) {
            $sql .= ' AND t.department_id = :departmentId';
            $params['departmentId'] = $departmentId;
        }
        $sql .= ' GROUP BY c.id, c.name, c.type, w.currency ORDER BY c.name, w.currency';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new CategoryBalanceAggregate(
                (int) $row['category_id'],
                (string) $row['category_name'],
                (string) $row['type'],
                (string) $row['currency'],
                (int) $row['balance'],
            );
        }

        return $result;
    }

    /**
     * Обороты по категориям за период (debit — расходы/дивиденды, credit — доходы).
     *
     * @return list<CategoryTurnoverAggregate>
     */
    public function aggregateCategoryTurnover(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $sql = <<<'SQL'
            SELECT c.id AS category_id,
                   c.name AS category_name,
                   c.type AS type,
                   w.currency AS currency,
                   SUM(CASE WHEN c.type = 'income' THEN 0 ELSE t.amount END)::bigint AS debit,
                   SUM(CASE WHEN c.type = 'income' THEN t.amount ELSE 0 END)::bigint AS credit
            FROM transactions t
            JOIN category c ON c.id = t.category_id
            JOIN wallet w ON w.id = t.wallet_id
            WHERE t.deleted_at IS NULL
              AND t.transfer_group_id IS NULL
              AND t.date >= :from
              AND t.date < :toExclusive
            SQL;
        $params = [
            'from' => $from->format('Y-m-d 00:00:00'),
            'toExclusive' => $to->modify('+1 day')->format('Y-m-d 00:00:00'),
        ];

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        if ($departmentId !== null) {
            $sql .= ' AND t.department_id = :departmentId';
            $params['departmentId'] = $departmentId;
        }
        $sql .= ' GROUP BY c.id, c.name, c.type, w.currency ORDER BY c.name, w.currency';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new CategoryTurnoverAggregate(
                (int) $row['category_id'],
                (string) $row['category_name'],
                (string) $row['type'],
                (string) $row['currency'],
                (int) $row['debit'],
                (int) $row['credit'],
            );
        }

        return $result;
    }

    /**
     * Операции категории за период для карточки счёта (трансферы исключены).
     *
     * @return list<AccountCardEntry>
     */
    public function findByCategoryAndPeriod(
        int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $sql = <<<'SQL'
            SELECT t.id AS transaction_id,
                   t.type AS type,
                   t.amount AS amount,
                   w.currency AS currency,
                   t.date AS date,
                   t.description AS description,
                   cp.name AS counterparty_name
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            LEFT JOIN counterparties cp ON cp.id = t.counterparty_id
            WHERE t.deleted_at IS NULL
              AND t.transfer_group_id IS NULL
              AND t.category_id = :categoryId
              AND t.date >= :from
              AND t.date < :toExclusive
            SQL;
        $params = [
            'categoryId' => $categoryId,
            'from' => $from->format('Y-m-d 00:00:00'),
            'toExclusive' => $to->modify('+1 day')->format('Y-m-d 00:00:00'),
        ];

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        if ($departmentId !== null) {
            $sql .= ' AND t.department_id = :departmentId';
            $params['departmentId'] = $departmentId;
        }
        $sql .= ' ORDER BY t.date ASC, t.id ASC';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new AccountCardEntry(
                (int) $row['transaction_id'],
                new DateTimeImmutable((string) $row['date']),
                (string) $row['type'],
                (string) $row['currency'],
                (int) $row['amount'],
                $row['description'] !== null ? (string) $row['description'] : null,
                $row['counterparty_name'] !== null ? (string) $row['counterparty_name'] : null,
            );
        }

        return $result;
    }

    /**
     * Агрегат НДС по операциям со ставкой за период (GROUP BY type/currency/day/vat_rate/counterparty).
     * net/gross вычисляются в SQL по хранимым amount/vat_amount/vat_included.
     *
     * @return list<TransactionVatTotals>
     */
    public function aggregatePeriodVat(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $sql = <<<'SQL'
            SELECT t.type AS type,
                   w.currency AS currency,
                   DATE(t.date) AS date,
                   t.vat_rate AS vat_rate,
                   t.counterparty_id AS counterparty_id,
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

        if ($departmentId !== null) {
            $sql .= ' AND t.department_id = :departmentId';
            $params['departmentId'] = $departmentId;
        }

        $sql .= ' GROUP BY t.type, w.currency, DATE(t.date), t.vat_rate, t.counterparty_id
                  ORDER BY t.type, w.currency, DATE(t.date), t.vat_rate, t.counterparty_id';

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
                (int) $row['vat_rate'],
                isset($row['counterparty_id']) ? (int) $row['counterparty_id'] : null,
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
        ?int $departmentId = null,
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

        if ($departmentId !== null) {
            $sql .= ' AND t.department_id = :departmentId';
            $params['departmentId'] = $departmentId;
        }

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
        ?int $departmentId = null,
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

        if ($departmentId !== null) {
            $sql .= ' AND t.department_id = :departmentId';
            $params['departmentId'] = $departmentId;
        }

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
                   w.currency AS currency,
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
            JOIN wallet w ON w.id = t.wallet_id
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

        $sql .= ' GROUP BY DATE(t.date), w.currency ORDER BY DATE(t.date) ASC, w.currency ASC';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new TransactionInOutTotals(
                (string) $row['date'],
                (int) $row['inflow'],
                (int) $row['outflow'],
                strtoupper((string) $row['currency']),
            );
        }

        return $result;
    }

    public function aggregateExpenseStatsByCategory(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array {
        // ROUND в SQL: среднее/σ сразу целыми копейками (half-away-from-zero),
        // сравнение k·σ в детекторе идёт без float.
        $sql = <<<'SQL'
            SELECT t.category_id AS group_id,
                   w.currency AS currency,
                   ROUND(AVG(t.amount))::bigint AS mean,
                   ROUND(COALESCE(STDDEV_SAMP(t.amount), 0))::bigint AS stddev,
                   COUNT(*)::int AS sample_size
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            WHERE t.deleted_at IS NULL
              AND t.type = 'expense'
              AND t.category_id IS NOT NULL
              AND t.date >= :from
              AND t.date <= :to
            SQL;

        $params = [
            'from' => $from->setTime(0, 0, 0)->format('Y-m-d H:i:s'),
            'to' => $to->setTime(23, 59, 59)->format('Y-m-d H:i:s'),
        ];

        $sql = $this->appendExpenseFilters($sql, $categoryId, $counterpartyId, $legalEntityFilter, $params);
        $sql .= ' GROUP BY t.category_id, w.currency';

        return $this->mapExpenseStats($sql, $params);
    }

    public function aggregateExpenseStatsByCounterparty(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array {
        $sql = <<<'SQL'
            SELECT t.counterparty_id AS group_id,
                   w.currency AS currency,
                   ROUND(AVG(t.amount))::bigint AS mean,
                   ROUND(COALESCE(STDDEV_SAMP(t.amount), 0))::bigint AS stddev,
                   COUNT(*)::int AS sample_size
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            WHERE t.deleted_at IS NULL
              AND t.type = 'expense'
              AND t.counterparty_id IS NOT NULL
              AND t.date >= :from
              AND t.date <= :to
            SQL;

        $params = [
            'from' => $from->setTime(0, 0, 0)->format('Y-m-d H:i:s'),
            'to' => $to->setTime(23, 59, 59)->format('Y-m-d H:i:s'),
        ];

        $sql = $this->appendExpenseFilters($sql, $categoryId, $counterpartyId, $legalEntityFilter, $params);
        $sql .= ' GROUP BY t.counterparty_id, w.currency';

        return $this->mapExpenseStats($sql, $params);
    }

    public function aggregateExpenseDailyCountsByCategory(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array {
        $sql = <<<'SQL'
            SELECT DATE(t.date) AS date,
                   t.category_id AS group_id,
                   c.name AS group_name,
                   COUNT(*)::int AS count
            FROM transactions t
            LEFT JOIN category c ON c.id = t.category_id
            WHERE t.deleted_at IS NULL
              AND t.type = 'expense'
              AND t.category_id IS NOT NULL
              AND t.date >= :from
              AND t.date <= :to
            SQL;

        $params = [
            'from' => $from->setTime(0, 0, 0)->format('Y-m-d H:i:s'),
            'to' => $to->setTime(23, 59, 59)->format('Y-m-d H:i:s'),
        ];

        $sql = $this->appendExpenseFilters($sql, $categoryId, $counterpartyId, $legalEntityFilter, $params);
        $sql .= ' GROUP BY DATE(t.date), t.category_id, c.name ORDER BY DATE(t.date) ASC';

        return $this->mapExpenseDailyCounts($sql, $params);
    }

    public function aggregateExpenseDailyCountsByCounterparty(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array {
        $sql = <<<'SQL'
            SELECT DATE(t.date) AS date,
                   t.counterparty_id AS group_id,
                   cp.name AS group_name,
                   COUNT(*)::int AS count
            FROM transactions t
            LEFT JOIN counterparties cp ON cp.id = t.counterparty_id
            WHERE t.deleted_at IS NULL
              AND t.type = 'expense'
              AND t.counterparty_id IS NOT NULL
              AND t.date >= :from
              AND t.date <= :to
            SQL;

        $params = [
            'from' => $from->setTime(0, 0, 0)->format('Y-m-d H:i:s'),
            'to' => $to->setTime(23, 59, 59)->format('Y-m-d H:i:s'),
        ];

        $sql = $this->appendExpenseFilters($sql, $categoryId, $counterpartyId, $legalEntityFilter, $params);
        $sql .= ' GROUP BY DATE(t.date), t.counterparty_id, cp.name ORDER BY DATE(t.date) ASC';

        return $this->mapExpenseDailyCounts($sql, $params);
    }

    public function findExpenseCandidates(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array {
        $sql = <<<'SQL'
            SELECT t.id AS id,
                   DATE(t.date) AS date,
                   t.amount AS amount,
                   t.category_id AS category_id,
                   c.name AS category_name,
                   t.counterparty_id AS counterparty_id,
                   cp.name AS counterparty_name,
                   t.description AS description,
                   w.currency AS currency
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            LEFT JOIN category c ON c.id = t.category_id
            LEFT JOIN counterparties cp ON cp.id = t.counterparty_id
            WHERE t.deleted_at IS NULL
              AND t.type = 'expense'
              AND t.date >= :from
              AND t.date <= :to
            SQL;

        $params = [
            'from' => $from->setTime(0, 0, 0)->format('Y-m-d H:i:s'),
            'to' => $to->setTime(23, 59, 59)->format('Y-m-d H:i:s'),
        ];

        $sql = $this->appendExpenseFilters($sql, $categoryId, $counterpartyId, $legalEntityFilter, $params);
        $sql .= ' ORDER BY t.date ASC, t.id ASC';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new ExpenseCandidateRow(
                (int) $row['id'],
                (string) $row['date'],
                (int) $row['amount'],
                isset($row['category_id']) ? (int) $row['category_id'] : null,
                isset($row['category_name']) ? (string) $row['category_name'] : null,
                isset($row['counterparty_id']) ? (int) $row['counterparty_id'] : null,
                isset($row['counterparty_name']) ? (string) $row['counterparty_name'] : null,
                isset($row['description']) ? (string) $row['description'] : null,
                strtoupper((string) $row['currency']),
            );
        }

        return $result;
    }

    public function findVatRetroCandidates(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $limit,
    ): array {
        $sql = <<<'SQL'
            SELECT t.id AS id,
                   t.type AS type,
                   DATE(t.date) AS date,
                   t.amount AS amount,
                   w.currency AS currency,
                   t.description AS description,
                   t.vat_rate AS vat_rate,
                   t.vat_included AS vat_included,
                   t.counterparty_id AS counterparty_id,
                   cp.name AS counterparty_name,
                   cp.inn AS counterparty_inn,
                   t.category_id AS category_id,
                   c.name AS category_name
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            LEFT JOIN counterparties cp ON cp.id = t.counterparty_id
            LEFT JOIN category c ON c.id = t.category_id
            WHERE t.deleted_at IS NULL
              AND t.type IN ('income', 'expense')
              AND t.date >= :from
              AND t.date <= :to
            ORDER BY t.date ASC, t.id ASC
            LIMIT :limit
            SQL;

        $params = [
            'from' => $from->setTime(0, 0, 0)->format('Y-m-d H:i:s'),
            'to' => $to->setTime(23, 59, 59)->format('Y-m-d H:i:s'),
            'limit' => $limit,
        ];

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new VatRetroCandidateRow(
                (int) $row['id'],
                (string) $row['type'],
                (string) $row['date'],
                (int) $row['amount'],
                strtoupper((string) $row['currency']),
                isset($row['description']) ? (string) $row['description'] : null,
                isset($row['vat_rate']) ? (int) $row['vat_rate'] : null,
                (bool) $row['vat_included'],
                isset($row['counterparty_id']) ? (int) $row['counterparty_id'] : null,
                isset($row['counterparty_name']) ? (string) $row['counterparty_name'] : null,
                isset($row['counterparty_inn']) ? (string) $row['counterparty_inn'] : null,
                isset($row['category_id']) ? (int) $row['category_id'] : null,
                isset($row['category_name']) ? (string) $row['category_name'] : null,
            );
        }

        return $result;
    }

    public function aggregateTurnoverByCounterparty(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $walletIds = null,
    ): array {
        if ($walletIds === []) {
            return [];
        }

        $sql = <<<'SQL'
            SELECT t.counterparty_id AS counterparty_id,
                   cp.name AS counterparty_name,
                   w.currency AS currency,
                   COALESCE(SUM(CASE WHEN t.type = 'income' THEN t.amount ELSE 0 END), 0)::bigint AS inflow,
                   COALESCE(SUM(CASE WHEN t.type = 'expense' THEN t.amount ELSE 0 END), 0)::bigint AS outflow
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            JOIN counterparties cp ON cp.id = t.counterparty_id
            WHERE t.deleted_at IS NULL
              AND t.type IN ('income', 'expense')
              AND t.date >= :from
              AND t.date <= :to
            SQL;

        $params = [
            'from' => $from->setTime(0, 0, 0)->format('Y-m-d H:i:s'),
            'to' => $to->setTime(23, 59, 59)->format('Y-m-d H:i:s'),
        ];

        if ($walletIds !== null) {
            $placeholders = [];
            foreach ($walletIds as $i => $walletId) {
                $key = 'turnoverWallet' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = $walletId;
            }
            $sql .= ' AND t.wallet_id IN (' . implode(', ', $placeholders) . ')';
        }

        // Postgres не разрешает алиасы SELECT внутри выражения ORDER BY —
        // повторяем выражение над SUM (обе ноги positive по конвенции знака).
        $sql .= ' GROUP BY t.counterparty_id, cp.name, w.currency'
            . ' ORDER BY COALESCE(SUM(CASE WHEN t.type = \'income\' THEN t.amount ELSE 0 END), 0)'
            . ' + COALESCE(SUM(CASE WHEN t.type = \'expense\' THEN t.amount ELSE 0 END), 0) DESC'
            . ' LIMIT 50';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new CounterpartyTurnoverRow(
                (int) $row['counterparty_id'],
                (string) $row['counterparty_name'],
                strtoupper((string) $row['currency']),
                (int) $row['inflow'],
                (int) $row['outflow'],
            );
        }

        return $result;
    }

    public function aggregateByCounterpartyPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $counterpartyIds = null,
        ?array $walletIds = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array {
        if ($counterpartyIds === [] || $walletIds === []) {
            return [];
        }

        $sql = <<<'SQL'
            SELECT t.counterparty_id AS counterparty_id,
                   cp.name AS counterparty_name,
                   DATE(t.date) AS date,
                   t.type AS type,
                   w.currency AS currency,
                   COALESCE(SUM(t.amount), 0)::bigint AS amount,
                   COUNT(*)::int AS count
            FROM transactions t
            JOIN wallet w ON w.id = t.wallet_id
            JOIN counterparties cp ON cp.id = t.counterparty_id
            WHERE t.deleted_at IS NULL
              AND t.type IN ('income', 'expense')
              AND t.counterparty_id IS NOT NULL
              AND t.date >= :from
              AND t.date <= :to
            SQL;

        $params = [
            'from' => $from->setTime(0, 0, 0)->format('Y-m-d H:i:s'),
            'to' => $to->setTime(23, 59, 59)->format('Y-m-d H:i:s'),
        ];

        if ($counterpartyIds !== null) {
            $placeholders = [];
            foreach ($counterpartyIds as $i => $counterpartyId) {
                $key = 'cpPeriod' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = $counterpartyId;
            }
            $sql .= ' AND t.counterparty_id IN (' . implode(', ', $placeholders) . ')';
        }

        if ($walletIds !== null) {
            $placeholders = [];
            foreach ($walletIds as $i => $walletId) {
                $key = 'cpWallet' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = $walletId;
            }
            $sql .= ' AND t.wallet_id IN (' . implode(', ', $placeholders) . ')';
        }

        if ($projectId !== null) {
            $sql .= ' AND t.project_id = :projectId';
            $params['projectId'] = $projectId;
        }

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        // Стабильный порядок строк: контрагент, затем хронология операций.
        $sql .= ' GROUP BY t.counterparty_id, cp.name, DATE(t.date), t.type, w.currency'
            . ' ORDER BY t.counterparty_id, DATE(t.date), t.type, w.currency';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new CounterpartyPeriodAggregate(
                (int) $row['counterparty_id'],
                (string) $row['counterparty_name'],
                (string) $row['date'],
                (string) $row['type'],
                strtoupper((string) $row['currency']),
                (int) $row['amount'],
                (int) $row['count'],
            );
        }

        return $result;
    }

    public function firstIncomeByCounterparty(?array $legalEntityFilter = null): array
    {
        $sql = 'SELECT t.counterparty_id AS counterparty_id, DATE(MIN(t.date)) AS first_date '
            . 'FROM transactions t '
            . 'WHERE t.deleted_at IS NULL '
            . 'AND t.type = \'income\' '
            . 'AND t.counterparty_id IS NOT NULL';
        $params = [];

        $sql = $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);

        $sql .= ' GROUP BY t.counterparty_id';

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row['counterparty_id']] = (string) $row['first_date'];
        }

        return $result;
    }

    /** Разница ответа по расходам: единый SUM по периоду/категории; ограничение по проекту учитывается в хвосте SQL. */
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
     * Фильтры населения выборки детектора аномалий (категория/контрагент/юрлица).
     *
     * @param non-empty-string   $sql
     * @param array<string, mixed> $params
     *
     * @return non-empty-string
     */
    private function appendExpenseFilters(
        string $sql,
        ?int $categoryId,
        ?int $counterpartyId,
        ?array $legalEntityFilter,
        array &$params,
    ): string {
        if ($categoryId !== null) {
            $sql .= ' AND t.category_id = :categoryId';
            $params['categoryId'] = $categoryId;
        }

        if ($counterpartyId !== null) {
            $sql .= ' AND t.counterparty_id = :counterpartyId';
            $params['counterpartyId'] = $counterpartyId;
        }

        return $this->appendLegalEntityFilter($sql, $legalEntityFilter, $params);
    }

    /**
     * @param non-empty-string   $sql
     * @param array<string, mixed> $params
     *
     * @return list<ExpenseGroupStats>
     */
    private function mapExpenseStats(string $sql, array $params): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new ExpenseGroupStats(
                (int) $row['group_id'],
                strtoupper((string) $row['currency']),
                (int) $row['mean'],
                (int) $row['stddev'],
                (int) $row['sample_size'],
            );
        }

        return $result;
    }

    /**
     * @param non-empty-string   $sql
     * @param array<string, mixed> $params
     *
     * @return list<ExpenseDailyCount>
     */
    private function mapExpenseDailyCounts(string $sql, array $params): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];

        foreach ($rows as $row) {
            $result[] = new ExpenseDailyCount(
                // DATE(t.date) возвращает 'Y-m-d' (или 'Y-m-d 00:00:00' у
                // отдельных драйверов) — нормализуем до даты.
                substr((string) $row['date'], 0, 10),
                (int) $row['group_id'],
                isset($row['group_name']) ? (string) $row['group_name'] : null,
                (int) $row['count'],
            );
        }

        return $result;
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