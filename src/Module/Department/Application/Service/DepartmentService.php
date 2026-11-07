<?php

declare(strict_types=1);

namespace App\Module\Department\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Department\Domain\Entity\Department;
use App\Module\Department\Domain\Exception\DepartmentCannotBeOwnParentException;
use App\Module\Department\Domain\Exception\DepartmentCodeAlreadyExistsException;
use App\Module\Department\Domain\Exception\DepartmentCycleException;
use App\Module\Department\Domain\Exception\DepartmentNameAlreadyExistsException;
use App\Module\Department\Domain\Exception\DepartmentNotFoundException;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Department\Domain\Service\DepartmentServiceInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;

use function array_key_exists;
use function ctype_digit;
use function is_bool;
use function is_int;
use function is_string;
use function mb_strtolower;
use function trim;

final readonly class DepartmentService implements DepartmentServiceInterface
{
    private const ENTITY_TYPE = 'department';
    private const MAX_DEPTH = 1000;

    public function __construct(
        private DepartmentRepositoryInterface $departments,
        private LegalEntityRepositoryInterface $legalEntities,
        private UserRepositoryInterface $users,
        private AuditServiceInterface $auditService,
    ) {
    }

    public function create(array $data): Department
    {
        $name = $this->requireName($data);
        $code = $this->normalizeCode($data['code'] ?? null);
        $legalEntityId = $this->intOrNull($data['legalEntityId'] ?? null);
        $parentId = $this->intOrNull($data['parentId'] ?? null);
        $responsibleUserId = $this->intOrNull($data['responsibleUserId'] ?? null);

        $this->assertLegalEntity($legalEntityId);
        $this->assertResponsibleUser($responsibleUserId);
        $this->assertParent($parentId, null);
        $this->assertUnique($name, $code, $legalEntityId, null);

        $department = new Department(
            $name,
            $code,
            $legalEntityId,
            $parentId,
            $responsibleUserId,
            $this->boolOrDefault($data['isActive'] ?? null, true),
            $this->stringOrNull($data['description'] ?? null),
        );
        $this->departments->save($department);
        $this->auditService->log(self::ENTITY_TYPE, (string) $department->getId(), AuditAction::Create);

        return $department;
    }

    public function update(int $id, array $data): Department
    {
        $department = $this->findById($id);
        $before = [
            'name' => $department->getName(),
            'code' => $department->getCode(),
            'legalEntityId' => $department->getLegalEntityId(),
        ];

        $name = $department->getName();
        if (array_key_exists('name', $data)) {
            $name = $this->requireName($data);
            $department->changeName($name);
        }

        $code = $department->getCode();
        if (array_key_exists('code', $data)) {
            $code = $this->normalizeCode($data['code']);
            $department->changeCode($code);
        }

        $legalEntityId = $department->getLegalEntityId();
        if (array_key_exists('legalEntityId', $data)) {
            $legalEntityId = $this->intOrNull($data['legalEntityId']);
            $this->assertLegalEntity($legalEntityId);
            $department->changeLegalEntity($legalEntityId);
        }

        if (array_key_exists('responsibleUserId', $data)) {
            $responsibleUserId = $this->intOrNull($data['responsibleUserId']);
            $this->assertResponsibleUser($responsibleUserId);
            $department->changeResponsibleUser($responsibleUserId);
        }

        if (array_key_exists('parentId', $data)) {
            $parentId = $this->intOrNull($data['parentId']);
            $this->assertParent($parentId, $id);
            $department->changeParent($parentId);
        }

        if (
            $name !== $before['name']
            || $code !== $before['code']
            || $legalEntityId !== $before['legalEntityId']
        ) {
            $this->assertUnique($name, $code, $legalEntityId, $id);
        }

        if (array_key_exists('isActive', $data)) {
            $department->changeActive($this->boolOrDefault($data['isActive'], true));
        }
        if (array_key_exists('description', $data)) {
            $department->changeDescription($this->stringOrNull($data['description']));
        }

        $this->departments->save($department);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update);

        return $department;
    }

    public function delete(int $id): void
    {
        $department = $this->findById($id);
        $this->departments->delete($department);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    public function restore(int $id): Department
    {
        $department = $this->departments->findWithDeleted($id);
        if ($department === null) {
            throw DepartmentNotFoundException::forId($id);
        }
        $department->restore();
        $this->departments->save($department);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);

        return $department;
    }

    public function findById(int $id): Department
    {
        $department = $this->departments->findById($id);
        if ($department === null) {
            throw DepartmentNotFoundException::forId($id);
        }

        return $department;
    }

    public function findPage(
        PaginationParams $params,
        ?int $legalEntityId = null,
        ?bool $isActive = null,
        ?string $search = null,
    ): PaginatedResult {
        return $this->departments->findPage($params, $legalEntityId, $isActive, $search);
    }

    public function listTree(?int $legalEntityId = null): array
    {
        $items = $this->departments->findAll($legalEntityId);
        $existing = [];
        foreach ($items as $item) {
            $itemId = $item->getId();
            if ($itemId !== null) {
                $existing[$itemId] = true;
            }
        }

        foreach ($items as $item) {
            $parentId = $item->getParentId();
            if ($parentId !== null && !isset($existing[$parentId])) {
                $item->changeParent(null);
            }
        }

        usort($items, static fn (Department $a, Department $b): int => [mb_strtolower($a->getName()), $a->getId() ?? 0]
            <=> [mb_strtolower($b->getName()), $b->getId() ?? 0]);

        return $items;
    }

    private function assertUnique(string $name, ?string $code, ?int $legalEntityId, ?int $excludeId): void
    {
        $byName = $this->departments->findByNameAndScope($name, $legalEntityId);
        if ($byName !== null && $byName->getId() !== $excludeId) {
            throw DepartmentNameAlreadyExistsException::forName($name);
        }

        if ($code !== null) {
            $byCode = $this->departments->findByCodeAndScope($code, $legalEntityId);
            if ($byCode !== null && $byCode->getId() !== $excludeId) {
                throw DepartmentCodeAlreadyExistsException::forCode($code);
            }
        }
    }

    private function assertParent(?int $parentId, ?int $selfId): void
    {
        if ($parentId === null) {
            return;
        }
        if ($selfId !== null && $parentId === $selfId) {
            throw DepartmentCannotBeOwnParentException::forId($selfId);
        }

        $parent = $this->departments->findById($parentId);
        if ($parent === null) {
            throw DepartmentValidationException::missingParent($parentId);
        }
        if ($selfId === null) {
            return;
        }

        $cursor = $parent;
        $depth = 0;
        while ($cursor !== null && $depth++ < self::MAX_DEPTH) {
            if ($cursor->getId() === $selfId) {
                throw DepartmentCycleException::detected();
            }
            $nextId = $cursor->getParentId();
            $cursor = $nextId === null ? null : $this->departments->findById($nextId);
        }
    }

    private function assertLegalEntity(?int $legalEntityId): void
    {
        if ($legalEntityId !== null && $this->legalEntities->findById($legalEntityId) === null) {
            throw DepartmentValidationException::invalidField('legalEntityId');
        }
    }

    private function assertResponsibleUser(?int $responsibleUserId): void
    {
        if ($responsibleUserId !== null && $this->users->findById($responsibleUserId) === null) {
            throw DepartmentValidationException::invalidField('responsibleUserId');
        }
    }

    private function requireName(array $data): string
    {
        $name = $this->stringOrNull($data['name'] ?? null);
        if ($name === null || trim($name) === '') {
            throw DepartmentValidationException::invalidField('name');
        }

        return trim($name);
    }

    private function normalizeCode(mixed $value): ?string
    {
        $code = $this->stringOrNull($value);
        if ($code === null) {
            return null;
        }
        $code = trim($code);

        return $code === '' ? null : $code;
    }

    private function intOrNull(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function boolOrDefault(mixed $value, bool $default): bool
    {
        return is_bool($value) ? $value : $default;
    }
}
