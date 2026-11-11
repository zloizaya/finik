<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Deal\Application\Service\DealPipelineService;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Exception\DealConflictException;
use App\Tests\Unit\Deal\Support\InMemoryDealPipelineRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealStageRepository;
use App\Tests\Unit\Deal\Support\RecordingAuditService;
use Codeception\Test\Unit;
use Cycle\Database\DatabaseInterface;

final class DealPipelineServiceTest extends Unit
{
    private InMemoryDealPipelineRepository $pipelines;
    private InMemoryDealStageRepository $stages;
    private InMemoryDealRepository $deals;
    private RecordingAuditService $audit;
    private DealPipelineService $service;

    protected function _before(): void
    {
        $this->pipelines = new InMemoryDealPipelineRepository();
        $this->stages = new InMemoryDealStageRepository();
        $this->deals = new InMemoryDealRepository();
        $this->audit = new RecordingAuditService();

        $database = $this->createMock(DatabaseInterface::class);
        $database->method('transaction')->willReturnCallback(
            static fn (callable $callback): mixed => $callback(),
        );

        $this->service = new DealPipelineService(
            $this->pipelines,
            $this->stages,
            $this->deals,
            $this->audit,
            $database,
        );
    }

    public function testFirstPipelineBecomesDefaultAndGetsNewStage(): void
    {
        $pipeline = $this->service->create(['name' => 'Продажи']);

        $this->assertTrue($pipeline->isDefault());
        $stages = $this->stages->findByPipeline((int) $pipeline->getId());
        $this->assertCount(1, $stages);
        $this->assertSame('Новая', $stages[0]->getName());
        $this->assertSame(DealStageGroup::Open, $stages[0]->getGroup());
        $this->assertCount(1, $this->audit->logs);
    }

    public function testCreatingSecondDefaultUnsetsPreviousDefault(): void
    {
        $first = $this->service->create(['name' => 'Продажи']);
        $second = $this->service->create(['name' => 'Партнёры', 'isDefault' => true]);

        $this->assertFalse($first->isDefault());
        $this->assertTrue($second->isDefault());
        $this->assertSame((int) $second->getId(), (int) $this->service->findAll()[1]->getId());
        $this->assertSame(1, $this->countDefaults());
    }

    public function testCannotDeleteLastPipeline(): void
    {
        $pipeline = $this->service->create(['name' => 'Продажи']);

        $this->expectException(DealConflictException::class);
        $this->service->delete((int) $pipeline->getId());
    }

    public function testCannotDeletePipelineWithDeals(): void
    {
        $first = $this->service->create(['name' => 'Продажи']);
        $this->service->create(['name' => 'Партнёры']);
        $stage = $this->stages->findByPipeline((int) $first->getId())[0];

        $this->deals->save(new Deal(
            'Сделка',
            (int) $first->getId(),
            (int) $stage->getId(),
        ));

        $this->expectException(DealConflictException::class);
        $this->service->delete((int) $first->getId());
    }

    public function testDeletingDefaultPipelineReassignsDefault(): void
    {
        $first = $this->service->create(['name' => 'Продажи']);
        $second = $this->service->create(['name' => 'Партнёры', 'isDefault' => true]);

        $this->service->delete((int) $second->getId());

        $this->assertTrue($first->isDefault());
        $this->assertSame(1, $this->countDefaults());
    }

    public function testAutomationStageMustBelongToPipelineAndMatchGroup(): void
    {
        $first = $this->service->create(['name' => 'Продажи']);
        $second = $this->service->create(['name' => 'Партнёры']);

        $foreignWonStage = new DealStage(
            (int) $second->getId(),
            'Успех',
            1,
            '#00AA00',
            DealStageGroup::Won,
        );
        $this->stages->save($foreignWonStage);

        $this->expectException(DealConflictException::class);
        $this->service->update((int) $first->getId(), [
            'autoWonStageId' => (int) $foreignWonStage->getId(),
        ]);
    }

    public function testUpdateAutomationStage(): void
    {
        $pipeline = $this->service->create(['name' => 'Продажи']);
        $wonStage = new DealStage(
            (int) $pipeline->getId(),
            'Успех',
            1,
            '#00AA00',
            DealStageGroup::Won,
        );
        $this->stages->save($wonStage);

        $updated = $this->service->update((int) $pipeline->getId(), [
            'autoWonStageId' => (int) $wonStage->getId(),
        ]);

        $this->assertSame((int) $wonStage->getId(), $updated->getAutoWonStageId());
    }

    private function countDefaults(): int
    {
        $count = 0;
        foreach ($this->pipelines->findAll() as $pipeline) {
            if ($pipeline->isDefault()) {
                $count++;
            }
        }

        return $count;
    }
}
