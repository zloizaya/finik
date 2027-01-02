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

use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Application\Service\CounterpartyMergeService;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Exception\CounterpartyConflictException;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyValidationException;
use App\Module\Counterparty\Domain\Repository\CounterpartyMergeLogRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRequisiteRepositoryInterface;
use App\Module\Crm\Domain\Repository\CrmEventRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Repository\ScheduledPaymentRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Vat\Domain\Repository\VatInvoiceRepositoryInterface;
use Codeception\Test\Unit;
use Cycle\Database\DatabaseInterface;
use ReflectionProperty;

final class CounterpartyMergeServiceTest extends Unit
{
    private CounterpartyRepositoryInterface $counterparties;
    private CounterpartyMergeService $service;

    protected function _before(): void
    {
        $this->counterparties = $this->createMock(CounterpartyRepositoryInterface::class);

        $this->service = new CounterpartyMergeService(
            $this->counterparties,
            $this->createMock(CounterpartyMergeLogRepositoryInterface::class),
            $this->createMock(TransactionRepositoryInterface::class),
            $this->createMock(ContractRepositoryInterface::class),
            $this->createMock(InvoiceRepositoryInterface::class),
            $this->createMock(VatInvoiceRepositoryInterface::class),
            $this->createMock(ScheduledPaymentRepositoryInterface::class),
            $this->createMock(PaymentRequestRepositoryInterface::class),
            $this->createMock(ProjectRepositoryInterface::class),
            $this->createMock(AttachmentRepositoryInterface::class),
            $this->createMock(CrmEventRepositoryInterface::class),
            $this->createMock(AuditServiceInterface::class),
            $this->createMock(DatabaseInterface::class),
            $this->createMock(CounterpartyRequisiteRepositoryInterface::class),
        );
    }

    public function testRejectsSameCounterparty(): void
    {
        $this->expectException(CounterpartyValidationException::class);
        $this->expectExceptionMessage('Canonical and merged counterparties must be different.');

        $this->service->merge(1, 1);
    }

    public function testCanonicalNotFound(): void
    {
        $this->counterparties->method('findById')->with(1)->willReturn(null);

        $this->expectException(CounterpartyNotFoundException::class);

        $this->service->merge(1, 2);
    }

    public function testCanonicalAlreadyMerged(): void
    {
        $canonical = $this->counterparty(1);
        $canonical->markMergedInto(5);
        $this->counterparties->method('findById')->with(1)->willReturn($canonical);

        $this->expectException(CounterpartyConflictException::class);
        $this->expectExceptionMessage('Canonical counterparty with id 1 is merged.');

        $this->service->merge(1, 2);
    }

    public function testMergedCounterpartyNotFound(): void
    {
        $this->counterparties->method('findById')->with(1)->willReturn($this->counterparty(1));
        $this->counterparties->method('findWithDeleted')->with(2)->willReturn(null);

        $this->expectException(CounterpartyNotFoundException::class);

        $this->service->merge(1, 2);
    }

    public function testDeletedCounterpartyCannotBeMerged(): void
    {
        $this->counterparties->method('findById')->with(1)->willReturn($this->counterparty(1));
        $merged = $this->counterparty(2);
        $merged->markDeleted();
        $this->counterparties->method('findWithDeleted')->with(2)->willReturn($merged);

        $this->expectException(CounterpartyValidationException::class);
        $this->expectExceptionMessage('Cannot merge deleted counterparty.');

        $this->service->merge(1, 2);
    }

    public function testAlreadyMergedCounterpartyCannotBeMergedAgain(): void
    {
        $this->counterparties->method('findById')->with(1)->willReturn($this->counterparty(1));
        $merged = $this->counterparty(2);
        $merged->markMergedInto(9);
        $this->counterparties->method('findWithDeleted')->with(2)->willReturn($merged);

        $this->expectException(CounterpartyConflictException::class);
        $this->expectExceptionMessage('Counterparty with id 2 is already merged.');

        $this->service->merge(1, 2);
    }

    private function counterparty(int $id): Counterparty
    {
        $counterparty = new Counterparty(name: 'ООО Тест');
        $property = new ReflectionProperty(Counterparty::class, 'id');
        $property->setValue($counterparty, $id);

        return $counterparty;
    }
}
