<?php

declare(strict_types=1);

namespace App\Module\Approval\Application\Service;

use App\Module\Approval\Domain\Entity\ApprovalRequest;
use App\Module\Approval\Domain\Repository\ApprovalRequestRepositoryInterface;
use App\Module\Approval\Domain\Repository\ApprovalRuleRepositoryInterface;

final readonly class ApprovalService implements ApprovalServiceInterface
{
    public function __construct(
        private ApprovalRequestRepositoryInterface $requestRepository,
        private ApprovalRuleRepositoryInterface $ruleRepository,
    ) {
    }

    public function createRequest(string $entityType, int $entityId, int $amount, ?int $requestedBy = null): ?ApprovalRequest
    {
        $rules = $this->ruleRepository->findActiveRulesFor($entityType, $amount);
        if ($rules === []) {
            return null;
        }
        $req = new ApprovalRequest($entityType, $entityId, $requestedBy);
        $this->requestRepository->save($req);
        return $req;
    }

    public function approve(int $id, int $approverId, ?string $comment = null): ApprovalRequest
    {
        $req = $this->requestRepository->findById($id);
        if (!$req) {
            throw new \RuntimeException('Approval request not found');
        }
        $req->approve($approverId, $comment);
        $this->requestRepository->save($req);
        return $req;
    }

    public function reject(int $id, int $approverId, ?string $comment = null): ApprovalRequest
    {
        $req = $this->requestRepository->findById($id);
        if (!$req) {
            throw new \RuntimeException('Approval request not found');
        }
        $req->reject($approverId, $comment);
        $this->requestRepository->save($req);
        return $req;
    }
}
