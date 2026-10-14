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

namespace App\Module\PaymentExecution\Domain\Exception;

use function sprintf;

/**
 * Невалидный запрос к банку (422): не хватает реквизитов плательщика или
 * получателя для сборки платёжного поручения.
 */
final class PaymentExecutionInvalidOrderException extends PaymentExecutionException
{
    public static function missingPayerDetails(int $legalEntityId, string $field): self
    {
        return new self(sprintf(
            'Legal entity %d has no bank field "%s" — fill it in before submitting payments.',
            $legalEntityId,
            $field,
        ));
    }

    public static function missingRecipientDetails(int $counterpartyId, string $field): self
    {
        return new self(sprintf(
            'Counterparty %d has no bank field "%s" — fill it in before submitting payments.',
            $counterpartyId,
            $field,
        ));
    }

    public static function unknownChannel(string $channel): self
    {
        return new self(sprintf('Unknown payment execution channel "%s".', $channel));
    }
}
