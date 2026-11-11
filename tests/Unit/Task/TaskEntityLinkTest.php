<?php

declare(strict_types=1);

namespace App\Tests\Unit\Task;

use App\Module\Task\Domain\Entity\Task;
use Codeception\Test\Unit;
use InvalidArgumentException;

final class TaskEntityLinkTest extends Unit
{
    public function testStoresBothPartsOfEntityLink(): void
    {
        $task = new Task('Позвонить клиенту', entityType: 'deal', entityId: 42);

        $this->assertSame('deal', $task->getEntityType());
        $this->assertSame(42, $task->getEntityId());
    }

    public function testClearsEntityLink(): void
    {
        $task = new Task('Позвонить клиенту', entityType: 'deal', entityId: 42);
        $task->changeEntityLink(null, null);

        $this->assertNull($task->getEntityType());
        $this->assertNull($task->getEntityId());
    }

    public function testRejectsOnlyOnePartOnCreate(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Task('Позвонить клиенту', entityType: 'deal');
    }

    public function testRejectsOnlyOnePartOnChange(): void
    {
        $task = new Task('Позвонить клиенту');

        $this->expectException(InvalidArgumentException::class);
        $task->changeEntityLink('deal', null);
    }

    public function testRejectsNonPositiveEntityId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Task('Позвонить клиенту', entityType: 'deal', entityId: 0);
    }

    public function testRejectsTooLongEntityType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Task('Позвонить клиенту', entityType: str_repeat('a', 33), entityId: 1);
    }
}
