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

namespace App\Module\PaymentExecution\Domain\Service;

use App\Module\PaymentExecution\Domain\Entity\PaymentSubmission;
use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;
use App\Module\PaymentExecution\Domain\ValueObject\PaymentOrder;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface PaymentExecutionServiceInterface
{
    /**
     * Передаёт согласованную заявку на оплату в банк выбранным каналом.
     *
     * Валидация: заявка существует и в статусе `approved` (иначе 409), канал
     * зарегистрирован (иначе 422), реквизиты плательщика/получателя заполнены
     * (иначе 422). Создаёт `PaymentSubmission`; для канала `file_1c` дополнительно
     * создаёт `PaymentExport` с содержимым файла «Клиент-Банк».
     *
     * @param array<string, mixed> $options канал-специфичные опции (bankConnectionId)
     */
    public function submit(int $paymentRequestId, string $channel, int $userId, array $options = []): PaymentSubmission;

    /**
     * Отзывает передачу платежа (только если статус позволяет: не signed/executed).
     */
    public function unsubmit(int $paymentRequestId, int $userId): PaymentSubmission;

    /**
     * Последняя попытка передачи заявки (для UI/статуса в банке).
     */
    public function latestByRequestId(int $paymentRequestId): ?PaymentSubmission;

    /**
     * @param array<string, mixed> $filters канал/статус/paymentRequestId
     * @return PaginatedResult<PaymentSubmission>
     */
    public function findPage(PaginationParams $params, array $filters = []): PaginatedResult;

    /**
     * Опрашивает статусы не-терминальных платежей с внешним id у банков,
     * поддерживающих опрос (`payment:status:poll`). Обновляет статусы.
     *
     * @return int количество обновлённых статусов
     */
    public function pollStatuses(int $limit = 100): int;

    /**
     * Собирает платёжное поручение из заявки (экспортируется для тестов).
     *
     * @param array<string, mixed> $options
     */
    public function buildOrder(int $paymentRequestId, array $options = []): PaymentOrder;
}
