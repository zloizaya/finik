<?php

declare(strict_types=1);

namespace App\Module\Task\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Task\Domain\Entity\TaskWorkspace;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;

/**
 * @implements PresenterInterface<TaskWorkspace>
 */
final readonly class TaskWorkspacePresenter implements PresenterInterface
{
    public function __construct(
        private TaskRepositoryInterface $tasks,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof TaskWorkspace) {
            return [];
        }

        $id = (int) $value->getId();

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'description' => $value->getDescription(),
            'color' => $value->getColor(),
            'sortOrder' => $value->getSortOrder(),
            'isDefault' => $value->isDefault(),
            'doneStageId' => $value->getDoneStageId(),
            'cancelledStageId' => $value->getCancelledStageId(),
            'tasksCount' => $id > 0 ? $this->tasks->countByWorkspace($id) : 0,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
