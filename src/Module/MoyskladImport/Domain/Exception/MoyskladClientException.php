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

namespace App\Module\MoyskladImport\Domain\Exception;

use RuntimeException;

use function sprintf;

final class MoyskladClientException extends RuntimeException
{
    private function __construct(
        string $message,
        private readonly ?int $statusCode = null,
        private readonly ?string $responseBody = null,
    ) {
        parent::__construct($message);
    }

    public static function forStatus(int $statusCode, string $responseBody): self
    {
        $suffix = $responseBody !== '' ? ': ' . substr($responseBody, 0, 500) : '';

        return new self(sprintf('Moysklad API error (HTTP %d)%s', $statusCode, $suffix), $statusCode, $responseBody);
    }

    public static function invalidResponse(string $message): self
    {
        return new self('Moysklad API invalid response: ' . $message);
    }

    public static function transportError(string $message): self
    {
        return new self('Moysklad API transport error: ' . $message);
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function getResponseBody(): ?string
    {
        return $this->responseBody;
    }
}
