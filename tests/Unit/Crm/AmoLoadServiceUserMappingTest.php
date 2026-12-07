<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Tests\Unit\Crm;

use App\Module\Crm\Application\Service\AmoLoadService;
use App\Module\Crm\Application\Service\AmoPayloadReader;
use App\Module\Crm\Domain\Entity\AmoEntityMapping;
use App\Module\Crm\Domain\Entity\AmoRawEntity;
use App\Module\Crm\Domain\Entity\AmoStatusMapping;
use App\Module\Crm\Domain\Entity\AmoPipelineMapping;
use App\Module\Crm\Domain\Entity\CrmUserMapping;
use App\Module\Crm\Domain\Repository\AmoPipelineMappingRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoRawStorageInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Tests\Support\Crm\FakeAmoConnection;
use App\Tests\Support\Crm\FakeAmoEntityMappingRepository;
use App\Tests\Support\Crm\FakeAmoRawEntityRepository;
use App\Tests\Support\Crm\FakeCrmUserMappingRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealPipelineRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealStageRepository;
use Codeception\Test\Unit;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

final class AmoLoadServiceUserMappingTest extends Unit
{
    private const ACCOUNT_ID = '42';

    private FakeAmoRawEntityRepository $rawEntities;

    private FakeAmoEntityMappingRepository $mappings;

    private FakeCrmUserMappingRepository $userMappings;

    private InMemoryDealRepository $deals;

    private InMemoryDealPipelineRepository $pipelines;

    private InMemoryDealStageRepository $stages;

    private AmoLoadServiceMemoryStorage $storage;

    private AmoLoadService $service;

    protected function _before(): void
    {
        $this->rawEntities = new FakeAmoRawEntityRepository();
        $this->mappings = new FakeAmoEntityMappingRepository();
        $this->userMappings = new FakeCrmUserMappingRepository();
        $this->deals = new InMemoryDealRepository();
        $this->pipelines = new InMemoryDealPipelineRepository();
        $this->stages = new InMemoryDealStageRepository();
        $this->storage = new AmoLoadServiceMemoryStorage();

        $pipeline = new DealPipeline('Продажи', true);
        $this->pipelines->save($pipeline);
        $this->stages->save(new DealStage((int) $pipeline->getId(), 'Новая'));

        $this->service = $this->makeService();
    }

    public function testCreateDealSetsMappedResponsible(): void
    {
        $this->userMappings->save(new CrmUserMapping(self::ACCOUNT_ID, 501, null, null, 77));
        $raw = $this->addRawLead(900, 501);

        $this->assertTrue($this->invokeLoadDeal($raw));
        $deal = $this->deals->findByExternalId('amocrm:' . self::ACCOUNT_ID . ':900');

        $this->assertNotNull($deal);
        $this->assertSame(77, $deal->getResponsibleId());
    }

    public function testCreateDealWithoutMappingKeepsResponsibleNull(): void
    {
        $raw = $this->addRawLead(901, 501);

        $this->assertTrue($this->invokeLoadDeal($raw));
        $deal = $this->deals->findByExternalId('amocrm:' . self::ACCOUNT_ID . ':901');

        $this->assertNotNull($deal);
        $this->assertNull($deal->getResponsibleId());
    }

    public function testExistingDealGetsMappedResponsible(): void
    {
        $deal = new Deal('Сделка', 1, 1);
        $this->deals->save($deal);
        $this->mappings->add(
            self::ACCOUNT_ID,
            'leads',
            '902',
            new AmoEntityMapping(self::ACCOUNT_ID, 'deal', (int) $deal->getId(), 'leads', '902'),
        );
        $this->userMappings->save(new CrmUserMapping(self::ACCOUNT_ID, 501, null, null, 77));
        $raw = $this->addRawLead(902, 501);

        $this->assertFalse($this->invokeLoadDeal($raw));
        $this->assertSame(77, $deal->getResponsibleId());
    }

    public function testUnmappedAmoUserDoesNotClearManualResponsible(): void
    {
        $deal = new Deal('Сделка', 1, 1, responsibleId: 55);
        $this->deals->save($deal);
        $this->mappings->add(
            self::ACCOUNT_ID,
            'leads',
            '903',
            new AmoEntityMapping(self::ACCOUNT_ID, 'deal', (int) $deal->getId(), 'leads', '903'),
        );
        $raw = $this->addRawLead(903, 501);

        $this->assertFalse($this->invokeLoadDeal($raw));
        $this->assertSame(55, $deal->getResponsibleId());
    }

    public function testApplyUserMappingsUpdatesExistingDealsIdempotently(): void
    {
        $deal = new Deal('Сделка', 1, 1);
        $this->deals->save($deal);
        $this->mappings->add(
            self::ACCOUNT_ID,
            'leads',
            '904',
            new AmoEntityMapping(self::ACCOUNT_ID, 'deal', (int) $deal->getId(), 'leads', '904'),
        );
        $this->userMappings->save(new CrmUserMapping(self::ACCOUNT_ID, 501, null, null, 77));
        $this->addRawLead(904, 501);

        $result = $this->service->applyUserMappings();

        $this->assertSame(['processed' => 1, 'mapped' => 1, 'updated' => 1], $result);
        $this->assertSame(77, $deal->getResponsibleId());

        $result = $this->service->applyUserMappings();
        $this->assertSame(['processed' => 1, 'mapped' => 1, 'updated' => 0], $result);
    }

    private function makeService(): AmoLoadService
    {
        $pipelineMappings = new class implements AmoPipelineMappingRepositoryInterface {
            public function findPipeline(string $accountId, int $amoPipelineId): ?AmoPipelineMapping
            {
                return null;
            }

            public function findStatus(string $accountId, int $amoPipelineId, int $amoStatusId): ?AmoStatusMapping
            {
                return null;
            }

            public function savePipeline(AmoPipelineMapping $mapping): void
            {
            }

            public function saveStatus(AmoStatusMapping $mapping): void
            {
            }
        };

        $reflection = new ReflectionClass(AmoLoadService::class);
        /** @var AmoLoadService $service */
        $service = $reflection->newInstanceWithoutConstructor();

        $properties = [
            'connection' => new FakeAmoConnection(42),
            'rawEntities' => $this->rawEntities,
            'mappings' => $this->mappings,
            'pipelineMappings' => $pipelineMappings,
            'pipelines' => $this->pipelines,
            'stages' => $this->stages,
            'deals' => $this->deals,
            'storage' => $this->storage,
            'payloadReader' => new AmoPayloadReader(),
            'userMappings' => $this->userMappings,
        ];

        foreach ($properties as $name => $value) {
            (new ReflectionProperty(AmoLoadService::class, $name))->setValue($service, $value);
        }

        return $service;
    }

    private function addRawLead(int $amoId, int $responsibleUserId): AmoRawEntity
    {
        $payload = [
            'id' => $amoId,
            'name' => 'Сделка ' . $amoId,
            'price' => 1000,
            'responsible_user_id' => $responsibleUserId,
        ];
        $path = $this->storage->write(self::ACCOUNT_ID, 'leads', (string) $amoId, $payload);
        $raw = new AmoRawEntity(self::ACCOUNT_ID, 'leads', (string) $amoId, $path, 'hash');
        $this->rawEntities->save($raw);

        return $raw;
    }

    private function invokeLoadDeal(AmoRawEntity $raw): bool
    {
        return (bool) (new ReflectionMethod(AmoLoadService::class, 'loadDeal'))
            ->invoke($this->service, $raw, self::ACCOUNT_ID, null);
    }
}

final class AmoLoadServiceMemoryStorage implements AmoRawStorageInterface
{
    /** @var array<string, array<string, mixed>> */
    public array $payloads = [];

    public function write(string $accountId, string $entityType, string $amoId, array $payload): string
    {
        $path = $entityType . '/' . $amoId;
        $this->payloads[$path] = $payload;

        return $path;
    }

    public function read(string $relativePath): array
    {
        return $this->payloads[$relativePath];
    }

    public function exists(string $relativePath): bool
    {
        return isset($this->payloads[$relativePath]);
    }
}
