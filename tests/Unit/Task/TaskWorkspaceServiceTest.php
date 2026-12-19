<?php

declare(strict_types=1);

namespace App\Tests\Unit\Task;

use App\Module\Task\Application\Service\TaskWorkspaceService;
use App\Module\Task\Domain\Entity\TaskWorkspace;
use App\Module\Task\Domain\Exception\TaskWorkspaceConflictException;
use App\Module\Task\Domain\Exception\TaskWorkspaceNotFoundException;
use App\Module\Task\Domain\Exception\TaskWorkspaceValidationException;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use Cycle\Database\DatabaseInterface;
use App\Module\Task\Domain\ValueObject\TaskWorkspaceDefaults;
use App\Tests\Unit\Task\Support\InMemoryTaskWorkspaceRepository;
use App\Tests\Unit\Task\Support\RecordingAuditService;
use Codeception\Test\Unit;

final class TaskWorkspaceServiceTest extends Unit
{
    private InMemoryTaskWorkspaceRepository $workspaces;
    private RecordingAuditService $audit;
    private TaskWorkspaceService $service;
    private int $usageCount = 0;

    protected function _before(): void
    {
        $this->workspaces = new InMemoryTaskWorkspaceRepository();
        $this->audit = new RecordingAuditService();
        $tasks = $this->createMock(TaskRepositoryInterface::class);
        $tasks->method('countByWorkspace')->willReturnCallback(fn(int $workspaceId): int => $this->usageCount);

        $stages = $this->createMock(TaskStageRepositoryInterface::class);
        $database = $this->createMock(DatabaseInterface::class);
        $database->method('transaction')->willReturnCallback(
            static fn(callable $callback): mixed => $callback(),
        );

        $this->service = new TaskWorkspaceService($this->workspaces, $tasks, $stages, $this->audit, $database);
    }

    public function testCrudAndStableOrdering(): void
    {
        $sales = $this->service->create(['name' => 'Продажи', 'color' => '#2563EB', 'sortOrder' => 20], 7);
        $support = $this->service->create(['name' => 'Поддержка', 'description' => ' Клиенты ', 'sortOrder' => 10], 7);

        $this->assertSame(['Поддержка', 'Продажи'], array_map(
            static fn(TaskWorkspace $workspace): string => $workspace->getName(),
            $this->service->findAll(),
        ));
        $this->assertSame('Клиенты', $support->getDescription());
        $this->assertCount(2, $this->audit->logs);

        $updated = $this->service->update((int) $support->getId(), [
            'name' => 'Поддержка (архив)',
            'description' => null,
            'color' => null,
            'sortOrder' => 30,
        ], 7);

        $this->assertSame('Поддержка (архив)', $updated->getName());
        $this->assertNull($updated->getDescription());
        $this->assertNull($updated->getColor());
        $this->assertSame(30, $updated->getSortOrder());

        $this->service->delete((int) $sales->getId(), 7);
        $this->assertNull($this->workspaces->findById((int) $sales->getId()));
    }

    public function testDuplicateNameIsCaseInsensitive(): void
    {
        $this->service->create(['name' => 'Продажи']);

        try {
            $this->service->create(['name' => 'продажи']);
            $this->fail('Expected duplicate workspace name rejection.');
        } catch (TaskWorkspaceConflictException) {
        }

        $support = $this->service->create(['name' => 'Поддержка']);

        $this->expectException(TaskWorkspaceConflictException::class);
        $this->service->update((int) $support->getId(), ['name' => 'ПРОДАЖИ']);
    }

    public function testDefaultWorkspaceCannotBeDeleted(): void
    {
        $default = TaskWorkspaceDefaults::defaultWorkspace();
        $workspace = new TaskWorkspace(
            name: $default['name'],
            description: $default['description'],
            color: $default['color'],
            sortOrder: $default['sortOrder'],
            isDefault: true,
        );
        $this->workspaces->save($workspace);

        try {
            $this->service->delete((int) $workspace->getId());
            $this->fail('Expected default workspace delete rejection.');
        } catch (TaskWorkspaceConflictException) {
        }

        $this->assertNotNull($this->workspaces->findById((int) $workspace->getId()));
    }

    public function testUsedWorkspaceCannotBeDeletedAndReportsUsageCount(): void
    {
        $workspace = $this->service->create(['name' => 'Продажи']);
        $this->usageCount = 3;

        try {
            $this->service->delete((int) $workspace->getId());
            $this->fail('Expected used workspace rejection.');
        } catch (TaskWorkspaceConflictException $exception) {
            $this->assertSame(3, $exception->getUsageCount());
        }

        $this->assertNotNull($this->workspaces->findById((int) $workspace->getId()));
    }

    public function testInvalidFieldsAndMissingWorkspaceAreRejected(): void
    {
        try {
            $this->service->create(['name' => '   ']);
            $this->fail('Expected empty workspace name rejection.');
        } catch (TaskWorkspaceValidationException) {
        }

        try {
            $this->service->create(['name' => 'Плохой цвет', 'color' => 'blue']);
            $this->fail('Expected invalid color rejection.');
        } catch (TaskWorkspaceValidationException) {
        }

        try {
            $this->service->create(['name' => 'Длинное описание', 'description' => str_repeat('x', 501)]);
            $this->fail('Expected long description rejection.');
        } catch (TaskWorkspaceValidationException) {
        }

        $this->expectException(TaskWorkspaceNotFoundException::class);
        $this->service->update(99_999, ['name' => 'Неизвестное']);
    }
}
