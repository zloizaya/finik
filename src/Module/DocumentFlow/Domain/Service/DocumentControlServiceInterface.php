<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Domain\Service;

interface DocumentControlServiceInterface
{
    public function incompleteReport(): array;
    public function duplicatesReport(): array;
    public function staleDraftsReport(int $days = 7): array;
}
