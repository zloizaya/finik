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

namespace App\Module\PaymentExecution\Domain\Enum;

use function array_map;

/**
 * Статус платежа, переданного в банк (этап P3, без ЭЦП).
 *
 * Семантика по каналам:
 *  - `file_1c` (выгрузка файла) — после передачи сразу `sent`: Finik не
 *    получает обратной связи, статус подтверждается вручную или webhook'ом;
 *  - `bank_api` (Модульбанк) — после загрузки `pending_signature` (портучение
 *    лежит как черновик, подпись ставится в интернет-банке), дальше
 *    `signed` → `executed` либо `rejected`;
 *  - `webhook` — статус приходит только из банка (`POST /bank/webhook/...`),
 *    начальное состояние — `pending_signature`.
 *
 * Хранится в БД строкой: Cycle не гидратирует enum из varchar (см. граблю
 * Tax/Approval — `#[Column(type: 'enum')]` не использовать).
 */
enum PaymentStatus: string
{
    case PENDING_SIGNATURE = 'pending_signature';
    case SENT = 'sent';
    case SIGNED = 'signed';
    case EXECUTED = 'executed';
    case REJECTED = 'rejected';
    case FAILED = 'failed';

    /** @var list<string> */
    public const CASES = [
        self::PENDING_SIGNATURE->value,
        self::SENT->value,
        self::SIGNED->value,
        self::EXECUTED->value,
        self::REJECTED->value,
        self::FAILED->value,
    ];

    public function label(): string
    {
        return match ($this) {
            self::PENDING_SIGNATURE => 'Ожидает подписи',
            self::SENT => 'Передан',
            self::SIGNED => 'Подписан',
            self::EXECUTED => 'Исполнен',
            self::REJECTED => 'Отклонён банком',
            self::FAILED => 'Ошибка',
        };
    }

    /** Терминальный статус: платеж больше не меняется. */
    public function isFinal(): bool
    {
        return match ($this) {
            self::EXECUTED, self::REJECTED, self::FAILED => true,
            default => false,
        };
    }

    /**
     * Можно ли отозвать (`POST /payment-requests/{id}/bank/unsubmit`).
     *
     * Подписанный/исполненный платёж отзывать нельзя — банк уже принял
     * распоряжение к исполнению.
     */
    public function isWithdrawable(): bool
    {
        return match ($this) {
            self::PENDING_SIGNATURE, self::SENT, self::REJECTED, self::FAILED => true,
            default => false,
        };
    }

    /**
     * Переходы статусов (чтобы webhook/опрос не «откатывали» исполнение).
     *
     * @return list<string>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PENDING_SIGNATURE => [self::SENT->value, self::SIGNED->value, self::EXECUTED->value, self::REJECTED->value, self::FAILED->value],
            self::SENT => [self::SIGNED->value, self::EXECUTED->value, self::REJECTED->value, self::FAILED->value],
            self::SIGNED => [self::EXECUTED->value, self::REJECTED->value, self::FAILED->value],
            default => [],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
