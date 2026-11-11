<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Deal\Application\Service\DealStageService;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Exception\DealConflictException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Shared\Event\DealEvent;
use App\Tests\Unit\Deal\Support\InMemoryDealPipelineRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealStageRepository;
use App\Tests\Unit\Deal\Support\RecordingAuditService;
use App\Tests\Unit\Deal\Support\RecordingEventDispatcher;
use Codeception\Test\Unit;
use Cycle\Database\DatabaseInterface;

final class DealStageServiceTest extends Unit
{
    private InMemoryDealPipelineRepository $pipelines;
    private InMemoryDealStageRepository $stages;
    private InMemoryDealRepository $deals;
    private RecordingAuditService $audit;
    private RecordingEventDispatcher $events;
    private DealStageService $service;
    private DealPipeline $pipeline;

    protected function _before(): void
    {
        $this->pipelines = new InMemoryDealPipelineRepository();
        $this->stages = new InMemoryDealStageRepository();
        $this->deals = new InMemoryDealRepository();
        $this->audit = new RecordingAuditService();
        $this->events = new RecordingEventDispatcher();

        $database = $this->createMock(DatabaseInterface::class);
        $database->method('transaction')->willReturnCallback(
            static fn (callable $callback): mixed => $callback(),
        );

        $this->service = new DealStageService(
            $this->stages,
            $this->pipelines,
            $this->deals,
            $this->audit,
            $this->events,
            $database,
        );

        $this->pipeline = new DealPipeline('Продажи', true, 0);
        $this->pipelines->save($this->pipeline);
    }

    public function testCannotDeleteLastStage(): void
    {
        $stage = $this->stage('Новая', 0, DealStageGroup::Open);

        $this->expectException(DealConflictException::class);
        $this->service->delete((int) $stage->getId());
    }

    public function testCannotDeleteStageUsedByDeals(): void
    {
        $stage = $this->stage('Новая', 0, DealStageGroup::Open);
        $this->stage('Успех', 1, DealStageGroup::Won);
        $this->deals->save(new Deal(
            'Сделка',
            (int) $this->pipeline->getId(),
            (int) $stage->getId(),
        ));

        $this->expectException(DealConflictException::class);
        $this->service->delete((int) $stage->getId());
    }

    public function testGroupChangeRecalculatesDealsTransactionally(): void
    {
        $stage = $this->stage('Новая', 0, DealStageGroup::Open);
        $this->stage('Успех', 1, DealStageGroup::Won);
        $deal = new Deal(
            'Сделка',
            (int) $this->pipeline->getId(),
            (int) $stage->getId(),
        );
        $this->deals->save($deal);

        $this->service->update((int) $stage->getId(), ['group' => DealStageGroup::Won]);

        $this->assertSame(DealStatus::Won, $deal->getStatus());
        $this->assertNotNull($deal->getClosedAt());
        $this->assertContains(DealEvent::WON, $this->events->names());
        $this->assertTrue($this->hasDealAudit('deal.stage_group_changed'));

        $this->events->events = [];
        $this->service->update((int) $stage->getId(), ['group' => DealStageGroup::Open]);

        $this->assertSame(DealStatus::Open, $deal->getStatus());
        $this->assertNull($deal->getClosedAt());
        $this->assertContains(DealEvent::REOPENED, $this->events->names());
    }

    public function testColorMustBeHex(): void
    {
        $this->expectException(DealValidationException::class);

        $this->service->create([
            'pipelineId' => (int) $this->pipeline->getId(),
            'name' => 'Новая',
            'color' => 'red',
        ]);
    }

    public function testReorderRequiresEveryStageExactlyOnce(): void
    {
        $first = $this->stage('Новая', 0, DealStageGroup::Open);
        $this->stage('Успех', 1, DealStageGroup::Won);

        $this->expectException(DealValidationException::class);
        $this->service->reorder((int) $this->pipeline->getId(), [(int) $first->getId()]);
    }

    public function testReorderChangesSortOrder(): void
    {
        $first = $this->stage('Новая', 0, DealStageGroup::Open);
        $second = $this->stage('Успех', 1, DealStageGroup::Won);

        $reordered = $this->service->reorder(
            (int) $this->pipeline->getId(),
            [(int) $second->getId(), (int) $first->getId()],
        );

        $this->assertSame((int) $second->getId(), (int) $reordered[0]->getId());
        $this->assertSame(0, $reordered[0]->getSortOrder());
        $this->assertSame(1, $reordered[1]->getSortOrder());
    }

    private function stage(string $name, int $sortOrder, DealStageGroup $group): DealStage
    {
        $stage = new DealStage(
            (int) $this->pipeline->getId(),
            $name,
            $sortOrder,
            DealStage::DEFAULT_COLOR,
            $group,
        );
        $this->stages->save($stage);

        return $stage;
    }

    private function hasDealAudit(string $event): bool
    {
        foreach ($this->audit->logs as $log) {
            if ($log['entityType'] === 'deal' && ($log['changes']['event'] ?? null) === $event) {
                return true;
            }
        }

        return false;
    }
}
