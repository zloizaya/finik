<?php

declare(strict_types=1);

namespace App\Module\Accounting\Application\Service;

use App\Module\Accounting\Domain\Entity\Account;
use App\Module\Accounting\Domain\Enum\AccountType;
use App\Module\Accounting\Domain\Exception\AccountingConflictException;
use App\Module\Accounting\Domain\Exception\AccountingNotFoundException;
use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use App\Module\Accounting\Domain\Repository\AccountRepositoryInterface;
use App\Module\Accounting\Domain\Service\AccountServiceInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;

use function array_key_exists;
use function is_bool;
use function is_int;
use function is_string;
use function mb_strlen;
use function mb_strtoupper;
use function trim;

/**
 * CRUD плана счетов.
 *
 * Удаление используемого счёта запрещено (409): сначала нужно перенести
 * проводки/правила на другой счёт или деактивировать счёт.
 */
final class AccountService implements AccountServiceInterface
{
    private const ENTITY_TYPE = 'accounting_account';

    private const MAX_CODE_LENGTH = 16;

    private const MAX_NAME_LENGTH = 255;

    public function __construct(
        private readonly AccountRepositoryInterface $accounts,
        private readonly AuditServiceInterface $auditService,
    ) {}

    public function findAll(bool $onlyActive = false): array
    {
        return $this->accounts->findAll($onlyActive);
    }

    public function findById(int $id): Account
    {
        return $this->accounts->findById($id) ?? throw AccountingNotFoundException::forAccount($id);
    }

    public function findByCode(string $code): Account
    {
        $normalized = mb_strtoupper(trim($code));

        return $this->accounts->findByCode($normalized)
            ?? throw AccountingNotFoundException::forAccountCode($normalized);
    }

    public function create(array $data, ?int $actorId = null): Account
    {
        $code = $this->code($data['code'] ?? '');
        $name = $this->name($data['name'] ?? '');
        $accountType = $this->accountType($data['accountType'] ?? '');
        $parentId = $this->nullableId($data['parentId'] ?? null, 'parentId');
        $isActive = $this->bool($data['isActive'] ?? true, 'isActive');

        if ($this->accounts->existsByCode($code)) {
            throw AccountingConflictException::duplicateAccountCode($code);
        }
        $this->assertParent($parentId, null);

        $account = new Account($code, $name, $accountType, $parentId, $isActive);
        $this->accounts->save($account);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $account->getId(),
            AuditAction::Create,
            $actorId,
            ['code' => $code, 'name' => $name, 'accountType' => $accountType->value],
        );

        return $account;
    }

    public function update(int $id, array $data, ?int $actorId = null): Account
    {
        $account = $this->findById($id);

        $code = array_key_exists('code', $data) ? $this->code($data['code']) : null;
        $name = array_key_exists('name', $data) ? $this->name($data['name']) : null;
        $accountType = array_key_exists('accountType', $data)
            ? $this->accountType($data['accountType'])
            : null;
        $parentId = array_key_exists('parentId', $data)
            ? $this->nullableId($data['parentId'], 'parentId')
            : null;
        $isActive = array_key_exists('isActive', $data)
            ? $this->bool($data['isActive'], 'isActive')
            : null;

        if ($code !== null && $code !== $account->getCode()) {
            if ($this->accounts->existsByCode($code, $id)) {
                throw AccountingConflictException::duplicateAccountCode($code);
            }
            $account->changeCode($code);
        }
        if ($name !== null) {
            $account->changeName($name);
        }
        if ($accountType !== null) {
            $account->changeAccountType($accountType);
        }
        if (array_key_exists('parentId', $data)) {
            $this->assertParent($parentId, $id);
            $account->changeParent($parentId);
        }
        if ($isActive !== null) {
            $account->setActive($isActive);
        }

        $this->accounts->save($account);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            $actorId,
            ['code' => $account->getCode(), 'name' => $account->getName()],
        );

        return $account;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $account = $this->findById($id);

        if ($this->accounts->isInUse($id)) {
            throw AccountingConflictException::accountInUse($id);
        }

        $this->accounts->delete($account);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Delete,
            $actorId,
            ['code' => $account->getCode()],
        );
    }

    private function assertParent(?int $parentId, ?int $accountId): void
    {
        if ($parentId === null) {
            return;
        }
        if ($accountId !== null && $parentId === $accountId) {
            throw AccountingValidationException::invalid('Accounting account cannot be its own parent.');
        }

        $parent = $this->accounts->findById($parentId);
        if ($parent === null) {
            throw AccountingNotFoundException::forAccount($parentId);
        }

        // Защита от циклов в дереве счетов: поднимаемся по родителям.
        $seen = [];
        $cursor = $parent;
        while ($cursor !== null) {
            $cursorId = $cursor->getId();
            if ($cursorId === null || isset($seen[$cursorId])) {
                return;
            }
            if ($accountId !== null && $cursorId === $accountId) {
                throw AccountingValidationException::invalid(
                    'Accounting account parent chain must not contain a cycle.',
                );
            }
            $seen[$cursorId] = true;
            $parentId = $cursor->getParentId();
            $cursor = $parentId === null ? null : $this->accounts->findById($parentId);
        }
    }

    private function code(mixed $value): string
    {
        $code = trim((string) $value);
        if ($code === '') {
            throw AccountingValidationException::invalid('Accounting account code must not be empty.');
        }
        if (mb_strlen($code) > self::MAX_CODE_LENGTH) {
            throw AccountingValidationException::invalid(
                'Accounting account code must not exceed ' . self::MAX_CODE_LENGTH . ' characters.',
            );
        }

        return mb_strtoupper($code);
    }

    private function name(mixed $value): string
    {
        $name = trim((string) $value);
        if ($name === '') {
            throw AccountingValidationException::invalid('Accounting account name must not be empty.');
        }
        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw AccountingValidationException::invalid(
                'Accounting account name must not exceed ' . self::MAX_NAME_LENGTH . ' characters.',
            );
        }

        return $name;
    }

    private function accountType(mixed $value): AccountType
    {
        if ($value instanceof AccountType) {
            return $value;
        }
        if (is_string($value)) {
            $type = AccountType::tryFrom($value);
            if ($type !== null) {
                return $type;
            }
        }

        throw AccountingValidationException::invalidAccountType((string) $value);
    }

    private function nullableId(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value) && !is_string($value)) {
            throw AccountingValidationException::invalid("Accounting {$field} must be an integer.");
        }

        $id = (int) $value;
        if ($id < 1) {
            throw AccountingValidationException::invalid("Accounting {$field} must be positive.");
        }

        return $id;
    }

    private function bool(mixed $value, string $field): bool
    {
        if (!is_bool($value)) {
            throw AccountingValidationException::invalid("Accounting {$field} must be a boolean.");
        }

        return $value;
    }
}
