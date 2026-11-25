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

namespace App\Module\Categorization\Application\Service;

use App\Module\Categorization\Domain\Entity\CategorizationRule;
use App\Module\Categorization\Domain\Exception\CategorizationInvalidAmountRangeException;
use App\Module\Categorization\Domain\Exception\CategorizationInvalidConditionException;
use App\Module\Categorization\Domain\Exception\CategorizationRuleNotFoundException;
use App\Module\Categorization\Domain\Repository\CategorizationRuleRepositoryInterface;
use App\Module\Categorization\Application\Service\CategorizationServiceInterface;
use App\Module\Categorization\Domain\ValueObject\CategorizationCondition;
use App\Module\Categorization\Domain\ValueObject\CategorizationContext;
use App\Module\Categorization\Domain\ValueObject\CategorizationMatch;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use LogicException;

use function array_key_exists;
use function array_values;
use function count;
use function is_array;
use function is_string;
use function trim;

/**
 * Правила автоматической категоризации операций.
 *
 * Основной сценарий — импорт банковской выписки: у созданной операции без
 * категории вызывается {@see apply()}, и первое совпавшее активное правило
 * (порядок — priority) проставляет свою категорию. Категория правила должна
 * совпадать по типу с типом операции, иначе правило пропускается: расход не
 * должен попадать в категорию доходов.
 */
final readonly class CategorizationService implements CategorizationServiceInterface
{
    /** Максимум условий в `conditions[]` — защита от «рукопожатных» правил. */
    private const MAX_CONDITIONS = 20;

    public function __construct(
        private CategorizationRuleRepositoryInterface $ruleRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private TransactionRepositoryInterface $transactionRepository,
        private WalletRepositoryInterface $walletRepository,
        private LegalEntityRepositoryInterface $legalEntityRepository,
        private ProjectRepositoryInterface $projectRepository,
    ) {
    }

    public function list(
        ?bool $isActive = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        PaginationParams $params = new PaginationParams(),
    ): PaginatedResult {
        return $this->ruleRepository->findAll($isActive, $categoryId, $counterpartyId, $params);
    }

    public function get(int $id): CategorizationRule
    {
        return $this->ruleRepository->findById($id)
            ?? throw CategorizationRuleNotFoundException::forId($id);
    }

    public function create(
        int $priority,
        CategorizationCondition $condition,
        int $categoryId,
        ?int $counterpartyId = null,
        bool $isActive = true,
        ?string $name = null,
        ?string $description = null,
        ?array $conditions = null,
        ?int $walletId = null,
        ?int $legalEntityId = null,
        ?int $projectId = null,
        ?string $transactionType = null,
        ?int $minAmount = null,
        ?int $maxAmount = null,
    ): CategorizationRule {
        $this->assertCounterpartyExists($counterpartyId);
        $this->assertWalletExists($walletId);
        $this->assertLegalEntityExists($legalEntityId);
        $this->assertProjectExists($projectId);
        $this->assertAmountRange($minAmount, $maxAmount);

        $this->findCategory($categoryId);

        $rule = new CategorizationRule(
            $priority,
            $condition,
            $categoryId,
            $counterpartyId,
            $isActive,
        );
        $rule->changeName(self::normalizeText($name));
        $rule->changeDescription(self::normalizeText($description));
        $rule->changeConditions($this->assertConditions($conditions));
        $rule->changeWallet($walletId);
        $rule->changeLegalEntity($legalEntityId);
        $rule->changeProject($projectId);
        $rule->changeTransactionType(self::normalizeText($transactionType));
        $rule->changeAmountRange($minAmount, $maxAmount);

        $this->ruleRepository->save($rule);

        return $rule;
    }

    public function update(int $id, array $changes): CategorizationRule
    {
        $rule = $this->get($id);

        if (array_key_exists('priority', $changes) && $changes['priority'] !== null) {
            $rule->changePriority((int) $changes['priority']);
        }
        $condition = $changes['condition'] ?? null;
        if ($condition instanceof CategorizationCondition) {
            $rule->changeCondition($condition);
        }
        if (array_key_exists('categoryId', $changes) && $changes['categoryId'] !== null) {
            $categoryId = (int) $changes['categoryId'];
            $this->findCategory($categoryId);
            $rule->changeCategory($categoryId);
        }
        if (array_key_exists('counterpartyId', $changes)) {
            $counterpartyId = self::nullableInt($changes['counterpartyId']);
            $this->assertCounterpartyExists($counterpartyId);
            $rule->changeCounterparty($counterpartyId);
        }
        if (array_key_exists('isActive', $changes)) {
            $changes['isActive'] ? $rule->activate() : $rule->deactivate();
        }
        if (array_key_exists('name', $changes)) {
            $rule->changeName(self::normalizeText($changes['name']));
        }
        if (array_key_exists('description', $changes)) {
            $rule->changeDescription(self::normalizeText($changes['description']));
        }
        if (array_key_exists('conditions', $changes)) {
            $rule->changeConditions($this->assertConditions($changes['conditions']));
        }
        if (array_key_exists('walletId', $changes)) {
            $walletId = self::nullableInt($changes['walletId']);
            $this->assertWalletExists($walletId);
            $rule->changeWallet($walletId);
        }
        if (array_key_exists('legalEntityId', $changes)) {
            $legalEntityId = self::nullableInt($changes['legalEntityId']);
            $this->assertLegalEntityExists($legalEntityId);
            $rule->changeLegalEntity($legalEntityId);
        }
        if (array_key_exists('projectId', $changes)) {
            $projectId = self::nullableInt($changes['projectId']);
            $this->assertProjectExists($projectId);
            $rule->changeProject($projectId);
        }
        if (array_key_exists('transactionType', $changes)) {
            $rule->changeTransactionType(self::normalizeText($changes['transactionType']));
        }
        if (array_key_exists('minAmount', $changes) || array_key_exists('maxAmount', $changes)) {
            $minAmount = array_key_exists('minAmount', $changes)
                ? self::nullableInt($changes['minAmount'])
                : $rule->getMinAmount();
            $maxAmount = array_key_exists('maxAmount', $changes)
                ? self::nullableInt($changes['maxAmount'])
                : $rule->getMaxAmount();
            $this->assertAmountRange($minAmount, $maxAmount);
            $rule->changeAmountRange($minAmount, $maxAmount);
        }

        $this->ruleRepository->save($rule);

        return $rule;
    }

    public function delete(int $id): void
    {
        $this->ruleRepository->delete($this->get($id));
    }

    public function match(CategorizationContext $context): ?CategorizationMatch
    {
        $description = $context->getDescription();
        $inn = $context->getCounterpartyInn();
        $counterpartyId = $context->getCounterpartyId();
        $type = $context->getTransactionType();

        foreach ($this->ruleRepository->findActiveOrdered() as $rule) {
            if ($counterpartyId !== null && $rule->getCounterpartyId() !== null && $rule->getCounterpartyId() !== $counterpartyId) {
                continue;
            }

            if (!$rule->matches($description, $inn)) {
                continue;
            }

            $categoryId = $rule->getCategoryId();
            $category = $this->categoryRepository->findById($categoryId);
            if ($category === null) {
                continue;
            }

            if ($type !== null && $category->getType() !== $type) {
                continue;
            }

            $ruleId = $rule->getId() ?? throw new LogicException('Categorization rule has no id.');

            return new CategorizationMatch($ruleId, $rule->getPriority(), $categoryId);
        }

        return null;
    }

    public function apply(Transaction $transaction): bool
    {
        if ($transaction->getCategoryId() !== null) {
            return false;
        }

        $counterpartyId = $transaction->getCounterpartyId();
        $counterparty = $counterpartyId === null ? null : $this->counterpartyRepository->findById($counterpartyId);

        $match = $this->match(
            new CategorizationContext(
                $transaction->getDescription(),
                $counterparty?->getInn(),
                $counterpartyId,
                $transaction->getType(),
            ),
        );

        if ($match === null) {
            return false;
        }

        $transaction->changeCategory($match->getCategoryId());
        $this->transactionRepository->save($transaction);

        return true;
    }

    public function testMatch(CategorizationContext $context): ?CategorizationMatch
    {
        return $this->match($context);
    }

    private function findCategory(int $categoryId): Category
    {
        return $this->categoryRepository->findById($categoryId)
            ?? throw CategoryNotFoundException::forId($categoryId);
    }

    private function assertCounterpartyExists(?int $counterpartyId): void
    {
        if ($counterpartyId !== null && $this->counterpartyRepository->findById($counterpartyId) === null) {
            throw CounterpartyNotFoundException::forId($counterpartyId);
        }
    }

    private function assertWalletExists(?int $walletId): void
    {
        if ($walletId !== null && $this->walletRepository->findById($walletId) === null) {
            throw WalletNotFoundException::forId($walletId);
        }
    }

    private function assertLegalEntityExists(?int $legalEntityId): void
    {
        if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
            throw LegalEntityNotFoundException::forId($legalEntityId);
        }
    }

    private function assertProjectExists(?int $projectId): void
    {
        if ($projectId !== null && $this->projectRepository->findById($projectId) === null) {
            throw ProjectNotFoundException::forId($projectId);
        }
    }

    private function assertAmountRange(?int $minAmount, ?int $maxAmount): void
    {
        if ($minAmount !== null && $maxAmount !== null && $minAmount > $maxAmount) {
            throw CategorizationInvalidAmountRangeException::create($minAmount, $maxAmount);
        }
    }

    /**
     * Валидирует многоусловный JSON-массив против `CategorizationCondition`
     * (unknown field/operator → 422) и возвращает канонический список для
     * сущности. `null`/пустой массив = правило работает по legacy-условию.
     *
     * @param mixed $conditions
     * @return list<array{field: string, operator: string, value: string}>|null
     *
     * @throws CategorizationInvalidConditionException
     */
    private function assertConditions(mixed $conditions): ?array
    {
        if ($conditions === null) {
            return null;
        }
        if (!is_array($conditions)) {
            throw CategorizationInvalidConditionException::forListShape();
        }

        $items = array_values($conditions);
        if ($items === []) {
            return null;
        }
        if (count($items) > self::MAX_CONDITIONS) {
            throw CategorizationInvalidConditionException::forTooMany(self::MAX_CONDITIONS);
        }

        $validated = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw CategorizationInvalidConditionException::forShape();
            }

            /** @var array<array-key, mixed> $item */
            $validated[] = CategorizationCondition::fromArray($item)->toArray();
        }

        return $validated;
    }

    /**
     * Текстовое nullable-поле: null/пустая строка = нет значения,
     * остальное — обрезанный trim() текст.
     */
    private static function normalizeText(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
