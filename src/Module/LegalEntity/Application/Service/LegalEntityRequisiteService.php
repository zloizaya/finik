<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\LegalEntity\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\LegalEntity\Domain\Entity\LegalEntityRequisite;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityRequisiteNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRequisiteRepositoryInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityRequisiteServiceInterface;
use Cycle\Database\DatabaseInterface;
use InvalidArgumentException;

use function array_key_exists;
use function is_string;
use function trim;

final class LegalEntityRequisiteService implements LegalEntityRequisiteServiceInterface
{
    private const ENTITY_TYPE = 'legal_entity_requisite';

    public function __construct(
        private readonly LegalEntityRequisiteRepositoryInterface $requisites,
        private readonly LegalEntityRepositoryInterface $legalEntities,
        private readonly AuditServiceInterface $audit,
        private readonly DatabaseInterface $database,
    ) {
    }

    public function findAll(?int $legalEntityId = null): array
    {
        if ($legalEntityId !== null) {
            return $this->listByLegalEntity($legalEntityId);
        }

        return $this->requisites->findAll();
    }

    public function listByLegalEntity(int $legalEntityId): array
    {
        $this->getLegalEntity($legalEntityId);

        return $this->requisites->findByLegalEntityId($legalEntityId);
    }

    public function findById(int $id): ?LegalEntityRequisite
    {
        return $this->requisites->findById($id);
    }

    public function findDefault(int $legalEntityId): ?LegalEntityRequisite
    {
        return $this->requisites->findDefaultByLegalEntityId($legalEntityId);
    }

    public function resolve(?int $legalEntityId, ?int $requisiteId = null): ?LegalEntityRequisite
    {
        if ($requisiteId !== null) {
            $explicit = $this->requisites->findById($requisiteId);
            if ($explicit !== null && ($legalEntityId === null || $explicit->getLegalEntityId() === $legalEntityId)) {
                return $explicit;
            }
        }
        if ($legalEntityId === null) {
            return null;
        }

        return $this->requisites->findDefaultByLegalEntityId($legalEntityId);
    }

    public function create(int $legalEntityId, array $data): LegalEntityRequisite
    {
        $this->getLegalEntity($legalEntityId);
        $existing = $this->requisites->findByLegalEntityId($legalEntityId);
        $isDefault = array_key_exists('isDefault', $data)
            ? (bool) $data['isDefault']
            : $existing === [];

        $requisite = new LegalEntityRequisite(
            $legalEntityId,
            $this->name($data['name'] ?? null, 'Реквизиты'),
            $this->nullableString($data['bankName'] ?? null),
            $this->nullableString($data['bankBik'] ?? null),
            $this->nullableString($data['bankAccount'] ?? null),
            $this->nullableString($data['bankCorrespondentAccount'] ?? null),
            $isDefault,
            $this->intValue($data['sortOrder'] ?? 0),
        );

        $this->database->transaction(function () use ($requisite, $legalEntityId, $isDefault): void {
            if ($isDefault) {
                $this->clearDefaults($legalEntityId);
            }
            $this->requisites->save($requisite);
        });
        $this->audit->log(self::ENTITY_TYPE, (string) $requisite->getId(), AuditAction::Create);

        return $requisite;
    }

    public function update(int $legalEntityId, int $id, array $changes): LegalEntityRequisite
    {
        $this->getLegalEntity($legalEntityId);
        $requisite = $this->getOwned($legalEntityId, $id);

        if (array_key_exists('name', $changes)) {
            $requisite->changeName($this->name($changes['name'], 'Реквизиты'));
        }
        if (array_key_exists('bankName', $changes)) {
            $requisite->changeBankName($this->nullableString($changes['bankName']));
        }
        if (array_key_exists('bankBik', $changes)) {
            $requisite->changeBankBik($this->nullableString($changes['bankBik']));
        }
        if (array_key_exists('bankAccount', $changes)) {
            $requisite->changeBankAccount($this->nullableString($changes['bankAccount']));
        }
        if (array_key_exists('bankCorrespondentAccount', $changes)) {
            $requisite->changeBankCorrespondentAccount($this->nullableString($changes['bankCorrespondentAccount']));
        }
        if (array_key_exists('sortOrder', $changes)) {
            $requisite->changeSortOrder($this->intValue($changes['sortOrder']));
        }
        $setDefault = array_key_exists('isDefault', $changes) ? (bool) $changes['isDefault'] : null;

        $this->database->transaction(function () use ($requisite, $legalEntityId, $setDefault): void {
            if ($setDefault === true) {
                $this->clearDefaults($legalEntityId, $requisite->getId());
                $requisite->setDefault(true);
            } elseif ($setDefault === false) {
                $requisite->setDefault(false);
            }
            $this->requisites->save($requisite);
        });
        $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update);

        return $requisite;
    }

    public function delete(int $legalEntityId, int $id): void
    {
        $this->getLegalEntity($legalEntityId);
        $requisite = $this->getOwned($legalEntityId, $id);
        $wasDefault = $requisite->isDefault();

        $this->database->transaction(function () use ($requisite, $legalEntityId, $wasDefault): void {
            $this->requisites->delete($requisite);
            if ($wasDefault) {
                $remaining = $this->requisites->findByLegalEntityId($legalEntityId);
                if ($remaining !== []) {
                    $remaining[0]->setDefault(true);
                    $this->requisites->save($remaining[0]);
                }
            }
        });
        $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    private function clearDefaults(int $legalEntityId, ?int $exceptId = null): void
    {
        foreach ($this->requisites->findByLegalEntityId($legalEntityId) as $existing) {
            if ($existing->getId() === $exceptId || !$existing->isDefault()) {
                continue;
            }
            $existing->setDefault(false);
            $this->requisites->save($existing);
        }
    }

    private function getLegalEntity(int $legalEntityId): void
    {
        if ($this->legalEntities->findById($legalEntityId) === null) {
            throw LegalEntityNotFoundException::forId($legalEntityId);
        }
    }

    private function getOwned(int $legalEntityId, int $id): LegalEntityRequisite
    {
        $requisite = $this->requisites->findById($id);
        if ($requisite === null || $requisite->getLegalEntityId() !== $legalEntityId) {
            throw LegalEntityRequisiteNotFoundException::forId($id);
        }

        return $requisite;
    }

    private function name(mixed $value, string $default): string
    {
        if ($value === null) {
            return $default;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Requisite name must be a string.');
        }
        $name = trim($value);

        return $name === '' ? $default : $name;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Requisite field must be a string.');
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function intValue(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
