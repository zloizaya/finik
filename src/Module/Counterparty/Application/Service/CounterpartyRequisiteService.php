<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyRequisiteNotFoundException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRequisiteRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyRequisiteServiceInterface;
use Cycle\Database\DatabaseInterface;
use InvalidArgumentException;

use function array_key_exists;
use function is_string;
use function preg_match;
use function trim;

final class CounterpartyRequisiteService implements CounterpartyRequisiteServiceInterface
{
    private const ENTITY_TYPE = 'counterparty_requisite';

    public function __construct(
        private readonly CounterpartyRequisiteRepositoryInterface $requisites,
        private readonly CounterpartyRepositoryInterface $counterparties,
        private readonly AuditServiceInterface $audit,
        private readonly DatabaseInterface $database,
        private readonly CounterpartyRequisiteSynchronizer $synchronizer,
    ) {
    }

    public function findAll(?int $counterpartyId = null): array
    {
        if ($counterpartyId !== null) {
            return $this->listByCounterparty($counterpartyId);
        }

        return $this->requisites->findAll();
    }

    public function listByCounterparty(int $counterpartyId): array
    {
        $this->getCounterparty($counterpartyId);

        return $this->requisites->findByCounterpartyId($counterpartyId);
    }

    public function findById(int $id): ?CounterpartyRequisite
    {
        return $this->requisites->findById($id);
    }

    public function findDefault(int $counterpartyId): ?CounterpartyRequisite
    {
        return $this->requisites->findDefaultByCounterpartyId($counterpartyId);
    }

    public function resolve(?int $counterpartyId, ?int $requisiteId = null): ?CounterpartyRequisite
    {
        if ($requisiteId !== null) {
            $explicit = $this->requisites->findById($requisiteId);
            if ($explicit !== null && ($counterpartyId === null || $explicit->getCounterpartyId() === $counterpartyId)) {
                return $explicit;
            }
        }
        if ($counterpartyId === null) {
            return null;
        }

        return $this->requisites->findDefaultByCounterpartyId($counterpartyId);
    }

    public function create(int $counterpartyId, array $data): CounterpartyRequisite
    {
        $this->getCounterparty($counterpartyId);

        $bankName = $this->requiredString($data['bankName'] ?? null, 'bankName');
        $bankBik = $this->requiredString($data['bankBik'] ?? null, 'bankBik');
        $bankAccount = $this->requiredString($data['bankAccount'] ?? null, 'bankAccount');
        $bankCorrespondentAccount = $this->requiredString(
            $data['bankCorrespondentAccount'] ?? null,
            'bankCorrespondentAccount',
        );
        $this->assertDigits($bankBik, 9, 'bankBik');
        $this->assertDigits($bankAccount, 20, 'bankAccount');
        $this->assertDigits($bankCorrespondentAccount, 20, 'bankCorrespondentAccount');

        $existing = $this->requisites->findByCounterpartyId($counterpartyId);
        $isDefault = array_key_exists('isDefault', $data)
            ? (bool) $data['isDefault']
            : $existing === [];
        if ($existing === []) {
            // Первый реквизит всегда default, даже если клиент передал false.
            $isDefault = true;
        }

        $requisite = new CounterpartyRequisite(
            $counterpartyId,
            $this->name($data['name'] ?? null, 'Основные реквизиты'),
            $bankName,
            $bankBik,
            $bankAccount,
            $bankCorrespondentAccount,
            $isDefault,
            $this->intValue($data['sortOrder'] ?? 0),
        );

        $this->database->transaction(function () use ($requisite, $counterpartyId, $isDefault): void {
            if ($isDefault) {
                $this->clearDefaults($counterpartyId);
            }
            $this->requisites->save($requisite);
            $this->synchronizer->mirrorDefault($counterpartyId);
        });
        $this->audit->log(self::ENTITY_TYPE, (string) $requisite->getId(), AuditAction::Create);

        return $requisite;
    }

    public function update(int $counterpartyId, int $id, array $changes): CounterpartyRequisite
    {
        $this->getCounterparty($counterpartyId);
        $requisite = $this->getOwned($counterpartyId, $id);

        if (array_key_exists('name', $changes)) {
            $requisite->changeName($this->name($changes['name'], 'Основные реквизиты'));
        }
        if (array_key_exists('bankName', $changes)) {
            $requisite->changeBankName($this->requiredString($changes['bankName'], 'bankName'));
        }
        if (array_key_exists('bankBik', $changes)) {
            $bankBik = $this->requiredString($changes['bankBik'], 'bankBik');
            $this->assertDigits($bankBik, 9, 'bankBik');
            $requisite->changeBankBik($bankBik);
        }
        if (array_key_exists('bankAccount', $changes)) {
            $bankAccount = $this->requiredString($changes['bankAccount'], 'bankAccount');
            $this->assertDigits($bankAccount, 20, 'bankAccount');
            $requisite->changeBankAccount($bankAccount);
        }
        if (array_key_exists('bankCorrespondentAccount', $changes)) {
            $bankCorrespondentAccount = $this->requiredString(
                $changes['bankCorrespondentAccount'],
                'bankCorrespondentAccount',
            );
            $this->assertDigits($bankCorrespondentAccount, 20, 'bankCorrespondentAccount');
            $requisite->changeBankCorrespondentAccount($bankCorrespondentAccount);
        }
        if (array_key_exists('sortOrder', $changes)) {
            $requisite->changeSortOrder($this->intValue($changes['sortOrder']));
        }

        $setDefault = array_key_exists('isDefault', $changes) ? (bool) $changes['isDefault'] : null;
        if ($setDefault === false && $requisite->isDefault()) {
            throw new InvalidArgumentException('Cannot unset the default requisite. Set another requisite as default instead.');
        }

        $this->database->transaction(function () use ($requisite, $counterpartyId, $setDefault): void {
            if ($setDefault === true) {
                $this->clearDefaults($counterpartyId, $requisite->getId());
                $requisite->setDefault(true);
            }
            $this->requisites->save($requisite);
            $this->synchronizer->mirrorDefault($counterpartyId);
        });
        $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update);

        return $requisite;
    }

    public function delete(int $counterpartyId, int $id): void
    {
        $this->getCounterparty($counterpartyId);
        $requisite = $this->getOwned($counterpartyId, $id);
        $wasDefault = $requisite->isDefault();

        $this->database->transaction(function () use ($requisite, $counterpartyId, $wasDefault): void {
            $this->requisites->delete($requisite);
            if ($wasDefault) {
                $remaining = $this->requisites->findByCounterpartyId($counterpartyId);
                if ($remaining !== []) {
                    $remaining[0]->setDefault(true);
                    $this->requisites->save($remaining[0]);
                }
            }
            $this->synchronizer->mirrorDefault($counterpartyId);
        });
        $this->audit->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    private function clearDefaults(int $counterpartyId, ?int $exceptId = null): void
    {
        foreach ($this->requisites->findByCounterpartyId($counterpartyId) as $existing) {
            if ($existing->getId() === $exceptId || !$existing->isDefault()) {
                continue;
            }
            $existing->setDefault(false);
            $this->requisites->save($existing);
        }
    }

    private function getCounterparty(int $counterpartyId): void
    {
        if ($this->counterparties->findById($counterpartyId) === null) {
            throw CounterpartyNotFoundException::forId($counterpartyId);
        }
    }

    private function getOwned(int $counterpartyId, int $id): CounterpartyRequisite
    {
        $requisite = $this->requisites->findById($id);
        if ($requisite === null || $requisite->getCounterpartyId() !== $counterpartyId) {
            throw CounterpartyRequisiteNotFoundException::forId($id);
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

    private function requiredString(mixed $value, string $field): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException("Field '{$field}' is required.");
        }
        $value = trim($value);
        if ($value === '') {
            throw new InvalidArgumentException("Field '{$field}' is required.");
        }

        return $value;
    }

    private function assertDigits(string $value, int $length, string $field): void
    {
        if (preg_match('/^\d{' . $length . '}$/', $value) !== 1) {
            throw new InvalidArgumentException("Field '{$field}' must contain exactly {$length} digits.");
        }
    }

    private function intValue(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
