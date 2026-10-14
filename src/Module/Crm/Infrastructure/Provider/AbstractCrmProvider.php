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

namespace App\Module\Crm\Infrastructure\Provider;

use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Exception\CrmInvalidWebhookException;
use App\Module\Crm\Domain\Service\CrmProviderInterface;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Psr\Http\Message\ServerRequestInterface;

use function array_key_exists;
use function ctype_digit;
use function explode;
use function hash_equals;
use function hash_hmac;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function preg_match;
use function sprintf;
use function str_pad;
use function str_replace;
use function strtolower;
use function strtoupper;
use function trim;

/**
 * База для драйверов CRM: проверка подписи и разбор канонического payload'а.
 *
 * Реальные форматы amoCRM и Битрикс24 различаются, но оба провайдера приводят
 * тело к «каноническому» виду:
 *
 *     {
 *       "event": "deal_won|deal_lost|deal_stage_changed",
 *       "deal": {"id": "123", "name": "…", "amount": 1000, "currency": "RUB", "closes_at": "2026-10-01"},
 *       "counterparty": {"name": "…", "email": "…", "phone": "…", "inn": "…"}
 *     }
 *
 * Общие хелперы (разбор суммы в копейки, даты, подстановка значений по
 * «пути» `deal.id`) живут здесь; конкретные провайдеры собирают канонический
 * массив из своего формата.
 */
abstract class AbstractCrmProvider implements CrmProviderInterface
{
    public function verifySignature(ServerRequestInterface $request, string $rawBody, string $secret): bool
    {
        $signature = trim($request->getHeaderLine('X-Signature'));

        // CRM может не подписывать запросы — тогда подпись не проверяется.
        if ($signature === '') {
            return true;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals(strtolower($expected), strtolower($signature));
    }

    /**
     * Значение по «пути» в массиве: `deal.id` → `$payload['deal']['id']`.
     *
     * @param array<string, mixed> $payload
     */
    protected function valueAt(array $payload, string $path): mixed
    {
        $current = $payload;

        foreach (explode('.', $path) as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }

            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * Первое непустое значение из списка «путей».
     *
     * @param array<string, mixed> $payload
     * @param list<string> $paths
     */
    protected function firstValue(array $payload, array $paths): mixed
    {
        foreach ($paths as $path) {
            $value = $this->valueAt($payload, $path);

            if (is_string($value)) {
                $value = trim($value);
            }

            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $paths
     */
    protected function firstString(array $payload, array $paths): ?string
    {
        $value = $this->firstValue($payload, $paths);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Сумма сделки в копейках. Вход — рубли (число или строка «1 234,56»).
     */
    protected function parseAmount(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_float($value)) {
            // Осознанное исключение: в CRM суммы приходят числом с плавающей
            // точкой, дальше арифметика только в целых копейках.
            $value = sprintf('%.2F', $value);
        }

        if (is_int($value)) {
            return $value * 100;
        }

        $raw = (string) $value;
        $raw = str_replace(["\u{00A0}", "\u{202F}", ' '], '', trim($raw));
        $raw = str_replace(',', '.', $raw);

        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $raw, $matches) !== 1) {
            throw CrmInvalidWebhookException::forAmount();
        }

        $rubles = (int) $matches[1];
        $fraction = $matches[2] ?? '';

        return $rubles * 100 + (int) str_pad($fraction, 2, '0');
    }

    protected function parseDate(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return (new DateTimeImmutable('@' . $value))->setTimezone(new DateTimeZone('UTC'));
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        if (ctype_digit($raw)) {
            return (new DateTimeImmutable('@' . $raw))->setTimezone(new DateTimeZone('UTC'));
        }

        try {
            return new DateTimeImmutable($raw, new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }

    protected function parseCurrency(mixed $value): string
    {
        if (!is_string($value)) {
            return 'RUB';
        }

        $currency = strtoupper(trim($value));

        return $currency !== '' ? $currency : 'RUB';
    }

    /**
     * Тип события по «человекочитаемому» коду amoCRM/канонического формата.
     */
    protected function resolveEventType(string $raw): CrmEventType
    {
        return match (strtolower(trim($raw))) {
            'deal_won', 'won', 'lead_won', 'dealwon', 'success', 'success_lead' => CrmEventType::DEAL_WON,
            'deal_lost', 'lost', 'lead_lost', 'deallost', 'refuse' => CrmEventType::DEAL_LOST,
            'deal_stage_changed', 'stage_changed', 'deal_update', 'status_changed', 'update' => CrmEventType::DEAL_STAGE_CHANGED,
            default => throw CrmInvalidWebhookException::forUnknownEventType($raw),
        };
    }
}
