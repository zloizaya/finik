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

namespace App\Module\Counterparty\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;

use function array_filter;
use function implode;
use function trim;

/**
 * @implements PresenterInterface<Counterparty>
 */
final readonly class CounterpartyPresenter implements PresenterInterface
{
    public function __construct(
        private UserRepositoryInterface $users,
        private CustomFieldServiceInterface $customFields,
        private bool $includeCustomFields = true,
    ) {
    }

    /**
     * Вариант для списков: карточка без пользовательских полей (без N+1).
     */
    public function forList(): self
    {
        return new self($this->users, $this->customFields, false);
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Counterparty) {
            return [];
        }

        $responsibleUserId = $value->getResponsibleUserId();
        $responsibleUserName = null;
        if ($responsibleUserId !== null) {
            $user = $this->users->findById($responsibleUserId);
            if ($user !== null) {
                $responsibleUserName = trim(implode(' ', array_filter([
                    $user->getLastName(),
                    $user->getFirstName(),
                    $user->getMiddleName(),
                ], static fn (?string $part): bool => $part !== null && trim($part) !== '')));
                if ($responsibleUserName === '') {
                    $responsibleUserName = $user->getEmail();
                }
            }
        }

        $data = [
            'id' => $value->getId(),
            'externalId' => $value->getExternalId(),
            'name' => $value->getName(),
            'inn' => $value->getInn(),
            'kpp' => $value->getKpp(),
            'ogrn' => $value->getOgrn(),
            'accountNumber' => $value->getAccountNumber(),
            'bankName' => $value->getBankName(),
            'bik' => $value->getBik(),
            'correspondentAccount' => $value->getCorrespondentAccount(),
            'syncedAt' => $value->getSyncedAt()?->format(DATE_ATOM),
            'dadataSyncedAt' => $value->getDadataSyncedAt()?->format(DATE_ATOM),
            'status' => $value->getStatusValue(),
            'okved' => $value->getOkved(),
            'legalAddress' => $value->getLegalAddress(),
            'actualAddress' => $value->getActualAddress(),
            'directorName' => $value->getDirectorName(),
            'directorStatus' => $value->getDirectorStatus(),
            'directorBasis' => $value->getDirectorBasis(),
            'mergedIntoId' => $value->getMergedIntoId(),
            'isCustomer' => $value->isCustomer(),
            'isSupplier' => $value->isSupplier(),
            'creditLimit' => $value->getCreditLimit(),
            'paymentTermDays' => $value->getPaymentTermDays(),
            'notes' => $value->getNotes(),
            'email' => $value->getEmail(),
            'phone' => $value->getPhone(),
            'legalEntityId' => $value->getLegalEntityId(),
            'responsibleUserId' => $responsibleUserId,
            'responsibleUserName' => $responsibleUserName,
            'isAvailableForAll' => $value->isAvailableForAll(),
        ];

        $id = $value->getId();
        if ($this->includeCustomFields && $id !== null) {
            $data['customFields'] = $this->customFields->valuesForEntity(
                CustomFieldEntityType::Counterparty,
                $id,
            );
        }

        return $data;
    }
}