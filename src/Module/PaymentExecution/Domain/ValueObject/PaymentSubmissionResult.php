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

namespace App\Module\PaymentExecution\Domain\ValueObject;

use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;

/**
 * Результат передачи платежа каналом (`PaymentChannelInterface::submit`).
 *
 * `externalId` — идентификатор платежа у банка; для канала `file_1c` он
 * всегда `null` (финik не знает, вошёл ли файл в банк), для `bank_api`
 * заполняется, если API вернул корреляцию.
 *
 * `exportId` заполняется только каналом `file_1c` — ссылка на созданную
 * выгрузку `PaymentExport` (сам файл отдаётся `GET /payment-exports/{id}`).
 */
final readonly class PaymentSubmissionResult
{
    /**
     * @param array<string, mixed> $payload сырой ответ провайдера (для журнала)
     */
    public function __construct(
        public PaymentStatus $status,
        public ?string $externalId = null,
        public ?int $exportId = null,
        public ?string $message = null,
        public array $payload = [],
    ) {
    }
}
