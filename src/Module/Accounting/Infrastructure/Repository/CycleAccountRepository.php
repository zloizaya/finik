<?php

declare(strict_types=1);

namespace App\Module\Accounting\Infrastructure\Repository;

use App\Module\Accounting\Domain\Entity\Account;
use App\Module\Accounting\Domain\Repository\AccountRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function is_array;
use function iterator_to_array;

/**
 * Cycle ORM-репозиторий плана счетов.
 *
 * Список всегда сортируется по коду: это стабильный человекочитаемый порядок
 * для дерева счетов (код уникален).
 */
final class CycleAccountRepository extends AbstractCycleRepository implements AccountRepositoryInterface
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
        return Account::class;
    }

    public function findById(int $id): ?Account
    {
        $account = $this->repository()->findByPK($id);

        return $account instanceof Account ? $account : null;
    }

    public function findByCode(string $code): ?Account
    {
        $account = $this->repository()
            ->select()
            ->where('code', $code)
            ->fetchOne();

        return $account instanceof Account ? $account : null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $select = $this->repository()->select();

        if ($onlyActive) {
            $select->andWhere('is_active', true);
        }

        /** @var list<Account> $accounts */
        $accounts = iterator_to_array(
            $select->orderBy('code', 'ASC')->fetchAll(),
            false,
        );

        return $accounts;
    }

    public function existsByCode(string $code, ?int $exceptId = null): bool
    {
        $select = $this->repository()->select()->where('code', $code);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function countUsage(int $accountId): int
    {
        // Отчётный агрегат через Cycle DBAL: ORM-выборка строк проводок
        // не нужна, достаточно счётчиков. Именованные placeholder'ы — hard rule.
        $sql = <<<'SQL'
            SELECT
                (SELECT COUNT(*) FROM accounting_entry_lines l WHERE l.account_id = :lineAccountId)::int
                + (SELECT COUNT(*) FROM accounting_rules r
                   WHERE r.debit_account_id = :debitAccountId
                      OR r.credit_account_id = :creditAccountId
                      OR r.vat_account_id = :vatAccountId)::int AS usage_count
            SQL;

        /** @var array<string, mixed>|null $row */
        $row = $this->database->query($sql, [
            'lineAccountId' => $accountId,
            'debitAccountId' => $accountId,
            'creditAccountId' => $accountId,
            'vatAccountId' => $accountId,
        ])->fetch();

        return is_array($row) ? (int) ($row['usage_count'] ?? 0) : 0;
    }

    public function isInUse(int $accountId): bool
    {
        return $this->countUsage($accountId) > 0;
    }

    public function save(Account $account): void
    {
        $this->persist($account);
    }

    public function delete(Account $account): void
    {
        $this->deleteEntity($account);
    }
}
