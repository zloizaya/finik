<?php

declare(strict_types=1);

namespace App\Module\Task\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Exception\TaskConflictException;
use App\Module\Task\Domain\Exception\TaskNotFoundException;
use App\Module\Task\Domain\Exception\TaskValidationException;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Service\TaskBoardServiceInterface;
use App\Module\Task\Domain\Service\TaskControlServiceInterface;
use App\Module\Task\Domain\Service\TaskServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function array_key_exists;
use function is_array;
use function is_int;
use function is_string;

final readonly class TaskController
{
    public function __construct(
        private TaskServiceInterface $service,
        private TaskBoardServiceInterface $boardService,
        private TaskControlServiceInterface $controlService,
        private TaskRepositoryInterface $tasks,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/tasks', summary: 'Список задач', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $filters = [];
        foreach (['status', 'priority', 'assigneeId', 'projectId', 'counterpartyId', 'documentId', 'legalEntityId', 'entityType', 'entityId', 'dueFrom', 'dueTo', 'q'] as $key) {
            if (array_key_exists($key, $query) && $query[$key] !== '') {
                $filters[$key] = is_numeric($query[$key]) && str_contains($key, 'Id') ? (int) $query[$key] : $query[$key];
            }
        }
        if (($query['overdue'] ?? null) === '1' || ($query['overdue'] ?? null) === true) {
            $filters['overdue'] = true;
        }
        if (($query['includeDeleted'] ?? null) === '1' || ($query['includeDeleted'] ?? null) === true) {
            $filters['includeDeleted'] = true;
        }

        return $this->responseFactory->success(array_map(self::present(...), $this->tasks->findAll($filters, ($filters['includeDeleted'] ?? false) === true)));
    }

    #[OA\Post(path: '/tasks', summary: 'Создать задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) return $this->responseFactory->fail('body: Invalid JSON body.');
        try {
            return $this->responseFactory->success(self::present($this->service->create($data)))->withStatus(Status::CREATED);
        } catch (TaskValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Get(path: '/tasks/board', summary: 'Канбан-доска', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function board(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();

        return $this->responseFactory->success($this->boardService->board($query));
    }

    #[OA\Get(path: '/tasks/controls/overdue', summary: 'Просроченные задачи', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function overdue(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $asOf = isset($query['asOf']) && is_string($query['asOf']) ? $query['asOf'] : null;

        return $this->responseFactory->success($this->controlService->overdueReport($asOf));
    }

    #[OA\Get(path: '/tasks/controls/stale', summary: 'Задачи без движения', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function stale(): ResponseInterface
    {
        return $this->responseFactory->success($this->controlService->staleTasksReport());
    }

    #[OA\Get(path: '/tasks/controls/due-soon', summary: 'Задачи со скорым сроком', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function dueSoon(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $asOf = isset($query['asOf']) && is_string($query['asOf']) ? $query['asOf'] : null;

        return $this->responseFactory->success($this->controlService->dueSoon((int) ($query['days'] ?? 3), $asOf));
    }

    #[OA\Get(path: '/tasks/{id}', summary: 'Задача по id', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success(self::present($this->service->findById($id)));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Patch(path: '/tasks/{id}', summary: 'Обновить задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data) || $data === []) return $this->responseFactory->fail('body: Empty or invalid JSON body.');
        try {
            return $this->responseFactory->success(self::present($this->service->update($id, $data)));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaskValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Delete(path: '/tasks/{id}', summary: 'Удалить задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
            return $this->responseFactory->success(['deleted' => true]);
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/tasks/{id}/restore', summary: 'Восстановить задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success(self::present($this->service->restore($id)));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/tasks/{id}/move', summary: 'Переместить задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function move(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];
        $status = $data['status'] ?? null;
        if (!is_string($status)) return $this->responseFactory->fail('status: Status is required.');
        try {
            $boardPosition = isset($data['boardPosition']) ? (int) $data['boardPosition'] : null;
            return $this->responseFactory->success(self::present($this->service->move($id, $status, $boardPosition)));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaskValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Post(path: '/tasks/{id}/complete', summary: 'Завершить задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function complete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success(self::present($this->service->complete($id)));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaskConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Post(path: '/tasks/{id}/reopen', summary: 'Переоткрыть задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function reopen(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success(self::present($this->service->reopen($id)));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaskConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Post(path: '/tasks/{id}/assign', summary: 'Назначить исполнителя', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function assign(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        $assigneeId = is_array($data) && isset($data['assignee_id']) && $data['assignee_id'] !== '' ? (int) $data['assignee_id'] : null;
        try {
            return $this->responseFactory->success(self::present($this->service->assign($id, $assigneeId)));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/tasks/bulk-status', summary: 'Массовая смена статуса', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function bulkStatus(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            return $this->responseFactory->fail('ids and status are required.');
        }
        $idsInput = $data['ids'] ?? null;
        $status = $data['status'] ?? null;
        if (!is_array($idsInput) || !is_string($status)) {
            return $this->responseFactory->fail('ids and status are required.');
        }
        $ids = array_values(array_filter($idsInput, static fn (mixed $id): bool => is_int($id) && $id > 0));
        try {
            return $this->responseFactory->success($this->service->bulkStatus($ids, $status));
        } catch (TaskValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    /** @return array<string, mixed> */
    private static function present(Task $task): array
    {
        return [
            'id' => $task->getId(),
            'title' => $task->getTitle(),
            'description' => $task->getDescription(),
            'status' => $task->getStatus()->value,
            'priority' => $task->getPriority()->value,
            'dueDate' => $task->getDueDate()?->format('Y-m-d'),
            'completedAt' => $task->getCompletedAt()?->format(DATE_ATOM),
            'assigneeId' => $task->getAssigneeId(),
            'authorId' => $task->getAuthorId(),
            'projectId' => $task->getProjectId(),
            'counterpartyId' => $task->getCounterpartyId(),
            'documentId' => $task->getDocumentId(),
            'legalEntityId' => $task->getLegalEntityId(),
            'entityType' => $task->getEntityType(),
            'entityId' => $task->getEntityId(),
            'boardPosition' => $task->getBoardPosition(),
            'createdAt' => $task->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $task->getUpdatedAt()?->format(DATE_ATOM),
            'deletedAt' => $task->getDeletedAt()?->format(DATE_ATOM),
        ];
    }
}
