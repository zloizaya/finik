<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Deal\Application\Service\DealBulkService;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Tests\Unit\Deal\Support\DealServiceFixture;
use Codeception\Test\Unit;

use function range;

final class DealBulkServiceTest extends Unit
{
    use DealServiceFixture;

    private DealBulkService $bulkService;
    private DealStage $secondStage;

    protected function _before(): void
    {
        $this->setUpDealService();

        $this->bulkService = new DealBulkService($this->dealService, $this->tags, $this->audit);

        $this->secondStage = new DealStage(
            (int) $this->pipeline->getId(),
            'Переговоры',
            2,
            '#FFAA00',
            DealStageGroup::Open,
        );
        $this->stages->save($this->secondStage);
    }

    public function testMoveStageUsesFromStageGuardAndPartialResult(): void
    {
        $first = $this->createDeal('Первая', (int) $this->openStage->getId());
        $second = $this->createDeal('Вторая', (int) $this->secondStage->getId());
        $third = $this->createDeal('Третья', (int) $this->openStage->getId());

        $result = $this->bulkService->execute('move_stage', [
            (int) $first->getId(),
            (int) $second->getId(),
            999,
        ], [
            'stageId' => (int) $this->secondStage->getId(),
            'fromStageId' => (int) $this->openStage->getId(),
        ]);

        $this->assertSame(1, $result['applied']);
        $this->assertSame(2, $result['skipped']);
        $this->assertSame([], $result['errors']);
        $this->assertCount(1, $result['updated']);
        $this->assertSame((int) $this->secondStage->getId(), $first->getStageId());
        $this->assertSame((int) $this->secondStage->getId(), $second->getStageId());
        $this->assertSame((int) $this->openStage->getId(), $third->getStageId());
        $this->assertTrue($this->hasBulkAudit());
    }

    public function testErrorsAreCollectedPerDeal(): void
    {
        $first = $this->createDeal('Первая', (int) $this->openStage->getId());
        $second = $this->createDeal('Вторая', (int) $this->openStage->getId());

        $otherPipeline = new DealPipeline('Партнёры', false, 10);
        $this->pipelines->save($otherPipeline);
        $foreignStage = new DealStage(
            (int) $otherPipeline->getId(),
            'Новая',
            0,
            DealStage::DEFAULT_COLOR,
            DealStageGroup::Open,
        );
        $this->stages->save($foreignStage);

        $result = $this->bulkService->execute('move_stage', [
            (int) $first->getId(),
            (int) $second->getId(),
        ], [
            'stageId' => (int) $foreignStage->getId(),
        ]);

        $this->assertSame(0, $result['applied']);
        $this->assertSame(0, $result['skipped']);
        $this->assertCount(2, $result['errors']);
    }

    public function testUnknownActionAndTooManyIdsAreRejected(): void
    {
        try {
            $this->bulkService->execute('archive', [1]);
            $this->fail('Expected unknown action rejection.');
        } catch (DealValidationException) {
        }

        $this->expectException(DealValidationException::class);
        $this->bulkService->execute('delete', range(1, 201));
    }

    public function testBulkDeleteAndRestore(): void
    {
        $deal = $this->createDeal('Первая', (int) $this->openStage->getId());
        $id = (int) $deal->getId();

        $deleted = $this->bulkService->execute('delete', [$id]);
        $this->assertSame(1, $deleted['applied']);
        $this->assertTrue($deal->isDeleted());

        $restored = $this->bulkService->execute('restore', [$id]);
        $this->assertSame(1, $restored['applied']);
        $this->assertFalse($deal->isDeleted());
    }

    private function hasBulkAudit(): bool
    {
        foreach ($this->audit->logs as $log) {
            if ($log['entityType'] === 'deal'
                && $log['entityId'] === 'bulk'
                && ($log['changes']['action'] ?? null) === 'deal.bulk'
            ) {
                return true;
            }
        }

        return false;
    }
}
