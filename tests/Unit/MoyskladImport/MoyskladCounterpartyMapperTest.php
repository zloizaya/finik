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

namespace App\Tests\Unit\MoyskladImport;

use App\Module\MoyskladImport\Application\Mapper\MoyskladCounterpartyMapper;
use App\Module\MoyskladImport\Domain\Exception\MoyskladMappingException;
use Codeception\Test\Unit;

use function strlen;

final class MoyskladCounterpartyMapperTest extends Unit
{
    public function testMapsCounterpartyAndBuildsStableHash(): void
    {
        $mapper = new MoyskladCounterpartyMapper();
        $dto = $mapper->map([
            'id' => 'ms-counterparty-1',
            'name' => '  ООО Ромашка  ',
            'inn' => '7707083893',
            'kpp' => '773601001',
            'ogrn' => '1027700132195',
            'legalAddress' => 'Москва, ул. Тверская, 1',
            'actualAddress' => ['full' => 'Москва, ул. Арбат, 2'],
            'director' => ['lastName' => 'Иванов', 'firstName' => 'Иван', 'middleName' => 'Иванович'],
            'status' => 'active',
            'okved' => '62.01',
            'isCustomer' => true,
            'supplier' => true,
            'email' => 'info@romashka.ru',
            'phone' => '+79990000000',
        ]);

        $this->assertSame('ms-counterparty-1', $dto->externalId);
        $this->assertSame('ООО Ромашка', $dto->name);
        $this->assertSame('7707083893', $dto->inn);
        $this->assertSame('773601001', $dto->kpp);
        $this->assertSame('1027700132195', $dto->ogrn);
        $this->assertSame('Москва, ул. Тверская, 1', $dto->legalAddress);
        $this->assertSame('Москва, ул. Арбат, 2', $dto->actualAddress);
        $this->assertSame('Иванов Иван Иванович', $dto->directorName);
        $this->assertSame('active', $dto->status);
        $this->assertSame('62.01', $dto->okved);
        $this->assertTrue($dto->isCustomer);
        $this->assertTrue($dto->isSupplier);
        $this->assertSame('info@romashka.ru', $dto->email);
        $this->assertSame('+79990000000', $dto->phone);
        $this->assertSame(64, strlen($dto->hash));

        $payload = $dto->hashPayload();
        $this->assertArrayNotHasKey('hash', $payload);
        $this->assertSame($payload, $dto->toUpdateFields());

        $sameDto = $mapper->map([
            'id' => 'ms-counterparty-1',
            'name' => '  ООО Ромашка  ',
            'inn' => '7707083893',
            'kpp' => '773601001',
            'ogrn' => '1027700132195',
            'legalAddress' => 'Москва, ул. Тверская, 1',
            'actualAddress' => ['full' => 'Москва, ул. Арбат, 2'],
            'director' => ['lastName' => 'Иванов', 'firstName' => 'Иван', 'middleName' => 'Иванович'],
            'status' => 'active',
            'okved' => '62.01',
            'isCustomer' => true,
            'supplier' => true,
            'email' => 'info@romashka.ru',
            'phone' => '+79990000000',
        ]);
        $this->assertSame($dto->hash, $sameDto->hash);

        $changedDto = $mapper->map([
            'id' => 'ms-counterparty-1',
            'name' => 'ООО Ромашка Плюс',
            'inn' => '7707083893',
        ]);
        $this->assertNotSame($dto->hash, $changedDto->hash);
    }

    public function testRejectsMissingIdOrName(): void
    {
        $mapper = new MoyskladCounterpartyMapper();

        try {
            $mapper->map(['name' => 'Без id']);
            $this->fail('Ожидалась ошибка маппинга без id');
        } catch (MoyskladMappingException $e) {
            $this->assertStringContainsString('id', $e->getMessage());
        }

        try {
            $mapper->map(['id' => '1', 'name' => '   ']);
            $this->fail('Ожидалась ошибка маппинга без названия');
        } catch (MoyskladMappingException $e) {
            $this->assertStringContainsString('name', $e->getMessage());
        }
    }

    public function testDefaultsUnknownStatusToActive(): void
    {
        $dto = (new MoyskladCounterpartyMapper())->map([
            'id' => '1',
            'name' => 'Контрагент',
            'status' => 'unknown',
        ]);

        $this->assertSame('active', $dto->status);
        $this->assertFalse($dto->isCustomer);
        $this->assertFalse($dto->isSupplier);
    }
}
