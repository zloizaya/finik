<?php

declare(strict_types=1);

namespace App\Module\Task\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Project\Domain\Service\ProjectAccessServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Module\Task\Api\Presenter\TaskPresenter;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Exception\TaskConflictException;
use App\Module\Task\Domain\Exception\TaskNotFoundException;
use App\Module\Task\Domain\Exception\TaskValidationException;
use App\Module\Task\Domain\Repository\TaskAssigneeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskObserverRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Module\Task\Domain\Service\TaskBoardServiceInterface;
use App\Module\Task\Domain\Service\TaskControlServiceInterface;
use App\Module\Task\Domain\Service\TaskServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function array_filter;
use function array_key_exists;
use function array_map;
use function array_values;
use function ctype_digit;
use function implode;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function trim;

final readonly class TaskController
{
    /** Служебное право: видеть все задачи проекта, а не только свои. */
    private const VIEW_ALL_PERMISSION = 'task/view-all';

    public function __construct(
        private TaskServiceInterface $service,
        private TaskBoardServiceInterface $boardService,
        private TaskControlServiceInterface $controlService,
        private TaskRepositoryInterface $tasks,
        private TaskTypeRepositoryInterface $taskTypes,
        private TaskWorkspaceRepositoryInterface $workspaces,
        private TaskStageRepositoryInterface $taskStages,
        private RbacServiceInterface $rbacService,
        private UserRepositoryInterface $users,
        private ProjectAccessServiceInterface $projectAccess,
        private TaskAssigneeRepositoryInterface $taskAssignees,
        private TaskObserverRepositoryInterface $taskObservers,
        private ResponseFactory $responseFactory,
    ) {}

    private function presenter(): TaskPresenter
    {
        return new TaskPresenter(
            $this->users,
            $this->taskTypes,
            $this->workspaces,
            $this->taskStages,
            $this->taskAssignees,
            $this->taskObservers,
        );
    }

    #[OA\Get(path: '/tasks', summary: 'Список задач', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();
        $actorId = $this->actorId($request);
        $viewAll = $this->canViewAll($actorId);
        $filters = [];
        foreach (['status', 'stageId', 'priority', 'assigneeId', 'managerId', 'observerId', 'projectId', 'counterpartyId', 'documentId', 'legalEntityId', 'entityType', 'entityId', 'typeId', 'workspaceId', 'dueFrom', 'dueTo', 'q'] as $key) {
            if (array_key_exists($key, $query) && $query[$key] !== '') {
                $filters[$key] = is_numeric($query[$key]) && str_contains($key, 'Id') ? (int) $query[$key] : $query[$key];
            }
        }
        if (($query['overdue'] ?? null) === '1' || ($query['overdue'] ?? null) === true) {
            $filters['overdue'] = true;
        }
        $this->applyDueFilter($filters, $query);
        if (($query['includeDeleted'] ?? null) === '1' || ($query['includeDeleted'] ?? null) === true) {
            $filters['includeDeleted'] = true;
        }
        $this->applyVisibility($filters, $query, $actorId, $viewAll);

        $presenter = $this->presenter();
        if (array_key_exists('page', $query) || array_key_exists('perPage', $query)) {
            $sort = is_string($query['sort'] ?? null) ? $query['sort'] : 'dueDate';
            if (!in_array($sort, ['dueDate', 'priority', 'createdAt'], true)) {
                $sort = 'dueDate';
            }
            $direction = ($query['direction'] ?? null) === 'desc' ? 'desc' : 'asc';

            $page = $this->tasks->findPage(
                $filters,
                PaginationParams::fromQuery($query),
                $sort,
                $direction,
                ($filters['includeDeleted'] ?? false) === true,
            );
            $presenter->preload($page->getItems());

            return $this->responseFactory->paginated($page, $presenter);
        }

        $tasks = $this->tasks->findAll($filters, ($filters['includeDeleted'] ?? false) === true);
        $presenter->preload($tasks);

        return $this->responseFactory->success(array_map(
            $presenter->present(...),
            $tasks,
        ));
    }

    #[OA\Post(path: '/tasks', summary: 'Создать задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }
        try {
            return $this->responseFactory->success(
                $this->presenter()->present($this->service->create($data, $this->actorId($request))),
            )->withStatus(Status::CREATED);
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
        $actorId = $this->actorId($request);
        $filters = $query;
        if (isset($filters['stageId']) && $filters['stageId'] !== '') {
            $filters['stageId'] = (int) $filters['stageId'];
        }
        $this->applyVisibility($filters, $query, $actorId, $this->canViewAll($actorId));

        return $this->responseFactory->success($this->boardService->board($filters));
    }

    #[OA\Get(path: '/tasks/controls/overdue', summary: 'Просроченные задачи', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function overdue(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $asOf = isset($query['asOf']) && is_string($query['asOf']) ? $query['asOf'] : null;

        return $this->responseFactory->success(
            $this->controlService->overdueReport($asOf, $this->controlVisibilityUserId($request)),
        );
    }

    #[OA\Get(path: '/tasks/controls/stale', summary: 'Задачи без движения', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function stale(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->controlService->staleTasksReport(7, $this->controlVisibilityUserId($request)),
        );
    }

    #[OA\Get(path: '/tasks/controls/due-soon', summary: 'Задачи со скорым сроком', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function dueSoon(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $asOf = isset($query['asOf']) && is_string($query['asOf']) ? $query['asOf'] : null;

        return $this->responseFactory->success(
            $this->controlService->dueSoon(
                (int) ($query['days'] ?? 3),
                $asOf,
                $this->controlVisibilityUserId($request),
            ),
        );
    }

    #[OA\Get(path: '/tasks/user-options', summary: 'Пользователи для выбора в задачах', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function userOptions(): ResponseInterface
    {
        $options = [];
        foreach ($this->users->findAll() as $user) {
            $id = $user->getId();
            if ($id === null) {
                continue;
            }
            $options[] = ['id' => $id, 'name' => $this->formatUserName($user)];
        }

        return $this->responseFactory->success($options);
    }

    #[OA\Get(path: '/tasks/{id}', summary: 'Задача по id', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function view(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $task = $this->service->findById($id);
            if (!$this->canViewTask($task, $request)) {
                return $this->forbidden();
            }

            return $this->responseFactory->success($this->presenter()->present($task));
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Patch(path: '/tasks/{id}', summary: 'Обновить задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data) || $data === []) {
            return $this->responseFactory->fail('body: Empty or invalid JSON body.');
        }
        try {
            $task = $this->service->findById($id);
            if (!$this->canManageTask($task, $request)) {
                return $this->forbidden();
            }

            return $this->responseFactory->success(
                $this->presenter()->present($this->service->update($id, $data, $this->actorId($request))),
            );
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaskValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Delete(path: '/tasks/{id}', summary: 'Удалить задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function delete(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $task = $this->service->findById($id);
            if (!$this->canManageTask($task, $request)) {
                return $this->forbidden();
            }
            $this->service->delete($id, $this->actorId($request));

            return $this->responseFactory->success(['deleted' => true]);
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/tasks/{id}/restore', summary: 'Восстановить задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function restore(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $task = $this->tasks->findWithDeleted($id) ?? throw TaskNotFoundException::forId($id);
            if (!$this->canManageTask($task, $request)) {
                return $this->forbidden();
            }

            return $this->responseFactory->success(
                $this->presenter()->present($this->service->restore($id, $this->actorId($request))),
            );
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
        $stageRef = $this->stageReference($data);
        if ($stageRef === null) {
            return $this->responseFactory->fail('stageId or status: Stage is required.');
        }
        try {
            $task = $this->service->findById($id);
            if (!$this->canManageTask($task, $request)) {
                return $this->forbidden();
            }
            $boardPosition = isset($data['boardPosition']) ? (int) $data['boardPosition'] : null;

            return $this->responseFactory->success(
                $this->presenter()->present(
                    $this->service->move($id, $stageRef, $boardPosition, $this->actorId($request)),
                ),
            );
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaskValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Post(path: '/tasks/{id}/complete', summary: 'Завершить задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function complete(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $task = $this->service->findById($id);
            if (!$this->canManageTask($task, $request)) {
                return $this->forbidden();
            }

            return $this->responseFactory->success(
                $this->presenter()->present($this->service->complete($id, $this->actorId($request))),
            );
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaskConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (TaskValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Post(path: '/tasks/{id}/reopen', summary: 'Переоткрыть задачу', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function reopen(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $task = $this->service->findById($id);
            if (!$this->canManageTask($task, $request)) {
                return $this->forbidden();
            }

            return $this->responseFactory->success(
                $this->presenter()->present($this->service->reopen($id, $this->actorId($request))),
            );
        } catch (TaskNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaskConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (TaskValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Post(path: '/tasks/{id}/assign', summary: 'Назначить исполнителя', tags: ['Task'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function assign(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        try {
            $task = $this->service->findById($id);
            if (!$this->canManageTask($task, $request)) {
                return $this->forbidden();
            }

            return $this->responseFactory->success(
                $this->presenter()->present(
                    $this->service->assign($id, is_array($data) ? $data : null, $this->actorId($request)),
                ),
            );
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
        $stageRef = $this->stageReference($data);
        if (!is_array($idsInput) || $stageRef === null) {
            return $this->responseFactory->fail('ids and stageId/status are required.');
        }
        $ids = array_values(array_filter($idsInput, static fn(mixed $id): bool => is_int($id) && $id > 0));
        $actorId = $this->actorId($request);
        $managerProjectIds = $actorId === null ? [] : $this->projectAccess->managerProjectIds((string) $actorId);
        foreach ($ids as $id) {
            $task = $this->tasks->findById($id);
            if ($task !== null && ($actorId === null || !$this->canManageTaskForActor($task, $actorId, $managerProjectIds))) {
                return $this->forbidden();
            }
        }
        try {
            return $this->responseFactory->success($this->service->bulkStatus($ids, $stageRef, $this->actorId($request)));
        } catch (TaskValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function stageReference(array $data): int|string|null
    {
        $raw = $data['stageId'] ?? $data['stage_id'] ?? null;
        if (is_int($raw) && $raw > 0) {
            return $raw;
        }
        if (is_string($raw) && ctype_digit($raw) && (int) $raw > 0) {
            return (int) $raw;
        }
        $status = $data['status'] ?? null;
        if (is_string($status) && trim($status) !== '') {
            return trim($status);
        }

        return null;
    }

    /** Числовой id текущего пользователя (задачи хранят bigint-ссылки). */
    private function actorId(ServerRequestInterface $request): ?int
    {
        $userId = $request->getAttribute('userId');

        return is_string($userId) && $userId !== '' && ctype_digit($userId) ? (int) $userId : null;
    }

    private function canViewAll(?int $actorId): bool
    {
        if ($actorId === null) {
            return false;
        }
        $userId = (string) $actorId;

        return $this->rbacService->userHasPermission($userId, self::VIEW_ALL_PERMISSION)
            || $this->rbacService->userHasAnyRole($userId, ['admin', 'manager']);
    }

    private function canViewTask(Task $task, ServerRequestInterface $request): bool
    {
        $actorId = $this->actorId($request);
        if ($actorId === null) {
            return false;
        }
        if ($this->canViewAll($actorId)) {
            return true;
        }

        if (
            $task->getAuthorId() === $actorId
            || $task->getAssigneeId() === $actorId
            || $task->getManagerId() === $actorId
        ) {
            return true;
        }
        $taskId = $task->getId();
        if (
            $taskId !== null
            && (
                in_array($taskId, $this->taskAssignees->findTaskIdsByUserId($actorId), true)
                || in_array($taskId, $this->taskObservers->findTaskIdsByUserId($actorId), true)
            )
        ) {
            return true;
        }
        $projectId = $task->getProjectId();
        if ($projectId === null) {
            return false;
        }

        return in_array($projectId, $this->projectAccess->memberProjectIds((string) $actorId), true);
    }

    /**
     * Менять задачу могут её автор/исполнитель/руководитель задачи, admin, manager
     * и руководитель проекта (участник с проектной ролью manager). Наблюдатель
     * задачи имеет только просмотр. Право `task/view-all` даёт обзор всех задач,
     * но не право редактировать чужие.
     */
    private function canManageTask(Task $task, ServerRequestInterface $request): bool
    {
        $actorId = $this->actorId($request);
        if ($actorId === null) {
            return false;
        }

        return $this->canManageTaskForActor(
            $task,
            $actorId,
            $this->projectAccess->managerProjectIds((string) $actorId),
        );
    }

    /**
     * @param list<int> $managerProjectIds
     */
    private function canManageTaskForActor(Task $task, int $actorId, array $managerProjectIds): bool
    {
        if ($this->isAdminOrManager($actorId)) {
            return true;
        }
        if (
            $task->getAuthorId() === $actorId
            || $task->getAssigneeId() === $actorId
            || $task->getManagerId() === $actorId
        ) {
            return true;
        }
        $projectId = $task->getProjectId();

        return $projectId !== null && in_array($projectId, $managerProjectIds, true);
    }

    private function isAdminOrManager(int $actorId): bool
    {
        return $this->rbacService->userHasAnyRole((string) $actorId, ['admin', 'manager']);
    }

    private function controlVisibilityUserId(ServerRequestInterface $request): ?int
    {
        $actorId = $this->actorId($request);

        return $this->canViewAll($actorId) ? null : ($actorId ?? 0);
    }

    /**
     * Серверная видимость задач: без `task/view-all` пользователь получает
     * только задачи, где он исполнитель или автор. `mine=1` сужает выборку
     * до своих задач даже для ролей с полным обзором.
     *
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $query
     */
    private function applyVisibility(array &$filters, array $query, ?int $actorId, bool $viewAll): void
    {
        if ($actorId === null) {
            $filters['visibleToUserId'] = 0;

            return;
        }
        $mine = $query['mine'] ?? null;
        if ($mine === 'assignee') {
            // «Мои задачи»: задачи, где пользователь исполнитель (включая
            // мультивыбор), руководитель или наблюдатель, либо состоит в
            // команде проекта.
            $filters['assigneeUserId'] = $actorId;

            return;
        }
        if (!$viewAll) {
            $filters['visibleToUserId'] = $actorId;

            return;
        }
        if ($mine === '1' || $mine === true) {
            $filters['mineUserId'] = $actorId;
        }
    }

    /**
     * Человекочитаемый фильтр срока: `overdue|today|week`.
     *
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $query
     */
    private function applyDueFilter(array &$filters, array $query): void
    {
        $due = $query['due'] ?? null;
        if (!is_string($due)) {
            return;
        }
        $today = new DateTimeImmutable('today');
        if ($due === 'overdue') {
            $filters['overdue'] = true;

            return;
        }
        if ($due === 'today') {
            $filters['dueFrom'] = $today->format('Y-m-d');
            $filters['dueTo'] = $today->format('Y-m-d');

            return;
        }
        if ($due === 'week') {
            $filters['dueFrom'] = $today->format('Y-m-d');
            $filters['dueTo'] = $today->modify('sunday')->format('Y-m-d');
        }
    }

    private function formatUserName(User $user): string
    {
        $parts = array_filter(
            [$user->getLastName(), $user->getFirstName(), $user->getMiddleName()],
            static fn(?string $part): bool => $part !== null && trim($part) !== '',
        );
        $name = trim(implode(' ', $parts));

        return $name !== '' ? $name : $user->getEmail();
    }

    private function forbidden(): ResponseInterface
    {
        return $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
    }
}
