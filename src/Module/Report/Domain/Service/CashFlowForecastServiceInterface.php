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

namespace App\Module\Report\Domain\Service;

use App\Module\Report\Domain\ValueObject\ForecastResult;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use DateTimeImmutable;

/**
 * Прогноз кассовых разрывов: факт (скользящее среднее по дням недели за
 * 90 дней) + плановые события (ScheduledPayment, RecurringRule, Invoice,
 * PaymentRequest) на горизонт 1..90 дней.
 */
interface CashFlowForecastServiceInterface
{
    /**
     * @param DateTimeImmutable $to      Окончание периода (Y-m-d); перекрывает $horizon
     * @param int|null          $horizon Горизонт в днях, если $to не задан (по умолчанию 30)
     * @param list<int>|null   $legalEntityFilter Допустимые юрлица (null — все)
     * @param string|null      $baseCurrency Базовая валюта пересчёта (null — настройка currency.default)
     *
     * @throws WalletNotFoundException    Кошелёк не найден
     * @throws \InvalidArgumentException Невалидный период/горизонт
     */
    public function forecast(
        DateTimeImmutable $from,
        ?DateTimeImmutable $to = null,
        ?int $walletId = null,
        ?int $horizon = null,
        ?array $legalEntityFilter = null,
        ?string $baseCurrency = null,
    ): ForecastResult;
}
