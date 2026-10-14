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

namespace App\Module\Bank\Domain\Enum;

use function array_map;

/**
 * Статус платежа на стороне банка.
 *
 * Значения совпадают с `PaymentStatus` модуля PaymentExecution: мост между
 * ними — построчное сравнение, отдельной конвертации не требуется. Статус
 * хранится строкой (`#[Column(type: 'enum')]` Cycle не гидратирует).
 */
enum BankPaymentStatus: string
{
    case SENT = 'sent';
    case PENDING_SIGNATURE = 'pending_signature';
    case SIGNED = 'signed';
    case EXECUTED = 'executed';
    case REJECTED = 'rejected';
    case FAILED = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::SENT => 'Передано',
            self::PENDING_SIGNATURE => 'Ожидает подписи',
            self::SIGNED => 'Подписано',
            self::EXECUTED => 'Исполнено',
            self::REJECTED => 'Отклонено',
            self::FAILED => 'Ошибка',
        };
    }

    /**
     * Финальные статусы: платеж больше не изменится сам собой.
     */
    public function isFinal(): bool
    {
        return match ($this) {
            self::EXECUTED, self::REJECTED, self::FAILED => true,
            self::SENT, self::PENDING_SIGNATURE, self::SIGNED => false,
        };
    }

    /**
     * Статусы, из которых имеет смысл опрашивать банк.
     */
    public function isPollable(): bool
    {
        return match ($this) {
            self::SENT, self::PENDING_SIGNATURE, self::SIGNED => true,
            self::EXECUTED, self::REJECTED, self::FAILED => false,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
