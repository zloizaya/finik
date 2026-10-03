<?php

declare(strict_types=1);

namespace App\Module\Approval\Application\Service;

use App\Module\Approval\Domain\Entity\ApprovalRequest;

interface ApprovalServiceInterface
{
    public function createRequest(string $entityType, int $entityId, int $amount, ?int $requestedBy = null): ?ApprovalRequest;
    public function approve(int $id, int $approverId, ?string $comment = null): ApprovalRequest;
    public function reject(int $id, int $approverId, ?string $comment = null): ApprovalRequest;
}
