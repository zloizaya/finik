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

namespace App\Module\Categorization\Domain\Entity;

use App\Module\Categorization\Domain\Enum\CategorizationField;
use App\Module\Categorization\Domain\ValueObject\CategorizationCondition;
use App\Module\Category\Domain\Entity\Category;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\Project\Domain\Entity\Project;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Shared\Domain\Json\JsonCodec;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Правило автоматической категоризации операций.
 *
 * Правило срабатывает, если текст операции (`condition.field` = description /
 * purpose) или ИНН контрагента удовлетворяет условию, а в `counterparty_id`
 * (если задан) указан именно тот контрагент. Категория правила должна
 * совпадать по типу с типом операции (income/expense), иначе правило
 * пропускается — так расход не попадёт в категорию доходов.
 *
 * Правила применяются по возрастанию `priority` (меньше — раньше), первое
 * совпавшее выигрывает; при равенстве — по `id`.
 */
#[Entity(table: 'categorization_rules')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class CategorizationRule
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** Меньше — раньше применяется. */
    #[Column(type: 'integer')]
    private int $priority;

    /** JSON-строка условия `{field, operator, value}`. */
    #[Column(type: 'text')]
    private string $condition;

    #[Column(type: 'integer')]
    private int $categoryId;

    #[RefersTo(target: Category::class, innerKey: 'category_id', fkAction: 'CASCADE')]
    private Category $category;

    /** Необязательное ограничение правила одним контрагентом. */
    #[Column(type: 'integer', nullable: true)]
    private ?int $counterpartyId = null;

    #[Column(type: 'boolean', defaultValue: true)]
    private bool $isActive = true;

    #[Column(type: 'string', length: 120, nullable: true)]
    private ?string $name = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $conditions = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $walletId = null;

    #[RefersTo(target: Wallet::class, innerKey: 'wallet_id', nullable: true, fkAction: 'SET NULL')]
    private ?Wallet $wallet = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $legalEntityId = null;

    #[RefersTo(target: LegalEntity::class, innerKey: 'legal_entity_id', nullable: true, fkAction: 'SET NULL')]
    private ?LegalEntity $legalEntity = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $projectId = null;

    #[RefersTo(target: Project::class, innerKey: 'project_id', nullable: true, fkAction: 'SET NULL')]
    private ?Project $project = null;

    #[Column(type: 'string', length: 10, nullable: true)]
    private ?string $transactionType = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $minAmount = null;

    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $maxAmount = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $priority,
        CategorizationCondition $condition,
        Category $category,
        ?int $counterpartyId = null,
        bool $isActive = true,
    ) {
        $this->priority = $priority;
        $this->condition = $condition->toJson();
        $this->category = $category;
        $this->categoryId = $category->getId() ?? 0;
        $this->counterpartyId = $counterpartyId;
        $this->isActive = $isActive;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function getCondition(): CategorizationCondition
    {
        return CategorizationCondition::fromJson($this->condition);
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getConditions(): ?array
    {
        if ($this->conditions === null) {
            return null;
        }
        /** @var array<array-key, mixed> $decoded */
        $decoded = JsonCodec::decode($this->conditions);
        return $decoded;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function getCategoryId(): ?int
    {
        return $this->categoryId;
    }

    public function getCounterpartyId(): ?int
    {
        return $this->counterpartyId;
    }

    public function getWalletId(): ?int
    {
        return $this->walletId;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function getTransactionType(): ?string
    {
        return $this->transactionType;
    }

    public function getMinAmount(): ?int
    {
        return $this->minAmount;
    }

    public function getMaxAmount(): ?int
    {
        return $this->maxAmount;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changePriority(int $priority): void
    {
        $this->priority = $priority;
    }

    public function changeCondition(CategorizationCondition $condition): void
    {
        $this->condition = $condition->toJson();
    }

    public function changeCategory(Category $category): void
    {
        $this->category = $category;
        // Держим скалярный ключ в синхроне с relation: при persist Cycle
        // пишет именно его (см. dual-mapping categoryId/category_id).
        $this->categoryId = $category->getId() ?? 0;
    }

    public function changeCounterparty(?int $counterpartyId): void
    {
        $this->counterpartyId = $counterpartyId;
    }

    public function changeName(?string $name): void
    {
        $this->name = $name;
    }

    public function changeDescription(?string $description): void
    {
        $this->description = $description;
    }

    /**
     * @param list<array{field: string, operator: string, value: string}>|null $conditions
     */
    public function changeConditions(?array $conditions): void
    {
        $this->conditions = $conditions === null || $conditions === []
            ? null
            : JsonCodec::encode($conditions);
    }

    public function changeWallet(?int $walletId): void
    {
        $this->walletId = $walletId;
    }

    public function changeLegalEntity(?int $legalEntityId): void
    {
        $this->legalEntityId = $legalEntityId;
    }

    public function changeProject(?int $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function changeTransactionType(?string $transactionType): void
    {
        $this->transactionType = $transactionType;
    }

    public function changeAmountRange(?int $minAmount, ?int $maxAmount): void
    {
        $this->minAmount = $minAmount;
        $this->maxAmount = $maxAmount;
    }

    public function activate(): void
    {
        $this->isActive = true;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }

    /**
     * Применяется ли правило к операции с такими данными.
     */
    public function matches(?string $description, ?string $counterpartyInn): bool
    {
        $condition = $this->getCondition();

        $subject = match ($condition->getField()) {
            CategorizationField::COUNTERPARTY_INN => $counterpartyInn,
            default => $description,
        };

        return $condition->matches($subject);
    }

    /**
     * Для API-вывода (сырое условие без повторной валидации).
     *
     * @return array{field: string, operator: string, value: string}
     */
    public function rawCondition(): array
    {
        /** @var array{field: string, operator: string, value: string} $decoded */
        $decoded = JsonCodec::decode($this->condition);

        return $decoded;
    }
}
