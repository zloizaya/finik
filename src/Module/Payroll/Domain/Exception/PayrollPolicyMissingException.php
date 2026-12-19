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

namespace App\Module\Payroll\Domain\Exception;

use DateTimeImmutable;
use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class PayrollPolicyMissingException extends \RuntimeException
{
    public const CODE = 'payroll_policy_missing';

    private function __construct(
        string $message,
        private readonly string $date,
    ) {
        parent::__construct($message);
    }

    public static function forDate(DateTimeImmutable $date): self
    {
        $formatted = $date->format('Y-m-d');

        return new self(
            sprintf('No active payroll policy effective on or before %s.', $formatted),
            $formatted,
        );
    }

    /**
     * @return array{code: string, date: string}
     */
    public function toErrorData(): array
    {
        return ['code' => self::CODE, 'date' => $this->date];
    }
}
