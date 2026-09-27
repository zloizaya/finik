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
use App\Module\Categorization\Domain\Exception\CategorizationRuleNotFoundException;
use App\Module\Categorization\Domain\Repository\CategorizationRuleRepositoryInterface;
use App\Module\Categorization\Domain\Service\CategorizationServiceInterface;
use App\Module\Categorization\Domain\ValueObject\CategorizationCondition;
use App\Module\Categorization\Domain\ValueObject\CategorizationContext;
use App\Module\Categorization\Domain\ValueObject\CategorizationMatch;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use LogicException;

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
    public function __construct(
        private CategorizationRuleRepositoryInterface $ruleRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private TransactionRepositoryInterface $transactionRepository,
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
    ): CategorizationRule {
        if ($counterpartyId !== null) {
            $this->assertCounterpartyExists($counterpartyId);
        }

        $rule = new CategorizationRule(
            $priority,
            $condition,
            $this->findCategory($categoryId),
            $counterpartyId,
            $isActive,
        );

        $this->ruleRepository->save($rule);

        return $rule;
    }

    public function update(
        int $id,
        ?int $priority = null,
        ?CategorizationCondition $condition = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        bool $replaceCounterparty = false,
        ?bool $isActive = null,
    ): CategorizationRule {
        $rule = $this->get($id);

        if ($priority !== null) {
            $rule->changePriority($priority);
        }
        if ($condition !== null) {
            $rule->changeCondition($condition);
        }
        if ($categoryId !== null) {
            $rule->changeCategory($this->findCategory($categoryId));
        }
        if ($replaceCounterparty) {
            if ($counterpartyId !== null) {
                $this->assertCounterpartyExists($counterpartyId);
            }

            $rule->changeCounterparty($counterpartyId);
        }
        if ($isActive !== null) {
            $isActive ? $rule->activate() : $rule->deactivate();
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

            $category = $rule->getCategory();
            if ($type !== null && $category->getType() !== $type) {
                continue;
            }

            $ruleId = $rule->getId() ?? throw new LogicException('Categorization rule has no id.');

            return new CategorizationMatch($ruleId, $rule->getPriority(), $category);
        }

        return null;
    }

    public function apply(Transaction $transaction): bool
    {
        if ($transaction->getCategory() !== null) {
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

        $transaction->changeCategory($match->getCategory());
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

    private function assertCounterpartyExists(int $counterpartyId): void
    {
        if ($this->counterpartyRepository->findById($counterpartyId) === null) {
            throw CounterpartyNotFoundException::forId($counterpartyId);
        }
    }
}
