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

namespace App\Tests\Unit\Categorization;

use App\Module\Categorization\Application\Service\AutoCategorizationService;
use App\Module\Categorization\Domain\Entity\CategorizationRule;
use App\Module\Categorization\Domain\Enum\CategorizationField;
use App\Module\Categorization\Domain\Enum\CategorizationOperator;
use App\Module\Categorization\Domain\Repository\CategorizationRuleRepositoryInterface;
use App\Module\Categorization\Domain\ValueObject\CategorizationCondition;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Test\Unit;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\Transaction\StateInterface;
use DateTimeImmutable;
use ReflectionProperty;

/**
 * Юнит-тесты автокатегоризации: confidence, OR-семантика `conditions[]`,
 * фильтры правила, приоритеты, legacy-матчинг и идемпотентность `apply`.
 *
 * Вместо createMock — фейковые репозитории (house style проекта): сущности
 * регистрируются с id через рефлексию, незадействованные методы возвращают
 * пустые значения.
 */
final class AutoCategorizationServiceTest extends Unit
{
    private FakeRuleRepository $rules;

    private FakeTransactionRepository $transactions;

    private FakeCounterpartyRepository $counterparties;

    private FakeCategoryRepository $categories;

    private FakeEntityManager $em;

    private AutoCategorizationService $service;

    protected function _before(): void
    {
        $this->rules = new FakeRuleRepository();
        $this->transactions = new FakeTransactionRepository();
        $this->counterparties = new FakeCounterpartyRepository();
        $this->categories = new FakeCategoryRepository();
        $this->em = new FakeEntityManager();

        $this->service = new AutoCategorizationService(
            $this->rules,
            $this->transactions,
            $this->counterparties,
            $this->categories,
            $this->em,
        );
    }

    public function testLegacyMatchReturnsCategoryWithConfidenceOne(): void
    {
        $category = $this->category(10, 'expense');
        $this->legacyRule(5, $category, 'аренд');
        $tx = $this->transaction(100, 50000, 'Оплата аренды офиса за сентябрь');

        $result = $this->service->dryRun([$tx->getId()]);

        $this->assertSame(1, $result->getTotal());
        $this->assertSame(1, $result->getMatched());
        $suggestion = $result->getSuggestions()[0];
        $this->assertSame($category->getId(), $suggestion->getCategoryId());
        $this->assertSame(1.0, $suggestion->getConfidence());
        $this->assertSame(['description.contains'], $suggestion->getMatchedRules()[0]->getMatchedConditions());
    }

    public function testLegacyConditionFallThroughDoesNotMatch(): void
    {
        // Регресс: раньше несовпадение условия влекло «матч по фильтрам»
        // и правило срабатывало на любую операцию.
        $category = $this->category(11, 'expense');
        $this->legacyRule(5, $category, 'ДругоеСлово');
        $tx = $this->transaction(101, 50000, 'Оплата аренды офиса');

        $result = $this->service->dryRun([$tx->getId()]);

        $this->assertSame(0, $result->getMatched());
        $this->assertSame(1, $result->getUnmatched());
        $suggestion = $result->getSuggestions()[0];
        $this->assertNull($suggestion->getCategoryId());
        $this->assertSame(0.0, $suggestion->getConfidence());
        $this->assertSame([], $suggestion->getMatchedRules());
    }

    public function testLegacyRegexConditionMatches(): void
    {
        $category = $this->category(12, 'expense');
        $rule = new CategorizationRule(
            5,
            new CategorizationCondition(CategorizationField::DESCRIPTION, CategorizationOperator::REGEX, '^Оплата\\s+сч[её]та'),
            (int) ($category->getId() ?? 0),
        );
        $this->rules->register($rule);
        $tx = $this->transaction(102, 150000, 'Оплата счёта №45');

        $result = $this->service->dryRun([$tx->getId()]);

        $this->assertSame(1, $result->getMatched());
        $this->assertSame($category->getId(), $result->getSuggestions()[0]->getCategoryId());
    }

    public function testLegacyCounterpartyInnConditionMatches(): void
    {
        $inn = '7707083893';
        $counterparty = $this->counterparty(77, $inn);
        $category = $this->category(13, 'expense');
        $rule = new CategorizationRule(
            5,
            new CategorizationCondition(CategorizationField::COUNTERPARTY_INN, CategorizationOperator::EQUALS, $inn),
            (int) ($category->getId() ?? 0),
        );
        $this->rules->register($rule);
        $tx = $this->transaction(103, 20000, 'Поставка материалов', counterpartyId: $counterparty->getId());

        $result = $this->service->dryRun([$tx->getId()]);

        $this->assertSame(1, $result->getMatched());
        $this->assertSame(['counterpartyInn.equals'], $result->getSuggestions()[0]->getMatchedRules()[0]->getMatchedConditions());
    }

    public function testCategoryTypeMismatchSkipsRule(): void
    {
        $incomeCategory = $this->category(14, 'income');
        $this->legacyRule(5, $incomeCategory, 'аренд');
        $tx = $this->transaction(104, 50000, 'Оплата аренды офиса', type: Transaction::TYPE_EXPENSE);

        $result = $this->service->dryRun([$tx->getId()]);

        $this->assertSame(0, $result->getMatched());
        $this->assertNull($result->getSuggestions()[0]->getCategoryId());
    }

    public function testConditionsAnyMatchYieldsConfidenceRatio(): void
    {
        $category = $this->category(15, 'expense');
        $rule = $this->conditionsRule(5, $category, [
            ['field' => 'description', 'operator' => 'contains', 'value' => 'аренд'],
            ['field' => 'description', 'operator' => 'contains', 'value' => 'зарплата'],
            ['field' => 'description', 'operator' => 'startsWith', 'value' => 'Оплата'],
        ]);
        $tx = $this->transaction(105, 50000, 'Оплата аренды офиса');

        $result = $this->service->dryRun([$tx->getId()]);

        $suggestion = $result->getSuggestions()[0];
        $this->assertSame(1, $result->getMatched());
        $this->assertSame($category->getId(), $suggestion->getCategoryId());
        $this->assertEqualsWithDelta(0.6667, $suggestion->getConfidence(), 0.0001);
        $this->assertSame(
            ['description.contains', 'description.startsWith'],
            $suggestion->getMatchedRules()[0]->getMatchedConditions(),
        );
        $this->assertSame($rule->getId(), $suggestion->getMatchedRules()[0]->getRuleId());
    }

    public function testConditionsWithoutAnyMatchSkipRule(): void
    {
        $category = $this->category(16, 'expense');
        $this->conditionsRule(5, $category, [
            ['field' => 'description', 'operator' => 'contains', 'value' => 'зарплата'],
            ['field' => 'description', 'operator' => 'contains', 'value' => 'такси'],
        ]);
        $tx = $this->transaction(106, 50000, 'Оплата аренды офиса');

        $result = $this->service->dryRun([$tx->getId()]);

        $this->assertSame(0, $result->getMatched());
        $this->assertSame([], $result->getSuggestions()[0]->getMatchedRules());
    }

    public function testWalletFilterBlocksRule(): void
    {
        $matchingWallet = $this->wallet(21);
        $foreignWallet = $this->wallet(22);
        $category = $this->category(17, 'expense');
        $rule = $this->legacyRule(5, $category, 'аренд');
        $rule->changeWallet($matchingWallet->getId());

        $matchingTx = $this->transaction(107, 50000, 'Оплата аренды офиса', wallet: $matchingWallet);
        $foreignTx = $this->transaction(108, 50000, 'Оплата аренды офиса', wallet: $foreignWallet);

        $result = $this->service->dryRun([$matchingTx->getId(), $foreignTx->getId()]);

        $this->assertSame(1, $result->getMatched());
        $this->assertSame(1, $result->getUnmatched());
        $this->assertNotNull($result->getSuggestions()[0]->getCategoryId());
        $this->assertNull($result->getSuggestions()[1]->getCategoryId());
    }

    public function testTransactionTypeFilterBlocksRule(): void
    {
        $category = $this->category(18, 'expense');
        $rule = $this->legacyRule(5, $category, 'аренд');
        $rule->changeTransactionType(Transaction::TYPE_INCOME);

        $expenseTx = $this->transaction(109, 50000, 'Оплата аренды офиса');

        $result = $this->service->dryRun([$expenseTx->getId()]);

        $this->assertSame(0, $result->getMatched());
    }

    public function testAmountRangeFiltersRule(): void
    {
        $category = $this->category(19, 'expense');
        $rule = $this->legacyRule(5, $category, 'аренд');
        $rule->changeAmountRange(100000, 500000);

        $tooSmall = $this->transaction(110, 50000, 'Оплата аренды офиса');
        $inside = $this->transaction(111, 150000, 'Оплата аренды офиса');
        $tooLarge = $this->transaction(112, 900000, 'Оплата аренды офиса');

        $result = $this->service->dryRun([$tooSmall->getId(), $inside->getId(), $tooLarge->getId()]);

        $this->assertSame(1, $result->getMatched());
        $this->assertNull($result->getSuggestions()[0]->getCategoryId());
        $this->assertNotNull($result->getSuggestions()[1]->getCategoryId());
        $this->assertNull($result->getSuggestions()[2]->getCategoryId());
    }

    public function testCounterpartyIdConditionMatchesOnlyThatCounterparty(): void
    {
        $category = $this->category(20, 'expense');
        $rule = $this->conditionsRule(5, $category, [
            ['field' => 'counterpartyId', 'operator' => 'equals', 'value' => '42'],
        ]);
        $this->assertSame(5, $rule->getPriority());

        $ourTx = $this->transaction(113, 50000, 'Оплата поставщику', counterpartyId: 42);
        $otherTx = $this->transaction(114, 50000, 'Оплата поставщику', counterpartyId: 43);

        $result = $this->service->dryRun([$ourTx->getId(), $otherTx->getId()]);

        $this->assertSame(1, $result->getMatched());
        $this->assertNotNull($result->getSuggestions()[0]->getCategoryId());
        $this->assertSame(['counterpartyId.equals'], $result->getSuggestions()[0]->getMatchedRules()[0]->getMatchedConditions());
        $this->assertNull($result->getSuggestions()[1]->getCategoryId());
    }

    public function testHigherPriorityRuleWinsAndOrderPreserved(): void
    {
        $firstCategory = $this->category(23, 'expense');
        $secondCategory = $this->category(24, 'expense');
        $second = $this->legacyRule(50, $secondCategory, 'аренд');
        $first = $this->legacyRule(10, $firstCategory, 'аренд');

        $tx = $this->transaction(115, 50000, 'Оплата аренды офиса');

        $result = $this->service->dryRun([$tx->getId()]);

        $suggestion = $result->getSuggestions()[0];
        $this->assertSame($firstCategory->getId(), $suggestion->getCategoryId());
        $this->assertSame($first->getId(), $suggestion->getMatchedRules()[0]->getRuleId());
        $this->assertSame($second->getId(), $suggestion->getMatchedRules()[1]->getRuleId());
    }

    public function testInactiveRuleIsIgnored(): void
    {
        $category = $this->category(25, 'expense');
        $this->legacyRule(5, $category, 'аренд', isActive: false);
        $tx = $this->transaction(116, 50000, 'Оплата аренды офиса');

        $result = $this->service->dryRun([$tx->getId()]);

        $this->assertSame(0, $result->getMatched());
    }

    public function testUnknownTransactionYieldsUnmatchedSuggestion(): void
    {
        $result = $this->service->dryRun([99999999]);

        $this->assertSame(1, $result->getTotal());
        $this->assertSame(0, $result->getMatched());
        $suggestion = $result->getSuggestions()[0];
        $this->assertSame(99999999, $suggestion->getTransactionId());
        $this->assertNull($suggestion->getCategoryId());
        $this->assertSame(0.0, $suggestion->getConfidence());
    }

    public function testApplyAssignsCategoryAndPersists(): void
    {
        $category = $this->category(26, 'expense');
        $this->legacyRule(5, $category, 'аренд');
        $tx = $this->transaction(117, 50000, 'Оплата аренды офиса');

        $result = $this->service->apply([$tx->getId()]);

        $this->assertSame(1, $result->getApplied());
        $this->assertSame(0, $result->getSkipped());
        $this->assertSame([], $result->getErrors());
        $this->assertSame($category->getId(), $tx->getCategoryId());
        $this->assertSame(1, $this->em->persistCount);
        $this->assertSame(1, $this->em->runCount);
    }

    public function testApplyIsIdempotent(): void
    {
        $category = $this->category(27, 'expense');
        $this->legacyRule(5, $category, 'аренд');
        $tx = $this->transaction(118, 50000, 'Оплата аренды офиса');

        $this->service->apply([$tx->getId()]);
        $second = $this->service->apply([$tx->getId()]);

        // Повторный запуск: категория уже проставлена — записей нет.
        $this->assertSame(1, $second->getApplied());
        $this->assertSame(0, $second->getSkipped());
        $this->assertSame(1, $this->em->persistCount);
        $this->assertSame($category->getId(), $tx->getCategoryId());
    }

    public function testApplySkipsUnmatchedAndReportsMissingTransaction(): void
    {
        $category = $this->category(28, 'expense');
        $this->legacyRule(5, $category, 'аренд');
        $unmatched = $this->transaction(119, 50000, 'Покупка кофе');

        $result = $this->service->apply([$unmatched->getId(), 99999999]);

        $this->assertSame(0, $result->getApplied());
        $this->assertSame(1, $result->getSkipped());
        $this->assertSame(
            [['transactionId' => 99999999, 'message' => 'Transaction not found']],
            $result->getErrors(),
        );
        $this->assertNull($unmatched->getCategoryId());
        $this->assertSame(0, $this->em->persistCount);
    }

    public function testApplyOverridesDifferentCategory(): void
    {
        $oldCategory = $this->category(29, 'expense');
        $ruleCategory = $this->category(30, 'expense');
        $this->legacyRule(5, $ruleCategory, 'аренд');
        $tx = $this->transaction(120, 50000, 'Оплата аренды офиса', categoryId: (int) $oldCategory->getId());

        $result = $this->service->apply([$tx->getId()]);

        $this->assertSame(1, $result->getApplied());
        $this->assertSame($ruleCategory->getId(), $tx->getCategoryId());
        $this->assertSame(1, $this->em->persistCount);
    }

    private function category(int $id, string $type): Category
    {
        $category = new Category('Категория ' . $id, $type);
        $this->setId($category, $id);
        $this->categories->register($category);

        return $category;
    }

    private function wallet(int $id, ?int $legalEntityId = null): Wallet
    {
        $wallet = new Wallet('Кошелёк ' . $id, 'RUB', true, $legalEntityId);
        $this->setId($wallet, $id);

        return $wallet;
    }

    private function counterparty(int $id, string $inn): Counterparty
    {
        $counterparty = new Counterparty(null, 'ООО Тест ' . $id, $inn);
        $this->setId($counterparty, $id);
        $this->counterparties->register($counterparty);

        return $counterparty;
    }

    /**
     * @param array<string, mixed> $extra именованные параметры конструктора
     *   (counterpartyId/projectId/category/wallet/type)
     */
    private function transaction(
        int $id,
        int $amount,
        string $description,
        Wallet $wallet = new Wallet('Кошелёк по умолчанию', 'RUB'),
        ?int $categoryId = null,
        string $type = Transaction::TYPE_EXPENSE,
        ?int $counterpartyId = null,
        ?int $projectId = null,
    ): Transaction {
        $tx = new Transaction(
            $type,
            $amount,
            new DateTimeImmutable('2026-01-15'),
            (int) ($wallet->getId() ?? 1),
            $categoryId,
            $description,
            null,
            $counterpartyId,
            $projectId,
        );
        $this->setId($tx, $id);
        $this->transactions->register($tx);

        return $tx;
    }

    private function legacyRule(int $priority, Category $category, string $value, bool $isActive = true): CategorizationRule
    {
        $rule = new CategorizationRule(
            $priority,
            new CategorizationCondition(CategorizationField::DESCRIPTION, CategorizationOperator::CONTAINS, $value),
            (int) ($category->getId() ?? 0),
            null,
            $isActive,
        );
        $this->rules->register($rule);

        return $rule;
    }

    /**
     * Правило с многоусловным списком: legacy-условие содержит заведомо
     * несовпадающий текст, чтобы матч доказывал именно `conditions[]`.
     *
     * @param list<array<string, string>> $conditions
     */
    private function conditionsRule(int $priority, Category $category, array $conditions): CategorizationRule
    {
        $rule = new CategorizationRule(
            $priority,
            new CategorizationCondition(CategorizationField::DESCRIPTION, CategorizationOperator::CONTAINS, 'нет-такого-текста'),
            (int) ($category->getId() ?? 0),
        );
        $rule->changeConditions($conditions);
        $this->rules->register($rule);

        return $rule;
    }

    private function setId(object $entity, int $id): void
    {
        $property = new ReflectionProperty($entity::class, 'id');
        $property->setValue($entity, $id);
    }
}

/**
 * Фейковый репозиторий правил: регистрирует правила с id (рефлексия),
 * `findAllActive` отдаёт только активные — как и Cycle-реализация.
 */
final class FakeRuleRepository implements CategorizationRuleRepositoryInterface
{
    /** @var array<int, CategorizationRule> */
    private array $rules = [];

    private int $nextId = 1;

    public function register(CategorizationRule $rule): void
    {
        $property = new ReflectionProperty(CategorizationRule::class, 'id');
        $property->setValue($rule, $this->nextId);
        $this->rules[$this->nextId] = $rule;
        $this->nextId++;
    }

    public function findById(int $id): ?CategorizationRule
    {
        return $this->rules[$id] ?? null;
    }

    public function findAll(
        ?bool $isActive = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        PaginationParams $params = new PaginationParams(1, PaginationParams::DEFAULT_PER_PAGE),
            ?int $departmentId = null,
    ): PaginatedResult {
        return PaginatedResult::empty();
    }

    public function findActiveOrdered(): array
    {
        $active = array_values(array_filter(
            $this->rules,
            static fn (CategorizationRule $rule): bool => $rule->isActive(),
        ));
        usort($active, static fn (CategorizationRule $a, CategorizationRule $b): int => $a->getPriority() <=> $b->getPriority());

        return $active;
    }

    public function save(CategorizationRule $rule): void
    {
        if ($rule->getId() === null) {
            $this->register($rule);

            return;
        }

        $this->rules[$rule->getId()] = $rule;
    }

    public function delete(CategorizationRule $rule): void
    {
        if ($rule->getId() !== null) {
            unset($this->rules[$rule->getId()]);
        }
    }

    public function findAllActive(): iterable
    {
        return array_values(array_filter(
            $this->rules,
            static fn (CategorizationRule $rule): bool => $rule->isActive(),
        ));
    }
}

/**
 * Фейковый репозиторий операций: `findById` по зарегистрированным,
 * остальные методы — пустые (для автокатегоризации не используются).
 */
final class FakeTransactionRepository implements TransactionRepositoryInterface
{
    /** @var array<int, Transaction> */
    private array $transactions = [];

    public function register(Transaction $transaction): void
    {
        $property = new ReflectionProperty(Transaction::class, 'id');
        $id = $property->getValue($transaction);
        if ($id !== null) {
            $this->transactions[$id] = $transaction;
        }
    }

    public function findById(int $id): ?Transaction
    {
        return $this->transactions[$id] ?? null;
    }

    public function findByIds(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            if (isset($this->transactions[$id])) {
                $result[] = $this->transactions[$id];
            }
        }

        return $result;
    }

    public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array
    {
        return array_values($this->transactions);
    }

    public function findPage(
        PaginationParams $params,
        ?int $walletId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $projectId = null,
        bool $includeDeleted = false,
        array|null $allowedWalletIds = null,
        array|null $legalEntityFilter = null,
        ?int $departmentId = null,
        ?int $amountFrom = null,
        ?int $amountTo = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?int $employeeId = null,
    ): PaginatedResult {
        return PaginatedResult::empty();
    }

    public function findWithDeleted(int $id): ?Transaction
    {
        return $this->findById($id);
    }

    public function findByWallet(int $walletId, bool $includeDeleted = false): array
    {
        return [];
    }

    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to, bool $includeDeleted = false): array
    {
        return [];
    }

    public function findByWalletAndPeriod(
        int $walletId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        bool $includeDeleted = false,
    ): array {
        return [];
    }

    public function findByCategory(int $categoryId): array
    {
        return [];
    }

    public function findByWalletUpTo(int $walletId, DateTimeImmutable $asOf): array
    {
        return [];
    }

    public function findExpensesByPeriod(
        ?int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        return [];
    }

    public function findExpensesByProject(int $projectId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return [];
    }

    public function findByTransferGroup(int $transferGroupId, bool $includeDeleted = false): array
    {
        return [];
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        return [];
    }

    public function findByInvoice(int $invoiceId): array
    {
        return [];
    }

    public function aggregateTurnoverByCounterparty(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $walletIds = null,
    ): array {
        return [];
    }

    public function aggregateByCounterpartyPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $counterpartyIds = null,
        ?array $walletIds = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array {
        return [];
    }

    public function firstIncomeByCounterparty(?array $legalEntityFilter = null): array
    {
        return [];
    }

    public function aggregateExpenseByCategoryType(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        string $categoryType,
        ?array $legalEntityFilter = null,
    ): array {
        return [];
    }

    public function save(Transaction $transaction): void
    {
        $this->register($transaction);
    }

    public function delete(Transaction $transaction): void
    {
    }

    public function restore(Transaction $transaction): void
    {
    }

    public function aggregatePeriodTotals(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        bool $unlinkedOnly = false,
        ?int $departmentId = null,
    ): array {
        return [];
    }

    public function aggregateCategoryBalanceAsOf(
        DateTimeImmutable $asOf,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        return [];
    }

    public function aggregateCategoryTurnover(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        return [];
    }

    public function findByCategoryAndPeriod(
        int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        return [];
    }

    public function aggregatePeriodVat(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        return [];
    }

    public function aggregateInOutByDate(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?array $legalEntityFilter = null,
    ): array {
        return [];
    }

    public function aggregateExpenseStatsByCategory(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array {
        return [];
    }

    public function aggregateExpenseStatsByCounterparty(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array {
        return [];
    }

    public function aggregateExpenseDailyCountsByCategory(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array {
        return [];
    }

    public function aggregateExpenseDailyCountsByCounterparty(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array {
        return [];
    }

    public function findExpenseCandidates(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): array {
        return [];
    }

    public function findVatRetroCandidates(DateTimeImmutable $from, DateTimeImmutable $to, int $limit): array
    {
        return [];
    }

    public function sumSignedByWallet(int $walletId): int
    {
        return 0;
    }

    public function sumSignedByWalletInPeriod(int $walletId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return 0;
    }

    public function sumSignedByWalletsUpTo(
        ?DateTimeImmutable $asOf,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        return [];
    }

    public function aggregateSignedByWalletDateUpTo(
        DateTimeImmutable $asOf,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        return [];
    }

    public function sumExpensesTotal(
        ?int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): int {
        return 0;
    }

    public function sumByTypeInPeriod(
        string $type,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
    ): int {
        return 0;
    }
}

/** Фейковый репозиторий контрагентов: только `findById` по зарегистрированным. */
final class FakeCounterpartyRepository implements CounterpartyRepositoryInterface
{
    /** @var array<int, Counterparty> */
    private array $counterparties = [];

    public function register(Counterparty $counterparty): void
    {
        $property = new ReflectionProperty(Counterparty::class, 'id');
        $id = $property->getValue($counterparty);
        if ($id !== null) {
            $this->counterparties[$id] = $counterparty;
        }
    }

    public function findById(int $id): ?Counterparty
    {
        return $this->counterparties[$id] ?? null;
    }

    public function findWithDeleted(int $id): ?Counterparty
    {
        return $this->findById($id);
    }

    public function findByExternalId(?string $externalId): ?Counterparty
    {
        return null;
    }

    public function findByInn(?string $inn): ?Counterparty
    {
        return null;
    }

    public function findByOgrn(?string $ogrn): ?Counterparty
    {
        return null;
    }

    public function findMergeCandidates(?string $inn, ?string $ogrn, ?string $name): array
    {
        return [];
    }

    public function findAllActive(): array
    {
        return [];
    }

    public function findByMergedInto(int $canonicalId): array
    {
        return [];
    }

    public function isMerged(int $id): bool
    {
        return false;
    }

    public function findByName(?string $name): ?Counterparty
    {
        return null;
    }

    public function findByPhone(?string $phone): ?Counterparty
    {
        return null;
    }

    public function findByEmail(?string $email): ?Counterparty
    {
        return null;
    }

    public function existsEmail(string $email, ?int $exceptId = null): bool
    {
        return false;
    }

    public function findByCompositeKey(?string $inn, ?string $accountNumber): ?Counterparty
    {
        return null;
    }

    public function save(Counterparty $counterparty): void
    {
        $this->register($counterparty);
    }

    public function delete(Counterparty $counterparty): void
    {
    }

    public function restore(Counterparty $counterparty): void
    {
    }

    public function searchPage(
        PaginationParams $params,
        string $query,
        ?string $role = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
    ): PaginatedResult {
        return PaginatedResult::empty();
    }

    public function resolveForOperation(?string $inn, ?string $name, ?string $email = null, ?string $ogrn = null): ?Counterparty
    {
        return null;
    }

    public function deleteAll(): void
    {
        $this->counterparties = [];
    }
}

/** Фейковый репозиторий категорий: только `findById` по зарегистрированным. */
final class FakeCategoryRepository implements CategoryRepositoryInterface
{
    /** @var array<int, Category> */
    private array $categories = [];

    public function register(Category $category): void
    {
        $property = new ReflectionProperty(Category::class, 'id');
        $id = $property->getValue($category);
        if ($id !== null) {
            $this->categories[$id] = $category;
        }
    }

    public function findById(int $id): ?Category
    {
        return $this->categories[$id] ?? null;
    }

    public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array
    {
        return array_values($this->categories);
    }

    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        bool $includeDeleted = false,
            ?int $departmentId = null,
    ): PaginatedResult {
        return PaginatedResult::empty();
    }

    public function findChildren(int $parentId): array
    {
        return [];
    }

    public function findRoot(): array
    {
        return [];
    }

    public function findByNameAndType(string $name, string $type): ?Category
    {
        return null;
    }

    public function findWithDeleted(int $id): ?Category
    {
        return $this->findById($id);
    }

    public function save(Category $category): void
    {
        $this->register($category);
    }

    public function delete(Category $category): void
    {
    }

    public function restore(Category $category): void
    {
    }
}

/**
 * Фейковый EntityManager: считает `persist`/`run` — по ним видно,
 * идемпотентен ли повторный `apply` (второй запуск не должен persist-ить).
 */
final class FakeEntityManager implements EntityManagerInterface
{
    public int $persistCount = 0;

    public int $runCount = 0;

    public function persistState(object $entity, bool $cascade = true): EntityManagerInterface
    {
        return $this->persist($entity, $cascade);
    }

    public function persist(object $entity, bool $cascade = true): EntityManagerInterface
    {
        $this->persistCount++;

        return $this;
    }

    public function delete(object $entity, bool $cascade = true): EntityManagerInterface
    {
        return $this;
    }

    public function run(): StateInterface
    {
        $this->runCount++;

        return new FakeState();
    }

    public function clean(): static
    {
        return $this;
    }
}

/** Успешное состояние транзакции для {@see FakeEntityManager::run()}. */
final class FakeState implements StateInterface
{
    public function isSuccess(): bool
    {
        return true;
    }

    public function getLastError(): ?\Throwable
    {
        return null;
    }

    public function retry(): StateInterface
    {
        return $this;
    }
}
