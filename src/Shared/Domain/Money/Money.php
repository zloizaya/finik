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

namespace App\Shared\Domain\Money;

final readonly class Money
{
    /**
     * @param int $kopecks сумма в минорных единицах (копейки)
     * @param string|null $currency ISO-код валюты; null = валюта неизвестна
     *        (обратная совместимость: операции без валюты разрешены)
     */
    public function __construct(
        private int $kopecks,
        private ?string $currency = null,
    ) {}

    public static function fromKopecks(int $kopecks, ?string $currency = null): self
    {
        return new self($kopecks, $currency);
    }

    /** Основная фабрика: сумма в минорных единицах + опциональная валюта. */
    public static function of(int $minor, ?string $currency = null): self
    {
        return new self($minor, $currency);
    }

    public static function zero(?string $currency = null): self
    {
        return new self(0, $currency);
    }

    /**
     * Разбор десятичной строки без float: рубли и до двух знаков копеек.
     * Нужен для импорта из внешних API, где суммы приходят строками.
     */
    public static function fromRubles(string|int $rubles, ?string $currency = null): self
    {
        $value = trim((string) $rubles);
        if (preg_match('/^(-?)(\d+)(?:[.,](\d{1,2}))?$/', $value, $matches) !== 1) {
            throw new \InvalidArgumentException('Invalid ruble amount: ' . $value);
        }

        $kopecks = (int) $matches[2] * 100;
        if (isset($matches[3])) {
            $kopecks += (int) str_pad($matches[3], 2, '0');
        }

        return new self($matches[1] === '-' ? -$kopecks : $kopecks, $currency);
    }

    public function toKopecks(): int
    {
        return $this->kopecks;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function isPositive(): bool
    {
        return $this->kopecks > 0;
    }

    public function negate(): self
    {
        return new self(-1 * $this->kopecks, $this->currency);
    }

    public function add(self $other): self
    {
        $this->assertCurrenciesCompatible($other);

        return new self($this->kopecks + $other->kopecks, $this->currency ?? $other->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertCurrenciesCompatible($other);

        return new self($this->kopecks - $other->kopecks, $this->currency ?? $other->currency);
    }

    /**
     * Обе валюты заданы и различны — ошибка; иначе результат наследует
     * известную валюту (null у одного из операндов = прежнее поведение).
     */
    private function assertCurrenciesCompatible(self $other): void
    {
        if ($this->currency !== null && $other->currency !== null && $this->currency !== $other->currency) {
            throw MoneyCurrencyMismatchException::create($this->currency, $other->currency);
        }
    }

    public function toRublesString(): string
    {
        $sign = $this->kopecks < 0 ? '-' : '';
        $abs = abs($this->kopecks);
        $rub = intdiv($abs, 100);
        $kop = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
        return $sign . $rub . '.' . $kop;
    }


    public function getAmount(): int
    {
        return $this->kopecks;
    }

}
