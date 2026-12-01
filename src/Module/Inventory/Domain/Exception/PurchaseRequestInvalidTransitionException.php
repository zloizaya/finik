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
final class PurchaseRequestInvalidTransitionException extends \RuntimeException
{
    public static function fromState(string $from, string $to): self
    {
        return new self(sprintf(
            'Purchase request cannot transition from "%s" to "%s".',
            $from,
            $to,
        ));
    }

    public static function cancelWithProcuredItems(): self
    {
        return new self('Purchase request cannot be cancelled after procurement has started.');
    }

    public static function notEditable(string $status): self
    {
        return new self(sprintf(
            'Purchase request in status "%s" cannot be edited.',
            $status,
        ));
    }

    public static function notDeletable(string $status): self
    {
        return new self(sprintf(
            'Purchase request in status "%s" cannot be deleted.',
            $status,
        ));
    }

    public static function decidedCannotBeChanged(): self
    {
        return new self('Purchase request cannot be changed after an approval decision.');
    }
}
