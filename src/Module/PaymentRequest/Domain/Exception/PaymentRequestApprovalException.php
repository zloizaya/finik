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

namespace App\Module\PaymentRequest\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class PaymentRequestApprovalException extends RuntimeException
{
    /**
     * Флаг «обращение не от согласующего текущего шага». Для внутреннего
     * API все ошибки согласования это 409; для внешних эндпоинтов (токены,
     * webhook) случай «чужой approver» должен давать 403.
     */
    private bool $isForbidden = false;

    public static function notPending(): self
    {
        return new self('Approval is only possible while the request is pending.');
    }

    public static function forbiddenForApprover(): self
    {
        return (new self('You are not an approver for this payment request.'))
            ->markForbidden();
    }

    public static function alreadyDecided(): self
    {
        return new self('This approval step has already been decided.');
    }

    public static function orderViolation(int $pendingOrder): self
    {
        return new self(sprintf(
            'Approval order violated: step %d must be decided first.',
            $pendingOrder,
        ));
    }

    public function isForbiddenApprover(): bool
    {
        return $this->isForbidden;
    }

    private function markForbidden(): self
    {
        $this->isForbidden = true;

        return $this;
    }
}