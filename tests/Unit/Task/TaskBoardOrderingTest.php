<?php

declare(strict_types=1);

namespace App\Tests\Unit\Task;

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Task\Application\Service\TaskBoardService;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Repository\TaskAssigneeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskObserverRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use Codeception\Test\Unit;

final class TaskBoardOrderingTest extends Unit
{
    public function testColumnsAreOrderedByPositionThenId(): void
    {
        $repository = $this->createMock(TaskRepositoryInterface::class);
        $repository->method('findAll')->willReturn([
            new Task('B', boardPosition: 2, stageId: 7),
            new Task('A', boardPosition: 1, stageId: 7),
        ]);

        $types = $this->createMock(TaskTypeRepositoryInterface::class);
        $types->method('findAll')->willReturn([]);
        $workspaces = $this->createMock(TaskWorkspaceRepositoryInterface::class);
        $workspaces->method('findAll')->willReturn([]);
        $stages = $this->createMock(TaskStageRepositoryInterface::class);
        $stages->method('findAll')->willReturn([]);
        $taskAssignees = $this->createMock(TaskAssigneeRepositoryInterface::class);
        $taskAssignees->method('findByTaskIds')->willReturn([]);
        $taskObservers = $this->createMock(TaskObserverRepositoryInterface::class);
        $taskObservers->method('findByTaskIds')->willReturn([]);
        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findAll')->willReturn([]);

        $board = (new TaskBoardService($repository, $types, $workspaces, $stages, $taskAssignees, $taskObservers, $users))->board();

        $this->assertSame('A', $board['columns']['7'][0]['title']);
        $this->assertSame('B', $board['columns']['7'][1]['title']);
        $this->assertSame(2, $board['total']);
    }
}
