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

namespace App\Module\Bank\Domain\Service;

use function mb_strtolower;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function str_replace;
use function trim;

/**
 * Поиск номера счёта в назначении платежа.
 *
 * Сравнение регистронезависимое, «ё» приравнивается к «е», пробелы
 * схлопываются. Номер должен встречаться целиком: цифры/буквы, а также
 * дефис, слэш и подчёркивание по краям не могут быть частью другого токена
 * (например, «12» не найдётся в «123», а «123» — в «СЧ-123»).
 */
final readonly class InvoiceNumberMatcher
{
    public function appearsIn(string $invoiceNumber, ?string $paymentPurpose): bool
    {
        if ($paymentPurpose === null) {
            return false;
        }

        $number = $this->normalize($invoiceNumber);
        $purpose = $this->normalize($paymentPurpose);

        if ($number === '' || $purpose === '') {
            return false;
        }

        $pattern = '/(?<![\p{L}\p{N}_\/-])'
            . preg_quote($number, '/')
            . '(?![\p{L}\p{N}_\/-])/iu';

        return preg_match($pattern, $purpose) === 1;
    }

    public function normalize(string $value): string
    {
        $value = str_replace(["\u{00A0}", "\u{202F}"], ' ', $value);
        $value = mb_strtolower($value, 'UTF-8');
        $value = str_replace('ё', 'е', $value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }
}
