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

use App\Module\Payroll\Domain\Enum\ProductionCalendarDayType;
use App\Module\Payroll\Domain\Service\ProductionCalendarSourceInterface;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

use function array_key_exists;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_file;
use function json_decode;
use function json_encode;
use function sprintf;
use function unlink;

use const JSON_THROW_ON_ERROR;

/**
 * Управляемая заглушка внешнего источника производственного календаря
 * для API-тестов (`APP_ENV=test`). Конфиг общий между процессом тестов и
 * FrankenPHP через файл в `tests/_output`.
 */
final class ProductionCalendarSourceStub implements ProductionCalendarSourceInterface
{
    private const FIXED_HOLIDAYS = [
        '01-01', '01-02', '01-03', '01-04', '01-05', '01-06', '01-07', '01-08',
        '02-23', '03-08', '05-01', '05-09', '06-12', '11-04',
    ];

    public function __construct(
        private readonly string $filePath = '',
    ) {
    }

    public function getName(): string
    {
        $config = $this->configured();

        return isset($config['source']) && is_string($config['source']) && $config['source'] !== ''
            ? $config['source']
            : 'xmlcalendar.ru';
    }

    public function isAvailable(): bool
    {
        $config = $this->configured();

        return !isset($config['available']) || $config['available'] !== false;
    }

    public function fetch(int $year): array
    {
        $config = $this->configured();
        if (($config['fail'] ?? false) === true) {
            throw new RuntimeException('calendar source stub configured to fail');
        }

        $overrides = [];
        if (isset($config['overrides']) && is_array($config['overrides'])) {
            foreach ($config['overrides'] as $date => $day) {
                if (is_string($date) && is_array($day)) {
                    $overrides[$date] = [
                        'dayType' => (string) ($day['dayType'] ?? 'working'),
                        'hours' => array_key_exists('hours', $day) ? (float) $day['hours'] : null,
                        'note' => isset($day['note']) && is_string($day['note']) ? $day['note'] : null,
                    ];
                }
            }
        }

        $days = [];
        $cursor = new DateTimeImmutable(sprintf('%04d-01-01', $year), new DateTimeZone('UTC'));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year), new DateTimeZone('UTC'));
        while ($cursor <= $end) {
            $key = $cursor->format('Y-m-d');
            if (isset($overrides[$key])) {
                $day = $overrides[$key];
                $type = ProductionCalendarDayType::from($day['dayType']);
                $days[] = [
                    'date' => $cursor,
                    'dayType' => $type->value,
                    'hours' => $day['hours'] ?? $type->defaultHours(),
                    'note' => $day['note'],
                ];
            } elseif (in_array($cursor->format('m-d'), self::FIXED_HOLIDAYS, true)) {
                $days[] = [
                    'date' => $cursor,
                    'dayType' => 'holiday',
                    'hours' => 0.0,
                    'note' => 'Праздник',
                ];
            } elseif ((int) $cursor->format('N') >= 6) {
                $days[] = [
                    'date' => $cursor,
                    'dayType' => 'weekend',
                    'hours' => 0.0,
                    'note' => null,
                ];
            } else {
                $days[] = [
                    'date' => $cursor,
                    'dayType' => 'working',
                    'hours' => 8.0,
                    'note' => null,
                ];
            }
            $cursor = $cursor->modify('+1 day');
        }

        return $days;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function configure(array $config): void
    {
        file_put_contents($this->filePath(), json_encode($config, JSON_THROW_ON_ERROR));
    }

    public function clear(): void
    {
        if (is_file($this->filePath())) {
            unlink($this->filePath());
        }
    }

    private function filePath(): string
    {
        if ($this->filePath !== '') {
            return $this->filePath;
        }

        return dirname(__DIR__, 2) . '/_output/production-calendar-stub.json';
    }

    /**
     * @return array<string, mixed>
     */
    private function configured(): array
    {
        $filePath = $this->filePath();
        if (!is_file($filePath)) {
            return [];
        }
        $raw = file_get_contents($filePath);
        if ($raw === false) {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
