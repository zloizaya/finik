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
use App\Module\Categorization\Domain\ValueObject\CategorizationCondition;
use App\Module\Categorization\Domain\ValueObject\CategorizationContext;
use App\Module\Categorization\Domain\ValueObject\CategorizationMatch;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface CategorizationServiceInterface
{
    /**
     * @return PaginatedResult<CategorizationRule>
     */
    public function list(
        ?bool $isActive = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        PaginationParams $params = new PaginationParams(),
    ): PaginatedResult;

    /**
     * @throws CategorizationRuleNotFoundException
     */
    public function get(int $id): CategorizationRule;

    /**
     * `conditions` — многоусловный JSON-массив `{field, operator, value}`;
     * `null`/пустой массив = правило работает по legacy-условию `condition`.
     * `transactionType` — `income`/`expense`; `minAmount`/`maxAmount` —
     * диапазон суммы в копейках (min ≤ max).
     *
     * @param list<array<array-key, mixed>>|null $conditions
     *
     * @throws CategoryNotFoundException
     * @throws CounterpartyNotFoundException
     * @throws WalletNotFoundException
     * @throws LegalEntityNotFoundException
     * @throws ProjectNotFoundException
     * @throws CategorizationInvalidConditionException
     * @throws CategorizationInvalidAmountRangeException
     */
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
    ): CategorizationRule;

    /**
     * Обновление по карте изменений: ключ отсутствует — поле не менять,
     * значение `null` — очистить nullable-поле. Значения типизированы:
     *
     * - `priority` int, `condition` CategorizationCondition, `categoryId` int,
     *   `isActive` bool — только непустые значения (null = не менять);
     * - `counterpartyId`, `walletId`, `legalEntityId`, `projectId` — ?int
     *   (null = очистить);
     * - `name`, `description`, `transactionType` — ?string (null = очистить);
     * - `conditions` — list|array|null (null/[] = очистить);
     * - `minAmount`, `maxAmount` — ?int (null = очистить; min ≤ max).
     *
     * @param array<string, mixed> $changes
     *
     * @throws CategorizationRuleNotFoundException
     * @throws CategoryNotFoundException
     * @throws CounterpartyNotFoundException
     * @throws WalletNotFoundException
     * @throws LegalEntityNotFoundException
     * @throws ProjectNotFoundException
     * @throws CategorizationInvalidConditionException
     * @throws CategorizationInvalidAmountRangeException
     */
    public function update(int $id, array $changes): CategorizationRule;

    /**
     * @throws CategorizationRuleNotFoundException
     */
    public function delete(int $id): void;

    /**
     * Первое совпавшее активное правило для операции (порядок — priority).
     * Правила, категория которых не совпадает по типу с типом операции,
     * пропускаются.
     */
    public function match(CategorizationContext $context): ?CategorizationMatch;

    /**
     * Проставляет операции категорию по совпавшему правилу. Уже заданную
     * категорию не переопределяет. Возвращает `true`, если категория была
     * назначена (и сохранена).
     */
    public function apply(Transaction $transaction): bool;

    /**
     * Dry-run: какое правило сработает на переданных данных операции.
     */
    public function testMatch(CategorizationContext $context): ?CategorizationMatch;
}
