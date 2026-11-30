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

namespace App\Module\Inventory\Domain\Enum;

use function array_map;

/**
 * Статусы партии закупки.
 *
 * `draft → pdf_generated` фиксируется при генерации PDF, `draft|pdf_generated →
 * sent` — при ручной отметке отправки. Автоматической отправки нет.
 */
enum PurchaseBatchStatus: string
{
    case DRAFT = 'draft';
    case PDF_GENERATED = 'pdf_generated';
    case SENT = 'sent';
    case CLOSED = 'closed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Черновик',
            self::PDF_GENERATED => 'PDF сформирован',
            self::SENT => 'Отправлена',
            self::CLOSED => 'Закрыта',
            self::CANCELLED => 'Отменена',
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
