<?php

declare(strict_types=1);

namespace App\Tests\Unit\OneC;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Job\OneC\Application\Service\OneCDealExportService;
use App\Module\Job\OneC\Domain\Exception\OneCInvalidDocumentException;
use App\Module\Job\OneC\Infrastructure\Format\DealCommerceMlFormatter;
use App\Module\Project\Domain\Entity\Project;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Tests\Unit\Deal\Support\InMemoryDealPipelineRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealStageRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTypeRepository;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

use function simplexml_load_string;

final class OneCDealExportServiceTest extends Unit
{
    public function testExportsDealsWithNamesAndFiltersByPeriod(): void
    {
        $pipeline = new DealPipeline('Продажи', true, 0);
        $pipelines = new InMemoryDealPipelineRepository();
        $pipelines->save($pipeline);

        $stage = new DealStage((int) $pipeline->getId(), 'Новая', 0);
        $stages = new InMemoryDealStageRepository();
        $stages->save($stage);

        $type = new DealType('Новый клиент');
        $types = new InMemoryDealTypeRepository();
        $types->save($type);

        $tag = new DealTag('VIP');
        $this->setId($tag, 4);

        $tags = $this->createMock(DealTagRepositoryInterface::class);
        $tags->method('findTagsByDeal')->willReturn([$tag]);

        $deal = new Deal(
            title: 'Крупная сделка',
            pipelineId: (int) $pipeline->getId(),
            stageId: (int) $stage->getId(),
            amount: 150000,
            currency: 'RUB',
            typeId: (int) $type->getId(),
            counterpartyId: 5,
            responsibleId: 6,
            projectId: 7,
            contractId: 8,
            status: DealStatus::Won,
        );
        $this->setId($deal, 42);
        $this->setProperty($deal, 'externalId', '1c-1');
        $this->setProperty($deal, 'createdAt', new DateTimeImmutable('2026-11-02 12:00:00'));
        $deal->changeClosedAt(new DateTimeImmutable('2026-11-05'));

        $deals = $this->createMock(DealRepositoryInterface::class);
        $deals->expects($this->once())
            ->method('findAll')
            ->with($this->callback(static function (array $filters): bool {
                return $filters['createdFrom']->format('Y-m-d') === '2026-11-01'
                    && $filters['createdTo']->format('Y-m-d') === '2026-11-30'
                    && $filters['pipelineId'] === (int) 1
                    && $filters['status'] === DealStatus::Open;
            }))
            ->willReturn([$deal]);

        $counterparty = new Counterparty(name: 'ООО Ромашка');
        $this->setId($counterparty, 5);
        $counterparties = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterparties->method('findById')->willReturn($counterparty);

        $user = new User('manager@example.com', 'hash');
        $this->setId($user, 6);
        $user->changeProfile('Иван', 'Петров', null, null);
        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findById')->willReturn($user);

        $contract = $this->createMock(Contract::class);
        $contract->method('getNumber')->willReturn('Д-1');
        $contracts = $this->createMock(ContractRepositoryInterface::class);
        $contracts->method('findById')->willReturn($contract);

        $project = $this->createMock(Project::class);
        $project->method('getName')->willReturn('Проект');
        $projects = $this->createMock(ProjectRepositoryInterface::class);
        $projects->method('findById')->willReturn($project);

        $service = new OneCDealExportService(
            $deals,
            $stages,
            $types,
            $tags,
            $counterparties,
            $users,
            $contracts,
            $projects,
            new DealCommerceMlFormatter(),
        );

        $xml = $service->export('2026-11-01', '2026-11-30', 1, DealStatus::Open);
        $parsed = simplexml_load_string($xml);

        $this->assertNotFalse($parsed);
        $dealNodes = $parsed->xpath('//Сделки/Сделка');
        $this->assertIsArray($dealNodes);
        $this->assertCount(1, $dealNodes);

        $node = $dealNodes[0];
        $this->assertSame('1c-1', (string) $node->Ид);
        $this->assertSame('42', (string) $node->Номер);
        $this->assertSame('2026-11-02', (string) $node->Дата);
        $this->assertSame('Крупная сделка', (string) $node->Наименование);
        $this->assertSame('150000', (string) $node->Сумма);
        $this->assertSame('Новая', (string) $node->Стадия);
        // Статус в XML — фактический, а не переданный фильтр.
        $this->assertSame('won', (string) $node->Статус);
        $this->assertSame('ООО Ромашка', (string) $node->Контрагент);
        $this->assertSame('Иван Петров', (string) $node->Ответственный);
        $this->assertSame('Д-1', (string) $node->Договор);
        $this->assertSame('Проект', (string) $node->Проект);
        $this->assertSame('Новый клиент', (string) $node->Тип);
        $tagNodes = [];
        foreach ($node->Теги->Тег as $tagNode) {
            $tagNodes[] = (string) $tagNode;
        }
        $this->assertSame(['VIP'], $tagNodes);
        $this->assertSame('2026-11-05', (string) $node->ДатаЗавершения);
    }

    public function testRejectsInvertedPeriod(): void
    {
        $service = new OneCDealExportService(
            $this->createMock(DealRepositoryInterface::class),
            $this->createMock(DealStageRepositoryInterface::class),
            $this->createMock(DealTypeRepositoryInterface::class),
            $this->createMock(DealTagRepositoryInterface::class),
            $this->createMock(CounterpartyRepositoryInterface::class),
            $this->createMock(UserRepositoryInterface::class),
            $this->createMock(ContractRepositoryInterface::class),
            $this->createMock(ProjectRepositoryInterface::class),
            new DealCommerceMlFormatter(),
        );

        $this->expectException(OneCInvalidDocumentException::class);

        $service->export('2026-12-01', '2026-11-01');
    }

    private function setId(object $entity, int $id): void
    {
        $reflection = new ReflectionProperty($entity, 'id');
        $reflection->setValue($entity, $id);
    }

    private function setProperty(object $entity, string $property, mixed $value): void
    {
        $reflection = new ReflectionProperty($entity, $property);
        $reflection->setValue($entity, $value);
    }
}
