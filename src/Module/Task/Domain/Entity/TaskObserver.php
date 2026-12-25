<?php

declare(strict_types=1);

namespace App\Module\Task\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'task_observers')]
class TaskObserver
{
    #[Column(type: 'primary')]
    private ?int $id = null;
    #[Column(type: 'bigInteger')]
    private int $taskId;
    #[Column(type: 'bigInteger')]
    private int $userId;
    #[Column(type: 'integer')]
    private int $sortOrder = 0;

    public function __construct(int $taskId, int $userId, int $sortOrder = 0)
    {
        $this->taskId = $taskId;
        $this->userId = $userId;
        $this->sortOrder = $sortOrder;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTaskId(): int
    {
        return $this->taskId;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }
}
