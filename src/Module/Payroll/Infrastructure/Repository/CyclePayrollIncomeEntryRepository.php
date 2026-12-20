<?php

declare(strict_types=1);

namespace App\Module\Payroll\Infrastructure\Repository;

use App\Module\Payroll\Domain\Entity\PayrollIncomeEntry;
use App\Module\Payroll\Domain\Repository\PayrollIncomeEntryRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;

use function iterator_to_array;

final class CyclePayrollIncomeEntryRepository extends AbstractCycleRepository implements PayrollIncomeEntryRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return PayrollIncomeEntry::class;
    }

    public function findBySource(string $sourceType, int $sourceId): array
    {
        $select = $this->repository()
            ->select()
            ->where('source_type', $sourceType)
            ->andWhere('source_id', $sourceId)
            ->orderBy('id', 'ASC');
        /** @var list<PayrollIncomeEntry> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function findBySourceCode(string $sourceType, int $sourceId, string $incomeCode): ?PayrollIncomeEntry
    {
        $entity = $this->repository()
            ->select()
            ->where('source_type', $sourceType)
            ->andWhere('source_id', $sourceId)
            ->andWhere('income_code', $incomeCode)
            ->fetchOne();

        return $entity instanceof PayrollIncomeEntry ? $entity : null;
    }

    public function findByYear(int $year): array
    {
        $select = $this->repository()
            ->select()
            ->where('income_date', '>=', new DateTimeImmutable(sprintf('%04d-01-01', $year)))
            ->andWhere('income_date', '<=', new DateTimeImmutable(sprintf('%04d-12-31', $year)))
            ->orderBy('id', 'ASC');
        /** @var list<PayrollIncomeEntry> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function findAll(): array
    {
        $select = $this->repository()->select()->orderBy('id', 'ASC');
        /** @var list<PayrollIncomeEntry> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return $items;
    }

    public function save(PayrollIncomeEntry $entry): void
    {
        $this->persist($entry);
    }

    public function delete(PayrollIncomeEntry $entry): void
    {
        $this->deleteEntity($entry);
    }

    public function deleteBySource(string $sourceType, int $sourceId): void
    {
        foreach ($this->findBySource($sourceType, $sourceId) as $entry) {
            $this->deleteEntity($entry);
        }
    }
}
