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

use App\Module\MoyskladImport\Application\Mapper\MoyskladCatalogMapper;
use App\Module\MoyskladImport\Domain\Exception\MoyskladMappingException;
use Codeception\Test\Unit;
use DateTimeImmutable;
use DateTimeZone;

final class MoyskladCatalogMapperTest extends Unit
{
    public function testMapsOrganization(): void
    {
        $dto = (new MoyskladCatalogMapper())->mapOrganization([
            'id' => 'org-1',
            'name' => '  ООО Ромашка  ',
            'inn' => '7701234567',
            'kpp' => '770101001',
            'ogrnip' => '304770123456789',
            'currency' => ['isoCode' => 'RUB'],
        ]);

        self::assertSame('org-1', $dto->externalId);
        self::assertSame('ООО Ромашка', $dto->name);
        self::assertSame('7701234567', $dto->inn);
        self::assertSame('770101001', $dto->kpp);
        self::assertSame('304770123456789', $dto->ogrn);
        self::assertSame('RUB', $dto->currency);
        self::assertSame('ООО Ромашка', $dto->createFields()['name']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $dto->hash);
    }

    public function testMapsProduct(): void
    {
        $dto = (new MoyskladCatalogMapper())->mapProduct([
            'id' => 'prod-1',
            'name' => '  Бумага А4  ',
            'article' => 'A4-500',
            'uom' => ['name' => 'пачка'],
            'buyPrice' => ['value' => 15050],
            'salePrices' => [['value' => 25025]],
            'vat' => 20,
            'archived' => true,
        ]);

        self::assertSame('prod-1', $dto->externalId);
        self::assertSame('A4-500', $dto->sku);
        self::assertSame('Бумага А4', $dto->name);
        self::assertSame('пачка', $dto->unit);
        self::assertSame(15050, $dto->costPrice);
        self::assertSame(25025, $dto->salePrice);
        self::assertSame(20, $dto->vatRate);
        self::assertFalse($dto->isActive);
        self::assertSame(25025, $dto->createFields()['salePrice']);
        self::assertFalse($dto->updateFields()['isActive']);
    }

    public function testMapsEmployeeWithDefaultsAndNormalizedPhone(): void
    {
        $raw = [
            'id' => 'emp-1',
            'lastName' => 'Иванов',
            'firstName' => 'Иван',
            'middleName' => 'Иванович',
            'phone' => '8 (999) 123-45-67',
            'email' => 'ivan@example.com',
            'hireDate' => '2026-02-15',
        ];

        $dto = (new MoyskladCatalogMapper())->mapEmployee($raw);

        self::assertSame('emp-1', $dto->externalId);
        self::assertSame('Иванов Иван Иванович', $dto->fullName);
        self::assertSame('Сотрудник', $dto->position);
        self::assertSame(1000000, $dto->salary);
        self::assertSame('RUB', $dto->currency);
        self::assertSame('+79991234567', $dto->phone);
        self::assertSame('ivan@example.com', $dto->email);
        self::assertSame('2026-02-15', $dto->hireDate->format('Y-m-d'));
        self::assertSame('+79991234567', $dto->profileFields()['phone'] ?? null);
        self::assertSame('ivan@example.com', $dto->profileFields()['email'] ?? null);
    }

    public function testMapsContract(): void
    {
        $dto = (new MoyskladCatalogMapper())->mapContract([
            'id' => 'contract-1',
            'name' => 'Д-15',
            'moment' => '2026-03-01 10:00:00',
            'sum' => 12500050,
            'agent' => ['meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/counterparty/abc-1']],
            'description' => 'Поставка бумаги',
        ]);

        self::assertSame('contract-1', $dto->externalId);
        self::assertSame('Д-15', $dto->number);
        self::assertSame('abc-1', $dto->counterpartyExternalId);
        self::assertSame('2026-03-01', $dto->signedAt->format('Y-m-d'));
        self::assertSame('2026-03-01', $dto->validFrom->format('Y-m-d'));
        self::assertNull($dto->validTo);
        self::assertSame(12500050, $dto->amount);
        self::assertSame('RUB', $dto->currency);
        self::assertSame('Д-15', $dto->subject);
        self::assertSame('Поставка бумаги', $dto->description);
        self::assertSame(77, $dto->updateFields(77)['counterpartyId']);
    }

    public function testMapsProject(): void
    {
        $dto = (new MoyskladCatalogMapper())->mapProject([
            'id' => 'project-1',
            'name' => 'Проект Альфа',
            'code' => 'ALPHA',
            'status' => 'paused',
            'startsAt' => '2026-04-01',
            'endsAt' => '2026-12-31',
            'budgetAmount' => 500000.0,
            'customer' => ['meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/counterparty/cp-1']],
            'description' => 'Описание проекта',
        ]);

        self::assertSame('project-1', $dto->externalId);
        self::assertSame('Проект Альфа', $dto->name);
        self::assertSame('ALPHA', $dto->code);
        self::assertSame('paused', $dto->status);
        self::assertInstanceOf(DateTimeImmutable::class, $dto->startsAt);
        self::assertSame('2026-04-01', $dto->startsAt?->format('Y-m-d'));
        self::assertSame('2026-12-31', $dto->endsAt?->format('Y-m-d'));
        self::assertSame(500000, $dto->budgetAmount);
        self::assertSame('RUB', $dto->currency);
        self::assertSame('cp-1', $dto->customerExternalId);
        self::assertSame(33, $dto->updateFields(33)['customerId']);
    }

    public function testRejectsMissingIdAndMissingName(): void
    {
        $mapper = new MoyskladCatalogMapper();

        try {
            $mapper->mapOrganization(['name' => 'Без id']);
            self::fail('Ожидалась ошибка маппинга.');
        } catch (MoyskladMappingException) {
            self::addToAssertionCount(1);
        }

        try {
            $mapper->mapProduct(['id' => 'p-1']);
            self::fail('Ожидалась ошибка маппинга.');
        } catch (MoyskladMappingException) {
            self::addToAssertionCount(1);
        }
    }

    public function testDatesAreParsedInUtc(): void
    {
        $dto = (new MoyskladCatalogMapper())->mapEmployee([
            'id' => 'emp-2',
            'name' => 'Петров Пётр',
            'hireDate' => '2026-05-20 23:30:00+03:00',
        ]);

        self::assertSame('UTC', $dto->hireDate->getTimezone()->getName());
        self::assertSame('2026-05-20', $dto->hireDate->format('Y-m-d'));
    }
}
