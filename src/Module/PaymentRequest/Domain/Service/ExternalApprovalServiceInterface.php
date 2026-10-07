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

use App\Module\PaymentRequest\Domain\Entity\ApprovalToken;
use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Enum\DecidedVia;
use DateTimeImmutable;

/**
 * Внешнее согласование заявки по одноразовому токену (email/Telegram/MAX).
 *
 * Токен не требует аутентификации: он сам определяет заявку и согласующего.
 * Решение принимается от имени approver'а, канал фиксируется в DecidedVia,
 * токен помечается использованным. IP/User-Agent решения пишутся в аудит.
 */
interface ExternalApprovalServiceInterface
{
    /**
     * Описание заявки для публичной HTML-страницы одобрения.
     *
     * @return array{token: ApprovalToken, request: PaymentRequest}
     * @throws \App\Module\PaymentRequest\Domain\Exception\ApprovalTokenNotFoundException 404
     * @throws \App\Module\PaymentRequest\Domain\Exception\ApprovalTokenExpiredException 410
     * @throws \App\Module\PaymentRequest\Domain\Exception\ApprovalTokenUsedException 409
     */
    public function describe(string $tokenValue, DateTimeImmutable $now): array;

    /**
     * Согласование по токену.
     *
     * @param array{ip?: string|null, userAgent?: string|null} $meta служебные данные для аудита
     * @throws \App\Module\PaymentRequest\Domain\Exception\ApprovalTokenNotFoundException 404
     * @throws \App\Module\PaymentRequest\Domain\Exception\ApprovalTokenExpiredException 410
     * @throws \App\Module\PaymentRequest\Domain\Exception\ApprovalTokenUsedException 409
     * @throws \App\Module\PaymentRequest\Domain\Exception\PaymentRequestApprovalException 403|409
     */
    public function approve(
        string $tokenValue,
        ?string $comment,
        DecidedVia $via,
        DateTimeImmutable $now,
        array $meta = [],
    ): PaymentRequest;

    /**
     * Отклонение по токену (исключения те же, что у {self::approve}).
     */
    public function reject(
        string $tokenValue,
        ?string $comment,
        DecidedVia $via,
        DateTimeImmutable $now,
        array $meta = [],
    ): PaymentRequest;
}