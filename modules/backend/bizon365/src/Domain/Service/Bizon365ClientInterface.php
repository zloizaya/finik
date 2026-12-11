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

namespace App\Module\Bizon365\Domain\Service;

interface Bizon365ClientInterface
{
    /**
     * @return list<array<string, mixed>>
     */
    public function getProjects(): array;

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function getReports(int $skip = 0, int $limit = 100, ?string $type = null): array;

    /**
     * @return array<string, mixed>
     */
    public function getReport(string $webinarId): array;

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function getSubscribers(string $pageId, int $skip = 0, int $limit = 100): array;

    /**
     * @param array<string, scalar|null> $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function getOrders(int $skip = 0, int $limit = 100, array $filters = []): array;
}
