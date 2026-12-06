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
use App\Module\Crm\Domain\Service\AmoRawStorageInterface;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Tests\Support\Crm\FakeAmoEntityMappingRepository;
use App\Tests\Support\Crm\FakeAmoEntityProductRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealContactRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTagLinkRepository;
use App\Tests\Unit\Deal\Support\InMemoryDealTagRepository;
use Codeception\Test\Unit;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Проверяет связки загрузчика: теги, контрагент/контакт и строки сделки.
 */
final class AmoLoadServicePayloadTest extends Unit
{
    public function testTopLevelTagsAreLoadedIntoTagsCatalogAndLinkedToDeal(): void
    {
        $tagLinks = new InMemoryDealTagLinkRepository();
        $tags = new InMemoryDealTagRepository($tagLinks);
        $service = $this->makeService([
            'payloadReader' => new AmoPayloadReader(),
            'dealTags' => $tags,
        ]);

        $this->invoke($service, 'syncDealTags', 42, [
            'tags' => [
                ['id' => 1, 'name' => 'VIP', 'color' => '#FF8F3F'],
                ['id' => 2, 'name' => 'Повторный'],
                ['id' => 3, 'name' => 'VIP'],
            ],
        ]);

        $this->assertCount(2, $tags->items);
        $vip = $tags->findByName('VIP');
        $this->assertNotNull($vip);
        $this->assertSame('#FF8F3F', $vip->getColor());
        $this->assertSame([$vip->getId(), $tags->findByName('Повторный')?->getId()], $tagLinks->findTagIdsByDeal(42));
    }

    public function testTagReferenceIsLoadedIntoTagsCatalogIdempotently(): void
    {
        $tagLinks = new InMemoryDealTagLinkRepository();
        $tags = new InMemoryDealTagRepository($tagLinks);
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
        $storage->write('acc', 'tags', 'leads:1', [
            'id' => 1,
            'name' => 'VIP',
            'color' => '#FF8F3F',
            '_entity_type' => 'leads',
        ]);
        $raw = new AmoRawEntity('acc', 'tags', 'leads:1', 'tags/leads:1', 'hash');

        $service = $this->makeService([
            'storage' => $storage,
            'dealTags' => $tags,
        ]);

        $this->assertTrue($this->invoke($service, 'loadTag', $raw));
        $this->assertFalse($this->invoke($service, 'loadTag', $raw));
        $this->assertCount(1, $tags->items);
        $this->assertSame('#FF8F3F', $tags->findByName('VIP')?->getColor());
    }

    public function testEmbeddedTagsFallbackIsUsedAndExistingTagsArePreserved(): void
    {
        $tagLinks = new InMemoryDealTagLinkRepository();
        $tags = new InMemoryDealTagRepository($tagLinks);
        $manual = new DealTag('Ручной');
        $tags->save($manual);
        $tags->syncTags(42, [(int) $manual->getId()]);

        $service = $this->makeService([
            'payloadReader' => new AmoPayloadReader(),
            'dealTags' => $tags,
        ]);

        $payload = [
            '_embedded' => [
                'tags' => [['id' => 7, 'name' => 'Из amoCRM']],
            ],
        ];

        $this->invoke($service, 'syncDealTags', 42, $payload);
        $this->invoke($service, 'syncDealTags', 42, $payload);

        $this->assertCount(2, $tags->items);
        $imported = $tags->findByName('Из amoCRM');
        $this->assertNotNull($imported);
        $linked = $tagLinks->findTagIdsByDeal(42);
        $this->assertCount(2, $linked);
        $this->assertContains($manual->getId(), $linked);
        $this->assertContains($imported->getId(), $linked);
    }

    public function testDealCompanyAndContactsAreResolvedFromTopLevel(): void
    {
        $mappings = new FakeAmoEntityMappingRepository();
        $mappings->add(
            'acc',
            'companies',
            '501',
            new AmoEntityMapping('acc', 'counterparty', 77, 'companies', '501'),
        );
        $mappings->add(
            'acc',
            'contacts',
            '601',
            new AmoEntityMapping('acc', 'contact', 88, 'contacts', '601'),
        );

        $service = $this->makeService([
            'payloadReader' => new AmoPayloadReader(),
            'mappings' => $mappings,
        ]);

        $payload = [
            'company' => ['id' => 501, 'name' => 'ООО Ромашка'],
            'contacts' => [['id' => 601, 'name' => 'Иван']],
        ];

        $this->assertSame(
            77,
            $this->invoke($service, 'linkedEntityId', 'acc', $payload, 'companies', ['company']),
        );
        $this->assertSame(
            88,
            $this->invoke($service, 'linkedEntityId', 'acc', $payload, 'contacts'),
        );
    }

    public function testDealLinksFallBackToEmbedded(): void
    {
        $mappings = new FakeAmoEntityMappingRepository();
        $mappings->add(
            'acc',
            'companies',
            '502',
            new AmoEntityMapping('acc', 'counterparty', 78, 'companies', '502'),
        );
        $mappings->add(
            'acc',
            'contacts',
            '602',
            new AmoEntityMapping('acc', 'contact', 89, 'contacts', '602'),
        );

        $service = $this->makeService([
            'payloadReader' => new AmoPayloadReader(),
            'mappings' => $mappings,
        ]);

        $payload = [
            '_embedded' => [
                'companies' => [['id' => 502]],
                'contacts' => [['id' => 602]],
            ],
        ];

        $this->assertSame(
            78,
            $this->invoke($service, 'linkedEntityId', 'acc', $payload, 'companies', ['company']),
        );
        $this->assertSame(
            89,
            $this->invoke($service, 'linkedEntityId', 'acc', $payload, 'contacts'),
        );
    }

    public function testDealContactsAreSyncedIdempotentlyAndMainContactIsResolved(): void
    {
        $mappings = new FakeAmoEntityMappingRepository();
        $mappings->add(
            'acc',
            'contacts',
            '601',
            new AmoEntityMapping('acc', 'contact', 88, 'contacts', '601'),
        );
        $mappings->add(
            'acc',
            'contacts',
            '602',
            new AmoEntityMapping('acc', 'contact', 89, 'contacts', '602'),
        );
        $dealContacts = new InMemoryDealContactRepository();
        $service = $this->makeService([
            'payloadReader' => new AmoPayloadReader(),
            'mappings' => $mappings,
            'dealContacts' => $dealContacts,
        ]);

        $payload = [
            'contacts' => [
                ['id' => 601, 'is_main' => false],
                ['id' => 602, 'is_main' => true],
                ['id' => 603, 'is_main' => false],
            ],
        ];

        $first = $this->invoke($service, 'syncDealContacts', 42, 'acc', $payload);
        $this->assertSame(89, $first['mainContactId']);
        $this->assertTrue($first['explicitMain']);
        $this->assertSame([603], $first['unresolved']);
        $this->assertSame([
            ['contactId' => 88, 'isMain' => false],
            ['contactId' => 89, 'isMain' => true],
        ], $dealContacts->findByDeal(42));

        $second = $this->invoke($service, 'syncDealContacts', 42, 'acc', $payload);
        $this->assertSame(89, $second['mainContactId']);
        $this->assertCount(2, $dealContacts->findByDeal(42));
        $this->assertSame(2, $dealContacts->countAll());
    }

    public function testSingleDealContactLinkIsNotDuplicatedOnReRun(): void
    {
        $mappings = new FakeAmoEntityMappingRepository();
        $mappings->add(
            'acc',
            'contacts',
            '601',
            new AmoEntityMapping('acc', 'contact', 88, 'contacts', '601'),
        );
        $dealContacts = new InMemoryDealContactRepository();
        $service = $this->makeService([
            'payloadReader' => new AmoPayloadReader(),
            'mappings' => $mappings,
            'dealContacts' => $dealContacts,
        ]);

        $payload = ['contacts' => [['id' => 601, 'is_main' => true]]];

        $this->invoke($service, 'syncDealContacts', 42, 'acc', $payload);
        $this->invoke($service, 'syncDealContacts', 42, 'acc', $payload);

        $this->assertSame([['contactId' => 88, 'isMain' => true]], $dealContacts->findByDeal(42));
        $this->assertSame(1, $dealContacts->countAll());
    }

    public function testDealProductsAreReadFromTopLevelCatalogElements(): void
    {
        $products = new FakeAmoEntityProductRepository();
        $service = $this->makeService([
            'payloadReader' => new AmoPayloadReader(),
            'entityProducts' => $products,
        ]);

        $payload = [
            'catalog_elements' => [
                [
                    'id' => 701,
                    'name' => 'Товар',
                    'metadata' => ['quantity' => 2],
                    'price' => '1500.50',
                ],
            ],
        ];

        $this->invoke($service, 'syncDealProducts', 'acc', '23675357', $payload);

        $this->assertCount(1, $products->items);
        $item = $products->items[0];
        $this->assertSame('701', $item->getAmoProductId());
        $this->assertSame('Товар', $item->getName());
        $this->assertSame('2', $item->getQuantity());
        $this->assertSame(150050, $item->getPrice());
    }

    public function testDealProductsFallBackToEmbeddedCatalogElements(): void
    {
        $products = new FakeAmoEntityProductRepository();
        $service = $this->makeService([
            'payloadReader' => new AmoPayloadReader(),
            'entityProducts' => $products,
        ]);

        $payload = [
            '_embedded' => [
                'catalog_elements' => [
                    ['id' => '702', 'name' => 'Товар из _embedded'],
                ],
            ],
        ];

        $this->invoke($service, 'syncDealProducts', 'acc', '23675357', $payload);

        $this->assertCount(1, $products->items);
        $this->assertSame('702', $products->items[0]->getAmoProductId());
    }

    /**
     * @param array<string, mixed> $properties
     */
    private function makeService(array $properties): AmoLoadService
    {
        $reflection = new ReflectionClass(AmoLoadService::class);
        /** @var AmoLoadService $service */
        $service = $reflection->newInstanceWithoutConstructor();

        foreach ($properties as $name => $value) {
            $property = new ReflectionProperty(AmoLoadService::class, $name);
            $property->setValue($service, $value);
        }

        return $service;
    }

    private function invoke(AmoLoadService $service, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod(AmoLoadService::class, $method))->invoke($service, ...$arguments);
    }
}
