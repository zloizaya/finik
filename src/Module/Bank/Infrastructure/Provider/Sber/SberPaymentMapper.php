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

namespace App\Module\Bank\Infrastructure\Provider\Sber;

use App\Module\Bank\Domain\Enum\BankPaymentStatus;
use App\Module\Bank\Domain\Service\BankPaymentOrder;

use function abs;
use function bin2hex;
use function chr;
use function in_array;
use function intdiv;
use function is_string;
use function ord;
use function random_bytes;
use function sprintf;
use function strtoupper;
use function substr;
use function trim;

/**
 * Чистый маппинг полей СберБизнес API: сумма в копейках → рубли, тело
 * запроса `FintechPaymentIncomingRequest`, статусы `bankStatus` и UUID
 * внешнего идентификатора.
 *
 * Вынесен из провайдера, чтобы конвертацию денег и статусов можно было
 * проверить unit-тестами без HTTP и БД.
 */
final class SberPaymentMapper
{
    /** Финальные неуспешные статусы из документации Sber API. */
    private const REJECTED_STATUSES = [
        'DELETED',
        'INVALIDEDS',
        'RECALL',
        'REFUSEDBYBANK',
        'REFUSEDBYABS',
        'REQUISITEERROR',
        'REFUSED_BY_RZK',
        'FRAUDDENY',
    ];

    private function __construct() {}

    /**
     * Копейки → десятичная строка рублей с ровно двумя знаками.
     *
     * Только целочисленная арифметика: float в денежных расчётах запрещён.
     */
    public static function amountToRubles(int $amountKopecks): string
    {
        $sign = $amountKopecks < 0 ? '-' : '';
        $absolute = abs($amountKopecks);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }

    /**
     * Тело POST /fintech/api/v1/payments.
     *
     * `digestSignatures` сознательно не передаётся: СберБизнес создаёт
     * черновик (`CREATED`), который пользователь подписывает в интернет-банке.
     *
     * @return array<string, mixed>
     */
    public static function buildPaymentRequest(BankPaymentOrder $order, string $externalId): array
    {
        $payload = [
            'number' => $order->number,
            'date' => $order->date->format('Y-m-d'),
            'externalId' => $externalId,
            'amount' => self::amountToRubles($order->amountKopecks),
            'operationCode' => '01',
            'deliveryKind' => 'электронно',
            'priority' => $order->priority,
            'purpose' => $order->purpose,
            'payerName' => $order->payerName,
            'payerInn' => $order->payerInn,
            'payerAccount' => $order->payerAccount,
            'payerBankBic' => $order->payerBik,
            'payerBankCorrAccount' => $order->payerCorrAccount,
            'payeeName' => $order->recipientName,
            'payeeInn' => $order->recipientInn,
            'payeeKpp' => $order->recipientKpp,
            'payeeAccount' => $order->recipientAccount,
            'payeeBankBic' => $order->recipientBik,
            'payeeBankCorrAccount' => $order->recipientCorrAccount,
        ];

        if (trim($order->payerKpp) !== '') {
            $payload['payerKpp'] = $order->payerKpp;
        }

        // Необязательные поля Сбера: пустая строка не проходит regexp,
        // поэтому незаполненные реквизиты просто не отправляем.
        foreach (['payeeInn', 'payeeKpp', 'payeeAccount', 'payeeBankCorrAccount'] as $optional) {
            if (($payload[$optional] ?? '') === '') {
                unset($payload[$optional]);
            }
        }

        return $payload;
    }

    /**
     * `bankStatus` Сбера → статус платежа Finik.
     *
     * Неизвестные промежуточные статусы считаем «Передано»: опрос продолжается,
     * а финальный результат придёт позже. Пустой статус → null.
     */
    public static function mapBankStatus(?string $bankStatus): ?BankPaymentStatus
    {
        if ($bankStatus === null) {
            return null;
        }

        $normalized = strtoupper(trim($bankStatus));
        if ($normalized === '') {
            return null;
        }

        if ($normalized === 'IMPLEMENTED') {
            return BankPaymentStatus::EXECUTED;
        }

        if (in_array($normalized, self::REJECTED_STATUSES, true)) {
            return BankPaymentStatus::REJECTED;
        }

        return match ($normalized) {
            'CREATED', 'PARTSIGNED' => BankPaymentStatus::PENDING_SIGNATURE,
            'SIGNED', 'TO_PROCESSING_RZK' => BankPaymentStatus::SIGNED,
            'ACCEPTED', 'DELIVERED' => BankPaymentStatus::SENT,
            default => BankPaymentStatus::SENT,
        };
    }

    /**
     * Достаёт статус из ответа API (`bankStatus`, затем `state`/`status`).
     *
     * @param array<string, mixed> $payload
     */
    public static function statusFromPayload(array $payload): ?BankPaymentStatus
    {
        foreach (['bankStatus', 'state', 'status'] as $key) {
            $value = $payload[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return self::mapBankStatus($value);
            }
        }

        return null;
    }

    /**
     * UUID v4 для `externalId`. В проекте нет UUID-зависимости, поэтому
     * генерируем 16 случайных байт и проставляем version/variant по RFC 4122.
     */
    public static function generateExternalId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }
}
