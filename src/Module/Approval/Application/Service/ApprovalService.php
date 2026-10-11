<?php

declare(strict_types=1);

namespace App\Module\Approval\Application\Service;

use App\Module\Approval\Domain\Entity\ApprovalRequest;
use App\Module\Approval\Domain\Exception\ApprovalWrongApproverRoleException;
use App\Module\Approval\Domain\Repository\ApprovalRequestRepositoryInterface;
use App\Module\Approval\Domain\Repository\ApprovalRuleRepositoryInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;

final readonly class ApprovalService implements ApprovalServiceInterface
{
    public function __construct(
        private ApprovalRequestRepositoryInterface $requestRepository,
        private ApprovalRuleRepositoryInterface $ruleRepository,
        private RbacServiceInterface $rbac,
    ) {
    }

    public function createRequest(string $entityType, int $entityId, int $amount, ?int $requestedBy = null): ?ApprovalRequest
    {
        $rules = $this->ruleRepository->findActiveRulesFor($entityType, $amount);
        if ($rules === []) {
            return null;
        }
        /** @var \App\Module\Approval\Domain\Entity\ApprovalRule $rule */
        $rule = $rules[0];
        $req = new ApprovalRequest($entityType, $entityId, $requestedBy);
        $req->setRuleId($rule->getId());
        $this->requestRepository->save($req);
        return $req;
    }

    public function approve(int $id, int $approverId, ?string $comment = null): ApprovalRequest
    {
        $req = $this->requestRepository->findById($id);
        if (!$req) {
            throw new \RuntimeException('Approval request not found');
        }
        $this->assertApproverRole($req, $approverId);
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
        $this->assertApproverRole($req, $approverId);
        $req->reject($approverId, $comment);
        $this->requestRepository->save($req);
        return $req;
    }

    /**
     * Если у заявки есть привязанное правило с ролью — согласовавший должен
     * иметь хотя бы одну из ролей правила. Webhook-путь (ExternalApprovalService,
     * approverId=null) сюда не попадает: внешний согласующий вне RBAC.
     */
    private function assertApproverRole(ApprovalRequest $req, int $approverId): void
    {
        $ruleId = $req->getRuleId();
        if ($ruleId === null) {
            return;
        }
        $rule = $this->ruleRepository->findById($ruleId);
        if ($rule === null) {
            return;
        }
        $role = $rule->getRole();
        if ($role === '') {
            return;
        }
        if (!$this->rbac->userHasAnyRole((string) $approverId, [$role])) {
            throw ApprovalWrongApproverRoleException::forRole($role);
        }
    }
}
