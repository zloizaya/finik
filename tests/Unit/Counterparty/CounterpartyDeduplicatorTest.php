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

namespace App\Tests\Unit\Counterparty;

use App\Module\Counterparty\Application\Service\CounterpartyDeduplicator;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use Codeception\Test\Unit;
use ReflectionProperty;

final class CounterpartyDeduplicatorTest extends Unit
{
    public function testNormalizeNameStripsLegalFormAndPunctuation(): void
    {
        $service = new CounterpartyDeduplicator($this->createMock(CounterpartyRepositoryInterface::class));

        $this->assertSame('ромашка', $service->normalizeName('ООО «Ромашка»'));
        $this->assertSame('ромашка', $service->normalizeName('  ромашка  '));
        $this->assertSame('иванов и партнеры', $service->normalizeName('ИП Иванов и партнеры'));
    }

    public function testFindsGroupsByInn(): void
    {
        $first = $this->counterparty(1, 'ООО Первый', '7701234567');
        $second = $this->counterparty(2, 'ООО Второй', '7701234567');

        $service = new CounterpartyDeduplicator($this->repository([$first, $second]));
        $groups = $service->findDuplicates();

        $this->assertCount(1, $groups);
        $this->assertSame('inn', $groups[0]['matchType']);
        $this->assertSame('7701234567', $groups[0]['key']);
        $this->assertSame(1, $groups[0]['suggestedCanonicalId']);
        $this->assertCount(2, $groups[0]['counterparties']);
    }

    public function testFindsGroupsByNormalizedName(): void
    {
        $first = $this->counterparty(3, 'ООО «Ромашка»');
        $second = $this->counterparty(4, 'Ромашка');

        $service = new CounterpartyDeduplicator($this->repository([$first, $second]));
        $groups = $service->findDuplicates();

        $this->assertCount(1, $groups);
        $this->assertSame('name', $groups[0]['matchType']);
        $this->assertSame('ромашка', $groups[0]['key']);
    }

    public function testSuggestsEntityWithMoreFilledFieldsAsCanonical(): void
    {
        $sparse = $this->counterparty(5, 'ООО Ромашка', '7701234567');
        $complete = $this->counterparty(6, 'ООО Ромашка', '7701234567', [
            'kpp' => '770101001',
            'ogrn' => '1027700132195',
            'email' => 'info@example.com',
        ]);

        $service = new CounterpartyDeduplicator($this->repository([$sparse, $complete]));
        $groups = $service->findDuplicates();

        $ids = array_column($groups, 'suggestedCanonicalId');
        $this->assertContains(6, $ids);
    }

    public function testReturnsEmptyWhenNoDuplicates(): void
    {
        $service = new CounterpartyDeduplicator($this->repository([
            $this->counterparty(7, 'ООО Первый', '7701234567'),
            $this->counterparty(8, 'ООО Второй', '7707654321'),
        ]));

        $this->assertSame([], $service->findDuplicates());
    }

    /**
     * @param list<Counterparty> $items
     */
    private function repository(array $items): CounterpartyRepositoryInterface
    {
        $repository = $this->createMock(CounterpartyRepositoryInterface::class);
        $repository->method('findAllActive')->willReturn($items);

        return $repository;
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function counterparty(int $id, string $name, ?string $inn = null, array $extra = []): Counterparty
    {
        $counterparty = new Counterparty(
            name: $name,
            inn: $inn,
            kpp: $extra['kpp'] ?? null,
            ogrn: $extra['ogrn'] ?? null,
            email: $extra['email'] ?? null,
            phone: $extra['phone'] ?? null,
        );

        $property = new ReflectionProperty(Counterparty::class, 'id');
        $property->setValue($counterparty, $id);

        return $counterparty;
    }
}
