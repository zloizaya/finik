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

namespace App\Module\Salebot\Domain\ValueObject;

use function array_values;
use function is_array;

final readonly class SalebotClientPage
{
    /**
     * @param list<array<string, mixed>> $clients
     */
    public function __construct(
        public array $clients,
        public ?string $nextAfterId = null,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): self
    {
        $rawClients = $payload['clients'] ?? [];
        $clients = [];
        if (is_array($rawClients)) {
            foreach (array_values($rawClients) as $client) {
                if (is_array($client)) {
                    /** @var array<string, mixed> $client */
                    $clients[] = $client;
                }
            }
        }

        $next = $payload['next_after_id'] ?? null;

        return new self($clients, $next === null ? null : (string) $next);
    }
}
