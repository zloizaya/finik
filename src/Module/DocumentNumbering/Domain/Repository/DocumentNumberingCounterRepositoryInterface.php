<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Domain\Repository;

use App\Module\DocumentNumbering\Domain\Entity\DocumentNumberingCounter;

interface DocumentNumberingCounterRepositoryInterface
{
    public function findByTypeAndPeriodForUpdate(string $documentType, string $periodKey): ?DocumentNumberingCounter;

    public function findByTypeAndPeriod(string $documentType, string $periodKey): ?DocumentNumberingCounter;

    public function save(DocumentNumberingCounter $counter): void;
}
