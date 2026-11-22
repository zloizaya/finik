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

namespace App\Module\FixedAsset\Domain\Entity;

use App\Module\Category\Domain\Entity\Category;
use App\Module\FixedAsset\Domain\Enum\DepreciationMethod;
use App\Module\FixedAsset\Domain\Enum\FixedAssetStatus;
use App\Module\Wallet\Domain\Entity\Wallet;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

#[Entity(table: 'fixed_assets')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class FixedAsset
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(64)')]
    private string $inventoryNumber;

    /** Дата постановки на учёт. */
    #[Column(type: 'date')]
    private DateTimeImmutable $acquiredAt;

    /** Первоначальная стоимость в копейках. */
    #[Column(type: 'bigInteger')]
    private int $initialCost;

    /** Остаточная стоимость в копейках. */
    #[Column(type: 'bigInteger')]
    private int $residualValue;

    #[Column(type: 'integer')]
    private int $usefulLifeMonths;

    /** linear|reducing_balance — см. DepreciationMethod. */
    #[Column(type: 'string(32)')]
    private string $depreciationMethod;

    /** active|disposed — см. FixedAssetStatus. */
    #[Column(type: 'string(16)')]
    private string $status;

    /** Накопленная амортизация в копейках. */
    #[Column(type: 'bigInteger', defaultValue: 0)]
    private int $accumulatedDepreciation = 0;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $disposedAt = null;

    /** Справочный id проекта (сквозной reference, без Cycle-relation). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $projectId = null;

    /** Справочный id юрлица (группа компаний). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $legalEntityId = null;

    /** Подразделение (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $departmentId = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $model = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $serialNumber = null;

    #[Column(type: 'string(64)', nullable: true)]
    private ?string $color = null;

    /** Сотрудник, за которым закреплена позиция (сквозной reference). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $assignedEmployeeId = null;

    #[RefersTo(target: Wallet::class, nullable: true, innerKey: 'wallet_id', fkAction: 'SET NULL')]
    private ?Wallet $wallet = null;

    #[RefersTo(target: Category::class, nullable: true, innerKey: 'category_id', fkAction: 'SET NULL')]
    private ?Category $category = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    public function __construct(
        string $name,
        string $inventoryNumber,
        DateTimeImmutable $acquiredAt,
        int $initialCost,
        int $residualValue,
        int $usefulLifeMonths,
        DepreciationMethod $depreciationMethod = DepreciationMethod::LINEAR,
        ?Wallet $wallet = null,
        ?Category $category = null,
        ?int $projectId = null,
        ?int $legalEntityId = null,
    ) {
        self::assertFinancials($initialCost, $residualValue, $usefulLifeMonths);

        $this->name = $name;
        $this->inventoryNumber = $inventoryNumber;
        $this->acquiredAt = $acquiredAt;
        $this->initialCost = $initialCost;
        $this->residualValue = $residualValue;
        $this->usefulLifeMonths = $usefulLifeMonths;
        $this->depreciationMethod = $depreciationMethod->value;
        $this->status = FixedAssetStatus::ACTIVE->value;
        $this->wallet = $wallet;
        $this->category = $category;
        $this->projectId = $projectId;
        $this->legalEntityId = $legalEntityId;
        $this->createdAt = new DateTimeImmutable();
    }

    public static function assertFinancials(int $initialCost, int $residualValue, int $usefulLifeMonths): void
    {
        if ($initialCost <= 0) {
            throw new InvalidArgumentException('Initial cost must be positive.');
        }
        if ($residualValue < 0) {
            throw new InvalidArgumentException('Residual value must not be negative.');
        }
        if ($residualValue > $initialCost) {
            throw new InvalidArgumentException('Residual value must not exceed initial cost.');
        }
        if ($usefulLifeMonths <= 0) {
            throw new InvalidArgumentException('Useful life must be at least one month.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getInventoryNumber(): string
    {
        return $this->inventoryNumber;
    }

    public function getAcquiredAt(): DateTimeImmutable
    {
        return $this->acquiredAt;
    }

    public function getInitialCost(): int
    {
        return $this->initialCost;
    }

    public function getResidualValue(): int
    {
        return $this->residualValue;
    }

    public function getUsefulLifeMonths(): int
    {
        return $this->usefulLifeMonths;
    }

    public function getDepreciationMethod(): string
    {
        return $this->depreciationMethod;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isDisposed(): bool
    {
        return $this->status === FixedAssetStatus::DISPOSED->value;
    }

    public function getAccumulatedDepreciation(): int
    {
        return $this->accumulatedDepreciation;
    }

    /**
     * Текущая балансовая стоимость: первоначальная минус накопленная амортизация,
     * но не ниже остаточной.
     */
    public function getBookValue(): int
    {
        return max($this->residualValue, $this->initialCost - $this->accumulatedDepreciation);
    }

    /**
     * Балансовая стоимость на дату — для балансового отчёта.
     *
     * Накопленная амортизация передаётся снаружи: у отчёта своя дата, а у карточки —
     * текущее накопленное значение, поэтому для исторических дат считать его здесь
     * нельзя (см. DepreciationEntryRepositoryInterface::sumByAssets()).
     *
     * @param int $accumulatedAsOf Накопленная амортизация на $asOf, в копейках.
     */
    public function getBookValueAsOf(DateTimeImmutable $asOf, int $accumulatedAsOf): int
    {
        if ($this->acquiredAt > $asOf) {
            return 0;
        }

        if ($this->disposedAt !== null && $this->disposedAt <= $asOf) {
            return 0;
        }

        return max($this->residualValue, $this->initialCost - $accumulatedAsOf);
    }

    public function getDisposedAt(): ?DateTimeImmutable
    {
        return $this->disposedAt;
    }

    public function getWallet(): ?Wallet
    {
        return $this->wallet;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function markDeleted(): void
    {
        $this->deletedAt = new DateTimeImmutable();
    }

    public function restore(): void
    {
        $this->deletedAt = null;
    }

    public function changeDetails(
        string $name,
        string $inventoryNumber,
        DateTimeImmutable $acquiredAt,
        int $initialCost,
        int $residualValue,
        int $usefulLifeMonths,
        DepreciationMethod $depreciationMethod,
        ?Wallet $wallet,
        ?Category $category,
    ): void {
        if ($this->isDisposed()) {
            throw new InvalidArgumentException('Disposed asset cannot be modified.');
        }

        self::assertFinancials($initialCost, $residualValue, $usefulLifeMonths);
        if ($initialCost < $this->accumulatedDepreciation) {
            throw new InvalidArgumentException('Initial cost cannot be less than accumulated depreciation.');
        }

        $this->name = $name;
        $this->inventoryNumber = $inventoryNumber;
        $this->acquiredAt = $acquiredAt;
        $this->initialCost = $initialCost;
        $this->residualValue = $residualValue;
        $this->usefulLifeMonths = $usefulLifeMonths;
        $this->depreciationMethod = $depreciationMethod->value;
        $this->wallet = $wallet;
        $this->category = $category;
    }

    public function accrueDepreciation(int $amount): void
    {
        $this->accumulatedDepreciation += $amount;
    }

    public function dispose(DateTimeImmutable $date): void
    {
        $this->status = FixedAssetStatus::DISPOSED->value;
        $this->disposedAt = $date;
    }
    public function getDepartmentId(): ?int
    {
        return $this->departmentId;
    }

    public function changeDepartment(?int $departmentId): void
    {
        $this->departmentId = $departmentId;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function getSerialNumber(): ?string
    {
        return $this->serialNumber;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function getAssignedEmployeeId(): ?int
    {
        return $this->assignedEmployeeId;
    }

    public function changeAssignment(
        ?string $model,
        ?string $serialNumber,
        ?string $color,
        ?int $assignedEmployeeId,
    ): void {
        $this->model = $model;
        $this->serialNumber = $serialNumber;
        $this->color = $color;
        $this->assignedEmployeeId = $assignedEmployeeId;
    }
}
