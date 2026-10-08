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

namespace App\Module\Wallet\Domain\Service;

use App\Module\Wallet\Domain\Entity\Wallet;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface WalletServiceInterface
{
    public function create(string $name, string $currency, bool $isActive = true, ?int $legalEntityId = null): Wallet;

    /**
     * Смена юрлица кошелька (группа компаний, Этап N4).
     *
     * @throws \App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException
     */
    public function changeLegalEntity(int $id, ?int $legalEntityId): void;

    public function findById(int $id): ?Wallet;

    /**
     * @return list<Wallet>
     */
    public function findAll(bool $includeDeleted = false): array;

    /**
     * @param PaginationParams $params
     * @param list<int>|null $allowedIds ограничение по объектам (null — без ограничений)
     * @param list<int>|null $legalEntityFilter ограничение по юрлицам (null — без ограничений, Этап N4)
     * @return PaginatedResult<Wallet>
     */
    public function findPage(
        PaginationParams $params,
        bool $includeDeleted = false,
        ?array $allowedIds = null,
        ?array $legalEntityFilter = null,
    ): PaginatedResult;

    /**
     * @return list<Wallet>
     */
    public function findActive(): array;

    public function rename(int $id, string $newName): void;

    public function activate(int $id): void;

    public function deactivate(int $id): void;

    /**
     * Мягкое удаление кошелька (soft delete). При наличии транзакций выбрасывается исключение.
     */
    public function delete(int $id): void;

    /**
     * Восстанавливает мягко удалённый кошелёк.
     */
    public function restore(int $id): void;

    /**
     * Текущий баланс кошелька в копейках (рассчитывается из транзакций).
     */
    public function getBalance(int $id): int;

    /**
     * Баланс кошелька в копейках за указанный период.
     */
    public function getBalanceByPeriod(int $id, DateTimeImmutable $from, DateTimeImmutable $to): int;
}