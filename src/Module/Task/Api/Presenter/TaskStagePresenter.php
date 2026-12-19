<?php

declare(strict_types=1);

namespace App\Module\Task\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Task\Domain\Entity\TaskStage;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;

/**
 * @implements PresenterInterface<TaskStage>
 */
final readonly class TaskStagePresenter implements PresenterInterface
{
    public function __construct(
        private TaskRepositoryInterface $tasks,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof TaskStage) {
            return [];
        }

        $id = (int) $value->getId();

        return [
            'id' => $value->getId(),
            'workspaceId' => $value->getWorkspaceId(),
            'name' => $value->getName(),
            'color' => $value->getColor(),
            'sortOrder' => $value->getSortOrder(),
            'tasksCount' => $id > 0 ? $this->tasks->countByStage($id) : 0,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
