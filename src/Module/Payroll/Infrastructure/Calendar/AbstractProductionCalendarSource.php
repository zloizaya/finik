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

use App\Module\Payroll\Domain\Enum\ProductionCalendarDayType;
use App\Module\Payroll\Domain\Service\ProductionCalendarSourceInterface;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use RuntimeException;

use function in_array;
use function is_finite;
use function is_numeric;
use function is_string;
use function mb_strlen;
use function sprintf;
use function trim;

abstract class AbstractProductionCalendarSource implements ProductionCalendarSourceInterface
{
    public function __construct(
        protected readonly ClientInterface $client,
        protected readonly RequestFactoryInterface $requestFactory,
    ) {
    }

    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * @param array<string, string> $headers
     */
    protected function get(string $url, array $headers = []): string
    {
        $request = $this->requestFactory
            ->createRequest('GET', $url)
            ->withHeader('User-Agent', 'Finik/1.0 (+https://github.com/)')
            ->withHeader('Accept', 'application/xml, text/plain, application/json');

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            throw new RuntimeException('Calendar source request failed: ' . $exception->getMessage(), 0, $exception);
        }

        $body = (string) $response->getBody();
        if ($response->getStatusCode() !== 200 || trim($body) === '') {
            throw new RuntimeException(sprintf('Calendar source returned HTTP %d.', $response->getStatusCode()));
        }

        return $body;
    }

    protected function makeDate(int $year, int $month, int $day): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            sprintf('%04d-%02d-%02d', $year, $month, $day),
            new DateTimeZone('UTC'),
        );
        if ($date === false || $date->format('Y-m-d') !== sprintf('%04d-%02d-%02d', $year, $month, $day)) {
            throw new RuntimeException('Calendar source returned an invalid date.');
        }

        return $date;
    }

    protected function daysInYear(int $year): int
    {
        return (($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0) ? 366 : 365;
    }

    /**
     * @return list<DateTimeImmutable>
     */
    protected function datesOfYear(int $year): array
    {
        $dates = [];
        $cursor = $this->makeDate($year, 1, 1);
        $count = $this->daysInYear($year);
        for ($i = 0; $i < $count; $i++) {
            $dates[] = $cursor;
            $cursor = $cursor->modify('+1 day');
        }

        return $dates;
    }

    /**
     * @param callable(DateTimeImmutable): array{dayType: string, hours?: float|null, note?: string|null} $classify
     * @return list<array{date: DateTimeImmutable, dayType: string, hours: float, note: string|null}>
     */
    protected function buildFullYear(int $year, callable $classify): array
    {
        $days = [];
        foreach ($this->datesOfYear($year) as $date) {
            $info = $classify($date);
            $days[] = $this->normalizeDay($year, $date, $info['dayType'], $info['hours'] ?? null, $info['note'] ?? null);
        }

        return $this->normalizeDays($year, $days);
    }

    /**
     * @return array{date: DateTimeImmutable, dayType: string, hours: float, note: string|null}
     */
    protected function normalizeDay(
        int $year,
        DateTimeImmutable $date,
        string $dayTypeValue,
        mixed $hours,
        mixed $note,
    ): array {
        if ((int) $date->format('Y') !== $year) {
            throw new RuntimeException(sprintf('Calendar date %s does not belong to year %d.', $date->format('Y-m-d'), $year));
        }

        $dayType = ProductionCalendarDayType::tryFrom($dayTypeValue);
        if ($dayType === null) {
            throw new RuntimeException(sprintf('Unknown calendar day type "%s".', $dayTypeValue));
        }

        if ($hours === null || $hours === '') {
            $hoursValue = $dayType->defaultHours();
        } else {
            if (!is_numeric($hours)) {
                throw new RuntimeException('Calendar hours must be numeric.');
            }
            $hoursValue = (float) $hours;
        }
        if (!is_finite($hoursValue) || $hoursValue < 0.0 || $hoursValue > 24.0) {
            throw new RuntimeException('Calendar hours must be between 0 and 24.');
        }

        $normalizedNote = null;
        if (is_string($note)) {
            $normalizedNote = trim($note);
            if ($normalizedNote === '') {
                $normalizedNote = null;
            } elseif (mb_strlen($normalizedNote) > 255) {
                $normalizedNote = mb_substr($normalizedNote, 0, 255);
            }
        }

        return [
            'date' => $date->setTime(0, 0, 0),
            'dayType' => $dayType->value,
            'hours' => round($hoursValue, 2),
            'note' => $normalizedNote,
        ];
    }

    /**
     * Проверяет полноту и уникальность дней года.
     *
     * @param list<array{date: DateTimeImmutable, dayType: string, hours: float, note: string|null}> $days
     * @return list<array{date: DateTimeImmutable, dayType: string, hours: float, note: string|null}>
     */
    protected function normalizeDays(int $year, array $days): array
    {
        $byDate = [];
        foreach ($days as $day) {
            $key = $day['date']->format('Y-m-d');
            if (isset($byDate[$key])) {
                throw new RuntimeException(sprintf('Duplicate calendar date %s.', $key));
            }
            $byDate[$key] = $day;
        }

        if (count($byDate) !== $this->daysInYear($year)) {
            throw new RuntimeException(sprintf(
                'Calendar for %d must contain %d days, got %d.',
                $year,
                $this->daysInYear($year),
                count($byDate),
            ));
        }

        ksort($byDate);

        return array_values($byDate);
    }

    /**
     * @param list<string> $values
     */
    protected function isOneOf(mixed $value, array $values): bool
    {
        return is_string($value) && in_array($value, $values, true);
    }
}
