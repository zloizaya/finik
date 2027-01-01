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

use App\Module\Bank\Application\Service\BankStatementMappingService;
use App\Module\Bank\Domain\Exception\BankInvalidOperationException;
use App\Module\Bank\Domain\Service\BankOperationDto;
use App\Module\Bank\Domain\Service\BankPartyClassifier;
use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contact\Domain\Service\ContactServiceInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

use function array_filter;
use function array_values;

final class BankStatementMappingServiceTest extends Unit
{
    private BankStatementMappingService $service;

    private FakeCounterpartyRepository $repository;

    private ContactRepositoryInterface $contactRepository;

    private ContactServiceInterface $contactService;

    protected function _before(): void
    {
        $this->repository = new FakeCounterpartyRepository();
        $this->contactRepository = $this->createMock(ContactRepositoryInterface::class);
        $this->contactService = $this->createMock(ContactServiceInterface::class);
        $this->service = new BankStatementMappingService(
            $this->repository,
            new BankPartyClassifier(),
            $this->contactRepository,
            $this->contactService,
        );
    }

    public function testPositiveAmountMapsToIncomeWithPayer(): void
    {
        $operation = new BankOperationDto(
            'op-1',
            new DateTimeImmutable('2026-09-01'),
            1500,
            payerName: 'ООО Покупатель',
            payerInn: '7701000001',
        );

        $mapped = $this->service->mapOperation($operation);

        $this->assertSame(Transaction::TYPE_INCOME, $mapped->getTransactionType());
        $this->assertSame(1, $mapped->getCounterpartyId());
    }

    public function testNegativeAmountMapsToExpenseWithRecipient(): void
    {
        $operation = new BankOperationDto(
            'op-2',
            new DateTimeImmutable('2026-09-01'),
            -2500,
            recipientName: 'ООО Ромашка',
            recipientInn: '7701000002',
        );

        $mapped = $this->service->mapOperation($operation);

        $this->assertSame(Transaction::TYPE_EXPENSE, $mapped->getTransactionType());
        $this->assertSame(1, $mapped->getCounterpartyId());
    }

    public function testZeroAmountThrows(): void
    {
        $operation = new BankOperationDto(
            'op-3',
            new DateTimeImmutable('2026-09-01'),
            0,
            recipientName: 'ООО Ромашка',
        );

        $this->expectException(BankInvalidOperationException::class);
        $this->service->mapOperation($operation);
    }

    public function testOperationWithoutPartyLeavesCounterpartyNull(): void
    {
        $operation = new BankOperationDto('op-4', new DateTimeImmutable('2026-09-01'), -500);

        $mapped = $this->service->mapOperation($operation);

        $this->assertSame(Transaction::TYPE_EXPENSE, $mapped->getTransactionType());
        $this->assertNull($mapped->getCounterpartyId());
        $this->assertNull($mapped->getContactId());
    }

    public function testIndividualMapsToContactInsteadOfCounterparty(): void
    {
        $contact = new Contact('Иванов Иван');
        $this->setContactId($contact, 7);

        $this->contactRepository->method('findByFullName')
            ->with('Иванов Иван')
            ->willReturn(null);
        $this->contactService->expects($this->once())
            ->method('create')
            ->with('Иванов Иван')
            ->willReturn($contact);

        $operation = new BankOperationDto(
            'op-6',
            new DateTimeImmutable('2026-09-01'),
            -300,
            recipientName: 'Иванов Иван',
            recipientInn: '770700000012',
        );

        $mapped = $this->service->mapOperation($operation);

        $this->assertNull($mapped->getCounterpartyId());
        $this->assertSame(7, $mapped->getContactId());
        $this->assertFalse($this->repository->savedNew);
    }

    public function testExistingContactIsReusedByFullName(): void
    {
        $contact = new Contact('Петров Пётр');
        $this->setContactId($contact, 8);
        $this->contactRepository->method('findByFullName')
            ->with('Петров Пётр')
            ->willReturn($contact);
        $this->contactService->expects($this->never())->method('create');

        $operation = new BankOperationDto(
            'op-7',
            new DateTimeImmutable('2026-09-01'),
            1000,
            payerName: 'Петров Пётр',
        );

        $mapped = $this->service->mapOperation($operation);

        $this->assertSame(8, $mapped->getContactId());
        $this->assertNull($mapped->getCounterpartyId());
    }

    public function testExistingCounterpartyIsReused(): void
    {
        $existing = new Counterparty('ext-1', 'ООО Ромашка', '7701000003');
        $this->setId($existing, 42);

        $this->repository->known[] = $existing;

        $operation = new BankOperationDto(
            'op-5',
            new DateTimeImmutable('2026-09-01'),
            -300,
            recipientName: 'ООО Ромашка',
            recipientInn: '7701000003',
        );

        $mapped = $this->service->mapOperation($operation);

        $this->assertSame(42, $mapped->getCounterpartyId());
        $this->assertFalse($this->repository->savedNew);
    }

    public function testSanitizeCollapsesWhitespace(): void
    {
        $this->assertSame('Оплата аренды за сентябрь', $this->service->sanitize("Оплата аренды\r\nза  сентябрь"));
        $this->assertNull($this->service->sanitize('   '));
        $this->assertNull($this->service->sanitize(null));
        $this->assertSame('x y', $this->service->sanitize("  x \t y  "));
    }

    private function setId(Counterparty $counterparty, int $id): void
    {
        $property = new ReflectionProperty(Counterparty::class, 'id');
        $property->setValue($counterparty, $id);
    }

    private function setContactId(Contact $contact, int $id): void
    {
        $property = new ReflectionProperty(Contact::class, 'id');
        $property->setValue($contact, $id);
    }
}

/**
 * Фейковый репозиторий: выдаёт известных контрагентов, а новые
 * «сохраняет», присваивая стабильный id через рефлексию.
 */
final class FakeCounterpartyRepository implements CounterpartyRepositoryInterface
{
    /** @var list<Counterparty> */
    public array $known = [];

    public bool $savedNew = false;

    private int $nextId = 1;

    public function findById(int $id): ?Counterparty
    {
        return null;
    }

    public function findWithDeleted(int $id): ?Counterparty
    {
        return $this->findById($id);
    }

    public function findByExternalId(?string $externalId): ?Counterparty
    {
        foreach ($this->known as $counterparty) {
            if ($counterparty->getExternalId() === $externalId) {
                return $counterparty;
            }
        }

        return null;
    }

    public function findByInn(?string $inn): ?Counterparty
    {
        foreach ($this->known as $counterparty) {
            if ($counterparty->getInn() === $inn) {
                return $counterparty;
            }
        }

        return null;
    }

    public function findByOgrn(?string $ogrn): ?Counterparty
    {
        return null;
    }

    public function findMergeCandidates(?string $inn, ?string $ogrn, ?string $name): array
    {
        return [];
    }

    public function findAllActive(): array
    {
        return $this->known;
    }

    public function findByMergedInto(int $canonicalId): array
    {
        return [];
    }

    public function isMerged(int $id): bool
    {
        return false;
    }

    public function findByName(?string $name): ?Counterparty
    {
        foreach ($this->known as $counterparty) {
            if ($counterparty->getName() === $name) {
                return $counterparty;
            }
        }

        return null;
    }

    public function findByPhone(?string $phone): ?Counterparty
    {
        return null;
    }

    public function findByEmail(?string $email): ?Counterparty
    {
        foreach ($this->known as $counterparty) {
            if ($email !== null && $counterparty->getEmail() === $email) {
                return $counterparty;
            }
        }

        return null;
    }

    public function existsEmail(string $email, ?int $exceptId = null): bool
    {
        return $this->findByEmail($email) !== null;
    }

    public function findByCompositeKey(?string $inn, ?string $accountNumber): ?Counterparty
    {
        foreach ($this->known as $counterparty) {
            if ($counterparty->getInn() === $inn && $counterparty->getAccountNumber() === $accountNumber) {
                return $counterparty;
            }
        }

        return null;
    }

    public function save(Counterparty $counterparty): void
    {
        if ($counterparty->getId() !== null) {
            return;
        }

        $this->savedNew = true;
        $this->setId($counterparty, $this->nextId++);
        $this->known[] = $counterparty;
    }

    /**
     * @return PaginatedResult<Counterparty>
     */
    public function searchPage(
        PaginationParams $params,
        string $query,
        ?string $role = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
    ): PaginatedResult {
        return PaginatedResult::empty($params->page, $params->perPage);
    }

    public function delete(Counterparty $counterparty): void
    {
        $this->known = array_values(
            array_filter($this->known, static fn (Counterparty $item): bool => $item !== $counterparty),
        );
    }

    public function restore(Counterparty $counterparty): void
    {
        // Мягкое удаление в фейке не моделируется.
    }

    public function resolveForOperation(?string $inn, ?string $name, ?string $email = null, ?string $ogrn = null): ?Counterparty
    {
        if ($inn !== null) {
            $found = $this->findByInn($inn);
            if ($found !== null) {
                return $found;
            }
        }

        return $name !== null ? $this->findByName($name) : null;
    }

    public function deleteAll(): void
    {
        $this->known = [];
    }

    private function setId(Counterparty $counterparty, int $id): void
    {
        $property = new ReflectionProperty(Counterparty::class, 'id');
        $property->setValue($counterparty, $id);
    }
}