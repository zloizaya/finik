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

use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;
use App\Module\PaymentExecution\Domain\ValueObject\PaymentOrder;
use App\Module\PaymentExecution\Domain\ValueObject\PaymentSubmissionResult;

/**
 * Канал передачи платежа «на исполнение» (этап P3, без ЭЦП).
 *
 * Три канала (реестр — `PaymentChannelRegistry`):
 *  - `file_1c` — `FileExportChannel`: генерирует файл «Клиент-Банк»
 *    (`PaymentExport`), статус сразу `sent`;
 *  - `bank_api` — `BankApiChannel`: вызывает `BankProviderInterface::submitPayment`,
 *    статус `pending_signature`;
 *  - `webhook` — `WebhookChannel`: платёж «передан», статус придёт только
 *    из банка через `POST /bank/webhook/{provider}/{secret}`.
 */
interface PaymentChannelInterface
{
    /** Стабильный код канала (записывается в `PaymentSubmission::$channel`). */
    public function getCode(): string;

    /** Человекочитаемое имя для UI. */
    public function getDisplayName(): string;

    /**
     * Передаёт платёж в банк и возвращает результат (статус + externalId +
     * опциональный id выгрузки).
     *
     * @throws \App\Module\PaymentExecution\Domain\Exception\PaymentExecutionException
     */
    public function submit(PaymentOrder $order): PaymentSubmissionResult;

    /**
     * Опрос статуса платежа у банка (для `bank_api`); для каналов без
     * обратной связи возвращает `null`.
     *
     * Возвращает `null`, если статус неизвестен/недоступен; иначе —
     * текущий `PaymentStatus` (может совпадать с прежним).
     */
    public function pollStatus(string $externalId): ?PaymentStatus;

    /** Опрашивает ли канал банк по внешнему id (для `payment:status:poll`). */
    public function supportsStatusPoll(): bool;
}
