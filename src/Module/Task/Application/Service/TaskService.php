<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Enum\TaskPriority;
use App\Module\Task\Domain\Enum\TaskStatus;
use App\Module\Task\Domain\Exception\TaskConflictException;
use App\Module\Task\Domain\Exception\TaskNotFoundException;
use App\Module\Task\Domain\Exception\TaskValidationException;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Module\Task\Domain\Service\TaskServiceInterface;
use App\Shared\Event\BusinessEvent;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function in_array;
use function is_array;
use function is_int;
use function is_string;

final readonly class TaskService implements TaskServiceInterface
{
    public function __construct(
        private TaskRepositoryInterface $tasks,
        private TaskTypeRepositoryInterface $taskTypes,
        private TaskWorkspaceRepositoryInterface $workspaces,
        private ProjectRepositoryInterface $projects,
        private CounterpartyRepositoryInterface $counterparties,
        private DocumentRepositoryInterface $documents,
        private AuditServiceInterface $audit,
        private EventDispatcherInterface $events,
        private DatabaseInterface $database,
    ) {
    }

    public function create(array $data, ?int $actorId = null): Task
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 255) {
            throw TaskValidationException::invalidField('title');
        }
        $status = $this->status($data['status'] ?? 'todo');
        $priority = $this->priority($data['priority'] ?? 'normal');
        $projectId = $this->nullableInt($data['project_id'] ?? null);
        $counterpartyId = $this->nullableInt($data['counterparty_id'] ?? null);
        $documentId = $this->nullableInt($data['document_id'] ?? null);
        $this->assertLinks($projectId, $counterpartyId, $documentId);
        $entityType = $this->entityType($data['entity_type'] ?? null);
        $entityId = $this->entityId($data['entity_id'] ?? null);
        $this->assertEntityLink($entityType, $entityId);

        $task = new Task(
            $title,
            $actorId,
            $status,
            $priority,
            $this->date($data['due_date'] ?? null),
            $this->nullableInt($data['assignee_id'] ?? null),
            $projectId,
            $counterpartyId,
            $documentId,
            $this->nullableInt($data['legal_entity_id'] ?? null),
            isset($data['description']) && is_string($data['description']) ? $data['description'] : null,
            $this->tasks->maxBoardPosition($status->value) + 1,
            $entityType,
            $entityId,
            $this->typeId($data['typeId'] ?? $data['type_id'] ?? null),
            $this->workspaceId($data['workspaceId'] ?? $data['workspace_id'] ?? null),
        );
        $this->tasks->save($task);
        $this->audit('task.create', $task, $actorId, AuditAction::Create);
        $this->events->dispatch(new BusinessEvent('task.created', ['taskId' => $task->getId()], 'task:' . (string) $task->getId() . ':created'));

        return $task;
    }

    public function update(int $id, array $data, ?int $actorId = null): Task
    {
        $task = $this->findById($id);
        if (array_key_exists('title', $data)) {
            $title = trim((string) $data['title']);
            if ($title === '') throw TaskValidationException::invalidField('title');
            $task->changeTitle($title);
        }
        if (array_key_exists('description', $data)) $task->changeDescription(is_string($data['description']) ? $data['description'] : null);
        if (array_key_exists('priority', $data)) $task->changePriority($this->priority($data['priority']));
        if (array_key_exists('due_date', $data)) $task->changeDueDate($this->date($data['due_date']));
        if (array_key_exists('assignee_id', $data)) $task->changeAssignee($this->nullableInt($data['assignee_id']));
        if (array_key_exists('project_id', $data)) $task->changeProject($this->nullableInt($data['project_id']));
        if (array_key_exists('counterparty_id', $data)) $task->changeCounterparty($this->nullableInt($data['counterparty_id']));
        if (array_key_exists('document_id', $data)) $task->changeDocument($this->nullableInt($data['document_id']));
        if (array_key_exists('legal_entity_id', $data)) $task->changeLegalEntity($this->nullableInt($data['legal_entity_id']));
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
        if (array_key_exists('workspaceId', $data) || array_key_exists('workspace_id', $data)) {
            $task->changeWorkspace($this->workspaceId(
                array_key_exists('workspaceId', $data) ? $data['workspaceId'] : $data['workspace_id'],
            ));
        }
        $this->assertLinks($task->getProjectId(), $task->getCounterpartyId(), $task->getDocumentId());
        $this->tasks->save($task);
        $this->audit('task.update', $task, $actorId, AuditAction::Update);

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

    public function move(int $id, string $status, ?int $boardPosition = null, ?int $actorId = null): Task
    {
        $task = $this->findById($id);
        $target = $this->status($status);
        $this->database->transaction(function () use ($task, $target, $boardPosition): void {
            $source = $this->tasks->findByStatusForUpdate($task->getStatus()->value);
            $destination = $task->getStatus() === $target
                ? $source
                : $this->tasks->findByStatusForUpdate($target->value);

            $source = array_values(array_filter($source, static fn (Task $item): bool => $item->getId() !== $task->getId()));
            $position = $boardPosition ?? count($destination) + 1;
            if ($position < 1) $position = 1;
            if ($position > count($destination) + 1) $position = count($destination) + 1;
            array_splice($destination, $position - 1, 0, [$task]);

            foreach ($source as $index => $item) {
                if ($item->getBoardPosition() !== $index + 1) {
                    $item->changeBoardPosition($index + 1);
                    $this->tasks->save($item);
                }
            }
            $task->changeStatus($target);
            foreach ($destination as $index => $item) {
                $item->changeBoardPosition($index + 1);
                $this->tasks->save($item);
            }
        });
        $this->audit('task.move', $task, $actorId, AuditAction::Update);

        return $task;
    }

    public function bulkStatus(array $ids, string $status, ?int $actorId = null): array
    {
        if (count($ids) > 200) throw TaskValidationException::tooManyItems(200);
        $target = $this->status($status);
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
            $task->changeStatus($target);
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

    public function assign(int $id, ?int $assigneeId, ?int $actorId = null): Task
    {
        $task = $this->findById($id);
        $task->changeAssignee($assigneeId);
        $this->tasks->save($task);
        $this->audit('task.assign', $task, $actorId, AuditAction::Update);

        return $task;
    }

    public function complete(int $id, ?int $actorId = null): Task
    {
        $task = $this->findById($id);
        if ($task->getStatus() === TaskStatus::Done) throw TaskConflictException::alreadyCompleted($id);
        $task->complete();
        $this->tasks->save($task);
        $this->audit('task.complete', $task, $actorId, AuditAction::Update);
        $this->events->dispatch(new BusinessEvent('task.completed', ['taskId' => $id], 'task:' . $id . ':completed'));

        return $task;
    }

    public function reopen(int $id, ?int $actorId = null): Task
    {
        $task = $this->findById($id);
        if ($task->getStatus() !== TaskStatus::Done) throw TaskConflictException::notCompleted($id);
        $task->reopen();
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
        if ($projectId !== null && $this->projects->findById($projectId) === null) throw TaskNotFoundException::forId($projectId);
        if ($counterpartyId !== null && $this->counterparties->findById($counterpartyId) === null) throw TaskNotFoundException::forId($counterpartyId);
        if ($documentId !== null && $this->documents->findById($documentId) === null) throw TaskNotFoundException::forId($documentId);
    }

    private function status(mixed $value): TaskStatus
    {
        $status = is_string($value) ? TaskStatus::tryFrom($value) : null;
        if ($status === null) throw TaskValidationException::invalidField('status');

        return $status;
    }

    private function priority(mixed $value): TaskPriority
    {
        $priority = is_string($value) ? TaskPriority::tryFrom($value) : null;
        if ($priority === null) throw TaskValidationException::invalidField('priority');

        return $priority;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) throw TaskValidationException::invalidField('due_date');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date === false ? throw TaskValidationException::invalidField('due_date') : $date;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') return null;
        if (is_int($value)) return $value;
        if (is_string($value) && ctype_digit($value)) return (int) $value;
        throw TaskValidationException::invalidField('integer');
    }

    private function typeId(mixed $value): ?int
    {
        if ($value === null || $value === '') return null;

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
            $defaultId = $this->workspaces->findDefault()?->getId();
            if ($defaultId === null) {
                throw TaskValidationException::invalidField('workspace_id');
            }

            return $defaultId;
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
        if ($value === null) return null;
        if (!is_string($value)) throw TaskValidationException::invalidField('entity_type');

        $value = trim($value);
        if ($value === '') return null;
        if (mb_strlen($value) > 32) throw TaskValidationException::invalidField('entity_type');

        return $value;
    }

    private function entityId(mixed $value): ?int
    {
        if ($value === null || $value === '') return null;

        $id = null;
        if (is_int($value)) {
            $id = $value;
        } elseif (is_string($value) && ctype_digit($value)) {
            $id = (int) $value;
        }

        if ($id === null || $id < 1) throw TaskValidationException::invalidField('entity_id');

        return $id;
    }

    private function assertEntityLink(?string $entityType, ?int $entityId): void
    {
        if (($entityType === null) !== ($entityId === null)) {
            throw TaskValidationException::invalidField($entityType === null ? 'entity_id' : 'entity_type');
        }
    }

    private function audit(string $action, Task $task, ?int $actorId, AuditAction $auditAction): void
    {
        $this->audit->log('task', (string) $task->getId(), $auditAction, $actorId, ['action' => $action]);
    }
}
