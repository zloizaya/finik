<?php

declare(strict_types=1);

namespace App\Module\Task\Application\Service;

use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Enum\TaskStatus;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Service\TaskBoardServiceInterface;

final readonly class TaskBoardService implements TaskBoardServiceInterface
{
    public function __construct(private TaskRepositoryInterface $tasks)
    {
    }

    public function board(array $filters = []): array
    {
        /** @var list<Task> $items */
        $items = $this->tasks->findAll($filters);
        $columns = [];
        foreach (TaskStatus::cases() as $status) {
            $columns[$status->value] = [];
        }
        foreach ($items as $task) {
            $columns[$task->getStatus()->value][] = $this->present($task);
        }
        foreach ($columns as &$column) {
            usort($column, static fn (array $a, array $b): int => [$a['boardPosition'], $a['id']] <=> [$b['boardPosition'], $b['id']]);
        }
        unset($column);

        return ['columns' => $columns, 'total' => count($items)];
    }

    /** @return array<string, mixed> */
    private function present(Task $task): array
    {
        return [
            'id' => $task->getId(),
            'title' => $task->getTitle(),
            'description' => $task->getDescription(),
            'status' => $task->getStatus()->value,
            'priority' => $task->getPriority()->value,
            'dueDate' => $task->getDueDate()?->format('Y-m-d'),
            'assigneeId' => $task->getAssigneeId(),
            'projectId' => $task->getProjectId(),
            'counterpartyId' => $task->getCounterpartyId(),
            'documentId' => $task->getDocumentId(),
            'legalEntityId' => $task->getLegalEntityId(),
            'boardPosition' => $task->getBoardPosition(),
            'completedAt' => $task->getCompletedAt()?->format(DATE_ATOM),
        ];
    }
}
