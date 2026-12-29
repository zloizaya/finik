<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Infrastructure\Repository;

use App\Module\DocumentNumbering\Domain\Entity\DocumentNumberingCounter;
use App\Module\DocumentNumbering\Domain\Repository\DocumentNumberingCounterRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

final class CycleDocumentNumberingCounterRepository extends AbstractCycleRepository implements DocumentNumberingCounterRepositoryInterface
{
    protected function entityClass(): string
    {
        return DocumentNumberingCounter::class;
    }

    public function findByTypeAndPeriod(string $documentType, string $periodKey): ?DocumentNumberingCounter
    {
        $counter = $this->repository()
            ->select()
            ->where('document_type', $documentType)
            ->andWhere('period_key', $periodKey)
            ->fetchOne();

        return $counter instanceof DocumentNumberingCounter ? $counter : null;
    }

    public function findByTypeAndPeriodForUpdate(string $documentType, string $periodKey): ?DocumentNumberingCounter
    {
        $counter = $this->repository()
            ->select()
            ->where('document_type', $documentType)
            ->andWhere('period_key', $periodKey)
            ->forUpdate()
            ->fetchOne();

        return $counter instanceof DocumentNumberingCounter ? $counter : null;
    }

    public function save(DocumentNumberingCounter $counter): void
    {
        $this->persist($counter);
    }
}
