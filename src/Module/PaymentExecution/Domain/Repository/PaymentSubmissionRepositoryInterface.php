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

namespace App\Module\PaymentExecution\Domain\Repository;

use App\Module\PaymentExecution\Domain\Entity\PaymentSubmission;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface PaymentSubmissionRepositoryInterface
{
    public function findById(int $id): ?PaymentSubmission;

    /**
     * Последняя (текущая) попытка передачи заявки в банк.
     */
    public function findLatestByRequestId(int $paymentRequestId): ?PaymentSubmission;

    /**
     * Активная (не терминальная) попытка передачи заявки — если платеж уже
     * подписан/исполнен, повторная передача запрещена (409).
     */
    public function findActiveByRequestId(int $paymentRequestId): ?PaymentSubmission;

    public function findByExternalId(string $externalId): ?PaymentSubmission;

    /**
     * @param array<string, mixed> $filters канал/статус/paymentRequestId
     * @return PaginatedResult<PaymentSubmission>
     */
    public function findPage(PaginationParams $params, array $filters = []): PaginatedResult;

    /**
     * Активные попытки с внешним id (для опроса статусов `payment:status:poll`).
     *
     * @return list<PaymentSubmission>
     */
    public function findPollable(int $limit): array;

    public function save(PaymentSubmission $submission): void;

    public function delete(PaymentSubmission $submission): void;
}
