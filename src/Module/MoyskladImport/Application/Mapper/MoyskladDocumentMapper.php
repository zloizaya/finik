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

namespace App\Module\MoyskladImport\Application\Mapper;

use App\Module\MoyskladImport\Application\Dto\MoyskladInvoiceDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladPaymentDto;
use App\Module\MoyskladImport\Domain\Exception\MoyskladMappingException;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;

use function array_key_exists;
use function basename;
use function filter_var;
use function hash;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_numeric;
use function is_scalar;
use function is_string;
use function json_encode;
use function parse_url;
use function rtrim;
use function sprintf;
use function strtoupper;
use function trim;

use const FILTER_NULL_ON_FAILURE;
use const FILTER_VALIDATE_BOOL;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_URL_PATH;

final class MoyskladDocumentMapper
{
    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    private const DEFAULT_CURRENCY = 'RUB';

    /**
     * @param array<array-key, mixed> $raw
     */
    public function mapInvoice(array $raw, string $kind): MoyskladInvoiceDto
    {
        $externalId = $this->requireExternalId($raw, 'счёта');
        $number = $this->pickString($raw, ['name', 'number']) ?? $externalId;
        $counterpartyExternalId = $this->referenceId($raw, 'agent')
            ?? $this->referenceId($raw, 'counterparty');
        $organizationExternalId = $this->referenceId($raw, 'organization');
        $contractExternalId = $this->referenceId($raw, 'contract');
        $issuedAt = $this->dateValue($raw, ['moment', 'issuedAt', 'created', 'date'])
            ?? new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $dueAt = $this->dateValue($raw, ['paymentPlannedMoment', 'dueAt', 'paymentDate']);
        $amountKopecks = $this->moneyValue($raw, ['sum', 'amount'], 'счёта ' . $number);
        $currency = $this->currencyCode($raw);
        $exchangeRate = $this->exchangeRate($raw);
        $description = $this->nullableString($raw, 'description')
            ?? $this->nullableString($raw, 'comment');

        $payload = [
            'externalId' => $externalId,
            'number' => $number,
            'kind' => $kind,
            'counterpartyExternalId' => $counterpartyExternalId,
            'organizationExternalId' => $organizationExternalId,
            'contractExternalId' => $contractExternalId,
            'issuedAt' => $issuedAt->format('Y-m-d'),
            'dueAt' => $dueAt?->format('Y-m-d'),
            'amountKopecks' => $amountKopecks,
            'currency' => $currency,
            'exchangeRateKopecksPerUnit' => $exchangeRate,
            'description' => $description,
        ];

        return new MoyskladInvoiceDto(
            externalId: $externalId,
            number: $number,
            kind: $kind,
            counterpartyExternalId: $counterpartyExternalId,
            organizationExternalId: $organizationExternalId,
            contractExternalId: $contractExternalId,
            issuedAt: $issuedAt,
            dueAt: $dueAt,
            amountKopecks: $amountKopecks,
            currency: $currency,
            exchangeRateKopecksPerUnit: $exchangeRate,
            description: $description,
            hash: $this->hashPayload($payload),
        );
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    public function mapPayment(array $raw): MoyskladPaymentDto
    {
        $externalId = $this->requireExternalId($raw, 'платежа');
        $amountKopecks = $this->moneyValue($raw, ['sum', 'amount'], 'платежа ' . $externalId);
        $currency = $this->currencyCode($raw);
        $exchangeRate = $this->exchangeRate($raw);
        $date = $this->dateValue($raw, ['moment', 'created', 'date'])
            ?? new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $description = $this->nullableString($raw, 'description')
            ?? $this->nullableString($raw, 'paymentPurpose')
            ?? $this->nullableString($raw, 'purpose');
        $counterpartyExternalId = $this->referenceId($raw, 'agent')
            ?? $this->referenceId($raw, 'counterparty');
        $organizationExternalId = $this->referenceId($raw, 'organization');
        $storeExternalId = $this->referenceId($raw, 'store');
        $organizationName = $this->nestedName($raw, 'organization');
        $storeName = $this->nestedName($raw, 'store');
        $vatRate = $this->vatRate($raw);
        $vatIncluded = $this->vatIncluded($raw);
        $projectExternalId = $this->referenceId($raw, 'project');

        $payload = [
            'externalId' => $externalId,
            'amountKopecks' => $amountKopecks,
            'currency' => $currency,
            'exchangeRateKopecksPerUnit' => $exchangeRate,
            'date' => $date->format('Y-m-d'),
            'description' => $description,
            'counterpartyExternalId' => $counterpartyExternalId,
            'organizationExternalId' => $organizationExternalId,
            'storeExternalId' => $storeExternalId,
            'organizationName' => $organizationName,
            'storeName' => $storeName,
            'vatRate' => $vatRate,
            'vatIncluded' => $vatIncluded,
            'projectExternalId' => $projectExternalId,
        ];

        return new MoyskladPaymentDto(
            externalId: $externalId,
            amountKopecks: $amountKopecks,
            currency: $currency,
            exchangeRateKopecksPerUnit: $exchangeRate,
            date: $date,
            description: $description,
            counterpartyExternalId: $counterpartyExternalId,
            organizationExternalId: $organizationExternalId,
            storeExternalId: $storeExternalId,
            organizationName: $organizationName,
            storeName: $storeName,
            vatRate: $vatRate,
            vatIncluded: $vatIncluded,
            projectExternalId: $projectExternalId,
            hash: $this->hashPayload($payload),
        );
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function requireExternalId(array $raw, string $label): string
    {
        $id = $raw['id'] ?? null;
        if (!is_scalar($id) || trim((string) $id) === '') {
            throw new MoyskladMappingException(sprintf('Запись МойСклад (%s) не содержит id.', $label));
        }

        return trim((string) $id);
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function nullableString(array $raw, string $key): ?string
    {
        $value = $raw[$key] ?? null;
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param list<string> $keys
     */
    private function pickString(array $raw, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $this->nullableString($raw, $key);
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function nestedName(array $raw, string $key): ?string
    {
        $value = $raw[$key] ?? null;
        if (!is_array($value)) {
            return null;
        }
        $name = $value['name'] ?? null;
        if (!is_string($name)) {
            return null;
        }

        $trimmed = trim($name);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param list<string> $keys
     */
    private function moneyValue(array $raw, array $keys, string $label): int
    {
        $value = null;
        foreach ($keys as $key) {
            if (array_key_exists($key, $raw) && $raw[$key] !== null) {
                $value = $raw[$key];
                break;
            }
        }

        if (is_array($value)) {
            $value = $value['value'] ?? $value['sum'] ?? null;
        }
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw new MoyskladMappingException(sprintf('Запись МойСклад (%s) не содержит сумму.', $label));
        }
        if (is_string($value) && trim($value) === '') {
            throw new MoyskladMappingException(sprintf('Запись МойСклад (%s) содержит пустую сумму.', $label));
        }

        return MoyskladMoneyConverter::apiMoneyToKopecks($value);
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function currencyCode(array $raw): string
    {
        $value = $raw['currency'] ?? null;
        if (is_array($value)) {
            $value = $value['isoCode'] ?? $value['code'] ?? null;
        }
        if (!is_string($value)) {
            return self::DEFAULT_CURRENCY;
        }
        $code = strtoupper(trim($value));

        return $code === '' ? self::DEFAULT_CURRENCY : $code;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function exchangeRate(array $raw): ?int
    {
        $rate = $raw['rate'] ?? null;
        if (is_array($rate)) {
            $rate = $rate['value'] ?? null;
        }
        if (!is_int($rate) && !is_float($rate) && !is_string($rate)) {
            return null;
        }
        if (is_string($rate) && trim($rate) === '') {
            return null;
        }
        if (!is_numeric($rate)) {
            return null;
        }
        try {
            $value = MoyskladMoneyConverter::rublesToKopecks($rate);
        } catch (MoyskladMappingException) {
            return null;
        }

        return $value > 0 ? $value : null;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function vatRate(array $raw): ?int
    {
        $value = $raw['vatRate'] ?? $raw['vat'] ?? null;
        if (is_int($value)) {
            return $value >= 0 && $value <= 100 ? $value : null;
        }
        if (is_numeric($value)) {
            $int = (int) $value;

            return $int >= 0 && $int <= 100 ? $int : null;
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function vatIncluded(array $raw): bool
    {
        if (!array_key_exists('vatIncluded', $raw)) {
            return true;
        }
        $value = $raw['vatIncluded'];
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            $parsed = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

            return $parsed ?? true;
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function referenceId(array $raw, string $key): ?string
    {
        $value = $raw[$key] ?? null;
        if (is_scalar($value)) {
            $trimmed = trim((string) $value);

            return $trimmed === '' ? null : $trimmed;
        }
        if (!is_array($value)) {
            return null;
        }
        $id = $value['id'] ?? null;
        if (is_scalar($id)) {
            $trimmed = trim((string) $id);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }
        $meta = $value['meta'] ?? null;
        $href = is_array($meta) ? ($meta['href'] ?? null) : null;
        if (!is_string($href) && is_string($value['href'] ?? null)) {
            $href = $value['href'];
        }
        if (!is_string($href) || trim($href) === '') {
            return null;
        }
        $path = parse_url(trim($href), PHP_URL_PATH);
        if (!is_string($path)) {
            return null;
        }
        $basename = basename(rtrim($path, '/'));

        return $basename === '' ? null : $basename;
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param list<string> $keys
     */
    private function dateValue(array $raw, array $keys): ?DateTimeImmutable
    {
        foreach ($keys as $key) {
            $value = $raw[$key] ?? null;
            if (!is_string($value) || trim($value) === '') {
                continue;
            }
            try {
                $parsed = new DateTimeImmutable(trim($value), new DateTimeZone('Europe/Moscow'));
            } catch (DateMalformedStringException) {
                continue;
            }

            return new DateTimeImmutable($parsed->format('Y-m-d'), new DateTimeZone('UTC'));
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function hashPayload(array $payload): string
    {
        try {
            $encoded = json_encode($payload, self::JSON_FLAGS);
        } catch (JsonException) {
            throw new MoyskladMappingException('Не удалось вычислить хеш записи МойСклад.');
        }

        return hash('sha256', $encoded);
    }
}
