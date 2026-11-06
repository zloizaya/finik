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

namespace App\Module\DaData\Domain\Exception;

final class DaDataApiException extends DaDataException
{
    public static function forStatus(int $status): self
    {
        return new self(sprintf('DaData API error (HTTP %d).', $status), 502);
    }

    public static function forTransport(): self
    {
        return new self('DaData API is unavailable.', 502);
    }

    public static function forMalformedResponse(): self
    {
        return new self('DaData returned a malformed response.', 502);
    }

    public static function forUnsafeUrl(): self
    {
        return new self('DaData URL is not allowed.', 422);
    }
}
