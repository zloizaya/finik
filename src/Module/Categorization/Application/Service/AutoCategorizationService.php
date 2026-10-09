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
use App\Module\Categorization\Domain\Enum\CategorizationField;
use App\Module\Categorization\Domain\Exception\CategorizationInvalidConditionException;
use App\Module\Categorization\Domain\Repository\CategorizationRuleRepositoryInterface;
use App\Module\Categorization\Domain\Service\AutoCategorizationServiceInterface;
use App\Module\Categorization\Domain\ValueObject\ApplyResult;
use App\Module\Categorization\Domain\ValueObject\AutoCategorizationSuggestion;
use App\Module\Categorization\Domain\ValueObject\CategorizationCondition;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Categorization\Domain\ValueObject\DryRunResult;
use App\Module\Categorization\Domain\ValueObject\MatchedRuleRef;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use Cycle\ORM\EntityManagerInterface;

final readonly class AutoCategorizationService implements AutoCategorizationServiceInterface
{
    public function __construct(
        private CategorizationRuleRepositoryInterface $ruleRepository,
        private TransactionRepositoryInterface $transactionRepository,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private EntityManagerInterface $em,
    ) {
    }

    public function dryRun(array $transactionIds): DryRunResult
    {
        $ids = array_values(array_unique(array_filter($transactionIds, static fn (int $v) => $v > 0)));
        sort($ids);
        $total = count($ids);

        $rules = $this->getActiveRules();
        $suggestions = [];

        $matchedCount = 0;
        foreach ($ids as $txId) {
            $tx = $this->transactionRepository->findById($txId);
            if ($tx === null) {
                $suggestions[] = new AutoCategorizationSuggestion($txId, null, null, 0.0, []);
                continue;
            }

            $ctx = $this->buildContext($tx);
            [$bestCategoryId, $bestProjectId, $confidence, $matchedRules] = $this->findBestMatch($rules, $ctx);

            $matchedRulesRefs = [];
            foreach ($matchedRules as $mr) {
                $matchedRulesRefs[] = new MatchedRuleRef($mr['ruleId'], $mr['matchedConditions']);
            }

            if ($bestCategoryId !== null || $matchedRulesRefs !== []) {
                $matchedCount++;
            }

            $suggestions[] = new AutoCategorizationSuggestion(
                $txId,
                $bestCategoryId,
                $bestProjectId,
                $confidence,
                $matchedRulesRefs,
            );
        }

        return new DryRunResult($suggestions, $total, $matchedCount, $total - $matchedCount);
    }

    public function apply(array $transactionIds): ApplyResult
    {
        $ids = array_values(array_unique(array_filter($transactionIds, static fn (int $v) => $v > 0)));
        sort($ids);

        $rules = $this->getActiveRules();
        $applied = 0;
        $skipped = 0;
        $errors = [];

        foreach ($ids as $txId) {
            $tx = $this->transactionRepository->findById($txId);
            if ($tx === null) {
                $errors[] = ['transactionId' => $txId, 'message' => 'Transaction not found'];
                continue;
            }

            $ctx = $this->buildContext($tx);
            [$bestCategoryId, $bestProjectId, , $matchedRules] = $this->findBestMatch($rules, $ctx);
            if ($matchedRules === []) {
                $skipped++;
                continue;
            }

            $changed = false;
            $bestCategory = $bestCategoryId !== null ? $this->categoryRepository->findById($bestCategoryId) : null;
            if ($bestCategory !== null) {
                $current = $tx->getCategory();
                if ($current === null || $current->getId() !== $bestCategory->getId()) {
                    $tx->changeCategory($bestCategory);
                    $changed = true;
                }
            }

            if ($bestProjectId !== null) {
                $currentProjectId = $tx->getProjectId();
                if ($currentProjectId !== $bestProjectId) {
                    $tx->changeProject($bestProjectId);
                    $changed = true;
                }
            }

            // Повторный запуск идемпотентен: уже разнесённая операция
            // считается применённой, но не попадает в UnitOfWork.
            if ($changed) {
                $this->em->persist($tx);
            }
            $applied++;
        }

        $this->em->run();

        return new ApplyResult($applied, $skipped, $errors);
    }

    /**
     * @return list<CategorizationRule>
     */
    private function getActiveRules(): array
    {
        $all = $this->ruleRepository->findAllActive();
        $rules = [];
        foreach ($all as $r) {
            $rules[] = $r;
        }
        usort($rules, static function (CategorizationRule $a, CategorizationRule $b): int {
            $pa = $a->getPriority();
            $pb = $b->getPriority();
            if ($pa < $pb) {
                return -1;
            }
            if ($pa > $pb) {
                return 1;
            }
            $ia = $a->getId();
            $ib = $b->getId();
            if ($ia === null && $ib === null) {
                return 0;
            }
            if ($ia === null) {
                return -1;
            }
            if ($ib === null) {
                return 1;
            }
            if ($ia < $ib) {
                return -1;
            }
            if ($ia > $ib) {
                return 1;
            }
            return 0;
        });

        return $rules;
    }

    /**
     * @return array{amount:int|null, description:string|null, counterpartyId:int|null, counterpartyInn:string|null, walletId:int|null, legalEntityId:int|null, type:string|null}
     */
    private function buildContext(Transaction $tx): array
    {
        $wallet = $tx->getWallet();
        $counterpartyId = $tx->getCounterpartyId();
        $legalEntityId = $tx->getLegalEntityId();
        $inn = null;
        if ($counterpartyId !== null) {
            $counterparty = $this->counterpartyRepository->findById($counterpartyId);
            if ($counterparty !== null) {
                $inn = $counterparty->getInn();
            }
        }

        $walletId = $wallet->getId();

        return [
            'amount' => $tx->getAmount(),
            'description' => $tx->getDescription(),
            'counterpartyId' => $counterpartyId,
            'counterpartyInn' => $inn,
            'walletId' => $walletId,
            'legalEntityId' => $legalEntityId,
            'type' => $tx->getType(),
        ];
    }

    /**
     * Лучшее правило — первое совпавшее в порядке `priority ASC, id ASC`
     * (список правил уже отсортирован {@see getActiveRules()}).
     *
     * @param list<CategorizationRule> $rules
     * @param array{amount:int|null, description:string|null, counterpartyId:int|null, counterpartyInn:string|null, walletId:int|null, legalEntityId:int|null, type:string|null} $ctx
     * @return array{
     *     0:?int,
     *     1:?int,
     *     2:float,
     *     3:list<array{ruleId:int, categoryId:?int, projectId:?int, confidence:float, matchedConditions:list<string>}>
     * }
     */
    private function findBestMatch(array $rules, array $ctx): array
    {
        $allMatches = [];
        foreach ($rules as $rule) {
            [$matches, $matchedConditions, $confidence] = $this->evaluateRule($rule, $ctx);
            if (!$matches) {
                continue;
            }

            $ruleId = $rule->getId();
            if ($ruleId === null) {
                continue;
            }

            $allMatches[] = [
                'ruleId' => $ruleId,
                'categoryId' => $rule->getCategoryId(),
                'projectId' => $rule->getProjectId(),
                'confidence' => $confidence,
                'matchedConditions' => $matchedConditions,
            ];
        }

        if ($allMatches === []) {
            return [null, null, 0.0, []];
        }

        $best = $allMatches[0];

        return [$best['categoryId'], $best['projectId'], $best['confidence'], $allMatches];
    }

    /**
     * Правило срабатывает, если прошли все его фильтры (счёт, юрлицо, тип,
     * контрагент, диапазон суммы) и хоть одно текстовое условие совпало;
     * `confidence` — доля совпавших условий из `conditions[]` (1.0 для
     * legacy-правила с одним условием).
     *
     * @param array{amount:int|null, description:string|null, counterpartyId:int|null, counterpartyInn:string|null, walletId:int|null, legalEntityId:int|null, type:string|null} $ctx
     * @return array{0:bool, 1:list<string>, 2:float} [сработало, метки совпавших условий, confidence]
     */
    private function evaluateRule(CategorizationRule $rule, array $ctx): array
    {
        // Категория правила обязана совпадать по типу с типом операции,
        // иначе расход попал бы в категорию доходов (и наоборот).
        if ($ctx['type'] !== null && $rule->getCategory()->getType() !== $ctx['type']) {
            return [false, [], 0.0];
        }

        if ($rule->getWalletId() !== null && $ctx['walletId'] !== $rule->getWalletId()) {
            return [false, [], 0.0];
        }
        if ($rule->getLegalEntityId() !== null && $ctx['legalEntityId'] !== $rule->getLegalEntityId()) {
            return [false, [], 0.0];
        }
        if ($rule->getTransactionType() !== null && $ctx['type'] !== $rule->getTransactionType()) {
            return [false, [], 0.0];
        }
        if ($rule->getCounterpartyId() !== null && $ctx['counterpartyId'] !== $rule->getCounterpartyId()) {
            return [false, [], 0.0];
        }

        $amount = $ctx['amount'];
        if ($rule->getMinAmount() !== null && $amount !== null && $amount < $rule->getMinAmount()) {
            return [false, [], 0.0];
        }
        if ($rule->getMaxAmount() !== null && $amount !== null && $amount > $rule->getMaxAmount()) {
            return [false, [], 0.0];
        }

        $conditions = $rule->getConditions();
        if ($conditions === null || $conditions === []) {
            return $this->evaluateLegacyCondition($rule, $ctx);
        }

        $matched = [];
        foreach ($conditions as $cond) {
            if (!is_array($cond)) {
                continue;
            }

            /** @var array<array-key, mixed> $cond */
            $label = $this->matchCondition($cond, $ctx);
            if ($label !== null) {
                $matched[] = $label;
            }
        }

        $total = count($conditions);

        // Confidence — доля совпавших условий (0..1), не денежное значение.
        return [$matched !== [], $matched, round(count($matched) / $total, 4)];
    }

    /**
     * Legacy-условие `{field, operator, value}`: текст операции или ИНН
     * контрагента сравнивается тем же кодом, что и при импорте выписки
     * ({@see CategorizationRule::matches()}), — с регистронезависимостью
     * и корректной обработкой regex.
     *
     * @param array{amount:int|null, description:string|null, counterpartyId:int|null, counterpartyInn:string|null, walletId:int|null, legalEntityId:int|null, type:string|null} $ctx
     * @return array{0:bool, 1:list<string>, 2:float}
     */
    private function evaluateLegacyCondition(CategorizationRule $rule, array $ctx): array
    {
        $condition = $rule->getCondition();
        if ($condition->getValue() === '') {
            // Правило без текстового условия срабатывает только по фильтрам.
            return [true, ['filters'], 1.0];
        }

        if (!$rule->matches($ctx['description'], $ctx['counterpartyInn'])) {
            return [false, [], 0.0];
        }

        $label = $condition->getField()->value . '.' . $condition->getOperator()->value;

        return [true, [$label], 1.0];
    }

    /**
     * Одно условие из `conditions[]` против контекста операции: возвращает
     * метку совпавшего условия (`description.contains` и т.п.) либо null.
     *
     * @param array<array-key, mixed> $cond
     * @param array{amount:int|null, description:string|null, counterpartyId:int|null, counterpartyInn:string|null, walletId:int|null, legalEntityId:int|null, type:string|null} $ctx
     */
    private function matchCondition(array $cond, array $ctx): ?string
    {
        $field = $cond['field'] ?? null;
        $operator = $cond['operator'] ?? null;
        $value = $cond['value'] ?? null;
        if (!is_string($field) || !is_string($operator)) {
            return null;
        }

        // `counterpartyId` не входит в CategorizationField (там только текст и
        // ИНН) — сверяем числовой id отдельно, до валидации VO.
        if ($field === 'counterpartyId') {
            if ($operator !== 'equals' || $ctx['counterpartyId'] === null) {
                return null;
            }
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                return $ctx['counterpartyId'] === (int) $value ? 'counterpartyId.equals' : null;
            }

            return null;
        }

        if (!is_string($value)) {
            return null;
        }

        try {
            $condition = CategorizationCondition::fromArray($cond);
        } catch (CategorizationInvalidConditionException) {
            // Повреждённое условие из БД просто не срабатывает.
            return null;
        }

        $subject = $condition->getField() === CategorizationField::COUNTERPARTY_INN
            ? $ctx['counterpartyInn']
            : $ctx['description'];
        if ($subject === null || $subject === '' || !$condition->matches($subject)) {
            return null;
        }

        return $condition->getField()->value . '.' . $condition->getOperator()->value;
    }
}
