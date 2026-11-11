<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Currency\Domain\Entity\Currency;
use App\Module\Deal\Application\Service\DealImportService;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Import\Infrastructure\Parser\CsvParser;
use App\Tests\Unit\Currency\Support\InMemoryCurrencyRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealPipelineRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealStageRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTagLinkRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTagRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTypeRepository;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

use function array_fill;
use function implode;
use function strtolower;

final class DealImportServiceTest extends Unit
{
    private DealImportService $service;

    private InMemoryDealPipelineRepository $pipelines;

    private InMemoryDealStageRepository $stages;

    private InMemoryDealTypeRepository $types;

    private InMemoryDealTagRepository $tags;

    private DealServiceInterface $dealService;

    private DealPipeline $pipeline;

    private DealStage $stage;

    private DealType $type;

    private DealTag $tag;

    private DealTag $importantTag;

    protected function _before(): void
    {
        $this->pipelines = new InMemoryDealPipelineRepository();
        $this->stages = new InMemoryDealStageRepository();
        $this->types = new InMemoryDealTypeRepository();
        $this->tags = new InMemoryDealTagRepository(new InMemoryDealTagLinkRepository());

        $this->pipeline = new DealPipeline('Продажи', true, 0);
        $this->pipelines->save($this->pipeline);

        $this->stage = new DealStage((int) $this->pipeline->getId(), 'Новая', 0);
        $this->stages->save($this->stage);

        $this->type = new DealType('Новый клиент');
        $this->types->save($this->type);

        $this->tag = new DealTag('VIP');
        $this->tags->save($this->tag);

        $this->importantTag = new DealTag('Важный');
        $this->tags->save($this->importantTag);

        $counterparty = new Counterparty(name: 'ООО Ромашка');
        $this->setId($counterparty, 5);

        $user = new User('manager@example.com', 'hash');
        $this->setId($user, 6);
        $user->changeProfile('Иван', 'Петров', null, null);

        $counterparties = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterparties->method('findByName')->willReturn($counterparty);

        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findByEmail')->willReturn($user);
        $users->method('findAll')->willReturn([$user]);

        $this->dealService = $this->createMock(DealServiceInterface::class);

        $this->service = new DealImportService(
            new CsvParser(),
            $this->dealService,
            $this->pipelines,
            $this->stages,
            $this->types,
            $this->tags,
            new InMemoryCurrencyRepository(new Currency('RUB', 'Российский рубль', '₽')),
            $counterparties,
            $users,
        );
    }

    public function testImportsCsvWithBomAndResolvesDictionaries(): void
    {
        $csv = "\xEF\xBB\xBF"
            . "title;pipeline;stage;amountKopecks;currency;type;responsibleEmail;counterpartyName;tags;dueDate\n"
            . "Новая сделка;Продажи;Новая;150000;RUB;Новый клиент;manager@example.com;ООО Ромашка;VIP,Важный;2026-12-31";

        $created = new Deal(title: 'Новая сделка', pipelineId: 1, stageId: 1);
        $this->setId($created, 10);

        $this->dealService->expects($this->once())
            ->method('create')
            ->with($this->callback(function (array $data): bool {
                $this->assertSame('Новая сделка', $data['title']);
                $this->assertSame((int) $this->pipeline->getId(), $data['pipelineId']);
                $this->assertSame((int) $this->stage->getId(), $data['stageId']);
                $this->assertSame(150000, $data['amount']);
                $this->assertSame('RUB', $data['currency']);
                $this->assertSame((int) $this->type->getId(), $data['typeId']);
                $this->assertSame(6, $data['responsibleId']);
                $this->assertSame(5, $data['counterpartyId']);
                $this->assertSame([(int) $this->tag->getId(), (int) $this->importantTag->getId()], $data['tags']);
                $this->assertInstanceOf(DateTimeImmutable::class, $data['dueDate']);

                return true;
            }))
            ->willReturn($created);

        $result = $this->service->import($csv);

        $this->assertSame(1, $result->imported);
        $this->assertSame([], $result->errors);
        $this->assertSame(['imported' => 1, 'skipped' => 0, 'errors' => []], $result->toArray());
    }

    public function testImportsExportedColumnsByName(): void
    {
        $csv = "title;pipeline;stage;amountKopecks;currency;type;responsible;counterparty;tags;dueDate\n"
            . 'Экспортная сделка;Продажи;Новая;5000;RUB;Новый клиент;Иван Петров;ООО Ромашка;VIP;2027-01-15';

        $created = new Deal(title: 'Экспортная сделка', pipelineId: 1, stageId: 1);

        $this->dealService->expects($this->once())
            ->method('create')
            ->with($this->callback(function (array $data): bool {
                $this->assertSame(6, $data['responsibleId']);
                $this->assertSame(5, $data['counterpartyId']);
                $this->assertSame([(int) $this->tag->getId()], $data['tags']);

                return true;
            }))
            ->willReturn($created);

        $result = $this->service->import($csv);

        $this->assertSame(1, $result->imported);
        $this->assertSame([], $result->errors);
    }

    public function testDryRunValidatesButDoesNotWrite(): void
    {
        $csv = "title;pipeline;stage\nСделка;Продажи;Новая";

        $this->dealService->expects($this->never())->method('create');

        $result = $this->service->import($csv, dryRun: true);

        $this->assertSame(1, $result->imported);
        $this->assertSame([], $result->errors);
    }

    public function testUnknownPipelineIsRowErrorNotGlobalFailure(): void
    {
        $csv = "title;pipeline;stage\nСделка;Несуществующая;Новая";

        $this->dealService->expects($this->never())->method('create');

        $result = $this->service->import($csv);

        $this->assertSame(0, $result->imported);
        $this->assertCount(1, $result->errors);
        $this->assertStringContainsString('pipeline', $result->errors[0]);
    }

    public function testUnknownStageIsRowError(): void
    {
        $csv = "title;pipeline;stage\nСделка;Продажи;Несуществующая";

        $result = $this->service->import($csv);

        $this->assertSame(0, $result->imported);
        $this->assertCount(1, $result->errors);
        $this->assertStringContainsString('stage', $result->errors[0]);
    }

    public function testMissingRequiredColumnRejectsWholeFile(): void
    {
        $this->expectException(DealValidationException::class);

        $this->service->import("title;pipeline\nСделка;Продажи");
    }

    public function testTooManyRowsRejectsWholeFile(): void
    {
        $rows = array_fill(0, 1001, 'Сделка;Продажи;Новая');
        $csv = "title;pipeline;stage\n" . implode("\n", $rows);

        $this->expectException(DealValidationException::class);

        $this->service->import($csv);
    }

    public function testNegativeAmountIsRowError(): void
    {
        $csv = "title;pipeline;stage;amountKopecks\nСделка;Продажи;Новая;-5";

        $result = $this->service->import($csv);

        $this->assertSame(0, $result->imported);
        $this->assertCount(1, $result->errors);
        $this->assertStringContainsString('negative', strtolower($result->errors[0]));
    }

    public function testCommaDelimitedFileIsSupported(): void
    {
        $csv = "title,pipeline,stage,tags\nСделка,Продажи,Новая,\"VIP,Важный\"";

        // В справочнике есть оба тега, поэтому строка импортируется; проверяем,
        // что CSV с запятой разобран как один файл, а не как разные колонки.
        $result = $this->service->import($csv);

        $this->assertSame(1, $result->imported);
        $this->assertSame([], $result->errors);
    }

    private function setId(object $entity, int $id): void
    {
        $reflection = new ReflectionProperty($entity, 'id');
        $reflection->setValue($entity, $id);
    }
}
