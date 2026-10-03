<?php

declare(strict_types=1);

namespace App\Module\Approval\Domain\Repository;

use App\Module\Approval\Domain\Entity\ApprovalRequest;

interface ApprovalRequestRepositoryInterface
{
    public function findById(int $id): ?ApprovalRequest;

    public function findAllPending(): array;

    public function save(ApprovalRequest $r): void;

    public function delete(ApprovalRequest $r): void;
}
