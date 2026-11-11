<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Deal\Application\Service\DealTagService;
use App\Module\Deal\Application\Service\DealTypeService;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Exception\DealConflictException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Tests\Unit\Deal\Support\InMemoryDealRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTagLinkRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTagRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTypeRepository;
use App\Tests\Unit\Deal\Support\RecordingAuditService;
use Codeception\Test\Unit;
use Cycle\Database\DatabaseInterface;

final class DealDictionaryServiceTest extends Unit
{
    private InMemoryDealTypeRepository $types;
    private InMemoryDealTagLinkRepository $tagLinks;
    private InMemoryDealTagRepository $tags;
    private InMemoryDealRepository $deals;
    private RecordingAuditService $audit;
    private DealTypeService $typeService;
    private DealTagService $tagService;

    protected function _before(): void
    {
        $this->types = new InMemoryDealTypeRepository();
        $this->tagLinks = new InMemoryDealTagLinkRepository();
        $this->tags = new InMemoryDealTagRepository($this->tagLinks);
        $this->deals = new InMemoryDealRepository($this->tagLinks);
        $this->audit = new RecordingAuditService();

        $database = $this->createMock(DatabaseInterface::class);
        $database->method('transaction')->willReturnCallback(
            static fn (callable $callback): mixed => $callback(),
        );

        $this->typeService = new DealTypeService($this->types, $this->deals, $this->audit);
        $this->tagService = new DealTagService($this->tags, $this->deals, $this->audit, $database);
    }

    public function testTypeCannotBeDeletedWhenUsed(): void
    {
        $type = $this->typeService->create(['name' => 'Входящая']);
        $this->deals->save($this->deal(1, $type));

        $this->expectException(DealConflictException::class);
        $this->typeService->delete((int) $type->getId());
    }

    public function testTypeRejectsDuplicateNameAndInvalidColor(): void
    {
        $this->typeService->create(['name' => 'Входящая']);

        try {
            $this->typeService->create(['name' => 'Входящая']);
            $this->fail('Expected duplicate type name rejection.');
        } catch (DealConflictException) {
        }

        $this->expectException(DealValidationException::class);
        $this->typeService->create(['name' => 'Исходящая', 'color' => '#12345']);
    }

    public function testTagCannotBeDeletedWhenUsed(): void
    {
        $tag = $this->tagService->create(['name' => 'VIP']);
        $this->tagLinks->replaceForDeal(1, [(int) $tag->getId()]);

        $this->expectException(DealConflictException::class);
        $this->tagService->delete((int) $tag->getId());
    }

    public function testTagReorderRequiresFullListAndChangesOrder(): void
    {
        $first = $this->tagService->create(['name' => 'VIP']);
        $second = $this->tagService->create(['name' => 'Повторный']);

        try {
            $this->tagService->reorder([(int) $first->getId()]);
            $this->fail('Expected incomplete reorder rejection.');
        } catch (DealValidationException) {
        }

        $reordered = $this->tagService->reorder([(int) $second->getId(), (int) $first->getId()]);
        $this->assertSame((int) $second->getId(), (int) $reordered[0]->getId());
        $this->assertSame(0, $reordered[0]->getSortOrder());
    }

    public function testTagSyncValidatesTagsAndDeal(): void
    {
        $tag = $this->tagService->create(['name' => 'VIP']);
        $this->deals->save($this->dealWithStage(1, 1));

        $this->tagService->syncTags(1, [(int) $tag->getId()]);
        $this->assertSame([(int) $tag->getId()], $this->tagLinks->findTagIdsByDeal(1));

        $this->expectException(DealValidationException::class);
        $this->tagService->syncTags(1, [999]);
    }

    private function deal(int $id, DealType $type): Deal
    {
        $deal = $this->dealWithStage(1, 1);
        $deal->changeType((int) $type->getId());

        $property = new \ReflectionProperty(Deal::class, 'id');
        $property->setValue($deal, $id);

        return $deal;
    }

    private function dealWithStage(int $pipelineId, int $stageId): Deal
    {
        return new Deal('Сделка', $pipelineId, $stageId);
    }
}
