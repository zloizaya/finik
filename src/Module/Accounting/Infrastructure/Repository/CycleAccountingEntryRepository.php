<?php

declare(strict_types=1);

namespace App\Module\Accounting\Infrastructure\Repository;

use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Entity\AccountingEntryLine;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use Cycle\ORM\Select\Repository as SelectRepository;
use DateTimeImmutable;
use RuntimeException;

use function iterator_to_array;

/**
 * Cycle ORM-репозиторий заголовков проводок и их строк.
 *
 * Строки читаются отдельным запросом (`findLines`/`findLinesByEntryIds`),
 * без ORM-relations: в модели Accounting связи намеренно не объявлены.
 */
final class CycleAccountingEntryRepository extends AbstractCycleRepository implements AccountingEntryRepositoryInterface
{
    private readonly ORMInterface $ormInstance;

    private readonly EntityManagerInterface $manager;

    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
    ) {
        parent::__construct($orm, $entityManager);
        $this->ormInstance = $orm;
        $this->manager = $entityManager;
    }

    protected function entityClass(): string
    {
        return AccountingEntry::class;
    }

    public function findById(int $id): ?AccountingEntry
    {
        $entry = $this->repository()->findByPK($id);

        return $entry instanceof AccountingEntry ? $entry : null;
    }

    public function findByIdForUpdate(int $id): ?AccountingEntry
    {
        $entry = $this->repository()
            ->select()
            ->where('id', $id)
            ->forUpdate()
            ->fetchOne();

        return $entry instanceof AccountingEntry ? $entry : null;
    }

    public function findBySource(
        string $sourceEntityType,
        int $sourceEntityId,
        AccountingEventType $eventType,
    ): ?AccountingEntry {
        $entry = $this->repository()
            ->select()
            ->where('source_entity_type', $sourceEntityType)
            ->andWhere('source_entity_id', $sourceEntityId)
            ->andWhere('event_type', $eventType->value)
            ->fetchOne();

        return $entry instanceof AccountingEntry ? $entry : null;
    }

    public function findByDeal(int $dealId): array
    {
        /** @var list<AccountingEntry> $entries */
        $entries = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deal_id', $dealId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $entries;
    }

    public function findFailed(): array
    {
        /** @var list<AccountingEntry> $entries */
        $entries = iterator_to_array(
            $this->repository()
                ->select()
                ->where('status', EntryStatus::Failed->value)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $entries;
    }

    public function findByPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $statuses = null,
    ): array {
        /** @var Select<AccountingEntry> $select */
        $select = $this->repository()->select();

        $select->andWhere('entry_date', '>=', $from->format('Y-m-d'));
        $select->andWhere('entry_date', '<=', $to->format('Y-m-d'));

        if ($statuses !== null) {
            $values = [];
            foreach ($statuses as $status) {
                $values[] = $status->value;
            }

            if ($values === []) {
                return [];
            }

            $select->andWhere('status', 'IN', $values);
        }

        /** @var list<AccountingEntry> $entries */
        $entries = iterator_to_array($select->orderBy('id', 'ASC')->fetchAll(), false);

        return $entries;
    }

    public function findPage(
        PaginationParams $params,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?EntryStatus $status = null,
        ?int $dealId = null,
        ?string $sourceEntityType = null,
    ): PaginatedResult {
        /** @var Select<AccountingEntry> $select */
        $select = $this->repository()->select();

        if ($from !== null) {
            $select->andWhere('entry_date', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('entry_date', '<=', $to);
        }
        if ($status !== null) {
            $select->andWhere('status', $status->value);
        }
        if ($dealId !== null) {
            $select->andWhere('deal_id', $dealId);
        }
        if ($sourceEntityType !== null) {
            $select->andWhere('source_entity_type', $sourceEntityType);
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function findLines(int $entryId): array
    {
        /** @var list<AccountingEntryLine> $lines */
        $lines = iterator_to_array(
            $this->lineRepository()
                ->select()
                ->where('entry_id', $entryId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $lines;
    }

    public function findLinesByEntryIds(array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }

        /** @var list<AccountingEntryLine> $lines */
        $lines = iterator_to_array(
            $this->lineRepository()
                ->select()
                ->where('entry_id', 'IN', $entryIds)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        $grouped = [];
        foreach ($lines as $line) {
            $grouped[$line->getEntryId()][] = $line;
        }

        return $grouped;
    }

    public function saveLines(array $lines): void
    {
        $this->persistAll($lines);
    }

    public function deleteLines(int $entryId): void
    {
        foreach ($this->findLines($entryId) as $line) {
            $this->manager->delete($line)->run();
        }
    }

    public function save(AccountingEntry $entry): void
    {
        $this->persist($entry);
    }

    /**
     * Проводки в статусе `posted`, где сумма дебета не равна сумме кредита.
     *
     * Используется командой `accounting:check-balances`; агрегат считается
     * одним запросом через Cycle DBAL с `:named` параметрами.
     *
     * @return list<array{entryId: int, debit: int, credit: int}>
     */
    public function findUnbalancedPosted(): array
    {
        $sql = <<<'SQL'
            SELECT e.id AS entry_id,
                   SUM(l.debit)::bigint AS total_debit,
                   SUM(l.credit)::bigint AS total_credit
            FROM accounting_entries e
            JOIN accounting_entry_lines l ON l.entry_id = e.id
            WHERE e.status = :postedStatus
            GROUP BY e.id
            HAVING SUM(l.debit) <> SUM(l.credit)
            ORDER BY e.id ASC
            SQL;

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->database->query($sql, [
            'postedStatus' => EntryStatus::Posted->value,
        ])->fetchAll();

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'entryId' => (int) $row['entry_id'],
                'debit' => (int) $row['total_debit'],
                'credit' => (int) $row['total_credit'],
            ];
        }

        return $result;
    }

    private function lineRepository(): SelectRepository
    {
        $repository = $this->ormInstance->getRepository(AccountingEntryLine::class);

        if (!$repository instanceof SelectRepository) {
            throw new RuntimeException(
                'Expected ' . SelectRepository::class . ', got ' . $repository::class,
            );
        }

        return $repository;
    }
}
