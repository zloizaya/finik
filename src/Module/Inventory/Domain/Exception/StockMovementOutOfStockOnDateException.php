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

namespace App\Module\Inventory\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class StockMovementOutOfStockOnDateException extends \RuntimeException
{
    public static function forProduct(string $name, int $balance): self
    {
        return new self(
            sprintf(
                'Stock balance on that date is %d for product "%s"; movement would make it negative.',
                $balance,
                $name,
            ),
        );
    }

    /**
     * Нарушение найдено не на дату самого движения, а на более поздней дате:
     * правка или удаление прихода делает отрицательным остаток, который
     * «держал» этот приход.
     */
    public static function forDate(string $name, int $balance, string $date): self
    {
        return new self(
            sprintf(
                'Stock balance on %s would become %d for product "%s"; movement would make it negative.',
                $date,
                $balance,
                $name,
            ),
        );
    }
}
