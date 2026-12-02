<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Contact\Domain\Exception\ContactConflictException;
use App\Module\Contact\Domain\Exception\ContactNotFoundException;
use App\Module\Contact\Domain\Exception\ContactValidationException;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contact\Domain\Service\ContactServiceInterface;
use App\Module\Contact\Domain\ValueObject\FullName;
use App\Module\Contact\Domain\ValueObject\Phone;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Event\BusinessEvent;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Exception\CustomFieldValidationException;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;
use App\Shared\Event\ContactEvent;
use Cycle\Database\DatabaseInterface;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function filter_var;
use function is_array;
use function is_scalar;
use function mb_substr;
use function mb_strtolower;
use function strtolower;
use function trim;

use const FILTER_VALIDATE_EMAIL;

final class ContactService implements ContactServiceInterface
{
    private const ENTITY_TYPE = 'contact';
    private const MAX_TAGS = 20;
    private const MAX_TAG_LENGTH = 32;

    public function __construct(
        private readonly ContactRepositoryInterface $contacts,
        private readonly CounterpartyRepositoryInterface $counterparties,
        private readonly AuditServiceInterface $auditService,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly CustomFieldServiceInterface $customFields,
        private readonly DatabaseInterface $database,
    ) {
    }

    public function create(
        string $fullName,
        ?string $position = null,
        ?string $phone = null,
        ?string $email = null,
        ?int $counterpartyId = null,
        ?int $responsibleId = null,
        bool $isAvailableForAll = true,
        ?array $tags = null,
        ?string $notes = null,
        ?array $customFields = null,
    ): Contact {
        $name = $this->normalizeName($fullName);
        $normalizedPhone = $this->normalizePhone($phone);
        $normalizedEmail = $this->normalizeEmail($email);

        $this->assertCounterparty($counterpartyId);

        if ($normalizedPhone !== null && $this->contacts->existsPhone($normalizedPhone)) {
            throw ContactConflictException::duplicate('телефоном', $normalizedPhone);
        }

        if ($normalizedEmail !== null && $this->contacts->existsEmail($normalizedEmail)) {
            throw ContactConflictException::duplicate('email', $normalizedEmail);
        }

        $customFieldValues = $this->customFields->validateForCreate(
            CustomFieldEntityType::Contact,
            $this->customFieldInput($customFields),
        );

        $contact = new Contact(
            $name,
            $this->nullableOrNull($position),
            $normalizedPhone,
            $normalizedEmail,
            $counterpartyId,
            $responsibleId,
            $isAvailableForAll,
            $this->normalizeTags($tags),
            $this->nullableOrNull($notes),
        );

        $this->database->transaction(function () use ($contact, $customFieldValues): void {
            $this->contacts->save($contact);
            $contactId = $contact->getId();
            if ($contactId !== null && $customFieldValues !== []) {
                $this->customFields->saveValues(CustomFieldEntityType::Contact, $contactId, $customFieldValues);
            }
        });

        $this->auditService->log(self::ENTITY_TYPE, (string) $contact->getId(), AuditAction::Create);

        return $contact;
    }

    public function searchPage(
        PaginationParams $params,
        string $search = '',
        ?int $counterpartyId = null,
        ?string $status = null,
        bool $standalone = false,
    ): PaginatedResult {
        return $this->contacts->searchPage($params, $search, $counterpartyId, $status, $standalone);
    }

    public function findById(int $id): ?Contact
    {
        return $this->contacts->findById($id);
    }

    public function update(int $id, array $fields): Contact
    {
        $contact = $this->contacts->findById($id);

        if ($contact === null) {
            throw ContactNotFoundException::forId($id);
        }

        if (array_key_exists('fullName', $fields)) {
            $contact->changeFullName($this->normalizeName($this->scalarOrNull($fields['fullName']) ?? ''));
        }

        if (array_key_exists('position', $fields)) {
            $contact->changePosition($this->nullableOrNull($this->scalarOrNull($fields['position'])));
        }

        if (array_key_exists('phone', $fields)) {
            $phone = $this->normalizePhone($this->scalarOrNull($fields['phone']));

            if ($phone !== null && $this->contacts->existsPhone($phone, $id)) {
                throw ContactConflictException::duplicate('телефоном', $phone);
            }

            $contact->changePhone($phone);
        }

        if (array_key_exists('email', $fields)) {
            $email = $this->normalizeEmail($this->scalarOrNull($fields['email']));

            if ($email !== null && $this->contacts->existsEmail($email, $id)) {
                throw ContactConflictException::duplicate('email', $email);
            }

            $contact->changeEmail($email);
        }

        if (array_key_exists('counterpartyId', $fields)) {
            $counterpartyId = $this->intOrNull($fields['counterpartyId']);
            $this->assertCounterparty($counterpartyId);
            $contact->linkCounterparty($counterpartyId);
        }

        if (array_key_exists('responsibleId', $fields)) {
            $contact->changeResponsible($this->intOrNull($fields['responsibleId']));
        }

        if (array_key_exists('isAvailableForAll', $fields)) {
            $contact->changeAvailableForAll((bool) $fields['isAvailableForAll']);
        }

        if (array_key_exists('tags', $fields)) {
            $rawTags = $fields['tags'];
            $contact->changeTags($this->normalizeTags(is_array($rawTags) ? $rawTags : []));
        }

        if (array_key_exists('notes', $fields)) {
            $contact->changeNotes($this->nullableOrNull($this->scalarOrNull($fields['notes'])));
        }

        if (array_key_exists('status', $fields)) {
            $status = $this->scalarOrNull($fields['status']);

            if ($status === 'archived') {
                $contact->archive();
            } else {
                $contact->activate();
            }
        }

        $customFieldValues = null;
        if (array_key_exists('customFields', $fields)) {
            $customFieldValues = $this->customFields->validateForUpdate(
                CustomFieldEntityType::Contact,
                $this->customFieldInput($fields['customFields']),
            );
        }

        $this->database->transaction(function () use ($contact, $customFieldValues): void {
            $this->contacts->save($contact);
            $contactId = $contact->getId();
            if ($customFieldValues !== null && $contactId !== null && $customFieldValues !== []) {
                $this->customFields->saveValues(CustomFieldEntityType::Contact, $contactId, $customFieldValues);
            }
        });

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            ['fields' => array_keys($fields)],
        );

        return $contact;
    }

    public function delete(int $id): void
    {
        $contact = $this->contacts->findWithDeleted($id);

        if ($contact === null) {
            throw ContactNotFoundException::forId($id);
        }

        if ($contact->isDeleted()) {
            throw ContactConflictException::alreadyDeleted($id);
        }

        $this->contacts->delete($contact);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
        $this->eventDispatcher->dispatch(
            new BusinessEvent(ContactEvent::DELETED, ['contactId' => $id], 'contact:' . $id),
        );
    }

    public function restore(int $id): void
    {
        $contact = $this->contacts->findWithDeleted($id);

        if ($contact === null) {
            throw ContactNotFoundException::forId($id);
        }

        $contact->restore();
        $this->contacts->save($contact);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);
    }

    public function linkToCounterparty(int $id, ?int $counterpartyId): Contact
    {
        $contact = $this->contacts->findById($id);

        if ($contact === null) {
            throw ContactNotFoundException::forId($id);
        }

        $this->assertCounterparty($counterpartyId);
        $contact->linkCounterparty($counterpartyId);
        $this->contacts->save($contact);
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            ['fields' => ['counterpartyId']],
        );

        return $contact;
    }

    private function normalizeName(string $raw): string
    {
        try {
            return FullName::normalize($raw)->value();
        } catch (InvalidArgumentException $exception) {
            throw new ContactValidationException($exception->getMessage(), 0, $exception);
        }
    }

    private function normalizePhone(?string $raw): ?string
    {
        try {
            return Phone::fromNullable($raw)?->value;
        } catch (InvalidArgumentException $exception) {
            throw new ContactValidationException($exception->getMessage(), 0, $exception);
        }
    }

    private function normalizeEmail(?string $raw): ?string
    {
        $email = $this->nullableOrNull($raw);

        if ($email === null) {
            return null;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ContactValidationException('Укажите корректный email.');
        }

        return mb_strtolower($email);
    }

    /**
     * @param array<array-key, mixed>|null $tags
     * @return list<string>
     */
    private function normalizeTags(?array $tags): array
    {
        if ($tags === null) {
            return [];
        }

        $normalized = [];
        foreach ($tags as $tag) {
            if (!is_scalar($tag)) {
                continue;
            }

            $value = mb_substr(trim((string) $tag), 0, self::MAX_TAG_LENGTH);
            if ($value === '') {
                continue;
            }

            $normalized[] = $value;
        }

        /** @var list<string> $unique */
        $unique = array_values(array_unique($normalized));

        if (count($unique) > self::MAX_TAGS) {
            throw new ContactValidationException('Слишком много тегов: максимум ' . self::MAX_TAGS . '.');
        }

        return $unique;
    }

    private function assertCounterparty(?int $counterpartyId): void
    {
        if ($counterpartyId === null) {
            return;
        }

        if ($this->counterparties->findById($counterpartyId) === null) {
            throw new ContactValidationException('Контрагент #' . $counterpartyId . ' не найден.');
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

    private function scalarOrNull(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_scalar($value) ? (int) $value : null;
    }
}
