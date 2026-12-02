<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Exception\DealNotFoundException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Shared\Event\AutomationEvent;
use App\Shared\Event\DealEvent;
use App\Tests\Unit\Deal\Support\DealServiceFixture;
use Codeception\Test\Unit;

final class DealServiceTest extends Unit
{
    use DealServiceFixture;

    protected function _before(): void
    {
        $this->setUpDealService();
    }

    public function testCreateDerivesWonStatusAndClosedAt(): void
    {
        $deal = $this->createDeal('Крупная сделка', (int) $this->wonStage->getId());

        $this->assertSame(DealStatus::Won, $deal->getStatus());
        $this->assertNotNull($deal->getClosedAt());
        $this->assertSame(['deal.created', 'deal.won'], $this->events->names());
    }

    public function testMoveToStageWonAndBackReopensDeal(): void
    {
        $deal = $this->createDeal('Сделка', (int) $this->openStage->getId());
        $this->assertNull($deal->getClosedAt());

        $this->events->events = [];
        $won = $this->dealService->moveToStage((int) $deal->getId(), (int) $this->wonStage->getId());

        $this->assertSame(DealStatus::Won, $won->getStatus());
        $this->assertNotNull($won->getClosedAt());
        $this->assertSame(
            [DealEvent::STAGE_CHANGED, DealEvent::WON, DealEvent::UPDATED],
            $this->events->names(),
        );

        $this->events->events = [];
        $reopened = $this->dealService->moveToStage((int) $deal->getId(), (int) $this->openStage->getId());

        $this->assertSame(DealStatus::Open, $reopened->getStatus());
        $this->assertNull($reopened->getClosedAt());
        $this->assertSame(
            [DealEvent::STAGE_CHANGED, DealEvent::REOPENED, DealEvent::UPDATED],
            $this->events->names(),
        );

        $stageEvent = $this->events->businessEvents()[0];
        $this->assertSame('manual', $stageEvent->getString('reason'));
    }

    public function testMoveToStageRejectsStageFromAnotherPipeline(): void
    {
        $deal = $this->createDeal('Сделка', (int) $this->openStage->getId());

        $otherPipeline = new DealPipeline('Партнёры', false, 10);
        $this->pipelines->save($otherPipeline);
        $otherStage = new DealStage(
            (int) $otherPipeline->getId(),
            'Новая',
            0,
            DealStage::DEFAULT_COLOR,
            DealStageGroup::Open,
        );
        $this->stages->save($otherStage);

        $this->expectException(DealValidationException::class);

        $this->dealService->moveToStage((int) $deal->getId(), (int) $otherStage->getId());
    }

    public function testUpdateStageRecalculatesStatus(): void
    {
        $deal = $this->createDeal('Сделка', (int) $this->openStage->getId());
        $this->events->events = [];

        $updated = $this->dealService->update((int) $deal->getId(), [
            'stageId' => (int) $this->wonStage->getId(),
            'title' => 'Обновлённая сделка',
        ]);

        $this->assertSame(DealStatus::Won, $updated->getStatus());
        $this->assertNotNull($updated->getClosedAt());
        $this->assertSame('Обновлённая сделка', $updated->getTitle());
        $this->assertContains(DealEvent::STAGE_CHANGED, $this->events->names());
        $this->assertContains(DealEvent::WON, $this->events->names());
    }

    public function testUpdateWithoutStageChangeEmitsOnlyUpdatedEvent(): void
    {
        $deal = $this->createDeal('Сделка', (int) $this->openStage->getId());
        $this->events->events = [];

        $this->dealService->update((int) $deal->getId(), ['amount' => 150_00]);

        $this->assertSame([DealEvent::UPDATED], $this->events->names());
    }

    public function testMoveToPipelineSelectsFirstStageOfTargetPipeline(): void
    {
        $deal = $this->createDeal('Сделка', (int) $this->wonStage->getId());

        $otherPipeline = new DealPipeline('Партнёры', false, 10);
        $this->pipelines->save($otherPipeline);
        $firstStage = new DealStage(
            (int) $otherPipeline->getId(),
            'Новая',
            0,
            DealStage::DEFAULT_COLOR,
            DealStageGroup::Open,
        );
        $this->stages->save($firstStage);

        $moved = $this->dealService->moveToPipeline((int) $deal->getId(), (int) $otherPipeline->getId());

        $this->assertSame((int) $otherPipeline->getId(), $moved->getPipelineId());
        $this->assertSame((int) $firstStage->getId(), $moved->getStageId());
        $this->assertSame(DealStatus::Open, $moved->getStatus());
        $this->assertNull($moved->getClosedAt());
    }

    public function testDeleteAndRestore(): void
    {
        $deal = $this->createDeal('Сделка', (int) $this->openStage->getId());

        $this->dealService->delete((int) $deal->getId());

        $this->expectException(DealNotFoundException::class);
        $this->dealService->findById((int) $deal->getId());
    }

    public function testRestoreReturnsDeal(): void
    {
        $deal = $this->createDeal('Сделка', (int) $this->openStage->getId());
        $this->dealService->delete((int) $deal->getId());

        $restored = $this->dealService->restore((int) $deal->getId());

        $this->assertFalse($restored->isDeleted());
        $this->assertSame(DealStatus::Open, $restored->getStatus());
    }

    public function testDuplicateExternalIdIsRejected(): void
    {
        $this->createDeal('Сделка', (int) $this->openStage->getId(), ['externalId' => '1C-1']);

        $this->expectException(DealValidationException::class);
        $this->createDeal('Другая', (int) $this->openStage->getId(), ['externalId' => '1C-1']);
    }

    public function testSetCustomFieldPublishesFieldChangedWithBeforeAndAfter(): void
    {
        $this->customFields->create([
            'code' => 'source',
            'name' => 'Источник',
            'type' => 'text',
        ]);

        $deal = $this->createDeal('Сделка', (int) $this->openStage->getId(), [
            'customFields' => ['source' => 'call'],
        ]);
        $this->events->events = [];

        $this->dealService->setCustomField((int) $deal->getId(), 'source', 'web');

        $automationEvents = array_values(array_filter(
            $this->events->events,
            static fn(object $event): bool => $event instanceof AutomationEvent,
        ));
        $this->assertCount(1, $automationEvents);
        $this->assertSame('deal.field_changed', $automationEvents[0]->getEvent());
        $this->assertSame('call', $automationEvents[0]->getBefore()['custom.source'] ?? null);
        $this->assertSame('web', $automationEvents[0]->getAfter()['custom.source'] ?? null);

        // Повторная запись того же значения не публикует событие.
        $this->events->events = [];
        $this->dealService->setCustomField((int) $deal->getId(), 'source', 'web');
        $this->assertSame([], array_filter(
            $this->events->events,
            static fn(object $event): bool => $event instanceof AutomationEvent,
        ));
    }
}
