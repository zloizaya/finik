<?php

declare(strict_types=1);

namespace App\Tests\Unit\Task;

use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Enum\TaskStatus;
use Codeception\Test\Unit;

final class TaskStatusTransitionTest extends Unit
{
    public function testCompleteAndReopen(): void
    {
        $task = new Task('Тест');
        $task->complete();

        $this->assertSame(TaskStatus::Done, $task->getStatus());
        $this->assertNotNull($task->getCompletedAt());

        $task->reopen();
        $this->assertSame(TaskStatus::Todo, $task->getStatus());
        $this->assertNull($task->getCompletedAt());
    }

    public function testPositionsChangeIsExplicit(): void
    {
        $task = new Task('Тест', boardPosition: 5);
        $task->changeBoardPosition(2);

        $this->assertSame(2, $task->getBoardPosition());
    }
}
