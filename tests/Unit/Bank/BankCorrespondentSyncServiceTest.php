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

namespace App\Tests\Unit\Bank;

use App\Module\Bank\Application\Service\BankCorrespondentSyncService;
use App\Module\Bank\Application\Service\BankProviderRegistry;
use App\Module\Bank\Domain\Entity\BankConnection;
use App\Module\Bank\Domain\Entity\BankSyncLog;
use App\Module\Bank\Domain\Repository\BankConnectionRepositoryInterface;
use App\Module\Bank\Domain\Repository\BankSyncLogRepositoryInterface;
use App\Module\Bank\Domain\Service\BankAccessToken;
use App\Module\Bank\Domain\Service\BankPartyClassifier;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Bank\Domain\Service\BankCorrespondentDto;
use App\Module\Bank\Domain\Service\BankCredentials;
use App\Module\Bank\Domain\Service\BankProviderInterface;
use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contact\Domain\Service\ContactServiceInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Application\Service\CounterpartyRequisiteSynchronizer;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRequisiteRepositoryInterface;
use Codeception\Test\Unit;
use Psr\Log\LoggerInterface;

final class BankCorrespondentSyncServiceTest extends Unit
{
    public function testResolvesExistingCounterpartyByInnWhenExternalIdMisses(): void
    {
        $existing = new Counterparty(null, 'Старое имя', '7707083893');

        $connectionRepository = $this->createMock(BankConnectionRepositoryInterface::class);
        $connectionRepository->method('findById')->willReturn($this->connection());

        $counterpartyRepository = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterpartyRepository->method('findByExternalId')->willReturn(null);
        $counterpartyRepository->expects($this->once())
            ->method('findByInn')
            ->with('7707083893')
            ->willReturn($existing);
        $counterpartyRepository->expects($this->once())
            ->method('save')
            ->with($existing);

        $service = $this->service(
            $connectionRepository,
            $counterpartyRepository,
            new BankCorrespondentDto(
                externalId: 'modulbank:contragent:abc',
                name: 'Новое имя',
                inn: '7707083893',
            ),
        );

        $result = $service->syncCorrespondents(1);

        $this->assertSame('success', $result->getStatus());
        $this->assertSame(0, $result->getCreated());
        $this->assertSame(1, $result->getUpdated());
        $this->assertSame(0, $result->getFailed());
        $this->assertSame('Новое имя', $existing->getName());
        $this->assertSame('modulbank:contragent:abc', $existing->getExternalId());
    }

    public function testCreatesCounterpartyWhenInnIsUnknown(): void
    {
        $connectionRepository = $this->createMock(BankConnectionRepositoryInterface::class);
        $connectionRepository->method('findById')->willReturn($this->connection());

        $counterpartyRepository = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterpartyRepository->method('findByExternalId')->willReturn(null);
        $counterpartyRepository->method('findByInn')->willReturn(null);

        $saved = null;
        $counterpartyRepository->expects($this->once())
            ->method('save')
            ->willReturnCallback(static function (Counterparty $counterparty) use (&$saved): void {
                $saved = $counterparty;
            });

        $service = $this->service(
            $connectionRepository,
            $counterpartyRepository,
            new BankCorrespondentDto(
                externalId: 'modulbank:contragent:def',
                name: 'ООО Новая компания',
                inn: '7701234567',
            ),
        );

        $result = $service->syncCorrespondents(1);

        $this->assertSame('success', $result->getStatus());
        $this->assertSame(1, $result->getCreated());
        $this->assertSame(0, $result->getUpdated());
        $this->assertSame(0, $result->getFailed());
        $this->assertInstanceOf(Counterparty::class, $saved);
        $this->assertSame('ООО Новая компания', $saved->getName());
        $this->assertSame('7701234567', $saved->getInn());
        $this->assertSame('modulbank:contragent:def', $saved->getExternalId());
    }

    public function testSkipsCounterpartyWithoutIdentity(): void
    {
        $connectionRepository = $this->createMock(BankConnectionRepositoryInterface::class);
        $connectionRepository->method('findById')->willReturn($this->connection());

        $counterpartyRepository = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterpartyRepository->expects($this->never())->method('save');

        $service = $this->service(
            $connectionRepository,
            $counterpartyRepository,
            new BankCorrespondentDto(name: 'Без ИНН'),
        );

        $result = $service->syncCorrespondents(1);

        $this->assertSame('partial', $result->getStatus());
        $this->assertSame(0, $result->getCreated());
        $this->assertSame(0, $result->getUpdated());
        $this->assertSame(1, $result->getFailed());
    }

    public function testCreatesContactForIndividualAndDoesNotCreateCounterparty(): void
    {
        $connectionRepository = $this->createMock(BankConnectionRepositoryInterface::class);
        $connectionRepository->method('findById')->willReturn($this->connection());

        $counterpartyRepository = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterpartyRepository->expects($this->never())->method('save');

        $contactRepository = $this->createMock(ContactRepositoryInterface::class);
        $contactRepository->expects($this->once())
            ->method('findByFullName')
            ->with('Петров Пётр')
            ->willReturn(null);

        $contactService = $this->createMock(ContactServiceInterface::class);
        $contactService->expects($this->once())
            ->method('create')
            ->with('Петров Пётр')
            ->willReturn(new Contact('Петров Пётр'));

        $service = $this->serviceWith(
            $connectionRepository,
            $counterpartyRepository,
            $contactRepository,
            $contactService,
            new BankCorrespondentDto(
                externalId: 'modulbank:contragent:person',
                name: 'Петров Пётр',
            ),
        );

        $result = $service->syncCorrespondents(1);

        $this->assertSame('success', $result->getStatus());
        $this->assertSame(0, $result->getCreated());
        $this->assertSame(0, $result->getUpdated());
        $this->assertSame(1, $result->getContactsCreated());
        $this->assertSame(0, $result->getContactsUpdated());
        $this->assertSame(0, $result->getFailed());
    }

    public function testDryRunCountsIndividualContactWithoutPersisting(): void
    {
        $connectionRepository = $this->createMock(BankConnectionRepositoryInterface::class);
        $connectionRepository->method('findById')->willReturn($this->connection());

        $counterpartyRepository = $this->createMock(CounterpartyRepositoryInterface::class);
        $counterpartyRepository->expects($this->never())->method('save');

        $contactRepository = $this->createMock(ContactRepositoryInterface::class);
        $contactRepository->method('findByFullName')->willReturn(null);

        $contactService = $this->createMock(ContactServiceInterface::class);
        $contactService->expects($this->never())->method('create');

        $service = $this->serviceWith(
            $connectionRepository,
            $counterpartyRepository,
            $contactRepository,
            $contactService,
            new BankCorrespondentDto(
                externalId: 'modulbank:contragent:person-dry',
                name: 'Сидоров Сидор',
            ),
        );

        $result = $service->syncCorrespondents(1, true);

        $this->assertSame(0, $result->getCreated());
        $this->assertSame(1, $result->getContactsCreated());
    }

    private function connection(): BankConnection
    {
        return new BankConnection(
            'modulbank',
            1,
            '40702810570010391067',
        );
    }

    private function service(
        BankConnectionRepositoryInterface $connectionRepository,
        CounterpartyRepositoryInterface $counterpartyRepository,
        BankCorrespondentDto ...$correspondents,
    ): BankCorrespondentSyncService {
        return $this->serviceWith(
            $connectionRepository,
            $counterpartyRepository,
            $this->createMock(ContactRepositoryInterface::class),
            $this->createMock(ContactServiceInterface::class),
            ...$correspondents,
        );
    }

    private function serviceWith(
        BankConnectionRepositoryInterface $connectionRepository,
        CounterpartyRepositoryInterface $counterpartyRepository,
        ContactRepositoryInterface $contactRepository,
        ContactServiceInterface $contactService,
        BankCorrespondentDto ...$correspondents,
    ): BankCorrespondentSyncService {
        $provider = $this->createMock(BankProviderInterface::class);
        $provider->method('getCode')->willReturn('modulbank');
        $provider->method('authenticate')->willReturn(new BankAccessToken('token'));
        $provider->method('fetchCorrespondents')->willReturn($correspondents);

        $connectionService = $this->createMock(BankConnectionServiceInterface::class);
        $connectionService->method('decryptCredentials')->willReturn(new BankCredentials([]));

        $syncLogRepository = $this->createMock(BankSyncLogRepositoryInterface::class);
        $syncLogRepository->expects($this->once())
            ->method('save')
            ->with($this->isInstanceOf(BankSyncLog::class));

        return new BankCorrespondentSyncService(
            $connectionRepository,
            $syncLogRepository,
            new BankProviderRegistry($provider),
            $connectionService,
            $counterpartyRepository,
            new BankPartyClassifier(),
            $contactRepository,
            $contactService,
            $this->createMock(LoggerInterface::class),
            new CounterpartyRequisiteSynchronizer(
                $this->createMock(CounterpartyRequisiteRepositoryInterface::class),
                $counterpartyRepository,
            ),
        );
    }
}
