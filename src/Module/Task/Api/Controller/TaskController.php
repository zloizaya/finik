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

    #[OA\Get(path: '/tasks', summary: 'Список задач', tags: ['Task'])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $filters = [];
        foreach (['status', 'priority', 'assigneeId', 'projectId', 'counterpartyId', 'documentId', 'legalEntityId', 'dueFrom', 'dueTo', 'q'] as $key) {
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

    #[OA\Post(path: '/tasks', summary: 'Создать задачу', tags: ['Task'])]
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

    #[OA\Get(path: '/tasks/board', summary: 'Канбан-доска', tags: ['Task'])]
    public function board(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->success($this->boardService->board($request->getQueryParams()));
    }

    #[OA\Get(path: '/tasks/controls/overdue', summary: 'Просроченные задачи', tags: ['Task'])]
    public function overdue(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->success($this->controlService->overdueReport($request->getQueryParams()['asOf'] ?? null));
    }

    #[OA\Get(path: '/tasks/controls/stale', summary: 'Задачи без движения', tags: ['Task'])]
    public function stale(): ResponseInterface
    {
        return $this->responseFactory->success($this->controlService->staleTasksReport());
    }

    #[OA\Get(path: '/tasks/controls/due-soon', summary: 'Задачи со скорым сроком', tags: ['Task'])]
    public function dueSoon(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        return $this->responseFactory->success($this->controlService->dueSoon((int) ($query['days'] ?? 3), $query['asOf'] ?? null));
    }

    #[OA\Get(path: '/tasks/{id}', summary: 'Задача по id', tags: ['Task'])]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success(self::present($this->service->findById($id)));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Patch(path: '/tasks/{id}', summary: 'Обновить задачу', tags: ['Task'])]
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

    #[OA\Delete(path: '/tasks/{id}', summary: 'Удалить задачу', tags: ['Task'])]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
            return $this->responseFactory->success(['deleted' => true]);
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/tasks/{id}/restore', summary: 'Восстановить задачу', tags: ['Task'])]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success(self::present($this->service->restore($id)));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/tasks/{id}/move', summary: 'Переместить задачу', tags: ['Task'])]
    public function move(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data) || !is_string($data['status'] ?? null)) return $this->responseFactory->fail('status: Status is required.');
        try {
            return $this->responseFactory->success(self::present($this->service->move($id, $data['status'], isset($data['boardPosition']) ? (int) $data['boardPosition'] : null)));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaskValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Post(path: '/tasks/{id}/complete', summary: 'Завершить задачу', tags: ['Task'])]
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

    #[OA\Post(path: '/tasks/{id}/reopen', summary: 'Переоткрыть задачу', tags: ['Task'])]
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

    #[OA\Post(path: '/tasks/{id}/assign', summary: 'Назначить исполнителя', tags: ['Task'])]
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

    #[OA\Post(path: '/tasks/bulk-status', summary: 'Массовая смена статуса', tags: ['Task'])]
    public function bulkStatus(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data) || !is_array($data['ids'] ?? null) || !is_string($data['status'] ?? null)) {
            return $this->responseFactory->fail('ids and status are required.');
        }
        $ids = array_values(array_filter($data['ids'], static fn (mixed $id): bool => is_int($id) && $id > 0));
        try {
            return $this->responseFactory->success($this->service->bulkStatus($ids, $data['status']));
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
            'boardPosition' => $task->getBoardPosition(),
            'createdAt' => $task->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $task->getUpdatedAt()?->format(DATE_ATOM),
            'deletedAt' => $task->getDeletedAt()?->format(DATE_ATOM),
        ];
    }
}
