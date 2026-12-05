<?php

declare(strict_types=1);

namespace App\Tests\Support\Crm;

use App\Module\Crm\Domain\Entity\AmoImportRun;
use App\Module\Crm\Domain\Repository\AmoImportRunRepositoryInterface;

final class FakeAmoImportRunRepository implements AmoImportRunRepositoryInterface
{
    /** @var list<AmoImportRun> */
    public array $runs = [];

    public function save(AmoImportRun $run): void
    {
        $this->runs[] = $run;
    }

    public function findById(int $id): ?AmoImportRun
    {
        return null;
    }

    public function findLatest(int $limit = 50): array
    {
        return $this->runs;
    }
}
