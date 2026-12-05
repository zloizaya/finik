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

namespace App\Tests\Support\Helper;

use App\Module\Bizon365\Domain\Service\Bizon365ClientInterface;

/**
 * Детерминированная заглушка Bizon365 для API-тестов.
 *
 * Данные повторяют форму ответов v2 API; тесты не ходят во внешний сервис.
 */
final class Bizon365Stub implements Bizon365ClientInterface
{
    public function getProjects(): array
    {
        return [
            ['id' => 'project-1', 'name' => 'Тестовый проект'],
        ];
    }

    public function getReports(int $skip = 0, int $limit = 100, ?string $type = null): array
    {
        $reports = [
            [
                'webinarId' => 'web-1',
                'type' => 'LiveWebinars',
                'title' => 'Вебинар по продажам',
                'date' => '2026-11-20 10:00:00',
            ],
            [
                'webinarId' => 'web-2',
                'type' => 'AutoWebinars',
                'title' => 'Автовебинар по продукту',
                'date' => '2026-11-25 12:00:00',
            ],
        ];

        if ($type !== null && $type !== '') {
            $reports = array_values(array_filter(
                $reports,
                static fn (array $report): bool => $report['type'] === $type,
            ));
        }

        return [
            'items' => array_slice($reports, $skip, $limit),
            'total' => count($reports),
        ];
    }

    public function getReport(string $webinarId): array
    {
        return [
            'viewers' => [
                [
                    'userId' => 'viewer-1',
                    'email' => 'bizon-viewer@example.com',
                    'username' => 'Иван Зритель',
                    'phone' => '+7 999 123-45-67',
                    'viewDuration' => '01:15:00',
                    'finished' => true,
                    'utm_source' => 'email',
                ],
            ],
        ];
    }

    public function getSubscribers(string $pageId, int $skip = 0, int $limit = 100): array
    {
        return ['items' => [], 'total' => 0];
    }

    public function getOrders(int $skip = 0, int $limit = 100, array $filters = []): array
    {
        return [
            'items' => [
                [
                    'id' => 'order-1',
                    'sum' => '1500.50',
                    'status' => 'paid',
                    'date' => '2026-11-21 15:30:00',
                    'email' => 'bizon-viewer@example.com',
                ],
            ],
            'total' => 1,
        ];
    }
}
