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

use App\Module\Currency\Domain\Exception\CurrencyImportFailedException;
use App\Module\Currency\Infrastructure\Cbr\CbrRatesClientInterface;
use DateTimeImmutable;

use function array_key_exists;
use function is_file;
use function json_decode;
use function unlink;

use const JSON_THROW_ON_ERROR;

/**
 * Заглушка источника курсов ЦБ РФ для функциональных тестов (`APP_ENV=test`).
 *
 * Конфиг пишется Cest'ами через `configure()` (массив курсов) и снимается
 * через `clear()`; без конфига отдаётся фиксированный набор валют.
 * Пустой массив в конфиге имитирует недоступность ЦБ (исключение 502).
 */
final class CbrRatesStub implements CbrRatesClientInterface
{
    private const DEFAULT_RATES = [
        ['currency' => 'USD', 'nominal' => 1, 'value' => 90.0],
        ['currency' => 'EUR', 'nominal' => 1, 'value' => 99.0],
        ['currency' => 'CNY', 'nominal' => 1, 'value' => 12.5],
        ['currency' => 'JPY', 'nominal' => 100, 'value' => 60.0],
    ];

    public function __construct(
        private readonly string $filePath = '',
    ) {
    }

    public function fetch(DateTimeImmutable $date): array
    {
        $rates = $this->configured();

        if ($rates === null) {
            return self::DEFAULT_RATES;
        }

        if ($rates === []) {
            throw CurrencyImportFailedException::badResponse($date->format('Y-m-d'));
        }

        return $rates;
    }

    public function configure(array $rates): void
    {
        file_put_contents($this->filePath(), json_encode($rates, JSON_THROW_ON_ERROR));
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

        return dirname(__DIR__, 2) . '/_output/cbr-rates-stub.json';
    }

    /**
     * @return list<array{currency: string, nominal: int, value: float}>|null
     */
    private function configured(): ?array
    {
        $filePath = $this->filePath();

        if (!is_file($filePath)) {
            return null;
        }

        $raw = file_get_contents($filePath);
        if ($raw === false) {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        // Пустой массив в конфиге — это осознанный «ЦБ недоступен» (fetch() бросит 502),
        // а не «конфига нет»: default-набор отдавать нельзя.
        if ($decoded === []) {
            return [];
        }

        if (!array_key_exists(0, $decoded)) {
            return null;
        }

        /** @var list<array{currency: string, nominal: int, value: float}> $decoded */
        $decoded = array_values($decoded);

        return $decoded;
    }
}
