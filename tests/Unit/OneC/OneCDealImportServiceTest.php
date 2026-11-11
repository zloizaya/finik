<?php

declare(strict_types=1);

namespace App\Tests\Unit\OneC;

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Service\DealPipelineServiceInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Deal\Domain\Service\DealStageServiceInterface;
use App\Module\Deal\Domain\Service\DealTagServiceInterface;
use App\Module\Deal\Domain\Service\DealTypeServiceInterface;
use App\Module\Job\OneC\Application\Service\OneCDealImportService;
use App\Module\Job\OneC\Infrastructure\Xml\DealCommerceMlParser;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Tests\Unit\Currency\Support\InMemoryCurrencyRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealPipelineRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealStageRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTagLinkRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTagRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTypeRepository;
use Codeception\Test\Unit;
use ReflectionProperty;

use function str_replace;

final class OneCDealImportServiceTest extends Unit
{
    private OneCDealImportService $service;

    private DealRepositoryInterface $deals;

    private DealServiceInterface $dealService;

    private DealStageServiceInterface $stageService;

    private DealPipeline $pipeline;

    private DealStage $stage;

    private DealType $type;

    private DealTag $tag;

    protected function _before(): void
    {
        $pipelines = new InMemoryDealPipelineRepository();
        $stages = new InMemoryDealStageRepository();
        $types = new InMemoryDealTypeRepository();
        $tags = new InMemoryDealTagRepository(new InMemoryDealTagLinkRepository());

        $this->pipeline = new DealPipeline('Продажи', true, 0);
        $pipelines->save($this->pipeline);

        $this->stage = new DealStage((int) $this->pipeline->getId(), 'Новая', 0);
        $stages->save($this->stage);

        $this->type = new DealType('Новый клиент');
        $types->save($this->type);

        $this->tag = new DealTag('VIP');
        $tags->save($this->tag);

        $this->deals = $this->createMock(DealRepositoryInterface::class);
        $this->dealService = $this->createMock(DealServiceInterface::class);
        $this->stageService = $this->createMock(DealStageServiceInterface::class);

        $this->service = new OneCDealImportService(
            new DealCommerceMlParser(),
            $this->dealService,
            $this->deals,
            $pipelines,
            $stages,
            $types,
            $tags,
            new InMemoryCurrencyRepository(new Currency('RUB', 'Российский рубль', '₽')),
            $this->createMock(CounterpartyRepositoryInterface::class),
            $this->createMock(UserRepositoryInterface::class),
            $this->createMock(ContractRepositoryInterface::class),
            $this->createMock(ProjectRepositoryInterface::class),
            $this->createMock(DealPipelineServiceInterface::class),
            $this->stageService,
            $this->createMock(DealTypeServiceInterface::class),
            $this->createMock(DealTagServiceInterface::class),
            $this->createMock(CurrencyServiceInterface::class),
        );
    }

    public function testCreatesDealWithExternalId(): void
    {
        $this->deals->method('findByExternalId')->willReturn(null);

        $created = new Deal(title: 'Новая', pipelineId: 1, stageId: 1);
        $this->setId($created, 10);

        $this->dealService->expects($this->once())
            ->method('create')
            ->with($this->callback(function (array $data): bool {
                $this->assertSame('1c-deal-1', $data['externalId']);
                $this->assertSame('Новая', $data['title']);
                $this->assertSame((int) $this->pipeline->getId(), $data['pipelineId']);
                $this->assertSame((int) $this->stage->getId(), $data['stageId']);
                $this->assertSame(150000, $data['amount']);
                $this->assertSame('RUB', $data['currency']);
                $this->assertSame((int) $this->type->getId(), $data['typeId']);
                $this->assertSame([(int) $this->tag->getId()], $data['tags']);

                return true;
            }))
            ->willReturn($created);

        $result = $this->service->import($this->dealXml());

        $this->assertSame(1, $result->imported);
        $this->assertSame(0, $result->updated);
        $this->assertSame([], $result->errors);
    }

    public function testUpdatesExistingDealByExternalId(): void
    {
        $existing = new Deal(title: 'Старая', pipelineId: 1, stageId: 1);
        $this->setId($existing, 5);

        $this->deals->method('findByExternalId')->willReturn($existing);
        $this->dealService->expects($this->once())
            ->method('update')
            ->with(5, $this->callback(function (array $data): bool {
                $this->assertSame('1c-deal-1', $data['externalId']);
                $this->assertSame('Новая', $data['title']);

                return true;
            }))
            ->willReturn($existing);

        $result = $this->service->import($this->dealXml());

        $this->assertSame(0, $result->imported);
        $this->assertSame(1, $result->updated);
        $this->assertSame([], $result->errors);
    }

    public function testUpdatesLocalDealFromSyntheticFinikExternalId(): void
    {
        $existing = new Deal(title: 'Старая', pipelineId: 1, stageId: 1);
        $this->setId($existing, 42);

        $this->deals->method('findByExternalId')->willReturn(null);
        $this->deals->method('findWithDeleted')->with(42)->willReturn($existing);
        $this->dealService->expects($this->once())
            ->method('update')
            ->with(42, $this->callback(static fn(array $data): bool => $data['externalId'] === 'finik-42'))
            ->willReturn($existing);

        $xml = str_replace('<Ид>1c-deal-1</Ид>', '<Ид>finik-42</Ид>', $this->dealXml());

        $result = $this->service->import($xml);

        $this->assertSame(1, $result->updated);
        $this->assertSame([], $result->errors);
    }

    public function testDryRunDoesNotWriteButCountsWhatWouldHappen(): void
    {
        $this->deals->method('findByExternalId')->willReturn(null);
        $this->dealService->expects($this->never())->method('create');
        $this->dealService->expects($this->never())->method('update');

        $result = $this->service->import($this->dealXml(), dryRun: true);

        $this->assertSame(1, $result->imported);
        $this->assertSame([], $result->errors);
    }

    public function testUnknownStageIsRowErrorByDefault(): void
    {
        $xml = str_replace('<Стадия>Новая</Стадия>', '<Стадия>Несуществующая</Стадия>', $this->dealXml());

        $this->dealService->expects($this->never())->method('create');

        $result = $this->service->import($xml);

        $this->assertSame(0, $result->imported);
        $this->assertCount(1, $result->errors);
        $this->assertStringContainsString('stage', $result->errors[0]);
    }

    public function testCreateMissingDictionariesCreatesStage(): void
    {
        $newStage = new DealStage((int) $this->pipeline->getId(), 'Новый этап', 1);
        $this->setId($newStage, 99);

        $this->stageService->expects($this->once())
            ->method('create')
            ->with($this->callback(static fn(array $data): bool => $data['name'] === 'Новый этап'
                && $data['pipelineId'] === 1))
            ->willReturn($newStage);

        $this->deals->method('findByExternalId')->willReturn(null);

        $created = new Deal(title: 'Новая', pipelineId: 1, stageId: 99);
        $this->setId($created, 11);

        $this->dealService->expects($this->once())
            ->method('create')
            ->with($this->callback(static fn(array $data): bool => $data['stageId'] === 99))
            ->willReturn($created);

        $xml = str_replace('<Стадия>Новая</Стадия>', '<Стадия>Новый этап</Стадия>', $this->dealXml());

        $result = $this->service->import($xml, createMissingDictionaries: true);

        $this->assertSame(1, $result->imported);
        $this->assertSame([], $result->errors);
    }

    public function testDryRunWithCreateMissingDictionariesDoesNotCreateStage(): void
    {
        $this->stageService->expects($this->never())->method('create');
        $this->dealService->expects($this->never())->method('create');

        $xml = str_replace('<Стадия>Новая</Стадия>', '<Стадия>Новый этап</Стадия>', $this->dealXml());

        $result = $this->service->import($xml, dryRun: true, createMissingDictionaries: true);

        $this->assertSame(1, $result->imported);
        $this->assertSame([], $result->errors);
    }

    public function testMissingExternalIdIsRowError(): void
    {
        $xml = '<CommerceML><Сделки><Сделка><Наименование>Без id</Наименование></Сделка></Сделки></CommerceML>';

        $result = $this->service->import($xml);

        $this->assertSame(0, $result->imported);
        $this->assertCount(1, $result->errors);
        $this->assertStringContainsString('external id', $result->errors[0]);
    }

    private function dealXml(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <CommerceML version="3.10">
              <Сделки>
                <Сделка>
                  <Ид>1c-deal-1</Ид>
                  <Номер>1</Номер>
                  <Дата>2026-11-01</Дата>
                  <Наименование>Новая</Наименование>
                  <Сумма>150000</Сумма>
                  <Валюта>RUB</Валюта>
                  <Стадия>Новая</Стадия>
                  <Статус>open</Статус>
                  <Тип>Новый клиент</Тип>
                  <Теги><Тег>VIP</Тег></Теги>
                </Сделка>
              </Сделки>
            </CommerceML>
            XML;
    }

    private function setId(object $entity, int $id): void
    {
        $reflection = new ReflectionProperty($entity, 'id');
        $reflection->setValue($entity, $id);
    }
}
