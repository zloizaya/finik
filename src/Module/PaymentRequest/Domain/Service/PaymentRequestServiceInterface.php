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

namespace App\Module\PaymentRequest\Domain\Service;

use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Enum\DecidedVia;
use App\Module\PaymentRequest\Domain\ValueObject\BudgetTrafficLight;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface PaymentRequestServiceInterface
{
    public function create(
        int $amount,
        string $currency,
        DateTimeImmutable $dueDate,
        int $createdBy,
        ?int $projectId = null,
        ?int $budgetId = null,
        ?int $counterpartyId = null,
        ?int $walletId = null,
        ?int $categoryId = null,
        ?string $description = null,
    ): PaymentRequest;

    public function findById(int $id): ?PaymentRequest;

    /**
     * @param list<int>|null $allowedProjectIds null = без ограничения, [] = ни одного
     * @return PaginatedResult<PaymentRequest>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $projectId = null,
        ?array $allowedProjectIds = null,
    ): PaginatedResult;

    /**
     * Обновление draft-заявки по карте изменений: ключ присутствует —
     * применить (null очищает nullable-поле), ключа нет — не трогать.
     *
     * @param array<string, mixed> $changes
     */
    public function update(int $id, array $changes): PaymentRequest;

    /**
     * Удаление возможно только в статусах draft|pending|rejected|cancelled.
     */
    public function delete(int $id): void;

    /**
     * Перевод заявки на согласование: из draft в pending. Строит строки
     * согласования по подходящему маршруту; без маршрута — авто-согласование.
     */
    public function submit(int $id): PaymentRequest;

    /**
     * Повторная отправка ссылок-токенов внешнего согласования (pending-заявка):
     * старые токены аннулируются, согласующим заново создаются уведомления.
     *
     * @return int число согласующих, которым отправлены ссылки
     *
     * @throws \App\Module\PaymentRequest\Domain\Exception\PaymentRequestNotFoundException 404
     * @throws \App\Module\PaymentRequest\Domain\Exception\PaymentRequestInvalidTransitionException 409
     * @throws \App\Module\PaymentRequest\Domain\Exception\PaymentRequestApprovalException 409
     */
    public function resendExternalApprovals(int $id): int;

    /**
     * Согласование шага текущим пользователем (web) либо внешним решением
     * (email/telegram/max) — канал фиксируется в строке согласования.
     */
    public function approve(
        int $id,
        int $approverId,
        string $comment = '',
        DecidedVia $via = DecidedVia::WEB,
    ): PaymentRequest;

    public function reject(
        int $id,
        int $approverId,
        string $comment = '',
        DecidedVia $via = DecidedVia::WEB,
    ): PaymentRequest;

    /**
     * Оплата согласованной заявки.
     *
     * $mode: `immediate` — создаёт расходную операцию (Transaction),
     * `schedule` — создаёт плановый платёж (ScheduledPayment) в scheduledPaymentId.
     */
    public function pay(
        int $id,
        string $mode = 'immediate',
        ?int $walletId = null,
        ?DateTimeImmutable $paidAt = null,
    ): PaymentRequest;

    /**
     * Светофор заявки: остаток бюджета считается на dueDate заявки
     * с учётом committed (согласованные, но не оплаченные заявки).
     * null — у заявки нет бюджета или он удалён.
     */
    public function trafficLight(int $id): ?BudgetTrafficLight;

    /**
     * Превью светофора для формы создания — без сохранения заявки.
     */
    public function previewTrafficLight(int $amount, int $budgetId, DateTimeImmutable $dueDate): BudgetTrafficLight;
}