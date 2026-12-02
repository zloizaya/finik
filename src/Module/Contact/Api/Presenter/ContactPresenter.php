<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;

use function array_filter;
use function implode;
use function trim;

/**
 * @implements PresenterInterface<Contact>
 */
final readonly class ContactPresenter implements PresenterInterface
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterparties,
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
        return new self($this->counterparties, $this->users, $this->customFields, false);
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Contact) {
            return [];
        }

        $counterpartyId = $value->getCounterpartyId();
        $counterpartyName = $counterpartyId === null
            ? null
            : $this->counterparties->findById($counterpartyId)?->getName();

        $responsibleId = $value->getResponsibleId();
        $responsibleName = null;
        if ($responsibleId !== null) {
            $user = $this->users->findById($responsibleId);
            if ($user !== null) {
                $responsibleName = trim(implode(' ', array_filter([
                    $user->getLastName(),
                    $user->getFirstName(),
                    $user->getMiddleName(),
                ], static fn (?string $part): bool => $part !== null && trim($part) !== '')));
                if ($responsibleName === '') {
                    $responsibleName = $user->getEmail();
                }
            }
        }

        $data = [
            'id' => $value->getId(),
            'fullName' => $value->getFullName(),
            'position' => $value->getPosition(),
            'phone' => $value->getPhone(),
            'email' => $value->getEmail(),
            'counterpartyId' => $counterpartyId,
            'counterpartyName' => $counterpartyName,
            'responsibleId' => $responsibleId,
            'responsibleName' => $responsibleName,
            'isAvailableForAll' => $value->isAvailableForAll(),
            'status' => $value->getStatusValue(),
            'statusLabel' => $value->getStatus()->label(),
            'tags' => $value->getTags(),
            'notes' => $value->getNotes(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
            'deletedAt' => $value->getDeletedAt()?->format(DATE_ATOM),
        ];

        $id = $value->getId();
        if ($this->includeCustomFields && $id !== null) {
            $data['customFields'] = $this->customFields->valuesForEntity(
                CustomFieldEntityType::Contact,
                $id,
            );
        }

        return $data;
    }
}
