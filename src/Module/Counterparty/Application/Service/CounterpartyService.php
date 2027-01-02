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

namespace App\Module\Counterparty\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Enum\CounterpartyStatus;
use App\Module\Counterparty\Domain\Exception\CounterpartyConflictException;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyValidationException;
use App\Module\Counterparty\Domain\Exception\DuplicateCounterpartyException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Event\AutomationEvent;
use App\Shared\Event\AutomationEventContext;
use App\Shared\Event\BusinessEvent;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Exception\CustomFieldValidationException;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;
use App\Shared\Event\CounterpartyEvent;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function trim;

final class CounterpartyService implements CounterpartyServiceInterface
{
    private const ENTITY_TYPE = 'counterparty';

    public function __construct(
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
        private readonly AuditServiceInterface $auditService,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly LegalEntityRepositoryInterface $legalEntityRepository,
        private readonly CustomFieldServiceInterface $customFields,
        private readonly DatabaseInterface $database,
        private readonly CounterpartyRequisiteSynchronizer $requisiteSynchronizer,
    ) {
    }

    public function create(
        string $name,
        ?string $inn = null,
        ?string $kpp = null,
        ?string $ogrn = null,
        ?string $accountNumber = null,
        ?string $bankName = null,
        ?string $bik = null,
        ?string $correspondentAccount = null,
        bool $isCustomer = false,
        bool $isSupplier = false,
        ?int $creditLimit = null,
        ?int $paymentTermDays = null,
        ?string $notes = null,
        ?int $legalEntityId = null,
        ?string $email = null,
        ?string $phone = null,
        ?int $responsibleUserId = null,
        bool $isAvailableForAll = true,
        ?array $customFields = null,
        ?string $okved = null,
        ?string $legalAddress = null,
        ?string $actualAddress = null,
        ?string $directorName = null,
        ?string $externalId = null,
        ?string $status = null,
        ?string $directorStatus = null,
        ?string $directorBasis = null,
    ): Counterparty {
        if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
            throw LegalEntityNotFoundException::forId($legalEntityId);
        }

        $email = $this->nullableOrNull($email);
        if ($email !== null && $this->counterpartyRepository->existsEmail($email)) {
            throw DuplicateCounterpartyException::forEmail($email);
        }

        $inn = $this->nullableOrNull($inn);
        $kpp = $this->nullableOrNull($kpp);
        $ogrn = $this->nullableOrNull($ogrn);
        $this->assertRequisites($inn, $kpp, $ogrn);

        $customFieldValues = $this->customFields->validateForCreate(
            CustomFieldEntityType::Counterparty,
            $this->customFieldInput($customFields),
        );

        $counterparty = new Counterparty(
            $this->nullableOrNull($externalId),
            trim($name),
            $inn,
            $kpp,
            $ogrn,
            $this->nullableOrNull($accountNumber),
            $this->nullableOrNull($bankName),
            $this->nullableOrNull($bik),
            $this->nullableOrNull($correspondentAccount),
            null,
            null,
            $isCustomer,
            $isSupplier,
            $creditLimit,
            $paymentTermDays,
            $this->nullableOrNull($notes),
            $legalEntityId,
            $email,
            $this->nullableOrNull($phone),
            responsibleUserId: $responsibleUserId,
            isAvailableForAll: $isAvailableForAll,
            okved: $this->nullableOrNull($okved),
            legalAddress: $this->nullableOrNull($legalAddress),
            actualAddress: $this->nullableOrNull($actualAddress),
            directorName: $this->nullableOrNull($directorName),
            directorStatus: $this->nullableOrNull($directorStatus),
            directorBasis: $this->nullableOrNull($directorBasis),
            status: $status !== null ? CounterpartyStatus::from($status)->value : CounterpartyStatus::Active->value,
        );

        $this->database->transaction(function () use (
            $counterparty,
            $customFieldValues,
            $accountNumber,
            $bankName,
            $bik,
            $correspondentAccount,
        ): void {
            $this->counterpartyRepository->save($counterparty);
            $counterpartyId = $counterparty->getId();
            if ($counterpartyId !== null) {
                $this->requisiteSynchronizer->syncFromLegacyBankFields(
                    $counterpartyId,
                    $accountNumber,
                    $bankName,
                    $bik,
                    $correspondentAccount,
                );
                if ($customFieldValues !== []) {
                    $this->customFields->saveValues(
                        CustomFieldEntityType::Counterparty,
                        $counterpartyId,
                        $customFieldValues,
                    );
                }
            }
        });

        $this->auditService->log(self::ENTITY_TYPE, (string) $counterparty->getId(), AuditAction::Create);
        $this->publishAutomation('counterparty.created', $counterparty, [], $this->automationSnapshot($counterparty));

        return $counterparty;
    }

    public function searchPage(
        PaginationParams $params,
        string $search,
        ?string $role = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
    ): PaginatedResult {
        return $this->counterpartyRepository->searchPage($params, $search, $role, $includeDeleted, $legalEntityId);
    }

    public function findById(int $id): ?Counterparty
    {
        return $this->counterpartyRepository->findById($id);
    }

    public function update(int $id, array $fields): Counterparty
    {
        $counterparty = $this->counterpartyRepository->findById($id);

        if ($counterparty === null) {
            throw CounterpartyNotFoundException::forId($id);
        }

        $before = $this->snapshot($counterparty);
        $automationBefore = $this->automationSnapshot($counterparty);

        $setters = [
            'name' => 'changeName',
            'inn' => 'changeInn',
            'kpp' => 'changeKpp',
            'ogrn' => 'changeOgrn',
            'accountNumber' => 'changeAccountNumber',
            'bankName' => 'changeBankName',
            'bik' => 'changeBik',
            'correspondentAccount' => 'changeCorrespondentAccount',
            'creditLimit' => 'changeCreditLimit',
            'paymentTermDays' => 'changePaymentTermDays',
            'notes' => 'changeNotes',
            'phone' => 'changePhone',
            'responsibleUserId' => 'changeResponsibleUser',
            'okved' => 'changeOkved',
            'legalAddress' => 'changeLegalAddress',
            'actualAddress' => 'changeActualAddress',
            'directorName' => 'changeDirectorName',
            'directorStatus' => 'changeDirectorStatus',
            'directorBasis' => 'changeDirectorBasis',
            'externalId' => 'changeExternalId',
        ];

        if (\array_key_exists('isAvailableForAll', $fields)) {
            $counterparty->changeAvailableForAll((bool) $fields['isAvailableForAll']);
        }

        $email = null;
        if (\array_key_exists('email', $fields)) {
            $email = $this->nullableOrNull(\is_string($fields['email']) ? $fields['email'] : null);
            if ($email !== null && $this->counterpartyRepository->existsEmail($email, $id)) {
                throw DuplicateCounterpartyException::forEmail($email);
            }
        }

        foreach ($setters as $field => $setter) {
            if (\array_key_exists($field, $fields)) {
                $value = $fields[$field];
                $counterparty->{$setter}(\is_string($value) ? $this->nullableOrNull($value) : $value);
            }
        }

        if (\array_key_exists('email', $fields)) {
            $counterparty->changeEmail($email);
        }

        if (\array_key_exists('isCustomer', $fields) || \array_key_exists('isSupplier', $fields)) {
            $counterparty->changeRoles(
                (bool) ($fields['isCustomer'] ?? $counterparty->isCustomer()),
                (bool) ($fields['isSupplier'] ?? $counterparty->isSupplier()),
            );
        }

        if (\array_key_exists('legalEntityId', $fields)) {
            $legalEntityId = $fields['legalEntityId'] === null || $fields['legalEntityId'] === ''
                ? null
                : (int) $fields['legalEntityId'];
            if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
                throw LegalEntityNotFoundException::forId($legalEntityId);
            }

            $counterparty->changeLegalEntity($legalEntityId);
        }

        if (\array_key_exists('status', $fields)) {
            $counterparty->changeStatus(CounterpartyStatus::from((string) $fields['status']));
        }

        $this->assertRequisites($counterparty->getInn(), $counterparty->getKpp(), $counterparty->getOgrn());

        $customFieldValues = null;
        if (\array_key_exists('customFields', $fields)) {
            $customFieldValues = $this->customFields->validateForUpdate(
                CustomFieldEntityType::Counterparty,
                $this->customFieldInput($fields['customFields']),
            );
        }

        $bankFieldsChanged = array_intersect_key(
            $fields,
            array_flip(['accountNumber', 'bankName', 'bik', 'correspondentAccount']),
        ) !== [];

        $this->database->transaction(function () use ($counterparty, $customFieldValues, $bankFieldsChanged): void {
            $this->counterpartyRepository->save($counterparty);
            $counterpartyId = $counterparty->getId();
            if ($bankFieldsChanged && $counterpartyId !== null) {
                $this->requisiteSynchronizer->syncLegacyUpdate(
                    $counterpartyId,
                    $counterparty->getAccountNumber(),
                    $counterparty->getBankName(),
                    $counterparty->getBik(),
                    $counterparty->getCorrespondentAccount(),
                );
            }
            if ($customFieldValues !== null && $counterpartyId !== null && $customFieldValues !== []) {
                $this->customFields->saveValues(
                    CustomFieldEntityType::Counterparty,
                    $counterpartyId,
                    $customFieldValues,
                );
            }
        });
        $this->auditUpdateWithDiff($counterparty, $before);
        $this->publishAutomation(
            'counterparty.updated',
            $counterparty,
            $automationBefore,
            $this->automationSnapshot($counterparty),
        );

        return $counterparty;
    }

    public function setCustomField(int $id, string $code, mixed $value, ?int $actorId = null): Counterparty
    {
        $counterparty = $this->counterpartyRepository->findById($id);

        if ($counterparty === null) {
            throw CounterpartyNotFoundException::forId($id);
        }

        $before = $this->automationSnapshot($counterparty);

        // Общий сервис проверяет тип/опции/reference и активность определения,
        // пишет значение и аудит в собственной транзакции.
        $this->customFields->setValue(CustomFieldEntityType::Counterparty, $id, $code, $value, $actorId);

        $after = $this->automationSnapshot($counterparty);
        if ($before !== $after) {
            $this->publishAutomation('counterparty.updated', $counterparty, $before, $after);
        }

        return $counterparty;
    }

    public function delete(int $id): void
    {
        $counterparty = $this->counterpartyRepository->findWithDeleted($id);

        if ($counterparty === null) {
            throw CounterpartyNotFoundException::forId($id);
        }
        if ($counterparty->isDeleted()) {
            throw CounterpartyConflictException::alreadyDeleted($id);
        }
        if ($counterparty->isMerged()) {
            throw CounterpartyConflictException::alreadyMerged($id);
        }

        $this->counterpartyRepository->delete($counterparty);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
        $this->eventDispatcher->dispatch(new BusinessEvent(
            CounterpartyEvent::DELETED,
            ['counterpartyId' => $id],
            'counterparty:' . $id,
        ));
    }

    public function restore(int $id): void
    {
        $counterparty = $this->counterpartyRepository->findWithDeleted($id);

        if ($counterparty === null) {
            throw CounterpartyNotFoundException::forId($id);
        }
        if ($counterparty->isMerged()) {
            throw CounterpartyConflictException::restoreMerged();
        }
        if (!$counterparty->isDeleted()) {
            throw CounterpartyConflictException::restoreNotDeleted($id);
        }

        $this->counterpartyRepository->restore($counterparty);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);
    }

    /**
     * @return array<string, mixed>
     */
    private function automationSnapshot(Counterparty $counterparty): array
    {
        $snapshot = [
            'id' => $counterparty->getId(),
            'name' => $counterparty->getName(),
            'inn' => $counterparty->getInn(),
            'kpp' => $counterparty->getKpp(),
            'ogrn' => $counterparty->getOgrn(),
            'accountNumber' => $counterparty->getAccountNumber(),
            'bankName' => $counterparty->getBankName(),
            'bik' => $counterparty->getBik(),
            'correspondentAccount' => $counterparty->getCorrespondentAccount(),
            'okved' => $counterparty->getOkved(),
            'legalAddress' => $counterparty->getLegalAddress(),
            'actualAddress' => $counterparty->getActualAddress(),
            'directorName' => $counterparty->getDirectorName(),
            'directorStatus' => $counterparty->getDirectorStatus(),
            'directorBasis' => $counterparty->getDirectorBasis(),
            'status' => $counterparty->getStatusValue(),
            'isCustomer' => $counterparty->isCustomer(),
            'isSupplier' => $counterparty->isSupplier(),
            'creditLimit' => $counterparty->getCreditLimit(),
            'paymentTermDays' => $counterparty->getPaymentTermDays(),
            'notes' => $counterparty->getNotes(),
            'email' => $counterparty->getEmail(),
            'phone' => $counterparty->getPhone(),
            'legalEntityId' => $counterparty->getLegalEntityId(),
            'responsibleUserId' => $counterparty->getResponsibleUserId(),
            'createdAt' => $counterparty->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $counterparty->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];

        $id = $counterparty->getId();
        if ($id === null) {
            return $snapshot;
        }

        foreach ($this->customFields->valuesForEntity(CustomFieldEntityType::Counterparty, $id) as $code => $value) {
            $snapshot['custom.' . $code] = $value;
        }

        return $snapshot;
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function publishAutomation(string $event, Counterparty $counterparty, array $before, array $after): void
    {
        $id = $counterparty->getId();
        if ($id === null) {
            return;
        }

        $this->eventDispatcher->dispatch(new AutomationEvent(
            entity: 'counterparty',
            event: $event,
            entityId: $id,
            legalEntityId: $counterparty->getLegalEntityId(),
            before: $before,
            after: $after,
            eventVersion: AutomationEvent::nextVersion(),
            occurredAt: new DateTimeImmutable(),
            causationChain: AutomationEventContext::chain(),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Counterparty $counterparty): array
    {
        return [
            'name' => $counterparty->getName(),
            'inn' => $counterparty->getInn(),
            'kpp' => $counterparty->getKpp(),
            'ogrn' => $counterparty->getOgrn(),
            'accountNumber' => $counterparty->getAccountNumber(),
            'bankName' => $counterparty->getBankName(),
            'bik' => $counterparty->getBik(),
            'correspondentAccount' => $counterparty->getCorrespondentAccount(),
            'isCustomer' => $counterparty->isCustomer(),
            'isSupplier' => $counterparty->isSupplier(),
            'creditLimit' => $counterparty->getCreditLimit(),
            'paymentTermDays' => $counterparty->getPaymentTermDays(),
            'notes' => $counterparty->getNotes(),
            'email' => $counterparty->getEmail(),
            'phone' => $counterparty->getPhone(),
            'directorName' => $counterparty->getDirectorName(),
            'directorStatus' => $counterparty->getDirectorStatus(),
            'directorBasis' => $counterparty->getDirectorBasis(),
        ];
    }

    /**
     * @param array<string, mixed> $before
     */
    private function auditUpdateWithDiff(Counterparty $counterparty, array $before): void
    {
        $changes = $this->auditService->diff($before, $this->snapshot($counterparty));

        if ($changes === []) {
            return;
        }

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $counterparty->getId(),
            AuditAction::Update,
            null,
            $changes,
        );
    }

    private function assertRequisites(?string $inn, ?string $kpp, ?string $ogrn): void
    {
        if ($inn !== null && preg_match('/^([0-9]{10}|[0-9]{12})$/', $inn) !== 1) {
            throw CounterpartyValidationException::invalidInn($inn);
        }
        if ($kpp !== null && preg_match('/^[0-9]{9}$/', $kpp) !== 1) {
            throw CounterpartyValidationException::invalidKpp($kpp);
        }
        if ($ogrn !== null && preg_match('/^([0-9]{13}|[0-9]{15})$/', $ogrn) !== 1) {
            throw CounterpartyValidationException::invalidOgrn($ogrn);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function customFieldInput(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw CustomFieldValidationException::forPath(
                'customFields',
                'customFields must be an object keyed by custom field code.',
            );
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    private function nullableOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}