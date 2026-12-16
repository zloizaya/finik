<?php

declare(strict_types=1);

namespace App\Tests\Unit\Task;

use App\Module\Task\Application\Service\TaskBoardService;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use Codeception\Test\Unit;

final class TaskBoardOrderingTest extends Unit
{
    public function testColumnsAreOrderedByPositionThenId(): void
    {
        $repository = $this->createMock(TaskRepositoryInterface::class);
        $repository->method('findAll')->willReturn([
            new Task('B', boardPosition: 2),
            new Task('A', boardPosition: 1),
        ]);

        $types = $this->createMock(TaskTypeRepositoryInterface::class);
        $types->method('findAll')->willReturn([]);
        $workspaces = $this->createMock(TaskWorkspaceRepositoryInterface::class);
        $workspaces->method('findAll')->willReturn([]);

        $board = (new TaskBoardService($repository, $types, $workspaces))->board();

        $this->assertSame('A', $board['columns']['todo'][0]['title']);
        $this->assertSame('B', $board['columns']['todo'][1]['title']);
        $this->assertSame(2, $board['total']);
    }
}
