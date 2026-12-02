<?php

declare(strict_types=1);

namespace App\Tests\Unit\Task;

use App\Module\Task\Application\Service\TaskTypeService;
use App\Module\Task\Domain\Exception\TaskTypeConflictException;
use App\Module\Task\Domain\Exception\TaskTypeValidationException;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Tests\Unit\Task\Support\InMemoryTaskTypeRepository;
use App\Tests\Unit\Task\Support\RecordingAuditService;
use Codeception\Test\Unit;

final class TaskTypeServiceTest extends Unit
{
    private InMemoryTaskTypeRepository $types;
    private RecordingAuditService $audit;
    private TaskTypeService $service;
    private int $usageCount = 0;

    protected function _before(): void
    {
        $this->types = new InMemoryTaskTypeRepository();
        $this->audit = new RecordingAuditService();
        $tasks = $this->createMock(TaskRepositoryInterface::class);
        $tasks->method('countByType')->willReturnCallback(fn (int $typeId): int => $this->usageCount);

        $this->service = new TaskTypeService($this->types, $tasks, $this->audit);
    }

    public function testCrudAndStableOrdering(): void
    {
        $call = $this->service->create(['name' => 'Звонок', 'color' => '#2563EB', 'sortOrder' => 20], 7);
        $email = $this->service->create(['name' => 'Письмо', 'sortOrder' => 10], 7);

        $this->assertSame(['Письмо', 'Звонок'], array_map(
            static fn ($type): string => $type->getName(),
            $this->service->findAll(),
        ));
        $this->assertSame($email->getId(), $this->service->findById((int) $email->getId())->getId());
        $this->assertCount(2, $this->audit->logs);

        $updated = $this->service->update((int) $email->getId(), [
            'name' => 'Письмо (архив)',
            'color' => null,
            'sortOrder' => 30,
            'isActive' => false,
        ], 7);

        $this->assertSame('Письмо (архив)', $updated->getName());
        $this->assertNull($updated->getColor());
        $this->assertSame(30, $updated->getSortOrder());
        $this->assertFalse($updated->isActive());
        $this->assertSame([$call], $this->service->findAll(true));

        $this->service->delete((int) $call->getId(), 7);
        $this->assertNull($this->types->findById((int) $call->getId()));
    }

    public function testDuplicateNameIsCaseInsensitive(): void
    {
        $this->service->create(['name' => 'Звонок']);

        try {
            $this->service->create(['name' => 'звонок']);
            $this->fail('Expected duplicate task type name rejection.');
        } catch (TaskTypeConflictException) {
        }

        $email = $this->service->create(['name' => 'Письмо']);

        $this->expectException(TaskTypeConflictException::class);
        $this->service->update((int) $email->getId(), ['name' => 'ЗВОНОК']);
    }

    public function testUsedTypeCannotBeDeletedAndReportsUsageCount(): void
    {
        $type = $this->service->create(['name' => 'Встреча']);
        $this->usageCount = 3;

        try {
            $this->service->delete((int) $type->getId());
            $this->fail('Expected used task type rejection.');
        } catch (TaskTypeConflictException $exception) {
            $this->assertSame(3, $exception->getUsageCount());
        }

        $this->assertNotNull($this->types->findById((int) $type->getId()));
    }

    public function testInvalidNameAndColorAreRejected(): void
    {
        try {
            $this->service->create(['name' => '   ']);
            $this->fail('Expected empty task type name rejection.');
        } catch (TaskTypeValidationException) {
        }

        $this->expectException(TaskTypeValidationException::class);
        $this->service->create(['name' => 'Другое', 'color' => 'blue']);
    }
}
