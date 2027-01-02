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

use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Counterparty\Application\Service\CounterpartyEnrichmentService;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Enum\CounterpartyStatus;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyValidationException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\DaData\Domain\Enum\PartyStatus;
use App\Module\DaData\Domain\Service\DaDataClientInterface;
use App\Module\DaData\Domain\ValueObject\PartySuggestion;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class CounterpartyEnrichmentServiceTest extends Unit
{
    private CounterpartyRepositoryInterface $repository;
    private DaDataClientInterface $client;
    private AuditServiceInterface $audit;
    private CounterpartyEnrichmentService $service;

    protected function _before(): void
    {
        $this->repository = $this->createMock(CounterpartyRepositoryInterface::class);
        $this->client = $this->createMock(DaDataClientInterface::class);
        $this->audit = $this->createMock(AuditServiceInterface::class);

        $this->service = new CounterpartyEnrichmentService(
            $this->repository,
            $this->client,
            $this->audit,
        );
    }

    public function testEnrichFillsEmptyFieldsAndSetsDadataTimestamp(): void
    {
        $counterparty = $this->counterparty(10, ['inn' => '7701234567']);
        $this->repository->method('findById')->with(10)->willReturn($counterparty);
        $this->client->expects($this->once())
            ->method('findPartyByInn')
            ->with('7701234567')
            ->willReturn($this->suggestion());

        $this->repository->expects($this->once())->method('save')->with($counterparty);
        $this->audit->expects($this->once())->method('log');

        $result = $this->service->enrich(10);

        $this->assertTrue($result['enriched']);
        $this->assertSame('770101001', $counterparty->getKpp());
        $this->assertSame('1027700132195', $counterparty->getOgrn());
        $this->assertSame('62.01', $counterparty->getOkved());
        $this->assertSame('г. Москва, ул. Ленина, д. 5', $counterparty->getLegalAddress());
        $this->assertSame('Иванов Иван Иванович', $counterparty->getDirectorName());
        $this->assertSame(CounterpartyStatus::Active, $counterparty->getStatus());
        $this->assertNotNull($counterparty->getDadataSyncedAt());
        $this->assertSame('ООО Ромашка', $counterparty->getName());
    }

    public function testEnrichWithoutInnThrowsValidationError(): void
    {
        $counterparty = $this->counterparty(11, ['inn' => null]);
        $this->repository->method('findById')->with(11)->willReturn($counterparty);

        $this->expectException(CounterpartyValidationException::class);
        $this->expectExceptionMessage('INN is required for enrichment.');

        $this->service->enrich(11);
    }

    public function testFreshCounterpartyIsSkippedWithoutCallingDaData(): void
    {
        $counterparty = $this->counterparty(12, [
            'inn' => '7701234567',
            'dadataSyncedAt' => new DateTimeImmutable('-1 hour'),
        ]);
        $this->repository->method('findById')->with(12)->willReturn($counterparty);
        $this->client->expects($this->never())->method('findPartyByInn');

        $result = $this->service->enrich(12);

        $this->assertFalse($result['enriched']);
        $this->assertSame('fresh', $result['reason']);
        $this->assertSame([], $result['changes']);
    }

    public function testForceOverwritesRequisitesButNotBankDetailsOrName(): void
    {
        $counterparty = $this->counterparty(13, [
            'inn' => '7701234567',
            'name' => 'Старое имя',
            'kpp' => '111111111',
            'ogrn' => '1111111111111',
            'accountNumber' => '40702810100000000099',
            'bankName' => 'ПАО Банк',
            'okved' => '00.00',
            'directorStatus' => 'Генеральный директор',
            'directorBasis' => 'Устава',
        ]);
        $this->repository->method('findById')->with(13)->willReturn($counterparty);
        $this->client->method('findPartyByInn')->willReturn($this->suggestion());

        $result = $this->service->enrich(13, true);

        $this->assertTrue($result['enriched']);
        $this->assertSame('770101001', $counterparty->getKpp());
        $this->assertSame('1027700132195', $counterparty->getOgrn());
        $this->assertSame('62.01', $counterparty->getOkved());
        $this->assertSame('Старое имя', $counterparty->getName());
        $this->assertSame('40702810100000000099', $counterparty->getAccountNumber());
        $this->assertSame('ПАО Банк', $counterparty->getBankName());
        $this->assertSame('Генеральный директор', $counterparty->getDirectorStatus());
        $this->assertSame('Устава', $counterparty->getDirectorBasis());
        $this->assertNotEmpty($result['changes']);
    }

    public function testMissingCounterpartyThrowsNotFound(): void
    {
        $this->repository->method('findById')->with(404)->willReturn(null);

        $this->expectException(CounterpartyNotFoundException::class);

        $this->service->enrich(404);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function counterparty(int $id, array $overrides = []): Counterparty
    {
        $counterparty = new Counterparty(
            name: $overrides['name'] ?? 'ООО Ромашка',
            inn: $overrides['inn'] ?? null,
            kpp: $overrides['kpp'] ?? null,
            ogrn: $overrides['ogrn'] ?? null,
            accountNumber: $overrides['accountNumber'] ?? null,
            bankName: $overrides['bankName'] ?? null,
            dadataSyncedAt: $overrides['dadataSyncedAt'] ?? null,
            okved: $overrides['okved'] ?? null,
            directorStatus: $overrides['directorStatus'] ?? null,
            directorBasis: $overrides['directorBasis'] ?? null,
        );

        $property = new ReflectionProperty(Counterparty::class, 'id');
        $property->setValue($counterparty, $id);

        return $counterparty;
    }

    private function suggestion(): PartySuggestion
    {
        return new PartySuggestion(
            name: 'ООО «Ромашка»',
            inn: '7701234567',
            kpp: '770101001',
            ogrn: '1027700132195',
            status: PartyStatus::Active,
            okved: '62.01',
            legalAddress: 'г. Москва, ул. Ленина, д. 5',
            actualAddress: null,
            directorName: 'Иванов Иван Иванович',
            raw: ['inn' => '7701234567'],
        );
    }
}
