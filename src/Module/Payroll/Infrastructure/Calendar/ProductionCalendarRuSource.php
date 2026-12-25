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

namespace App\Module\Payroll\Infrastructure\Calendar;

use DateTimeImmutable;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use RuntimeException;

use function is_array;
use function is_numeric;
use function is_string;
use function json_decode;
use function sprintf;

/**
 * Платный источник production-calendar.ru (v2). Подключается только при
 * заданном токене; без токена молча пропускается оркестратором.
 */
final class ProductionCalendarRuSource extends AbstractProductionCalendarSource
{
    private const URL = 'https://production-calendar.ru/v2/ru/%d/days?format=json';

    public function __construct(
        ClientInterface $client,
        RequestFactoryInterface $requestFactory,
        private readonly ProductionCalendarTokenProvider $tokens,
    ) {
        parent::__construct($client, $requestFactory);
    }

    public function getName(): string
    {
        return 'production-calendar.ru';
    }

    public function isAvailable(): bool
    {
        return $this->tokens->getToken() !== null;
    }

    public function fetch(int $year): array
    {
        $token = $this->tokens->getToken();
        if ($token === null) {
            throw new RuntimeException('production-calendar.ru token is not configured.');
        }

        $body = $this->get(
            sprintf(self::URL, $year),
            [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ],
        );

        $decoded = json_decode($body, true);
        if (!is_array($decoded) || !is_array($decoded['days'] ?? null)) {
            throw new RuntimeException('production-calendar.ru returned invalid JSON.');
        }

        $days = [];
        foreach ($decoded['days'] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $rawDate = $item['date'] ?? null;
            if (!is_string($rawDate) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawDate, $matches) !== 1) {
                throw new RuntimeException('production-calendar.ru returned an invalid date.');
            }
            $itemYear = (int) $matches[1];
            $month = (int) $matches[2];
            $day = (int) $matches[3];
            if ($itemYear !== $year) {
                throw new RuntimeException('production-calendar.ru returned a date from another year.');
            }
            $date = $this->makeDate($year, $month, $day);

            $type = $item['type'] ?? null;
            $typeId = is_array($type) ? (int) ($type['id'] ?? 0) : 0;
            $dayType = match ($typeId) {
                1 => 'working',
                2, 6 => 'weekend',
                3, 4 => 'holiday',
                5 => 'shortened',
                default => null,
            };
            if ($dayType === null) {
                throw new RuntimeException(sprintf('production-calendar.ru returned unknown day type %d.', $typeId));
            }

            $hours = $item['working_hours'] ?? null;
            if (!is_numeric($hours)) {
                $hours = null;
            }
            $note = $item['title'] ?? null;
            $days[] = $this->normalizeDay(
                $year,
                $date,
                $dayType,
                $hours === null ? null : (float) $hours,
                is_string($note) ? $note : null,
            );
        }

        return $this->normalizeDays($year, $days);
    }
}
