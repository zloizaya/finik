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

use App\Module\Crm\Application\Service\AmoImportVerificationService;
use App\Module\Crm\Application\Service\AmoPayloadReader;
use App\Module\Crm\Domain\Entity\AmoRawEntity;
use App\Module\Crm\Domain\Service\AmoRawStorageInterface;
use App\Tests\Support\Crm\FakeAmoConnection;
use App\Tests\Support\Crm\FakeAmoEntityMappingRepository;
use App\Tests\Support\Crm\FakeAmoRawEntityRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealContactRepository;
use Codeception\Test\Unit;

use function count;

final class AmoImportVerificationServiceTest extends Unit
{
    public function testDealContactLinksRowComparesRawAndLocalLinks(): void
    {
        $storage = new class implements AmoRawStorageInterface {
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
        };
        $storage->write('42', 'leads', '101', [
            'id' => 101,
            'contacts' => [
                ['id' => 601, 'is_main' => true],
                ['id' => 602, 'is_main' => false],
            ],
        ]);

        $raw = new FakeAmoRawEntityRepository();
        $raw->save(new AmoRawEntity('42', 'leads', '101', 'leads/101', 'hash'));

        $dealContacts = new InMemoryDealContactRepository();
        $dealContacts->syncForDeal(10, [['contactId' => 88, 'isMain' => true]]);

        $service = new AmoImportVerificationService(
            new FakeAmoConnection(),
            $raw,
            new FakeAmoEntityMappingRepository(),
            $storage,
            new AmoPayloadReader(),
            $dealContacts,
        );

        $rows = $service->verify();
        $row = $rows[count($rows) - 1];

        $this->assertSame('deal_contacts', $row['entity']);
        $this->assertSame(2, $row['raw']);
        $this->assertSame(1, $row['loaded']);
        $this->assertSame(1, $row['missing']);
        $this->assertSame('gap', $row['status']);
    }
}
