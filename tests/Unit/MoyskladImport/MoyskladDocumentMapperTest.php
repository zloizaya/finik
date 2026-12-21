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

use App\Module\MoyskladImport\Application\Mapper\MoyskladDocumentMapper;
use App\Module\MoyskladImport\Domain\Exception\MoyskladMappingException;
use Codeception\Test\Unit;

final class MoyskladDocumentMapperTest extends Unit
{
    private MoyskladDocumentMapper $mapper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mapper = new MoyskladDocumentMapper();
    }

    public function testMapsInvoiceOutToReceivable(): void
    {
        $dto = $this->mapper->mapInvoice([
            'id' => 'inv-1',
            'name' => 'Счёт №1',
            'agent' => ['meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/counterparty/cp-1']],
            'organization' => ['meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/organization/org-1']],
            'contract' => ['meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/contract/con-1']],
            'moment' => '2026-04-15 10:00:00',
            'paymentPlannedMoment' => '2026-04-20 00:00:00',
            'sum' => 1234.56,
            'currency' => ['isoCode' => 'RUB'],
            'description' => 'Тестовый счёт',
        ], 'receivable');

        $this->assertSame('inv-1', $dto->externalId);
        $this->assertSame('Счёт №1', $dto->number);
        $this->assertSame('receivable', $dto->kind);
        $this->assertSame('cp-1', $dto->counterpartyExternalId);
        $this->assertSame('org-1', $dto->organizationExternalId);
        $this->assertSame('con-1', $dto->contractExternalId);
        $this->assertSame('2026-04-15', $dto->issuedAt->format('Y-m-d'));
        $this->assertSame('2026-04-20', $dto->dueAt?->format('Y-m-d'));
        $this->assertSame(123456, $dto->amountKopecks);
        $this->assertSame('RUB', $dto->currency);
        $this->assertSame('Тестовый счёт', $dto->description);
        $this->assertSame(64, strlen($dto->hash));
    }

    public function testMapsInvoiceInToPayable(): void
    {
        $dto = $this->mapper->mapInvoice([
            'id' => 'inv-2',
            'number' => 'ВХ-2',
            'agent' => ['id' => 'cp-2'],
            'moment' => '2026-05-01 09:00:00+03:00',
            'sum' => '1000.00',
            'currency' => 'USD',
            'rate' => ['value' => 90.5],
        ], 'payable');

        $this->assertSame('payable', $dto->kind);
        $this->assertSame('ВХ-2', $dto->number);
        $this->assertSame('cp-2', $dto->counterpartyExternalId);
        $this->assertSame('2026-05-01', $dto->issuedAt->format('Y-m-d'));
        $this->assertSame(100000, $dto->amountKopecks);
        $this->assertSame('USD', $dto->currency);
        $this->assertSame(9050, $dto->exchangeRateKopecksPerUnit);
    }

    public function testMapsPaymentInWithVatAndNames(): void
    {
        $dto = $this->mapper->mapPayment([
            'id' => 'pay-1',
            'sum' => 500.25,
            'currency' => ['isoCode' => 'USD'],
            'rate' => ['value' => 90.5],
            'moment' => '2026-04-15 12:30:00+03:00',
            'description' => 'Оплата по счёту',
            'counterparty' => ['meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/counterparty/cp-3']],
            'organization' => ['meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/organization/org-3'], 'name' => 'ООО Орг'],
            'store' => ['meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/store/store-3'], 'name' => 'Основной склад'],
            'project' => ['meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/project/prj-3']],
            'vat' => 20,
            'vatIncluded' => false,
        ]);

        $this->assertSame('pay-1', $dto->externalId);
        $this->assertSame(50025, $dto->amountKopecks);
        $this->assertSame('USD', $dto->currency);
        $this->assertSame(9050, $dto->exchangeRateKopecksPerUnit);
        $this->assertSame('2026-04-15', $dto->date->format('Y-m-d'));
        $this->assertSame('Оплата по счёту', $dto->description);
        $this->assertSame('cp-3', $dto->counterpartyExternalId);
        $this->assertSame('org-3', $dto->organizationExternalId);
        $this->assertSame('ООО Орг', $dto->organizationName);
        $this->assertSame('store-3', $dto->storeExternalId);
        $this->assertSame('Основной склад', $dto->storeName);
        $this->assertSame('prj-3', $dto->projectExternalId);
        $this->assertSame(20, $dto->vatRate);
        $this->assertFalse($dto->vatIncluded);
        $this->assertSame(64, strlen($dto->hash));
    }

    public function testDefaultVatIncludedAndHashChangesWithAmount(): void
    {
        $raw = [
            'id' => 'pay-2',
            'sum' => 10,
            'moment' => '2026-04-15 12:30:00',
        ];

        $first = $this->mapper->mapPayment($raw);
        $second = $this->mapper->mapPayment(['sum' => 11] + $raw);

        $this->assertTrue($first->vatIncluded);
        $this->assertSame('RUB', $first->currency);
        $this->assertNotSame($first->hash, $second->hash);
    }

    public function testRejectsMissingIdOrSum(): void
    {
        foreach ([['sum' => 10], ['id' => 'pay-3']] as $raw) {
            try {
                $this->mapper->mapPayment($raw);
                $this->fail('Ожидалась ошибка маппинга');
            } catch (MoyskladMappingException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
