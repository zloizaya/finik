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

use App\Module\Crm\Application\Service\AmoExtractService;
use App\Module\Crm\Application\Service\AmoPayloadReader;
use App\Module\Crm\Domain\Entity\AmoRawEntity;
use App\Module\Crm\Domain\Enum\AmoImportEntityType;
use App\Module\Crm\Domain\Enum\AmoImportStatus;
use App\Module\Crm\Infrastructure\Amo\LocalAmoRawStorage;
use App\Tests\Support\Crm\FakeAmoConnection;
use App\Tests\Support\Crm\FakeAmoImportRunRepository;
use App\Tests\Support\Crm\FakeAmoRawEntityRepository;
use App\Tests\Support\Crm\FakeAmoReadApi;
use App\Tests\Support\Crm\FakeAmoReadApiFactory;
use Codeception\Test\Unit;

use function file_exists;
use function is_dir;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class AmoExtractServiceTest extends Unit
{
    private string $storageDir;

    private FakeAmoReadApi $api;

    private FakeAmoRawEntityRepository $raw;

    private AmoExtractService $service;

    protected function _before(): void
    {
        $this->storageDir = sys_get_temp_dir() . '/finik-amo-extract-' . uniqid('', true);
        $this->api = new FakeAmoReadApi([
            1 => [
                ['id' => 101, 'name' => 'Acme', 'updated_at' => 1700000000],
                ['id' => 102, 'name' => 'Beta', 'updated_at' => 1700000001],
            ],
            2 => [
                ['id' => 103, 'name' => 'Gamma', 'updated_at' => 1700000002],
            ],
        ]);
        $this->raw = new FakeAmoRawEntityRepository();
        $this->service = new AmoExtractService(
            new FakeAmoConnection(),
            new FakeAmoReadApiFactory($this->api),
            new FakeAmoImportRunRepository(),
            $this->raw,
            new LocalAmoRawStorage($this->storageDir),
            new AmoPayloadReader(),
        );
    }

    protected function _after(): void
    {
        $this->removeDirectory($this->storageDir);
    }

    public function testExtractSavesRawPagesAndStopsAtLimit(): void
    {
        $run = $this->service->extract(AmoImportEntityType::COMPANIES, 2, 0);

        $this->assertSame(AmoImportStatus::COMPLETED, $run->getStatus());
        $this->assertSame(2, $run->getExtractedCount());
        $this->assertCount(2, $this->raw->entities);
        $this->assertArrayHasKey('101', $this->raw->entities);
        $this->assertArrayHasKey('102', $this->raw->entities);

        $entity = $this->raw->entities['101'];
        $this->assertTrue(file_exists($this->storageDir . '/' . $entity->getStoragePath()));
        $this->assertSame('Acme', (new LocalAmoRawStorage($this->storageDir))->read($entity->getStoragePath())['name']);
        $this->assertSame(1, $this->api->lastPage);
    }

    public function testSecondExtractUpdatesExistingRawRowsWithoutDuplicates(): void
    {
        $this->service->extract(AmoImportEntityType::COMPANIES, 10, 0);
        $this->assertCount(3, $this->raw->entities);

        $run = $this->service->extract(AmoImportEntityType::COMPANIES, 10, 0);

        $this->assertCount(3, $this->raw->entities);
        $this->assertSame(3, $run->getExtractedCount());
        $this->assertSame(2, $this->api->lastPage);
    }

    public function testReferenceTypeUsesSingleFetch(): void
    {
        $this->api->reference = [
            ['id' => 1, 'name' => 'Sales'],
            ['id' => 2, 'name' => 'Support'],
        ];

        $run = $this->service->extract(AmoImportEntityType::USERS, 0, 0);

        $this->assertSame(2, $run->getExtractedCount());
        $this->assertCount(2, $this->raw->entities);
        $this->assertSame(0, $this->api->lastPage);
    }

    public function testExtractCallsUsesCallsEndpointPages(): void
    {
        $this->api->calls = [
            1 => [
                ['id' => 9001, 'phone' => '+79990000001', 'duration' => 42],
                ['id' => 9002, 'phone' => '+79990000002', 'duration' => 7],
            ],
        ];

        $run = $this->service->extract(AmoImportEntityType::CALLS, 0, 0);

        $this->assertSame(2, $run->getExtractedCount());
        $this->assertArrayHasKey('9001', $this->raw->entities);
        $this->assertSame('+79990000001', (new LocalAmoRawStorage($this->storageDir))->read(
            $this->raw->entities['9001']->getStoragePath(),
        )['phone']);
    }

    public function testExtractEventsUsesPaginatedEventsEndpoint(): void
    {
        $run = $this->service->extract(AmoImportEntityType::EVENTS, 3, 0);

        $this->assertSame(3, $run->getExtractedCount());
        $this->assertArrayHasKey('101', $this->raw->entities);
        $this->assertArrayHasKey('103', $this->raw->entities);
        $this->assertSame(2, $this->api->lastPage);
    }

    public function testRefreshLeadContactsMergesEntityLinksIntoRawPayload(): void
    {
        $storage = new LocalAmoRawStorage($this->storageDir);
        $path = $storage->write('42', 'leads', '101', ['id' => 101, 'name' => 'Сделка']);
        $this->raw->save(new AmoRawEntity('42', 'leads', '101', $path, 'hash'));
        $this->api->entityLinks['leads:101'] = [
            [
                'entity_id' => 101,
                'to_entity_id' => 601,
                'to_entity_type' => 'contacts',
                'metadata' => ['is_main' => true],
            ],
            [
                'entity_id' => 101,
                'to_entity_id' => 602,
                'to_entity_type' => 'contacts',
                'metadata' => ['is_main' => false],
            ],
        ];

        $run = $this->service->refreshLeadContacts(0, 0);

        $this->assertSame(AmoImportStatus::COMPLETED, $run->getStatus());
        $this->assertSame(1, $run->getExtractedCount());

        $payload = $storage->read($path);
        $this->assertSame([
            ['id' => 601, 'is_main' => true],
            ['id' => 602, 'is_main' => false],
        ], $payload['contacts'] ?? null);
        $this->assertSame($payload['contacts'], $payload['_embedded']['contacts'] ?? null);
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $full = $path . '/' . $item;
            if (is_dir($full)) {
                $this->removeDirectory($full);
            } else {
                unlink($full);
            }
        }

        rmdir($path);
    }
}
