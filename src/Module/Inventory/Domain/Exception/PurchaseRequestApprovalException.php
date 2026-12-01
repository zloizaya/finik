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
final class PurchaseRequestApprovalException extends \RuntimeException
{
    public static function alreadyDecided(string $status): self
    {
        return new self(sprintf(
            'Purchase request approval is already decided (status \'%s\').',
            $status,
        ));
    }

    public static function missing(): self
    {
        return new self('Purchase request approval row is missing.');
    }

    public static function commentRequired(): self
    {
        return new self('Comment is required when rejecting a purchase request.');
    }
}
