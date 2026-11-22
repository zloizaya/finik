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

namespace App\Module\FixedAsset\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\FixedAsset\Domain\Entity\DepreciationEntry;
use App\Module\FixedAsset\Domain\Entity\FixedAsset;
use App\Module\FixedAsset\Domain\Enum\DepreciationMethod;
use App\Module\FixedAsset\Domain\Enum\FixedAssetStatus;
use App\Module\FixedAsset\Domain\Exception\FixedAssetDisposedException;
use App\Module\FixedAsset\Domain\Exception\FixedAssetHasDepreciationException;
use App\Module\FixedAsset\Domain\Exception\FixedAssetInventoryNumberExistsException;
use App\Module\FixedAsset\Domain\Exception\FixedAssetNotFoundException;
use App\Module\FixedAsset\Domain\Repository\DepreciationEntryRepositoryInterface;
use App\Module\FixedAsset\Domain\Repository\FixedAssetRepositoryInterface;
use App\Module\FixedAsset\Domain\Service\DepreciationCalculator;
use App\Module\FixedAsset\Domain\Service\FixedAssetServiceInterface;
use App\Module\FixedAsset\Domain\ValueObject\DepreciationRunResult;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function trim;

final class FixedAssetService implements FixedAssetServiceInterface
{
    private const ENTITY_TYPE = 'fixed_asset';

    public function __construct(
        private readonly FixedAssetRepositoryInterface $assetRepository,
        private readonly DepreciationEntryRepositoryInterface $entryRepository,
        private readonly DepreciationCalculator $calculator,
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly AuditServiceInterface $auditService,
        private readonly LegalEntityRepositoryInterface $legalEntityRepository,
        private readonly ?DepartmentRepositoryInterface $departmentRepository = null,
        private readonly ?EmployeeRepositoryInterface $employeeRepository = null,
    ) {
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?string $method = null,
        ?int $walletId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): PaginatedResult {
        return $this->assetRepository->findPage($params, $status, $method, $walletId, $legalEntityFilter, $departmentId);
    }

    public function findAll(?string $status = null, ?string $method = null, ?int $walletId = null, ?int $departmentId = null): array
    {
        return $this->assetRepository->findAll($status, $method, $walletId, null, null, $departmentId);
    }

    public function findById(int $id): ?FixedAsset
    {
        return $this->assetRepository->findById($id);
    }

    public function create(
        string $name,
        string $inventoryNumber,
        DateTimeImmutable $acquiredAt,
        int $initialCost,
        int $residualValue,
        int $usefulLifeMonths,
        string $depreciationMethod,
        ?int $walletId,
        ?int $categoryId,
        ?int $legalEntityId = null,
        ?int $departmentId = null,
        ?string $model = null,
        ?string $serialNumber = null,
        ?string $color = null,
        ?int $assignedEmployeeId = null,
    ): FixedAsset {
        if ($this->assetRepository->existsInventoryNumber(trim($inventoryNumber))) {
            throw FixedAssetInventoryNumberExistsException::forNumber($inventoryNumber);
        }

        $wallet = $walletId !== null ? $this->walletRepository->findById($walletId) : null;
        if ($walletId !== null && $wallet === null) {
            throw new InvalidArgumentException("Wallet with id {$walletId} not found.");
        }

        $category = $categoryId !== null ? $this->categoryRepository->findById($categoryId) : null;
        if ($categoryId !== null && $category === null) {
            throw new InvalidArgumentException("Category with id {$categoryId} not found.");
        }

        if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
            throw LegalEntityNotFoundException::forId($legalEntityId);
        }
        // Юрлицо наследуется от кошелька, если не задано явно.
        $legalEntityId ??= $wallet?->getLegalEntityId();

        $this->assertDepartment($departmentId);

        $asset = new FixedAsset(
            name: trim($name),
            inventoryNumber: trim($inventoryNumber),
            acquiredAt: $acquiredAt,
            initialCost: $initialCost,
            residualValue: $residualValue,
            usefulLifeMonths: $usefulLifeMonths,
            depreciationMethod: $this->method($depreciationMethod),
            wallet: $wallet,
            category: $category,
            legalEntityId: $legalEntityId,
        );
        $asset->changeDepartment($departmentId);
        $this->assertEmployee($assignedEmployeeId);
        $asset->changeAssignment(
            $this->nullableString($model),
            $this->nullableString($serialNumber),
            $this->nullableString($color),
            $assignedEmployeeId,
        );
        $this->assetRepository->save($asset);

        $this->auditService->log(self::ENTITY_TYPE, (string) $asset->getId(), AuditAction::Create);

        return $asset;
    }

    public function update(int $id, array $fields): FixedAsset
    {
        $asset = $this->requireAsset($id);

        if (array_key_exists('departmentId', $fields)) {
            $departmentId = $fields['departmentId'] === null ? null : (int) $fields['departmentId'];
            $this->assertDepartment($departmentId);
            $asset->changeDepartment($departmentId);
        }

        if ($asset->isDisposed()) {
            throw FixedAssetDisposedException::create();
        }

        if (
            array_key_exists('model', $fields)
            || array_key_exists('serialNumber', $fields)
            || array_key_exists('color', $fields)
            || array_key_exists('assignedEmployeeId', $fields)
        ) {
            $assignedEmployeeId = array_key_exists('assignedEmployeeId', $fields)
                ? ($fields['assignedEmployeeId'] === null || $fields['assignedEmployeeId'] === ''
                    ? null
                    : (int) $fields['assignedEmployeeId'])
                : $asset->getAssignedEmployeeId();
            $this->assertEmployee($assignedEmployeeId);
            $asset->changeAssignment(
                array_key_exists('model', $fields) ? $this->nullableString($fields['model']) : $asset->getModel(),
                array_key_exists('serialNumber', $fields)
                    ? $this->nullableString($fields['serialNumber'])
                    : $asset->getSerialNumber(),
                array_key_exists('color', $fields) ? $this->nullableString($fields['color']) : $asset->getColor(),
                $assignedEmployeeId,
            );
        }

        $inventoryNumber = $asset->getInventoryNumber();
        if (array_key_exists('inventoryNumber', $fields) && $fields['inventoryNumber'] !== null) {
            $inventoryNumber = trim((string) $fields['inventoryNumber']);
            if ($this->assetRepository->existsInventoryNumber($inventoryNumber, $id)) {
                throw FixedAssetInventoryNumberExistsException::forNumber($inventoryNumber);
            }
        }

        $walletId = $asset->getWallet()?->getId();
        if (array_key_exists('walletId', $fields)) {
            $walletId = $fields['walletId'] === null ? null : (int) $fields['walletId'];
        }
        $wallet = $walletId !== null ? $this->walletRepository->findById($walletId) : null;
        if ($walletId !== null && $wallet === null) {
            throw new InvalidArgumentException("Wallet with id {$walletId} not found.");
        }

        $categoryId = $asset->getCategory()?->getId();
        if (array_key_exists('categoryId', $fields)) {
            $categoryId = $fields['categoryId'] === null ? null : (int) $fields['categoryId'];
        }
        $category = $categoryId !== null ? $this->categoryRepository->findById($categoryId) : null;
        if ($categoryId !== null && $category === null) {
            throw new InvalidArgumentException("Category with id {$categoryId} not found.");
        }

        if (array_key_exists('legalEntityId', $fields)) {
            $legalEntityId = $fields['legalEntityId'] === null || $fields['legalEntityId'] === ''
                ? null
                : (int) $fields['legalEntityId'];
            if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
                throw LegalEntityNotFoundException::forId($legalEntityId);
            }

            $asset->changeLegalEntity($legalEntityId);
        }

        $asset->changeDetails(
            name: array_key_exists('name', $fields) ? trim((string) $fields['name']) : $asset->getName(),
            inventoryNumber: $inventoryNumber,
            acquiredAt: $this->dateOr($fields, 'acquiredAt', $asset->getAcquiredAt()),
            initialCost: array_key_exists('initialCost', $fields) ? (int) $fields['initialCost'] : $asset->getInitialCost(),
            residualValue: array_key_exists('residualValue', $fields) ? (int) $fields['residualValue'] : $asset->getResidualValue(),
            usefulLifeMonths: array_key_exists('usefulLifeMonths', $fields)
                ? (int) $fields['usefulLifeMonths']
                : $asset->getUsefulLifeMonths(),
            depreciationMethod: array_key_exists('depreciationMethod', $fields)
                ? $this->method((string) $fields['depreciationMethod'])
                : $this->method($asset->getDepreciationMethod()),
            wallet: $wallet,
            category: $category,
        );

        $this->assetRepository->save($asset);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update);

        return $asset;
    }

    public function dispose(int $id, DateTimeImmutable $date): FixedAsset
    {
        $asset = $this->requireAsset($id);

        if ($asset->isDisposed()) {
            throw FixedAssetDisposedException::create();
        }

        $asset->dispose($date);
        $this->assetRepository->save($asset);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            ['status' => ['from' => FixedAssetStatus::ACTIVE->value, 'to' => FixedAssetStatus::DISPOSED->value]],
        );

        return $asset;
    }

    public function depreciate(int $assetId, ?DateTimeImmutable $asOf = null): DepreciationRunResult
    {
        $asset = $this->requireAsset($assetId);
        $asOf ??= new DateTimeImmutable('today');

        $accrued = $this->accrueFor($asset, $asOf);

        return DepreciationRunResult::fromAssets([[
            'assetId' => $assetId,
            'entries' => $accrued['count'],
            'amount' => $accrued['amount'],
        ]]);
    }

    public function depreciateAll(?DateTimeImmutable $asOf = null): DepreciationRunResult
    {
        $asOf ??= new DateTimeImmutable('today');

        $rows = [];
        foreach ($this->assetRepository->findActiveForDepreciation($asOf) as $asset) {
            $id = $asset->getId();
            if ($id === null) {
                continue;
            }

            $accrued = $this->accrueFor($asset, $asOf);

            if ($accrued['count'] === 0) {
                continue;
            }

            $rows[] = [
                'assetId' => $id,
                'entries' => $accrued['count'],
                'amount' => $accrued['amount'],
            ];
        }

        if ($rows === []) {
            return DepreciationRunResult::empty();
        }

        return DepreciationRunResult::fromAssets($rows);
    }

    public function schedule(int $assetId, ?DateTimeImmutable $asOf = null): array
    {
        $asset = $this->requireAsset($assetId);
        $asOf ??= new DateTimeImmutable('today');

        $rows = [];
        foreach ($this->calculator->monthlySchedule($asset, $asOf) as $item) {
            $rows[] = ['assetId' => $assetId] + $item;
        }

        return $rows;
    }

    public function delete(int $id): void
    {
        $asset = $this->requireAsset($id);

        if ($this->entryRepository->countByAsset($id) > 0) {
            throw FixedAssetHasDepreciationException::create();
        }

        $this->assetRepository->delete($asset);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    public function restore(int $id): void
    {
        $asset = $this->assetRepository->findWithDeleted($id);

        if ($asset === null) {
            throw FixedAssetNotFoundException::forId($id);
        }

        $this->assetRepository->restore($asset);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore);
    }

    /**
     * Начисляет амортизацию за все месяцы, ещё не закрытые начислениями.
     *
     * @return array{count: int, amount: int} Создано проводок и их сумма.
     */
    private function accrueFor(FixedAsset $asset, DateTimeImmutable $asOf): array
    {
        $count = 0;
        $amount = 0;

        foreach ($this->calculator->monthlySchedule($asset, $asOf) as $item) {
            $periodStart = new DateTimeImmutable($item['periodStart']);

            if ($this->entryRepository->existsForPeriod((int) $asset->getId(), $periodStart)) {
                continue;
            }

            $this->entryRepository->save(
                new DepreciationEntry(
                    $asset,
                    $periodStart,
                    new DateTimeImmutable($item['periodEnd']),
                    $item['amount'],
                ),
            );
            $asset->accrueDepreciation($item['amount']);
            $count++;
            $amount += $item['amount'];
        }

        if ($count > 0) {
            $this->assetRepository->save($asset);
        }

        return ['count' => $count, 'amount' => $amount];
    }

    private function requireAsset(int $id): FixedAsset
    {
        $asset = $this->assetRepository->findById($id);

        if ($asset === null) {
            throw FixedAssetNotFoundException::forId($id);
        }

        return $asset;
    }

    private function method(string $method): DepreciationMethod
    {
        $value = trim($method);

        return DepreciationMethod::tryFrom($value === '' ? DepreciationCalculator::DEFAULT_METHOD : $value)
            ?? DepreciationMethod::LINEAR;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function dateOr(array $fields, string $key, DateTimeImmutable $fallback): DateTimeImmutable
    {
        if (!array_key_exists($key, $fields) || $fields[$key] === null || $fields[$key] === '') {
            return $fallback;
        }

        return new DateTimeImmutable((string) $fields[$key]);
    }
    private function assertDepartment(?int $departmentId): void
    {
        if ($departmentId !== null && $this->departmentRepository?->findById($departmentId) === null) {
            throw DepartmentValidationException::invalidField('departmentId');
        }
    }

    private function assertEmployee(?int $employeeId): void
    {
        if ($employeeId !== null && $this->employeeRepository?->findById($employeeId) === null) {
            throw new InvalidArgumentException("Employee with id {$employeeId} not found.");
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
