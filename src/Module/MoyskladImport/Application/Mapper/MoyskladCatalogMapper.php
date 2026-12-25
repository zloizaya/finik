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

use App\Module\MoyskladImport\Application\Dto\MoyskladContractDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladEmployeeDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladLegalEntityDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladProductDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladProjectDto;
use App\Module\MoyskladImport\Domain\Exception\MoyskladMappingException;
use App\Module\Project\Domain\Enum\ProjectStatus;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;

use function array_key_exists;
use function basename;
use function filter_var;
use function floor;
use function hash;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_numeric;
use function is_scalar;
use function is_string;
use function json_encode;
use function parse_url;
use function preg_match;
use function preg_replace;
use function rtrim;
use function sprintf;
use function strlen;
use function strtolower;
use function substr;
use function trim;

final class MoyskladCatalogMapper
{
    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    private const DEFAULT_EMPLOYEE_SALARY_KOPECKS = 1_000_000;

    /**
     * @param array<string, mixed> $raw
     */
    public function mapOrganization(array $raw): MoyskladLegalEntityDto
    {
        $externalId = $this->requireExternalId($raw);
        $name = $this->pickString($raw, ['name', 'legalTitle', 'fullName']);
        if ($name === null) {
            throw new MoyskladMappingException(sprintf('Организация МойСклад %s не содержит названия.', $externalId));
        }

        $inn = $this->nullableString($raw, 'inn');
        $kpp = $this->nullableString($raw, 'kpp');
        $ogrn = $this->nullableString($raw, 'ogrn') ?? $this->nullableString($raw, 'ogrnip');
        $currency = $this->currencyCode($raw);

        return new MoyskladLegalEntityDto(
            $externalId,
            $name,
            $inn,
            $kpp,
            $ogrn,
            $currency,
            $this->hashPayload([
                'externalId' => $externalId,
                'name' => $name,
                'inn' => $inn,
                'kpp' => $kpp,
                'ogrn' => $ogrn,
                'currency' => $currency,
            ]),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public function mapProduct(array $raw): MoyskladProductDto
    {
        $externalId = $this->requireExternalId($raw);
        $name = $this->nullableString($raw, 'name');
        if ($name === null) {
            throw new MoyskladMappingException(sprintf('Товар МойСклад %s не содержит названия.', $externalId));
        }

        $sku = $this->pickString($raw, ['article', 'sku', 'code', 'externalCode']) ?? $externalId;
        $unit = $this->unit($raw);
        $costPrice = $this->nullableMoney($raw, ['costPrice', 'buyPrice', 'purchasePrice']) ?? 0;
        $salePrice = $this->salePrice($raw);
        $vatRate = $this->intInRange($raw['vatRate'] ?? $raw['vat'] ?? null, 0, 100);
        $isActive = array_key_exists('isActive', $raw)
            ? $this->boolValue($raw['isActive'], true)
            : !$this->boolValue($raw['archived'] ?? false, false);

        return new MoyskladProductDto(
            $externalId,
            $sku,
            $name,
            $unit,
            $costPrice,
            $salePrice,
            $vatRate,
            $isActive,
            $this->hashPayload([
                'externalId' => $externalId,
                'sku' => $sku,
                'name' => $name,
                'unit' => $unit,
                'costPrice' => $costPrice,
                'salePrice' => $salePrice,
                'vatRate' => $vatRate,
                'isActive' => $isActive,
            ]),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public function mapEmployee(array $raw): MoyskladEmployeeDto
    {
        $externalId = $this->requireExternalId($raw);
        $fullName = $this->composeName($raw);
        if ($fullName === null) {
            throw new MoyskladMappingException(sprintf('Сотрудник МойСклад %s не содержит ФИО.', $externalId));
        }

        $position = $this->nullableString($raw, 'position') ?? 'Сотрудник';
        $hireDate = $this->dateValue($raw, ['hireDate', 'hiredAt', 'created', 'moment'])
            ?? new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $salary = $this->salaryValue($raw);
        $currency = $this->currencyCode($raw);
        $phone = $this->normalizePhone($this->nullableString($raw, 'phone'));
        $email = $this->nullableString($raw, 'email');

        return new MoyskladEmployeeDto(
            $externalId,
            $fullName,
            $position,
            $hireDate,
            $salary,
            $currency,
            $phone,
            $email,
            $this->hashPayload([
                'externalId' => $externalId,
                'fullName' => $fullName,
                'position' => $position,
                'hireDate' => $hireDate->format('Y-m-d'),
                'salary' => $salary,
                'currency' => $currency,
                'phone' => $phone,
                'email' => $email,
            ]),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public function mapContract(array $raw): MoyskladContractDto
    {
        $externalId = $this->requireExternalId($raw);
        $number = $this->pickString($raw, ['number', 'name']) ?? $externalId;
        $counterpartyExternalId = $this->referenceId($raw['agent'] ?? $raw['counterparty'] ?? null);
        $signedAt = $this->dateValue($raw, ['signedAt', 'moment', 'created'])
            ?? new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $validFrom = $this->dateValue($raw, ['validFrom', 'moment', 'signedAt']) ?? $signedAt;
        $validTo = $this->dateValue($raw, ['validTo']);
        $amount = $this->nullableMoney($raw, ['sum', 'amount']);
        $currency = $this->currencyCode($raw);
        $subject = $this->pickString($raw, ['subject', 'name', 'description']) ?? $number;
        $description = $this->nullableString($raw, 'description');

        return new MoyskladContractDto(
            $externalId,
            $number,
            $counterpartyExternalId,
            $signedAt,
            $validFrom,
            $validTo,
            $amount,
            $currency,
            $subject,
            $description,
            $this->hashPayload([
                'externalId' => $externalId,
                'number' => $number,
                'counterpartyExternalId' => $counterpartyExternalId,
                'signedAt' => $signedAt->format('Y-m-d'),
                'validFrom' => $validFrom->format('Y-m-d'),
                'validTo' => $validTo?->format('Y-m-d'),
                'amount' => $amount,
                'currency' => $currency,
                'subject' => $subject,
                'description' => $description,
            ]),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public function mapProject(array $raw): MoyskladProjectDto
    {
        $externalId = $this->requireExternalId($raw);
        $name = $this->pickString($raw, ['name', 'fullName']);
        if ($name === null) {
            throw new MoyskladMappingException(sprintf('Проект МойСклад %s не содержит названия.', $externalId));
        }

        $code = $this->nullableString($raw, 'code');
        $statusCandidate = strtolower(trim($this->nullableString($raw, 'status') ?? ProjectStatus::ACTIVE->value));
        $status = in_array($statusCandidate, ProjectStatus::values(), true)
            ? $statusCandidate
            : ProjectStatus::ACTIVE->value;
        $startsAt = $this->dateValue($raw, ['startsAt', 'startDate', 'dateStart']);
        $endsAt = $this->dateValue($raw, ['endsAt', 'endDate', 'dateEnd']);
        $budgetAmount = $this->nullableMoney($raw, ['budgetAmount', 'amount', 'budget']);
        $currency = $this->currencyCode($raw);
        $customerExternalId = $this->referenceId($raw['customer'] ?? $raw['counterparty'] ?? $raw['agent'] ?? null);
        $description = $this->nullableString($raw, 'description');

        return new MoyskladProjectDto(
            $externalId,
            $name,
            $code,
            $status,
            $startsAt,
            $endsAt,
            $budgetAmount,
            $currency,
            $customerExternalId,
            $description,
            $this->hashPayload([
                'externalId' => $externalId,
                'name' => $name,
                'code' => $code,
                'status' => $status,
                'startsAt' => $startsAt?->format('Y-m-d'),
                'endsAt' => $endsAt?->format('Y-m-d'),
                'budgetAmount' => $budgetAmount,
                'currency' => $currency,
                'customerExternalId' => $customerExternalId,
                'description' => $description,
            ]),
        );
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function requireExternalId(array $raw): string
    {
        $value = $raw['id'] ?? null;
        if (is_int($value) || is_string($value)) {
            $id = trim((string) $value);
            if ($id !== '') {
                return $id;
            }
        }

        throw new MoyskladMappingException('Запись МойСклад не содержит обязательного id.');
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

        $value = trim($value);

        return $value === '' ? null : $value;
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
    private function composeName(array $raw): ?string
    {
        $direct = $this->pickString($raw, ['fullName', 'name', 'legalTitle']);
        if ($direct !== null) {
            return $direct;
        }

        $parts = [];
        foreach (['lastName', 'firstName', 'middleName'] as $field) {
            $part = $this->nullableString($raw, $field);
            if ($part !== null) {
                $parts[] = $part;
            }
        }

        return $parts === [] ? null : implode(' ', $parts);
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function currencyCode(array $raw): string
    {
        $currency = $raw['currency'] ?? null;
        if (is_array($currency)) {
            $currency = $currency['isoCode'] ?? null;
        }
        if (is_string($currency)) {
            $code = strtoupper(trim($currency));
            if (strlen($code) === 3) {
                return $code;
            }
        }

        return 'RUB';
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function unit(array $raw): string
    {
        $unit = $raw['unit'] ?? null;
        if (is_string($unit) && trim($unit) !== '') {
            return trim($unit);
        }
        $uom = $raw['uom'] ?? null;
        if (is_array($uom)) {
            $name = $uom['name'] ?? null;
            if (is_string($name) && trim($name) !== '') {
                return trim($name);
            }
        }

        return 'шт';
    }

    private function intInRange(mixed $value, int $min, int $max): ?int
    {
        if (is_int($value)) {
            $int = $value;
        } elseif (is_float($value) && floor($value) === $value) {
            $int = (int) $value;
        } elseif (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            $int = (int) trim($value);
        } else {
            return null;
        }

        return $int >= $min && $int <= $max ? $int : null;
    }

    private function boolValue(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            return $parsed ?? $default;
        }

        return $default;
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param list<string> $keys
     */
    private function nullableMoney(array $raw, array $keys): ?int
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $raw)) {
                continue;
            }
            $value = $raw[$key];
            if (is_array($value)) {
                $value = $value['value'] ?? null;
            }
            if ($value === null || $value === '') {
                continue;
            }
            if (!is_int($value) && !is_float($value) && !is_numeric($value)) {
                throw new MoyskladMappingException(sprintf('Поле %s имеет некорректную денежную сумму.', $key));
            }

            return MoyskladMoneyConverter::apiMoneyToKopecks($value);
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function salePrice(array $raw): int
    {
        $salePrices = $raw['salePrices'] ?? null;
        if (is_array($salePrices)) {
            $first = $salePrices[0] ?? $salePrices;
            if (is_array($first) && array_key_exists('value', $first) && (is_int($first['value']) || is_float($first['value']) || is_numeric($first['value']))) {
                return MoyskladMoneyConverter::apiMoneyToKopecks($first['value']);
            }
            if (is_int($first) || is_float($first) || is_numeric($first)) {
                return MoyskladMoneyConverter::apiMoneyToKopecks($first);
            }
        }

        return $this->nullableMoney($raw, ['salePrice', 'price']) ?? 0;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function salaryValue(array $raw): int
    {
        $value = $this->nullableMoney($raw, ['salary', 'baseSalary']);

        return $value !== null && $value > 0 ? $value : self::DEFAULT_EMPLOYEE_SALARY_KOPECKS;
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
                return new DateTimeImmutable($parsed->format('Y-m-d'), new DateTimeZone('UTC'));
            } catch (DateMalformedStringException) {
                return null;
            }
        }

        return null;
    }

    private function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) === 10) {
            return '+7' . $digits;
        }
        if (strlen($digits) === 11 && $digits[0] === '8') {
            return '+7' . substr($digits, 1);
        }
        if (strlen($digits) === 11 && $digits[0] === '7') {
            return '+' . $digits;
        }

        return null;
    }

    private function referenceId(mixed $reference): ?string
    {
        if (is_string($reference)) {
            $trimmed = trim($reference);

            return $trimmed === '' ? null : $trimmed;
        }
        if (!is_array($reference)) {
            return null;
        }
        $id = $reference['id'] ?? null;
        if (is_scalar($id)) {
            $idString = trim((string) $id);
            if ($idString !== '') {
                return $idString;
            }
        }
        $meta = $reference['meta'] ?? null;
        if (!is_array($meta)) {
            return null;
        }
        $href = $meta['href'] ?? null;
        if (!is_string($href)) {
            return null;
        }
        $parts = parse_url($href);
        $path = $parts['path'] ?? null;
        $path = is_string($path) ? $path : null;
        if ($path === null) {
            return null;
        }
        $segment = basename(rtrim($path, '/'));
        $segment = preg_replace('/[?#].*$/', '', $segment) ?? $segment;

        return $segment === '' ? null : $segment;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function hashPayload(array $payload): string
    {
        try {
            $encoded = json_encode($payload, self::JSON_FLAGS);
        } catch (JsonException $e) {
            throw new MoyskladMappingException('Не удалось вычислить хеш записи МойСклад: ' . $e->getMessage(), 0, $e);
        }

        return hash('sha256', $encoded);
    }
}
