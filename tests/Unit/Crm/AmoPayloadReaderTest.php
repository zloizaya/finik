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

use App\Module\Crm\Application\Service\AmoPayloadReader;
use Codeception\Test\Unit;

/**
 * SDK сохраняет связи в корне payload, REST API — в `_embedded`.
 */
final class AmoPayloadReaderTest extends Unit
{
    private AmoPayloadReader $reader;

    protected function _before(): void
    {
        $this->reader = new AmoPayloadReader();
    }

    public function testTagsAreReadFromTopLevel(): void
    {
        $payload = [
            'id' => 23675357,
            'tags' => [
                ['id' => 101, 'name' => 'VIP', 'color' => '#FF8F3F'],
                ['id' => 102, 'name' => 'Повторный', 'color' => null],
            ],
        ];

        $this->assertSame(
            [
                ['id' => 101, 'name' => 'VIP', 'color' => '#FF8F3F'],
                ['id' => 102, 'name' => 'Повторный', 'color' => null],
            ],
            $this->reader->tags($payload),
        );
        $this->assertSame(['VIP', 'Повторный'], $this->reader->tagNames($payload));
    }

    public function testTagsFallBackToEmbedded(): void
    {
        $payload = [
            'id' => 1,
            '_embedded' => [
                'tags' => [
                    ['id' => 7, 'name' => 'Старый формат'],
                ],
            ],
        ];

        $this->assertSame(['Старый формат'], $this->reader->tagNames($payload));
    }

    public function testTopLevelLinksWinOverEmbedded(): void
    {
        $payload = [
            'contacts' => [['id' => 20, 'name' => 'Top-level contact']],
            '_embedded' => [
                'contacts' => [['id' => 99, 'name' => 'Embedded contact']],
            ],
        ];

        $this->assertSame(
            [['id' => 20, 'name' => 'Top-level contact']],
            $this->reader->items($payload, 'contacts'),
        );
    }

    public function testCompanySupportsSingularObjectAndPluralList(): void
    {
        $singular = ['company' => ['id' => 501, 'name' => 'ООО Ромашка']];
        $plural = ['companies' => [['id' => 502, 'name' => 'ООО Лютик']]];

        $this->assertSame(
            [['id' => 501, 'name' => 'ООО Ромашка']],
            $this->reader->items($singular, 'companies', ['company']),
        );
        $this->assertSame(
            [['id' => 502, 'name' => 'ООО Лютик']],
            $this->reader->items($plural, 'companies', ['company']),
        );
    }

    public function testContactsAndCatalogElementsAreReadFromTopLevel(): void
    {
        $payload = [
            'contacts' => [
                ['id' => 601, 'name' => 'Иван Петров'],
            ],
            'catalog_elements' => [
                ['id' => 701, 'name' => 'Товар', 'metadata' => ['quantity' => 2]],
            ],
        ];

        $this->assertSame(
            [['id' => 601, 'name' => 'Иван Петров']],
            $this->reader->items($payload, 'contacts'),
        );
        $this->assertSame(
            [['id' => 701, 'name' => 'Товар', 'metadata' => ['quantity' => 2]]],
            $this->reader->items($payload, 'catalog_elements'),
        );
    }

    public function testContactsExtractIdAndMainFlagFromLeadPayload(): void
    {
        $payload = [
            'contacts' => [
                ['id' => 601, 'name' => 'Иван', 'is_main' => true],
                ['id' => '602', 'name' => 'Пётр', 'is_main' => false],
                ['id' => 601, 'name' => 'Иван', 'is_main' => false],
            ],
        ];

        $this->assertSame([
            ['id' => 601, 'is_main' => true],
            ['id' => 602, 'is_main' => false],
        ], $this->reader->contacts($payload));
    }

    public function testContactsFallBackToEmbeddedAndDefaultMainToFalse(): void
    {
        $payload = [
            '_embedded' => [
                'contacts' => [
                    ['id' => 701],
                ],
            ],
        ];

        $this->assertSame(
            [['id' => 701, 'is_main' => false]],
            $this->reader->contacts($payload),
        );
    }

    public function testEntityContactLinksUseMetadataMainFlag(): void
    {
        $links = [
            [
                'entity_id' => 10,
                'to_entity_id' => 601,
                'to_entity_type' => 'contacts',
                'metadata' => ['is_main' => true],
            ],
            [
                'entity_id' => 10,
                'to_entity_id' => 602,
                'to_entity_type' => 'contacts',
            ],
            [
                'entity_id' => 10,
                'to_entity_id' => 20,
                'to_entity_type' => 'companies',
            ],
        ];

        $this->assertSame([
            ['id' => 601, 'is_main' => true],
            ['id' => 602, 'is_main' => false],
        ], $this->reader->entityContactLinks($links));
    }

    public function testLinksFallBackToEmbedded(): void
    {
        $payload = [
            '_embedded' => [
                'companies' => [['id' => 801, 'name' => 'Компания']],
                'contacts' => [['id' => 802, 'name' => 'Контакт']],
                'catalog_elements' => [['id' => 803, 'name' => 'Товар']],
            ],
        ];

        $this->assertSame(
            [['id' => 801, 'name' => 'Компания']],
            $this->reader->items($payload, 'companies', ['company']),
        );
        $this->assertSame(
            [['id' => 802, 'name' => 'Контакт']],
            $this->reader->items($payload, 'contacts'),
        );
        $this->assertSame(
            [['id' => 803, 'name' => 'Товар']],
            $this->reader->items($payload, 'catalog_elements'),
        );
    }
}
