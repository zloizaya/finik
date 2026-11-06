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

namespace App\Module\Import\Domain\ValueObject;

use App\Module\Import\Domain\Exception\ImportRowException;
use DateTimeImmutable;

use function hash;
use function implode;
use function mb_strtolower;
use function preg_match;
use function preg_replace;
use function sprintf;
use function str_pad;
use function str_replace;
use function str_starts_with;
use function strtoupper;
use function trim;

/**
 * Нормализованная строка файла: прошла разбор даты/типа/суммы.
 * `amount` — положительные копейки; знак из файла игнорируется
 * (направление задаёт колонка `type`).
 *
 * Разбор чистый (без репозиториев) — юнит-тестируется напрямую.
 */
final readonly class ImportRow
{
    /** Форматы дат, которые принимаем (приоритет — русские/ISO). */
    public const DATE_FORMATS = [
        'Y-m-d',
        'd.m.Y',
        'd/m/Y',
        'd-m-Y',
        'Y-m-d H:i:s',
        'd.m.Y H:i:s',
    ];

    /** @var list<string> */
    private const INCOME_WORDS = ['income', 'доход', 'доходы', 'приход', 'поступление', 'входящ'];

    /** @var list<string> */
    private const EXPENSE_WORDS = ['expense', 'расход', 'расходы', 'списание', 'исходящ', 'выплат'];

    public function __construct(
        public int $rowNumber,
        public DateTimeImmutable $date,
        public string $type,
        public int $amount,
        public ?string $currency,
        public ?string $counterpartyName,
        public ?string $counterpartyInn,
        public ?string $category,
        public ?string $project,
        public ?string $description,
        public ?string $documentNumber,
        public ?string $counterpartyOgrn = null,
    ) {}

    /**
     * Превращает сырую строку в нормализованную.
     *
     * @throws ImportRowException любая ошибка разбора (номер строки — у исключения)
     */
    public static function fromParsed(ParsedRow $row, ImportMapping $mapping): self
    {
        $date = self::parseDate(self::cell($row, $mapping, 'date') ?? '')
            ?? throw ImportRowException::forRow(
                $row->rowNumber,
                sprintf('cannot parse date "%s".', self::cell($row, $mapping, 'date') ?? ''),
            );

        $typeRaw = self::cell($row, $mapping, 'type');
        $type = self::parseType($typeRaw ?? '')
            ?? throw ImportRowException::forRow(
                $row->rowNumber,
                sprintf('unknown type "%s" (expected income|expense).', $typeRaw ?? ''),
            );

        $amountRaw = self::cell($row, $mapping, 'amount');
        $amount = self::parseAmount($amountRaw ?? '')
            ?? throw ImportRowException::forRow(
                $row->rowNumber,
                sprintf('cannot parse amount "%s".', $amountRaw ?? ''),
            );

        $currency = self::optionalCell($row, $mapping, 'currency');
        if ($currency !== null) {
            $currency = strtoupper($currency);

            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                throw ImportRowException::forRow(
                    $row->rowNumber,
                    sprintf('invalid currency "%s" (expected 3-letter code).', $currency),
                );
            }
        }

        $inn = self::optionalCell($row, $mapping, 'counterpartyInn');
        if ($inn !== null) {
            // ИНН в файлах нередко с пробелами («7701 234 567») — схлопываем.
            $inn = preg_replace('/\s+/', '', $inn) ?? $inn;
            if ($inn === '') {
                $inn = null;
            }
        }

        return new self(
            rowNumber: $row->rowNumber,
            date: $date,
            type: $type,
            amount: $amount,
            currency: $currency,
            counterpartyName: self::optionalCell($row, $mapping, 'counterpartyName'),
            counterpartyInn: $inn,
            counterpartyOgrn: self::optionalDigits($row, $mapping, 'counterpartyOgrn'),
            category: self::optionalCell($row, $mapping, 'category'),
            project: self::optionalCell($row, $mapping, 'project'),
            description: self::optionalCell($row, $mapping, 'description'),
            documentNumber: self::optionalCell($row, $mapping, 'documentNumber'),
        );
    }

    /**
     * Стабильный отпечаток строки для защиты от повторного импорта.
     *
     * Учитываются только «внутренние» реквизиты операции (кошелёк, дата,
     * тип, сумма, номер платёжного документа, контрагент, назначение) — но не
     * категория/проект, которые зависят от маппинга и настроек импорта.
     * Номер документа не даёт схлопнуть два разных платёжных поручения с
     * одинаковыми остальными реквизитами (например, п/п №54 и №15 на одну и ту
     * же сумму). Нормализация (пробелы + регистр) делает отпечаток устойчивым
     * к переэкспорту того же файла.
     */
    public function fingerprint(int $walletId): string
    {
        $parts = [
            (string) $walletId,
            $this->date->format('Y-m-d H:i:s'),
            $this->type,
            (string) $this->amount,
            self::normalizeFingerprintPart($this->documentNumber),
            self::normalizeFingerprintPart($this->counterpartyInn),
            self::normalizeFingerprintPart($this->counterpartyOgrn),
            self::normalizeFingerprintPart($this->counterpartyName),
            self::normalizeFingerprintPart($this->description),
        ];

        return hash('sha256', implode('|', $parts));
    }

    private static function optionalDigits(ParsedRow $row, ImportMapping $mapping, string $field): ?string
    {
        $value = self::optionalCell($row, $mapping, $field);
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\s+/', '', $value) ?? $value;

        return $digits === '' ? null : $digits;
    }

    private static function normalizeFingerprintPart(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value));
    }

    private static function cell(ParsedRow $row, ImportMapping $mapping, string $field): ?string
    {
        $index = $mapping->indexFor($field);

        return $index === null ? null : $row->valueAt($index);
    }

    /** Как `cell()`, но пустая/пробельная ячейка нормализуется в null. */
    private static function optionalCell(ParsedRow $row, ImportMapping $mapping, string $field): ?string
    {
        $value = self::cell($row, $mapping, $field);

        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    public static function parseDate(string $raw): ?DateTimeImmutable
    {
        $value = trim($raw);

        if ($value === '') {
            return null;
        }

        foreach (self::DATE_FORMATS as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!' . $format, $value);

            if ($parsed === false) {
                continue;
            }

            $errors = DateTimeImmutable::getLastErrors();
            if (($errors === false) || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
                return $parsed;
            }
        }

        return null;
    }

    public static function parseType(string $raw): ?string
    {
        $value = mb_strtolower(trim($raw));

        if ($value === '') {
            return null;
        }

        foreach (self::INCOME_WORDS as $word) {
            if (str_starts_with($value, $word) || str_contains($value, ' ' . $word)) {
                return 'income';
            }
        }

        foreach (self::EXPENSE_WORDS as $word) {
            if (str_starts_with($value, $word) || str_contains($value, ' ' . $word)) {
                return 'expense';
            }
        }

        return null;
    }

    /**
     * «1 234,56» / «1234.56» / «-500» / «₽1234» → положительные копейки.
     * Знак отбрасывается: направление задаётся колонкой `type`.
     * Без float — только целая арифметика.
     */
    public static function parseAmount(string $raw): ?int
    {
        $value = trim($raw);
        $value = str_replace(["\u{00A0}", ' '], '', $value);
        $value = preg_replace('/[^\d.,\-]/', '', $value) ?? '';

        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '-')) {
            $value = substr($value, 1);
        }

        $value = str_replace(',', '.', $value);

        if (!preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $matches)) {
            return null;
        }

        $kopecks = ((int) $matches[1]) * 100;

        if (isset($matches[2])) {
            $kopecks += (int) str_pad($matches[2], 2, '0');
        }

        return $kopecks > 0 ? $kopecks : null;
    }
}
