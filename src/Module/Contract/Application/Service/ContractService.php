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

namespace App\Module\Contract\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Contract\Domain\Enum\ContractStatus;
use App\Module\Contract\Domain\Exception\ContractCannotBeTerminatedException;
use App\Module\Contract\Domain\Exception\ContractInvalidPeriodException;
use App\Module\Contract\Domain\Exception\ContractNotFoundException;
use App\Module\Contract\Domain\Exception\ContractNumberAlreadyExistsException;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Contact\Domain\Exception\ContactNotFoundException;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyRequisiteServiceInterface;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityRequisiteServiceInterface;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Event\AutomationEvent;
use App\Shared\Event\AutomationEventContext;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\ContractEvent;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function in_array;

final class ContractService implements ContractServiceInterface
{
    private const ENTITY_TYPE = 'contract';

    public function __construct(
        private readonly ContractRepositoryInterface $contractRepository,
        private readonly AuditServiceInterface $auditService,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ProjectRepositoryInterface $projectRepository,
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
        private readonly ContactRepositoryInterface $contactRepository,
        private readonly LegalEntityRepositoryInterface $legalEntityRepository,
        private readonly ?DepartmentRepositoryInterface $departmentRepository = null,
        private readonly ?LegalEntityRequisiteServiceInterface $requisites = null,
        private readonly ?CounterpartyRequisiteServiceInterface $counterpartyRequisites = null,
    ) {
    }

    public function findAll(?int $counterpartyId = null, ?string $status = null, ?int $expiringDays = null, bool $includeDeleted = false, ?int $departmentId = null): array
    {
        return $this->contractRepository->findAll($counterpartyId, $status, $expiringDays, $includeDeleted, $departmentId);
    }

    /**
     * @param list<int>|null $allowedProjectIds
     * @return PaginatedResult<Contract>
     */
    public function findPage(
        PaginationParams $params,
        ?int $counterpartyId = null,
        ?string $status = null,
        ?int $expiringDays = null,
        bool $includeDeleted = false,
        ?array $legalEntityFilter = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
    ): PaginatedResult {
        return $this->contractRepository->findPage(
            $params,
            $counterpartyId,
            $status,
            $expiringDays,
            $includeDeleted,
            $legalEntityFilter,
            $allowedProjectIds,
            $departmentId,
        );
    }

    public function findById(int $id): ?Contract
    {
        return $this->contractRepository->findById($id);
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        return $this->contractRepository->findByCounterparty($counterpartyId);
    }

    public function create(
        string $number,
        ?int $counterpartyId,
        DateTimeImmutable $signedAt,
        DateTimeImmutable $validFrom,
        ?DateTimeImmutable $validTo,
        ?int $amount,
        string $currency,
        string $subject,
        ?string $description,
        ?int $projectId = null,
        ?int $legalEntityId = null,
        ?int $departmentId = null,
        ?int $contactId = null,
        ?int $legalEntityRequisiteId = null,
        ?int $counterpartyRequisiteId = null,
    ): Contract {
        $this->assertRecipient($counterpartyId, $contactId);
        $this->assertValidPeriod($validFrom, $validTo);
        if ($amount !== null && $amount <= 0) {
            throw new \InvalidArgumentException('Contract amount must be positive.');
        }
        if ($this->contractRepository->existsNumber($counterpartyId, $contactId, $number)) {
            throw ContractNumberAlreadyExistsException::forNumber($number);
        }

        if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
            throw ProjectNotFoundException::forId($projectId);
        }

        if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
            throw LegalEntityNotFoundException::forId($legalEntityId);
        }
        // Юрлицо наследуется от контрагента, если не задано явно.
        if ($counterpartyId !== null) {
            $legalEntityId ??= $this->counterpartyRepository->findById($counterpartyId)?->getLegalEntityId();
        }

        $this->assertRequisite($legalEntityId, $legalEntityRequisiteId);
        $this->assertCounterpartyRequisite($counterpartyId, $counterpartyRequisiteId);
        $this->assertDepartment($departmentId);

        $contract = new Contract(
            number: trim($number),
            counterpartyId: $counterpartyId,
            signedAt: $signedAt,
            validFrom: $validFrom,
            validTo: $validTo,
            amount: $amount,
            currency: strtoupper(trim($currency)),
            subject: trim($subject),
            description: $this->nullableOrNull($description),
            projectId: $projectId,
            legalEntityId: $legalEntityId,
            contactId: $contactId,
            legalEntityRequisiteId: $legalEntityRequisiteId,
            counterpartyRequisiteId: $counterpartyRequisiteId,
        );
        $contract->changeDepartment($departmentId);
        $this->contractRepository->save($contract);

        $this->auditService->log(self::ENTITY_TYPE, (string) $contract->getId(), AuditAction::Create);
        $this->publishAutomation('contract.created', $contract, [], $this->automationSnapshot($contract));
        $this->publishExpiringIfNeeded($contract);

        return $contract;
    }

    public function update(int $id, array $fields): Contract
    {
        $contract = $this->requireContract($id);

        $before = $this->snapshot($contract);
        $automationBefore = $this->automationSnapshot($contract);
        if (array_key_exists('departmentId', $fields)) {
            $departmentId = $fields['departmentId'] === null ? null : (int) $fields['departmentId'];
            $this->assertDepartment($departmentId);
            $contract->changeDepartment($departmentId);
        }

        $previousCounterpartyId = $contract->getCounterpartyId();
        $counterpartyId = $contract->getCounterpartyId();
        $contactId = $contract->getContactId();
        if (array_key_exists('counterpartyId', $fields)) {
            $counterpartyId = $fields['counterpartyId'] === null || $fields['counterpartyId'] === ''
                ? null
                : (int) $fields['counterpartyId'];
        }
        if (array_key_exists('contactId', $fields)) {
            $contactId = $fields['contactId'] === null || $fields['contactId'] === ''
                ? null
                : (int) $fields['contactId'];
        }

        if (array_key_exists('counterpartyId', $fields) || array_key_exists('contactId', $fields)) {
            $this->assertRecipient($counterpartyId, $contactId);
            $contract->changeRecipient($counterpartyId, $contactId);
        }

        if (array_key_exists('number', $fields)) {
            $number = trim((string) $fields['number']);
            if ($this->contractRepository->existsNumber($counterpartyId, $contactId, $number, $id)) {
                throw ContractNumberAlreadyExistsException::forNumber($number);
            }
            $contract->changeNumber($number);
        }

        $signedAt = $contract->getSignedAt();
        $validFrom = $contract->getValidFrom();
        $validTo = $contract->getValidTo();

        $start = $this->makeDate($fields['validFrom'] ?? null);
        if ($start !== null) {
            $validFrom = $start;
        }
        $end = $this->makeDate($fields['validTo'] ?? null);
        if ($fields['validTo'] === null && array_key_exists('validTo', $fields)) {
            $validTo = null;
        } elseif ($end !== null) {
            $validTo = $end;
        }

        $signed = $this->makeDate($fields['signedAt'] ?? null);
        if ($signed !== null) {
            $signedAt = $signed;
        }

        $this->assertValidPeriod($validFrom, $validTo);

        $amount = array_key_exists('amount', $fields)
            ? ($fields['amount'] === null ? null : (int) $fields['amount'])
            : $contract->getAmount();
        if ($amount !== null && $amount <= 0) {
            throw new \InvalidArgumentException('Contract amount must be positive.');
        }

        $currency = array_key_exists('currency', $fields)
            ? strtoupper(trim((string) $fields['currency']))
            : $contract->getCurrency();
        $subject = array_key_exists('subject', $fields)
            ? trim((string) $fields['subject'])
            : $contract->getSubject();
        $description = array_key_exists('description', $fields)
            ? $this->nullableOrNull($fields['description'])
            : $contract->getDescription();

        if (array_key_exists('projectId', $fields)) {
            $projectId = $fields['projectId'] === null ? null : (int) $fields['projectId'];
            if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
                throw ProjectNotFoundException::forId($projectId);
            }

            $contract->changeProject($projectId);
        }

        if (array_key_exists('legalEntityId', $fields)) {
            $legalEntityId = $fields['legalEntityId'] === null || $fields['legalEntityId'] === ''
                ? null
                : (int) $fields['legalEntityId'];
            if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
                throw LegalEntityNotFoundException::forId($legalEntityId);
            }

            $contract->changeLegalEntity($legalEntityId);
            if (!array_key_exists('legalEntityRequisiteId', $fields)) {
                $contract->changeLegalEntityRequisiteId(null);
            }
        }

        if (array_key_exists('legalEntityRequisiteId', $fields)) {
            $legalEntityRequisiteId = $fields['legalEntityRequisiteId'] === null || $fields['legalEntityRequisiteId'] === ''
                ? null
                : (int) $fields['legalEntityRequisiteId'];
            $this->assertRequisite($contract->getLegalEntityId(), $legalEntityRequisiteId);
            $contract->changeLegalEntityRequisiteId($legalEntityRequisiteId);
        }

        if ($counterpartyId !== $previousCounterpartyId && !array_key_exists('counterpartyRequisiteId', $fields)) {
            $contract->changeCounterpartyRequisiteId(null);
        }
        if (array_key_exists('counterpartyRequisiteId', $fields)) {
            $counterpartyRequisiteId = $fields['counterpartyRequisiteId'] === null || $fields['counterpartyRequisiteId'] === ''
                ? null
                : (int) $fields['counterpartyRequisiteId'];
            $this->assertCounterpartyRequisite($contract->getCounterpartyId(), $counterpartyRequisiteId);
            $contract->changeCounterpartyRequisiteId($counterpartyRequisiteId);
        }

        $contract->changeDetails($signedAt, $validFrom, $validTo, $amount, $currency, $subject, $description);
        $this->contractRepository->save($contract);
        $this->auditUpdateWithDiff($contract, $before);
        $this->publishExpiringIfNeeded($contract, $automationBefore);

        return $contract;
    }

    public function activate(int $id): Contract
    {
        $contract = $this->requireContract($id);

        if (in_array($contract->getStatus(), [ContractStatus::TERMINATED->value], true)) {
            throw ContractCannotBeTerminatedException::create();
        }

        $automationBefore = $this->automationSnapshot($contract);
        $contract->activate();
        $this->contractRepository->save($contract);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $contract->getId(),
            AuditAction::Update,
            null,
            ['status' => ['from' => ContractStatus::DRAFT->value, 'to' => ContractStatus::ACTIVE->value]],
        );
        $this->publishAutomation(
            'contract.activated',
            $contract,
            $automationBefore,
            $this->automationSnapshot($contract),
        );

        return $contract;
    }

    public function terminate(int $id): Contract
    {
        $contract = $this->requireContract($id);

        if (!in_array($contract->getStatus(), [ContractStatus::ACTIVE->value, ContractStatus::EXPIRED->value], true)) {
            throw ContractCannotBeTerminatedException::create();
        }

        $statusBefore = $contract->getStatus();
        $automationBefore = $this->automationSnapshot($contract);
        $contract->terminate();
        $this->contractRepository->save($contract);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $contract->getId(),
            AuditAction::Update,
            null,
            ['status' => ['from' => $statusBefore, 'to' => ContractStatus::TERMINATED->value]],
        );
        $this->publishAutomation(
            'contract.terminated',
            $contract,
            $automationBefore,
            $this->automationSnapshot($contract),
        );

        return $contract;
    }

    public function changeStatus(int $id, ContractStatus $status): Contract
    {
        $contract = $this->requireContract($id);

        $statusBefore = $contract->getStatus();
        $automationBefore = $this->automationSnapshot($contract);
        $contract->changeStatus($status);
        $this->contractRepository->save($contract);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $contract->getId(),
            AuditAction::Update,
            null,
            ['status' => ['from' => $statusBefore, 'to' => $status->value]],
        );

        if ($status === ContractStatus::ACTIVE) {
            $this->publishAutomation(
                'contract.activated',
                $contract,
                $automationBefore,
                $this->automationSnapshot($contract),
            );
        } elseif ($status === ContractStatus::TERMINATED) {
            $this->publishAutomation(
                'contract.terminated',
                $contract,
                $automationBefore,
                $this->automationSnapshot($contract),
            );
        } elseif ($status === ContractStatus::EXPIRED) {
            $this->publishAutomation(
                'contract.expiring',
                $contract,
                $automationBefore,
                $this->automationSnapshot($contract),
            );
        }

        return $contract;
    }

    public function delete(int $id): void
    {
        $contract = $this->requireContract($id);
        $this->contractRepository->delete($contract);

        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
        $this->eventDispatcher->dispatch(new BusinessEvent(
            ContractEvent::DELETED,
            ['contractId' => $id],
            'contract:' . $id,
        ));
    }

    public function restore(int $id): void
    {
        $contract = $this->contractRepository->findWithDeleted($id);

        if ($contract === null) {
            throw ContractNotFoundException::forId($id);
        }

        $this->contractRepository->restore($contract);

        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);
    }

    private function assertRecipient(?int $counterpartyId, ?int $contactId): void
    {
        if ($counterpartyId === null && $contactId === null) {
            throw new \InvalidArgumentException('Contract requires a counterparty or a contact.');
        }

        if ($contactId !== null) {
            $contact = $this->contactRepository->findById($contactId);
            if ($contact === null) {
                throw ContactNotFoundException::forId($contactId);
            }
            if ($counterpartyId !== null && $contact->getCounterpartyId() !== $counterpartyId) {
                throw new \InvalidArgumentException('Contact does not belong to counterparty.');
            }
        }
    }

    private function assertValidPeriod(DateTimeImmutable $validFrom, ?DateTimeImmutable $validTo): void
    {
        if ($validTo !== null && $validFrom >= $validTo) {
            throw ContractInvalidPeriodException::create();
        }
    }

    private function requireContract(int $id): Contract
    {
        $contract = $this->contractRepository->findById($id);
        if ($contract === null) {
            throw ContractNotFoundException::forId($id);
        }

        return $contract;
    }

    private function makeDate(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return new DateTimeImmutable((string) $value);
    }

    private function nullableOrNull(mixed $value): ?string
    {
        if (\is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return null;
            }

            return $value;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function automationSnapshot(Contract $contract): array
    {
        $today = new DateTimeImmutable('today');
        $validTo = $contract->getValidTo();
        $daysLeft = $validTo === null ? null : (int) $today->diff($validTo)->format('%r%a');

        return [
            'id' => $contract->getId(),
            'number' => $contract->getNumber(),
            'counterpartyId' => $contract->getCounterpartyId(),
            'contactId' => $contract->getContactId(),
            'signedAt' => $contract->getSignedAt()->format('Y-m-d'),
            'validFrom' => $contract->getValidFrom()->format('Y-m-d'),
            'validTo' => $validTo?->format('Y-m-d'),
            'amount' => $contract->getAmount(),
            'currency' => $contract->getCurrency(),
            'subject' => $contract->getSubject(),
            'status' => $contract->getStatus(),
            'description' => $contract->getDescription(),
            'projectId' => $contract->getProjectId(),
            'legalEntityId' => $contract->getLegalEntityId(),
            'legalEntityRequisiteId' => $contract->getLegalEntityRequisiteId(),
            'counterpartyRequisiteId' => $contract->getCounterpartyRequisiteId(),
            'departmentId' => $contract->getDepartmentId(),
            'expiring' => $daysLeft !== null && $daysLeft >= 0 && $daysLeft <= 30,
            'daysLeft' => $daysLeft,
            'createdAt' => $contract->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $contract->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function publishAutomation(string $event, Contract $contract, array $before, array $after): void
    {
        $id = $contract->getId();
        if ($id === null) {
            return;
        }

        $this->eventDispatcher->dispatch(new AutomationEvent(
            entity: 'contract',
            event: $event,
            entityId: $id,
            legalEntityId: $contract->getLegalEntityId(),
            before: $before,
            after: $after,
            eventVersion: AutomationEvent::nextVersion(),
            occurredAt: new DateTimeImmutable(),
            causationChain: AutomationEventContext::chain(),
        ));
    }

    /**
     * @param array<string, mixed> $before
     */
    private function publishExpiringIfNeeded(Contract $contract, array $before = []): void
    {
        $snapshot = $this->automationSnapshot($contract);
        if (($snapshot['expiring'] ?? false) === true) {
            $this->publishAutomation('contract.expiring', $contract, $before, $snapshot);
        }
    }

    /**
     * @return array<string, scalar|null>
     */
    private function snapshot(Contract $contract): array
    {
        return [
            'number' => $contract->getNumber(),
            'counterpartyId' => $contract->getCounterpartyId(),
            'contactId' => $contract->getContactId(),
            'validFrom' => $contract->getValidFrom()->format('Y-m-d'),
            'validTo' => $contract->getValidTo()?->format('Y-m-d'),
            'amount' => $contract->getAmount(),
            'currency' => $contract->getCurrency(),
            'subject' => $contract->getSubject(),
            'description' => $contract->getDescription(),
        ];
    }

    /**
     * @param array<string, mixed> $before
     */
    private function auditUpdateWithDiff(Contract $contract, array $before): void
    {
        $changes = $this->auditService->diff($before, $this->snapshot($contract));

        if ($changes === []) {
            return;
        }

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $contract->getId(),
            AuditAction::Update,
            null,
            $changes,
        );
    }
    private function assertRequisite(?int $legalEntityId, ?int $requisiteId): void
    {
        if ($requisiteId === null) {
            return;
        }
        if ($legalEntityId === null || $this->requisites?->resolve($legalEntityId, $requisiteId) === null) {
            throw new \InvalidArgumentException('Legal entity requisite does not belong to legal entity.');
        }
    }

    private function assertCounterpartyRequisite(?int $counterpartyId, ?int $requisiteId): void
    {
        if ($requisiteId === null) {
            return;
        }
        if ($counterpartyId === null || $this->counterpartyRequisites?->resolve($counterpartyId, $requisiteId) === null) {
            throw new \InvalidArgumentException('Counterparty requisite does not belong to counterparty.');
        }
    }

    private function assertDepartment(?int $departmentId): void
    {
        if ($departmentId !== null && $this->departmentRepository?->findById($departmentId) === null) {
            throw DepartmentValidationException::invalidField('departmentId');
        }
    }

}