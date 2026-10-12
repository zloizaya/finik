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

namespace App\Module\Bank\Infrastructure\Provider\Modulbank;

use App\Module\Bank\Domain\Exception\BankOperationMappingException;
use App\Module\Bank\Domain\Exception\ModulbankAccountNotFoundException;
use App\Module\Bank\Domain\Service\BankOperationDto;
use DateTimeImmutable;

use function get_debug_type;
use function in_array;
use function is_array;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function round;
use function sprintf;
use function strtoupper;
use function substr;
use function trim;

/**
 * Маппинг ответов API Модульбанка → формат проекта.
 *
 * Чистые статические методы (без HTTP и состояния) — покрываются unit-тестами:
 * - `/account-info` → поиск accountId по номеру счёта;
 * - `/operation-history` → `BankOperationDto` со знаком по `category`,
 *   суммой в копейках и нормализованной валютой (`RUR` → `RUB`).
 */
final class ModulbankResponseMapper
{
    /** Статусы исполненных операций; остальные (Draft, Canceled, …) пропускаются. */
    public const EXECUTED_STATUSES = ['Received', 'PayReceived', 'Executed'];

    private const CATEGORY_DEBIT = 'Debet';
    private const CATEGORY_CREDIT = 'Credit';

    private const CURRENCY_RUR = 'RUR';
    private const CURRENCY_RUB = 'RUB';

    /**
     * Находит accountId (UUID) счёта с нужным номером в ответе `/account-info`.
     *
     * @param list<array<string, mixed>> $companies
     *
     * @throws ModulbankAccountNotFoundException счёт не принадлежит токену
     */
    public static function findAccountId(array $companies, string $accountNumber): string
    {
        $accountNumber = trim($accountNumber);

        foreach ($companies as $company) {
            $accounts = $company['bankAccounts'] ?? null;
            if (!is_array($accounts)) {
                continue;
            }

            foreach ($accounts as $account) {
                if (!is_array($account)) {
                    continue;
                }

                $number = $account['number'] ?? null;
                $id = $account['id'] ?? null;
                if (is_string($number) && trim($number) === $accountNumber && is_string($id) && $id !== '') {
                    return $id;
                }
            }
        }

        throw ModulbankAccountNotFoundException::forNumber($accountNumber);
    }

    /**
     * Исполнена ли операция (проводим только её).
     *
     * @param array<string, mixed> $raw
     */
    public static function isExecuted(array $raw): bool
    {
        $status = $raw['status'] ?? null;

        return is_string($status) && in_array($status, self::EXECUTED_STATUSES, true);
    }

    /**
     * Операция истории → DTO для маппинга выписки.
     *
     * Знак суммы определяется `category`: `Debet` — входящая (доход > 0,
     * контрагент — плательщик), `Credit` — исходящая (расход < 0,
     * контрагент — получатель).
     *
     * @param array<string, mixed> $raw
     *
     * @throws BankOperationMappingException не хватает полей / неизвестная категория
     */
    public static function mapOperation(array $raw): BankOperationDto
    {
        $operationId = self::str($raw, 'id');
        if ($operationId === null || $operationId === '') {
            throw new BankOperationMappingException('Modulbank operation without id.');
        }

        $amount = self::toKopecks($raw['amount'] ?? null);

        $category = $raw['category'] ?? null;
        if ($category === self::CATEGORY_DEBIT) {
            $signedAmount = $amount;
            $payerName = self::str($raw, 'contragentName');
            $payerInn = self::str($raw, 'contragentInn');
            $recipientName = null;
            $recipientInn = null;
        } elseif ($category === self::CATEGORY_CREDIT) {
            $signedAmount = -$amount;
            $payerName = null;
            $payerInn = null;
            $recipientName = self::str($raw, 'contragentName');
            $recipientInn = self::str($raw, 'contragentInn');
        } else {
            throw new BankOperationMappingException(
                sprintf('Modulbank operation with unexpected category: %s', get_debug_type($category)),
            );
        }

        return new BankOperationDto(
            $operationId,
            self::parseDate($raw, $operationId),
            $signedAmount,
            $payerName,
            $recipientName,
            self::str($raw, 'paymentPurpose'),
            $payerInn,
            $recipientInn,
            self::normalizeCurrency($raw['currency'] ?? null),
        );
    }

    /**
     * Сумма API — рубли (double); суммы Finik — копейки (int).
     *
     * Единичная конвертация на границе приёмника: `round($рубли * 100)`
     * (тот же приём, что в `CurrencyService` при импорте курсов ЦБ).
     */
    public static function toKopecks(mixed $value): int
    {
        if (is_int($value) || is_float($value)) {
            return (int) round($value * 100);
        }

        if (is_string($value) && $value !== '' && is_numeric($value)) {
            return (int) round((float) $value * 100);
        }

        throw new BankOperationMappingException(
            sprintf('Unexpected Modulbank amount type: %s', get_debug_type($value)),
        );
    }

    /**
     * `RUR` (рубли Модульбанка) → `RUB` (валюта проекта); прочее — как есть.
     */
    public static function normalizeCurrency(mixed $currency): ?string
    {
        if (!is_string($currency) || trim($currency) === '') {
            return null;
        }

        $currency = strtoupper(trim($currency));

        return $currency === self::CURRENCY_RUR ? self::CURRENCY_RUB : $currency;
    }

    /**
     * Дата операции — календарный день (`executed`, иначе `created`).
     *
     * Как и у Sber, берётся только часть `Y-m-d`: московское время API
     * не сохраняется (иначе проводки отличались бы от остальных нулём времени).
     *
     * @param array<string, mixed> $raw
     */
    private static function parseDate(array $raw, string $operationId): DateTimeImmutable
    {
        $rawDate = $raw['executed'] ?? $raw['created'] ?? null;
        if (!is_string($rawDate) || $rawDate === '') {
            throw new BankOperationMappingException(
                'Modulbank operation ' . $operationId . ' without date.',
            );
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($rawDate, 0, 10));
        if ($date === false) {
            throw new BankOperationMappingException(
                'Invalid Modulbank operation date: ' . $rawDate,
            );
        }

        return $date;
    }

    /**
     * @param array<string, mixed> $raw
     */
    private static function str(array $raw, string $key): ?string
    {
        $value = $raw[$key] ?? null;

        return is_string($value) ? $value : null;
    }
}
