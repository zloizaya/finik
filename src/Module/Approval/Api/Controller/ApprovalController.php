<?php

declare(strict_types=1);

namespace App\Module\Approval\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Approval\Application\Service\ApprovalServiceInterface;
use App\Module\Approval\Domain\Exception\ApprovalRequestAlreadyDecidedException;
use App\Module\Approval\Domain\Exception\ApprovalWrongApproverRoleException;
use App\Module\Approval\Domain\Entity\ApprovalRequest;
use App\Module\Approval\Domain\Entity\ApprovalRule;
use App\Module\Approval\Domain\Repository\ApprovalRequestRepositoryInterface;
use App\Module\Approval\Domain\Repository\ApprovalRuleRepositoryInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

final readonly class ApprovalController
{
    /**
     * Типы сущностей, для которых допустимы правила согласования и заявки.
     * Проверяется `In`-правилом — без него в правило/заявку можно было записать
     * произвольную строку, и такая заявка никогда не была бы обработана listener'ом.
     */
    private const ENTITY_TYPES = ['transaction', 'invoice'];

    public function __construct(
        private ApprovalRequestRepositoryInterface $reqRepo,
        private ApprovalRuleRepositoryInterface $ruleRepo,
        private ApprovalServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/approvals',
        summary: 'Список заявок на согласование в статусе pending',
        tags: ['Approval'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $items = array_map(
            fn (ApprovalRequest $r): array => $this->reqToArray($r),
            $this->reqRepo->findAllPending(),
        );

        return $this->responseFactory->success(['items' => $items, 'total' => count($items)]);
    }

    #[OA\Post(
        path: '/approvals',
        summary: 'Ручная подача заявки на согласование',
        description: 'Тип объекта ограничен transaction/invoice. Если активного правила для типа нет '
            . 'или сумма его не превышает, заявка не создаётся — ответ 200 с data: null.',
        tags: ['Approval'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'entityType', type: 'string', enum: ['transaction', 'invoice']),
                    new OA\Property(property: 'entityId', type: 'integer', example: 42),
                    new OA\Property(property: 'amount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], example: 120000),
                    new OA\Property(property: 'requestedBy', type: 'integer', description: 'ID инициатора'),
                ],
                required: ['entityType', 'entityId', 'amount'],
            ),
        ),
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody() ?? [];
        if (!is_array($data)) {
            return $this->responseFactory->fail('Invalid payload');
        }
        $result = $this->validator->validate($data, [
            'entityType' => [new Required(), new StringValue(), new In(self::ENTITY_TYPES)],
            'entityId' => [new Required(), new Integer(min: 1)],
            'amount' => [new Required(), new Integer(min: 0)],
            'requestedBy' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $entityType = is_string($data['entityType']) ? $data['entityType'] : '';
        $entityId = (int) $data['entityId'];
        $amount = (int) $data['amount'];
        $requestedBy = isset($data['requestedBy']) && is_numeric($data['requestedBy'])
            ? (int) $data['requestedBy']
            : null;

        $approvalRequest = $this->service->createRequest($entityType, $entityId, $amount, $requestedBy);
        if ($approvalRequest === null) {
            return $this->responseFactory->success(null);
        }

        return $this->responseFactory->success($this->reqToArray($approvalRequest));
    }

    #[OA\Post(
        path: '/approvals/{id}/approve',
        summary: 'Согласовать заявку',
        description: 'Поле approverId в теле игнорируется: согласовавшим считается текущий пользователь токена. '
            . 'Повторное решение по решённой заявке — 409.',
        tags: ['Approval'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'comment', type: 'string'),
                ],
            ),
        ),
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 409, description: 'Заявка уже решена или не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function approve(ServerRequestInterface $request, #[RouteArgument('id')] int $id): ResponseInterface
    {
        return $this->decide($request, $id, approve: true);
    }

    #[OA\Post(
        path: '/approvals/{id}/reject',
        summary: 'Отклонить заявку',
        description: 'Поле approverId в теле игнорируется: решившим считается текущий пользователь токена. '
            . 'Повторное решение по решённой заявке — 409.',
        tags: ['Approval'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'comment', type: 'string'),
                ],
            ),
        ),
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 409, description: 'Заявка уже решена или не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function reject(ServerRequestInterface $request, #[RouteArgument('id')] int $id): ResponseInterface
    {
        return $this->decide($request, $id, approve: false);
    }

    #[OA\Get(
        path: '/approval-rules',
        summary: 'Список правил согласования',
        tags: ['Approval'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function rules(ServerRequestInterface $request): ResponseInterface
    {
        $items = array_map(
            fn (ApprovalRule $r): array => $this->ruleToArray($r),
            $this->ruleRepo->findAll(),
        );

        return $this->responseFactory->success(['items' => $items, 'total' => count($items)]);
    }

    #[OA\Post(
        path: '/approval-rules',
        summary: 'Создать правило согласования',
        description: 'entityType ограничен transaction/invoice; неизвестное имя типа — 422.',
        tags: ['Approval'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'entityType', type: 'string', enum: ['transaction', 'invoice']),
                    new OA\Property(property: 'thresholdAmount', type: 'integer', example: 100000),
                    new OA\Property(property: 'role', type: 'string', example: 'manager'),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                ],
                required: ['entityType', 'thresholdAmount', 'role'],
            ),
        ),
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function createRule(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody() ?? [];
        if (!is_array($data)) {
            return $this->responseFactory->fail('Invalid payload');
        }
        $result = $this->validator->validate($data, [
            'entityType' => [new Required(), new StringValue(), new In(self::ENTITY_TYPES)],
            'thresholdAmount' => [new Required(), new Integer(min: 1)],
            'role' => [new Required(), new StringValue()],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $entityType = is_string($data['entityType']) ? $data['entityType'] : '';
        $threshold = is_numeric($data['thresholdAmount']) ? (int) $data['thresholdAmount'] : 0;
        $role = is_string($data['role']) ? $data['role'] : '';
        $isActive = array_key_exists('isActive', $data) && is_bool($data['isActive'])
            ? $data['isActive']
            : true;

        $rule = new ApprovalRule($entityType, $threshold, $role, $isActive);
        $this->ruleRepo->save($rule);

        return $this->responseFactory->success($this->ruleToArray($rule));
    }

    #[OA\Delete(
        path: '/approval-rules/{id}',
        summary: 'Удалить правило согласования',
        tags: ['Approval'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function deleteRule(ServerRequestInterface $request, #[RouteArgument('id')] int $id): ResponseInterface
    {
        $rule = $this->ruleRepo->findById($id);
        if ($rule === null) {
            return $this->responseFactory->notFound('Approval rule not found.');
        }
        $this->ruleRepo->delete($rule);

        return $this->responseFactory->success(['deleted' => true]);
    }

    /**
     * Общий обработчик approve/reject: тело опционально, нужен только комментарий.
     */
    private function decide(ServerRequestInterface $request, int $id, bool $approve): ResponseInterface
    {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];

        $comment = isset($data['comment']) && is_string($data['comment']) ? $data['comment'] : null;

        // Согласовавший — всегда текущий авторизованный пользователь: принимать его
        // из тела запроса означало бы возможность подставить чужой `approverId`.
        $userId = $request->getAttribute('userId');
        $approverId = is_scalar($userId) ? (int) $userId : 0;

        try {
            $approvalRequest = $approve
                ? $this->service->approve($id, $approverId, $comment)
                : $this->service->reject($id, $approverId, $comment);
        } catch (ApprovalWrongApproverRoleException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::FORBIDDEN,
            );
        } catch (ApprovalRequestAlreadyDecidedException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::CONFLICT,
            );
        } catch (\RuntimeException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($this->reqToArray($approvalRequest));
    }

    private function reqToArray(ApprovalRequest $r): array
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