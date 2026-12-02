<?php

declare(strict_types=1);

namespace App\Module\Task\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;

/**
 * @implements PresenterInterface<TaskType>
 */
final readonly class TaskTypePresenter implements PresenterInterface
{
    public function __construct(
        private TaskRepositoryInterface $tasks,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof TaskType) {
            return [];
        }

        $id = (int) $value->getId();

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'color' => $value->getColor(),
            'sortOrder' => $value->getSortOrder(),
            'isActive' => $value->isActive(),
            'usageCount' => $id > 0 ? $this->tasks->countByType($id) : 0,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
