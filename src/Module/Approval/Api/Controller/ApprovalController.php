<?php

declare(strict_types=1);

namespace App\Module\Approval\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Approval\Application\Service\ApprovalServiceInterface;
use App\Module\Approval\Domain\Repository\ApprovalRequestRepositoryInterface;
use App\Module\Approval\Domain\Repository\ApprovalRuleRepositoryInterface;
use App\Module\Approval\Domain\Entity\ApprovalRule;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\RequestModel\Attribute\Route;
use Yiisoft\RequestModel\Attribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

final readonly class ApprovalController
{
    public function __construct(
        private ApprovalRequestRepositoryInterface $reqRepo,
        private ApprovalRuleRepositoryInterface $ruleRepo,
        private ApprovalServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(path: '/approvals', tags: ['Approval'], security: [['bearerAuth' => []]])]
    #[Route(path: '/approvals', methods: ['GET'], name: 'approvals/index')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $items = array_map(fn($r) => $this->reqToArray($r), $this->reqRepo->findAllPending());
        return $this->responseFactory->success(['items' => $items, 'total' => count($items)]);
    }

    #[OA\Post(path: '/approvals/{id}/approve', tags: ['Approval'], security: [['bearerAuth' => []]])]
    #[Route(path: '/approvals/{id}/approve', methods: ['POST'], name: 'approvals/approve')]
    public function approve(ServerRequestInterface $request, #[RouteArgument('id')] int $id): ResponseInterface
    {
        $data = $request->getParsedBody() ?? [];
        $auth = $request->getAttribute('userId');
        $uid = $auth ? (int)$auth : 1;
        try {
            $req = $this->service->approve($id, $uid, $data['comment'] ?? null);
            return $this->responseFactory->success($this->reqToArray($req));
        } catch (\Throwable $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: 404);
        }
    }

    #[OA\Post(path: '/approvals/{id}/reject', tags: ['Approval'], security: [['bearerAuth' => []]])]
    #[Route(path: '/approvals/{id}/reject', methods: ['POST'], name: 'approvals/reject')]
    public function reject(ServerRequestInterface $request, #[RouteArgument('id')] int $id): ResponseInterface
    {
        $data = $request->getParsedBody() ?? [];
        $auth = $request->getAttribute('userId');
        $uid = $auth ? (int)$auth : 1;
        try {
            $req = $this->service->reject($id, $uid, $data['comment'] ?? null);
            return $this->responseFactory->success($this->reqToArray($req));
        } catch (\Throwable $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: 404);
        }
    }

    #[OA\Get(path: '/approval-rules', tags: ['Approval'], security: [['bearerAuth' => []]])]
    #[Route(path: '/approval-rules', methods: ['GET'], name: 'approval-rules/index')]
    public function rulesIndex(ServerRequestInterface $request): ResponseInterface
    {
        $items = array_map(fn($r) => $this->ruleToArray($r), $this->ruleRepo->findAll());
        return $this->responseFactory->success(['items' => $items, 'total' => count($items)]);
    }

    #[OA\Post(path: '/approval-rules', tags: ['Approval'], security: [['bearerAuth' => []]])]
    #[Route(path: '/approval-rules', methods: ['POST'], name: 'approval-rules/create')]
    public function rulesCreate(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody() ?? [];
        $result = $this->validator->validate($data, [
            'entityType' => [new Required(), new StringValue()],
            'thresholdAmount' => [new Required(), new Integer(min: 1)],
            'role' => [new Required(), new StringValue()],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $rule = new ApprovalRule($data['entityType'], (int)$data['thresholdAmount'], $data['role'], isset($data['isActive']) ? (bool)$data['isActive'] : true);
        $this->ruleRepo->save($rule);
        return $this->responseFactory->success($this->ruleToArray($rule), httpCode: 201);
    }

    private function reqToArray(\App\Module\Approval\Domain\Entity\ApprovalRequest $r): array
    {
        return [
            'id' => $r->getId(),
            'entityType' => $r->getEntityType(),
            'entityId' => $r->getEntityId(),
            'requestedBy' => $r->getRequestedBy(),
            'status' => $r->getStatus()->value,
            'approverId' => $r->getApproverId(),
            'comment' => $r->getComment(),
            'createdAt' => $r->getCreatedAt()->format('c'),
            'decidedAt' => $r->getDecidedAt()?->format('c'),
        ];
    }

    private function ruleToArray(ApprovalRule $r): array
    {
        return [
            'id' => $r->getId(),
            'entityType' => $r->getEntityType(),
            'thresholdAmount' => $r->getThresholdAmount(),
            'role' => $r->getRole(),
            'isActive' => $r->isActive(),
            'createdAt' => $r->getCreatedAt()->format('c'),
        ];
    }
}
