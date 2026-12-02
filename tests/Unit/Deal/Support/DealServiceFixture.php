<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Deal\Application\Service\DealCustomFieldService;
use App\Module\Deal\Application\Service\DealService;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Service\DealCurrencyConverterInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Tests\Unit\Currency\Support\InMemoryCurrencyRepository;
use Cycle\Database\DatabaseInterface;

use function array_merge;

trait DealServiceFixture
{
    private InMemoryDealRepository $deals;
    private InMemoryDealPipelineRepository $pipelines;
    private InMemoryDealStageRepository $stages;
    private InMemoryDealTypeRepository $types;
    private InMemoryDealTagLinkRepository $tagLinks;
    private InMemoryDealTagRepository $tags;
    private InMemoryDealCustomFieldRepository $customFieldDefinitions;
    private InMemoryDealCustomFieldValueRepository $customFieldValues;
    private DealCustomFieldService $customFields;
    private RecordingAuditService $audit;
    private RecordingEventDispatcher $events;
    private DealService $dealService;
    private DealPipeline $pipeline;
    private DealStage $openStage;
    private DealStage $wonStage;

    protected function setUpDealService(): void
    {
        $this->deals = new InMemoryDealRepository();
        $this->pipelines = new InMemoryDealPipelineRepository();
        $this->stages = new InMemoryDealStageRepository();
        $this->types = new InMemoryDealTypeRepository();
        $this->tagLinks = new InMemoryDealTagLinkRepository();
        $this->tags = new InMemoryDealTagRepository($this->tagLinks);
        $this->customFieldDefinitions = new InMemoryDealCustomFieldRepository();
        $this->customFieldValues = new InMemoryDealCustomFieldValueRepository();
        $this->audit = new RecordingAuditService();
        $this->events = new RecordingEventDispatcher();

        $database = $this->createMock(DatabaseInterface::class);
        $database->method('transaction')->willReturnCallback(
            static fn (callable $callback): mixed => $callback(),
        );

        $converter = $this->createMock(DealCurrencyConverterInterface::class);
        $converter->method('getDefaultCurrency')->willReturn('RUB');

        $userRepository = $this->createMock(UserRepositoryInterface::class);
        $counterpartyRepository = $this->createMock(CounterpartyRepositoryInterface::class);
        $projectRepository = $this->createMock(ProjectRepositoryInterface::class);
        $contractRepository = $this->createMock(ContractRepositoryInterface::class);

        $this->customFields = new DealCustomFieldService(
            $this->customFieldDefinitions,
            $this->customFieldValues,
            $userRepository,
            $counterpartyRepository,
            $projectRepository,
            $contractRepository,
            $this->createMock(LegalEntityRepositoryInterface::class),
            $this->audit,
            $database,
        );

        $this->pipeline = new DealPipeline('Продажи', true, 0);
        $this->pipelines->save($this->pipeline);

        $this->openStage = new DealStage(
            (int) $this->pipeline->getId(),
            'Новая',
            0,
            DealStage::DEFAULT_COLOR,
            DealStageGroup::Open,
        );
        $this->stages->save($this->openStage);

        $this->wonStage = new DealStage(
            (int) $this->pipeline->getId(),
            'Успех',
            1,
            '#00AA00',
            DealStageGroup::Won,
        );
        $this->stages->save($this->wonStage);

        $this->dealService = new DealService(
            $this->deals,
            $this->stages,
            $this->pipelines,
            $this->types,
            $this->tags,
            $this->tagLinks,
            new InMemoryCurrencyRepository(new Currency('RUB', 'Российский рубль', '₽')),
            $userRepository,
            $counterpartyRepository,
            $projectRepository,
            $contractRepository,
            $this->audit,
            $this->events,
            $converter,
            $this->customFields,
            $database,
        );
    }

    /**
     * @param array<string, mixed> $extra
     */
    protected function createDeal(string $title, int $stageId, array $extra = []): Deal
    {
        return $this->dealService->create(array_merge([
            'title' => $title,
            'pipelineId' => (int) $this->pipeline->getId(),
            'stageId' => $stageId,
        ], $extra));
    }
}
