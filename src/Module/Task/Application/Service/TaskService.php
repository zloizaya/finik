<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Entity\TaskStage;
use App\Module\Task\Domain\Entity\TaskWorkspace;
use App\Module\Task\Domain\Enum\TaskPriority;
use App\Module\Task\Domain\Enum\TaskStatus;
use App\Module\Task\Domain\Exception\TaskConflictException;
use App\Module\Task\Domain\Exception\TaskNotFoundException;
use App\Module\Task\Domain\Exception\TaskValidationException;
use App\Module\Task\Domain\Repository\TaskAssigneeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskObserverRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Module\Task\Domain\Service\TaskServiceInterface;
use App\Module\Task\Domain\ValueObject\TaskStageDefaults;
use App\Shared\Event\BusinessEvent;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function array_merge;
use function array_unique;
use function array_values;
use function count;
use function ctype_digit;
use function in_array;
use function is_int;
use function is_string;
use function mb_strlen;
use function mb_strtolower;
use function preg_match;
use function trim;

final readonly class TaskService implements TaskServiceInterface
{
    public function __construct(
        private TaskRepositoryInterface $tasks,
        private TaskAssigneeRepositoryInterface $taskAssignees,
        private TaskObserverRepositoryInterface $taskObservers,
        private UserRepositoryInterface $users,
        private TaskTypeRepositoryInterface $taskTypes,
        private TaskWorkspaceRepositoryInterface $workspaces,
        private TaskStageRepositoryInterface $stages,
        private ProjectRepositoryInterface $projects,
        private CounterpartyRepositoryInterface $counterparties,
        private DocumentRepositoryInterface $documents,
        private AuditServiceInterface $audit,
        private EventDispatcherInterface $events,
        private DatabaseInterface $database,
    ) {}

    public function create(array $data, ?int $actorId = null): Task
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 255) {
            throw TaskValidationException::invalidField('title');
        }
        $workspaceId = $this->workspaceId($data['workspaceId'] ?? $data['workspace_id'] ?? null);
        $workspace = $this->workspace($workspaceId);
        $stage = $this->initialStage($workspace, $data);
        $status = $this->legacyStatusFor($stage, $workspace);
        $priority = $this->priority($data['priority'] ?? 'normal');
        $projectId = $this->nullableInt($data['project_id'] ?? null);
        $counterpartyId = $this->nullableInt($data['counterparty_id'] ?? null);
        $documentId = $this->nullableInt($data['document_id'] ?? null);
        $this->assertLinks($projectId, $counterpartyId, $documentId);
        $entityType = $this->entityType($data['entity_type'] ?? null);
        $entityId = $this->entityId($data['entity_id'] ?? null);
        $this->assertEntityLink($entityType, $entityId);
        $assigneeIds = $this->assigneeIds($data, []);
        $primaryAssigneeId = $assigneeIds[0] ?? null;
        $managerId = $this->hasManagerId($data) ? $this->managerId($data) : null;
        $observerIds = $this->observerIds($data, []);

        $task = new Task(
            $title,
            $actorId,
            $status,
            $priority,
            $this->date($data['due_date'] ?? null),
            $primaryAssigneeId,
            $projectId,
            $counterpartyId,
            $documentId,
            $this->nullableInt($data['legal_entity_id'] ?? null),
            isset($data['description']) && is_string($data['description']) ? $data['description'] : null,
            $this->tasks->maxBoardPosition((int) $stage->getId()) + 1,
            $entityType,
            $entityId,
            $this->typeId($data['typeId'] ?? $data['type_id'] ?? null),
            $workspaceId,
            $stage->getId(),
            $managerId,
        );
        $this->database->transaction(function () use ($task, $assigneeIds, $observerIds): void {
            $this->tasks->save($task);
            $this->taskAssignees->replaceForTask((int) $task->getId(), $assigneeIds);
            $this->taskObservers->replaceForTask((int) $task->getId(), $observerIds);
        });
        $this->audit(
            'task.create',
            $task,
            $actorId,
            AuditAction::Create,
            ['assigneeIds' => $assigneeIds, 'managerId' => $managerId, 'observerIds' => $observerIds],
        );
        $this->events->dispatch(new BusinessEvent('task.created', ['taskId' => $task->getId()], 'task:' . (string) $task->getId() . ':created'));

        return $task;
    }

    public function update(int $id, array $data, ?int $actorId = null): Task
    {
        $task = $this->findById($id);
        if (array_key_exists('title', $data)) {
            $title = trim((string) $data['title']);
            if ($title === '') {
                throw TaskValidationException::invalidField('title');
            }
            $task->changeTitle($title);
        }
        if (array_key_exists('description', $data)) {
            $task->changeDescription(is_string($data['description']) ? $data['description'] : null);
        }
        if (array_key_exists('priority', $data)) {
            $task->changePriority($this->priority($data['priority']));
        }
        if (array_key_exists('due_date', $data)) {
            $task->changeDueDate($this->date($data['due_date']));
        }
        $assigneeIds = $this->assigneeIds($data, null);
        if ($assigneeIds !== null) {
            $task->changeAssignee($assigneeIds[0] ?? null);
        }
        $hasManager = $this->hasManagerId($data);
        if ($hasManager) {
            $task->changeManager($this->managerId($data));
        }
        $observerIds = $this->observerIds($data, null);
        if (array_key_exists('project_id', $data)) {
            $task->changeProject($this->nullableInt($data['project_id']));
        }
        if (array_key_exists('counterparty_id', $data)) {
            $task->changeCounterparty($this->nullableInt($data['counterparty_id']));
        }
        if (array_key_exists('document_id', $data)) {
            $task->changeDocument($this->nullableInt($data['document_id']));
        }
        if (array_key_exists('legal_entity_id', $data)) {
            $task->changeLegalEntity($this->nullableInt($data['legal_entity_id']));
        }
        if (array_key_exists('entity_type', $data) || array_key_exists('entity_id', $data)) {
            $entityType = array_key_exists('entity_type', $data)
                ? $this->entityType($data['entity_type'])
                : $task->getEntityType();
            $entityId = array_key_exists('entity_id', $data)
                ? $this->entityId($data['entity_id'])
                : $task->getEntityId();
            $this->assertEntityLink($entityType, $entityId);
            $task->changeEntityLink($entityType, $entityId);
        }
        if (array_key_exists('typeId', $data) || array_key_exists('type_id', $data)) {
            $task->changeType($this->typeId(
                array_key_exists('typeId', $data) ? $data['typeId'] : $data['type_id'],
            ));
        }

        $workspace = $this->workspace($task->getWorkspaceId() ?? $this->defaultWorkspaceId());
        $workspaceChanged = false;
        if (array_key_exists('workspaceId', $data) || array_key_exists('workspace_id', $data)) {
            $newWorkspaceId = $this->workspaceId(
                array_key_exists('workspaceId', $data) ? $data['workspaceId'] : $data['workspace_id'],
            );
            if ($task->getWorkspaceId() !== $newWorkspaceId) {
                $task->changeWorkspace($newWorkspaceId);
                $workspaceChanged = true;
            }
            $workspace = $this->workspace($newWorkspaceId);
        }

        $hasStage = array_key_exists('stageId', $data) || array_key_exists('stage_id', $data);
        if ($hasStage) {
            $stage = $this->stageInWorkspace(
                $workspace,
                array_key_exists('stageId', $data) ? $data['stageId'] : $data['stage_id'],
            );
            $task->changeStage($stage->getId());
            $task->changeStatus($this->legacyStatusFor($stage, $workspace));
        } elseif ($workspaceChanged) {
            $stage = $this->firstStage($workspace);
            $task->changeStage($stage->getId());
            $task->changeStatus($this->legacyStatusFor($stage, $workspace));
        } elseif (array_key_exists('status', $data) && is_string($data['status']) && $data['status'] !== '') {
            $stage = $this->resolveStageRef($workspace, $data['status']);
            $task->changeStage($stage->getId());
            $task->changeStatus($this->legacyStatusFor($stage, $workspace));
        }

        $this->assertLinks($task->getProjectId(), $task->getCounterpartyId(), $task->getDocumentId());
        $this->database->transaction(function () use ($task, $assigneeIds, $observerIds): void {
            $this->tasks->save($task);
            if ($assigneeIds !== null) {
                $this->taskAssignees->replaceForTask((int) $task->getId(), $assigneeIds);
            }
            if ($observerIds !== null) {
                $this->taskObservers->replaceForTask((int) $task->getId(), $observerIds);
            }
        });
        $extra = [];
        if ($assigneeIds !== null) {
            $extra['assigneeIds'] = $assigneeIds;
        }
        if ($hasManager) {
            $extra['managerId'] = $task->getManagerId();
        }
        if ($observerIds !== null) {
            $extra['observerIds'] = $observerIds;
        }
        $this->audit(
            'task.update',
            $task,
            $actorId,
            AuditAction::Update,
            $extra,
        );

        return $task;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $task = $this->findById($id);
        $this->tasks->delete($task);
        $this->audit('task.delete', $task, $actorId, AuditAction::Delete);
    }

    public function restore(int $id, ?int $actorId = null): Task
    {
        $task = $this->tasks->findWithDeleted($id) ?? throw TaskNotFoundException::forId($id);
        $task->restore();
        $this->tasks->save($task);
        $this->audit('task.restore', $task, $actorId, AuditAction::Restore);

        return $task;
    }

    public function move(int $id, int|string $stage, ?int $boardPosition = null, ?int $actorId = null): Task
    {
        $task = $this->findById($id);
        $workspace = $this->workspace($task->getWorkspaceId() ?? $this->defaultWorkspaceId());
        $target = $this->resolveStageRef($workspace, $stage);
        $targetId = (int) $target->getId();
        $sourceId = $task->getStageId() ?? (int) $this->firstStage($workspace)->getId();

        $this->database->transaction(function () use ($task, $target, $targetId, $sourceId, $workspace, $boardPosition): void {
            $source = array_values(array_filter(
                $this->tasks->findByStageForUpdate($sourceId),
                static fn(Task $item): bool => $item->getId() !== $task->getId(),
            ));
            $destination = $targetId === $sourceId
                ? $source
                : array_values(array_filter(
                    $this->tasks->findByStageForUpdate($targetId),
                    static fn(Task $item): bool => $item->getId() !== $task->getId(),
                ));

            $position = $boardPosition ?? count($destination) + 1;
            if ($position < 1) {
                $position = 1;
            }
            if ($position > count($destination) + 1) {
                $position = count($destination) + 1;
            }
            array_splice($destination, $position - 1, 0, [$task]);

            foreach ($source as $index => $item) {
                if ($item->getBoardPosition() !== $index + 1) {
                    $item->changeBoardPosition($index + 1);
                    $this->tasks->save($item);
                }
            }
            $task->changeStage($targetId);
            $task->changeStatus($this->legacyStatusFor($target, $workspace));
            foreach ($destination as $index => $item) {
                $item->changeBoardPosition($index + 1);
                $this->tasks->save($item);
            }
        });
        $this->audit('task.move', $task, $actorId, AuditAction::Update);

        return $task;
    }

    public function bulkStatus(array $ids, int|string $stage, ?int $actorId = null): array
    {
        if (count($ids) > 200) {
            throw TaskValidationException::tooManyItems(200);
        }
        $updated = 0;
        $errors = [];
        foreach ($ids as $id) {
            if (!is_int($id)) {
                $errors[] = ['id' => $id, 'message' => 'Invalid task id.'];
                continue;
            }
            $task = $this->tasks->findById($id);
            if ($task === null) {
                $errors[] = ['id' => $id, 'message' => 'Task not found.'];
                continue;
            }
            $workspace = $this->workspaces->findById($task->getWorkspaceId() ?? $this->defaultWorkspaceId());
            if ($workspace === null) {
                $errors[] = ['id' => $id, 'message' => 'Task workspace not found.'];
                continue;
            }
            try {
                $target = $this->resolveStageRef($workspace, $stage);
            } catch (TaskValidationException $exception) {
                $errors[] = ['id' => $id, 'message' => $exception->getMessage()];
                continue;
            }
            $task->changeStage($target->getId());
            $task->changeStatus($this->legacyStatusFor($target, $workspace));
            $this->tasks->save($task);
            $updated++;
        }
        $this->audit->log('task', 'bulk', AuditAction::Update, $actorId, ['action' => 'task.bulk-status', 'updated' => $updated]);

        return [
            'applied' => $updated,
            'skipped' => count($errors),
            'errors' => $errors,
            // BC: прежний ключ сохранён.
            'updated' => $updated,
        ];
    }

    public function assign(int $id, array|int|null $assignee, ?int $actorId = null): Task
    {
        $task = $this->findById($id);
        if (is_array($assignee)) {
            $assigneeIds = $this->assigneeIds($assignee, []) ?? [];
        } else {
            $primaryId = $this->nullableInt($assignee);
            $assigneeIds = $primaryId === null ? [] : [$primaryId];
            foreach ($assigneeIds as $userId) {
                if ($this->users->findById($userId) === null) {
                    throw TaskValidationException::invalidField('assigneeId');
                }
            }
        }
        $task->changeAssignee($assigneeIds[0] ?? null);
        $this->database->transaction(function () use ($task, $assigneeIds): void {
            $this->tasks->save($task);
            $this->taskAssignees->replaceForTask((int) $task->getId(), $assigneeIds);
        });
        $this->audit('task.assign', $task, $actorId, AuditAction::Update, ['assigneeIds' => $assigneeIds]);

        return $task;
    }

    public function complete(int $id, ?int $actorId = null): Task
    {
        $task = $this->findById($id);
        $workspace = $this->workspace($task->getWorkspaceId() ?? $this->defaultWorkspaceId());
        $doneStageId = $workspace->getDoneStageId();
        if ($doneStageId === null) {
            throw TaskConflictException::doneStageNotConfigured((int) $workspace->getId());
        }
        $doneStage = $this->stageInWorkspace($workspace, $doneStageId);
        if ($task->getStageId() === $doneStage->getId() || $task->getStatus() === TaskStatus::Done) {
            throw TaskConflictException::alreadyCompleted($id);
        }
        $task->complete();
        $task->changeStage($doneStage->getId());
        $this->tasks->save($task);
        $this->audit('task.complete', $task, $actorId, AuditAction::Update);
        $this->events->dispatch(new BusinessEvent('task.completed', ['taskId' => $id], 'task:' . $id . ':completed'));

        return $task;
    }

    public function reopen(int $id, ?int $actorId = null): Task
    {
        $task = $this->findById($id);
        $workspace = $this->workspace($task->getWorkspaceId() ?? $this->defaultWorkspaceId());
        $isDone = $task->getStatus() === TaskStatus::Done
            || ($workspace->getDoneStageId() !== null && $task->getStageId() === $workspace->getDoneStageId());
        if (!$isDone) {
            throw TaskConflictException::notCompleted($id);
        }
        $firstStage = $this->firstStage($workspace);
        $task->reopen();
        $task->changeStage($firstStage->getId());
        $this->tasks->save($task);
        $this->audit('task.reopen', $task, $actorId, AuditAction::Update);

        return $task;
    }

    public function findById(int $id): Task
    {
        return $this->tasks->findById($id) ?? throw TaskNotFoundException::forId($id);
    }

    private function assertLinks(?int $projectId, ?int $counterpartyId, ?int $documentId): void
    {
        if ($projectId !== null && $this->projects->findById($projectId) === null) {
            throw TaskNotFoundException::forId($projectId);
        }
        if ($counterpartyId !== null && $this->counterparties->findById($counterpartyId) === null) {
            throw TaskNotFoundException::forId($counterpartyId);
        }
        if ($documentId !== null && $this->documents->findById($documentId) === null) {
            throw TaskNotFoundException::forId($documentId);
        }
    }

    private function defaultWorkspaceId(): int
    {
        $id = $this->workspaces->findDefault()?->getId();
        if ($id === null) {
            throw TaskValidationException::invalidField('workspace_id');
        }

        return $id;
    }

    private function workspace(int $workspaceId): TaskWorkspace
    {
        $workspace = $this->workspaces->findById($workspaceId);
        if ($workspace === null) {
            throw TaskValidationException::invalidField('workspace_id');
        }

        return $workspace;
    }

    private function initialStage(TaskWorkspace $workspace, array $data): TaskStage
    {
        if (array_key_exists('stageId', $data) || array_key_exists('stage_id', $data)) {
            $raw = array_key_exists('stageId', $data) ? $data['stageId'] : $data['stage_id'];
            if ($raw !== null && $raw !== '') {
                return $this->stageInWorkspace($workspace, $raw);
            }
        }
        if (array_key_exists('status', $data) && is_string($data['status']) && $data['status'] !== '') {
            return $this->resolveStageRef($workspace, $data['status']);
        }

        return $this->firstStage($workspace);
    }

    private function firstStage(TaskWorkspace $workspace): TaskStage
    {
        $stages = $this->stages->findByWorkspace((int) $workspace->getId());
        if ($stages === []) {
            throw TaskValidationException::invalidField('stageId');
        }

        return $stages[0];
    }

    private function stageInWorkspace(TaskWorkspace $workspace, mixed $value): TaskStage
    {
        $stageId = null;
        if (is_int($value)) {
            $stageId = $value;
        } elseif (is_string($value) && ctype_digit($value)) {
            $stageId = (int) $value;
        }
        if ($stageId === null || $stageId < 1) {
            throw TaskValidationException::invalidField('stageId');
        }
        $stage = $this->stages->findById($stageId);
        if ($stage === null || $stage->getWorkspaceId() !== (int) $workspace->getId()) {
            throw TaskValidationException::invalidField('stageId');
        }

        return $stage;
    }

    private function resolveStageRef(TaskWorkspace $workspace, int|string $reference): TaskStage
    {
        if (is_int($reference) || ctype_digit($reference)) {
            return $this->stageInWorkspace($workspace, $reference);
        }
        $reference = trim($reference);
        if ($reference === 'done') {
            $stageId = $workspace->getDoneStageId();
            if ($stageId === null) {
                throw TaskValidationException::invalidField('status');
            }

            return $this->stageInWorkspace($workspace, $stageId);
        }
        if ($reference === 'cancelled') {
            $stageId = $workspace->getCancelledStageId();
            if ($stageId === null) {
                throw TaskValidationException::invalidField('status');
            }

            return $this->stageInWorkspace($workspace, $stageId);
        }
        $name = TaskStageDefaults::nameForLegacyStatus($reference);
        $needle = mb_strtolower($name);
        foreach ($this->stages->findByWorkspace((int) $workspace->getId()) as $stage) {
            if (mb_strtolower($stage->getName()) === $needle) {
                return $stage;
            }
        }

        return $this->firstStage($workspace);
    }

    private function legacyStatusFor(TaskStage $stage, TaskWorkspace $workspace): TaskStatus
    {
        $stageId = $stage->getId();
        if ($stageId !== null && $stageId === $workspace->getDoneStageId()) {
            return TaskStatus::Done;
        }
        if ($stageId !== null && $stageId === $workspace->getCancelledStageId()) {
            return TaskStatus::Cancelled;
        }
        $stages = $this->stages->findByWorkspace((int) $workspace->getId());
        if ($stages !== [] && $stages[0]->getId() === $stageId) {
            return TaskStatus::Todo;
        }

        return TaskStatus::InProgress;
    }

    private function priority(mixed $value): TaskPriority
    {
        $priority = is_string($value) ? TaskPriority::tryFrom($value) : null;
        if ($priority === null) {
            throw TaskValidationException::invalidField('priority');
        }

        return $priority;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw TaskValidationException::invalidField('due_date');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date === false ? throw TaskValidationException::invalidField('due_date') : $date;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }
        throw TaskValidationException::invalidField('integer');
    }

    private function typeId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $typeId = null;
        if (is_int($value)) {
            $typeId = $value;
        } elseif (is_string($value) && ctype_digit($value)) {
            $typeId = (int) $value;
        }

        if ($typeId === null || $typeId < 1) {
            throw TaskValidationException::invalidField('typeId');
        }

        $type = $this->taskTypes->findById($typeId);
        if ($type === null || !$type->isActive()) {
            throw TaskValidationException::invalidField('typeId');
        }

        return $typeId;
    }

    private function workspaceId(mixed $value): int
    {
        if ($value === null || $value === '') {
            return $this->defaultWorkspaceId();
        }

        $workspaceId = null;
        if (is_int($value)) {
            $workspaceId = $value;
        } elseif (is_string($value) && ctype_digit($value)) {
            $workspaceId = (int) $value;
        }

        if ($workspaceId === null || $workspaceId < 1 || $this->workspaces->findById($workspaceId) === null) {
            throw TaskValidationException::invalidField('workspace_id');
        }

        return $workspaceId;
    }

    private function entityType(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw TaskValidationException::invalidField('entity_type');
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > 32) {
            throw TaskValidationException::invalidField('entity_type');
        }

        return $value;
    }

    private function entityId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $id = null;
        if (is_int($value)) {
            $id = $value;
        } elseif (is_string($value) && ctype_digit($value)) {
            $id = (int) $value;
        }

        if ($id === null || $id < 1) {
            throw TaskValidationException::invalidField('entity_id');
        }

        return $id;
    }

    private function assertEntityLink(?string $entityType, ?int $entityId): void
    {
        if (($entityType === null) !== ($entityId === null)) {
            throw TaskValidationException::invalidField($entityType === null ? 'entity_id' : 'entity_type');
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param list<int>|null $default
     *
     * @return list<int>|null
     */
    private function assigneeIds(array $data, ?array $default): ?array
    {
        if (array_key_exists('assigneeIds', $data) || array_key_exists('assignee_ids', $data)) {
            $raw = array_key_exists('assigneeIds', $data) ? $data['assigneeIds'] : $data['assignee_ids'];

            return $this->normalizeAssigneeIds($raw);
        }
        if (array_key_exists('assigneeId', $data) || array_key_exists('assignee_id', $data)) {
            $raw = array_key_exists('assigneeId', $data) ? $data['assigneeId'] : $data['assignee_id'];
            $id = $this->nullableInt($raw);
            if ($id !== null && $this->users->findById($id) === null) {
                throw TaskValidationException::invalidField('assignee_id');
            }

            return $id === null ? [] : [$id];
        }

        return $default;
    }

    private function hasManagerId(array $data): bool
    {
        return array_key_exists('managerId', $data) || array_key_exists('manager_id', $data);
    }

    private function managerId(array $data): ?int
    {
        $field = array_key_exists('managerId', $data) ? 'managerId' : 'manager_id';
        $raw = $data[$field];
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_int($raw)) {
            $id = $raw;
        } elseif (is_string($raw) && ctype_digit($raw)) {
            $id = (int) $raw;
        } else {
            throw TaskValidationException::invalidField($field);
        }
        if ($id < 1 || $this->users->findById($id) === null) {
            throw TaskValidationException::invalidField($field);
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $data
     * @param list<int>|null $default
     *
     * @return list<int>|null
     */
    private function observerIds(array $data, ?array $default): ?array
    {
        if (array_key_exists('observerIds', $data) || array_key_exists('observer_ids', $data)) {
            $raw = array_key_exists('observerIds', $data) ? $data['observerIds'] : $data['observer_ids'];

            return $this->normalizeUserIds($raw, 'observerIds');
        }

        return $default;
    }

    /**
     * @return list<int>
     */
    private function normalizeAssigneeIds(mixed $value): array
    {
        return $this->normalizeUserIds($value, 'assigneeIds');
    }

    /**
     * @return list<int>
     */
    private function normalizeUserIds(mixed $value, string $field): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (!is_array($value)) {
            throw TaskValidationException::invalidField($field);
        }

        $ids = [];
        foreach ($value as $item) {
            $id = null;
            if (is_int($item)) {
                $id = $item;
            } elseif (is_string($item) && ctype_digit($item)) {
                $id = (int) $item;
            }
            if ($id === null || $id < 1) {
                throw TaskValidationException::invalidField($field);
            }
            if (!in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        foreach ($ids as $id) {
            if ($this->users->findById($id) === null) {
                throw TaskValidationException::invalidField($field);
            }
        }

        return $ids;
    }

    private function audit(
        string $action,
        Task $task,
        ?int $actorId,
        AuditAction $auditAction,
        array $extra = [],
    ): void {
        $this->audit->log(
            'task',
            (string) $task->getId(),
            $auditAction,
            $actorId,
            array_merge(['action' => $action], $extra),
        );
    }
}
