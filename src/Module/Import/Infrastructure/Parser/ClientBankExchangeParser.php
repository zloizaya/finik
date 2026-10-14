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

namespace App\Module\Import\Infrastructure\Parser;

use App\Module\Import\Domain\Exception\ImportUnsupportedFileException;
use App\Module\Import\Domain\Service\ImportParserInterface;
use App\Module\Import\Domain\ValueObject\ParsedDocument;
use App\Module\Import\Domain\ValueObject\ParsedRow;

use function array_search;
use function implode;
use function ltrim;
use function mb_check_encoding;
use function mb_convert_encoding;
use function preg_split;
use function strpos;
use function str_starts_with;
use function substr;
use function trim;

/**
 * Парсер выписки в формате 1С «Клиент-Банк» (`1CClientBankExchange`, CP1251).
 *
 * Файл — череда секций `СекцияДокумент=… … КонецДокумента` между служебными
 * блоками (`СекцияРасчСчет`); направление операции определяется по расчётным
 * счетам: если `ПолучательСчет` — наш (и `ПлательщикСчет` — чужой), деньги
 * пришли, и наоборот. Дата берётся из `ДатаПоступило`/`ДатаСписано` (дата
 * исполнения), а не из `Дата=` документа — платёжка может быть датирована
 * раньше периода выписки.
 *
 * Результат нормализуется в стандартные колонки мастера импорта
 * (`Дата`, `Тип`, `Сумма`, …), поэтому `ImportMapping::suggest()` подхватывает
 * их без изменений UI. Клиент определяется по ИНН/имени противоположной
 * стороны платежа.
 */
final class ClientBankExchangeParser implements ImportParserInterface
{
    /** ASCII-маркер в первой строке (в CP1251 он не искажается). */
    public const HEADER_MARKER = '1CClientBankExchange';

    private const ENCODING_UTF8 = 'UTF-8';
    private const ENCODING_WINDOWS_1251 = 'Windows-1251';

    /** Стандартные колонки нормализованного документа. */
    public const COLUMNS = ['Дата', 'Тип', 'Сумма', 'Контрагент', 'ИНН контрагента', 'Назначение платежа', 'Номер'];

    public function supports(string $contents, string $fileName): bool
    {
        return str_starts_with(ltrim($contents), self::HEADER_MARKER);
    }

    public function parse(string $contents, string $fileName): ParsedDocument
    {
        $encoding = self::ENCODING_UTF8;

        if (!mb_check_encoding($contents, self::ENCODING_UTF8)) {
            if (!mb_check_encoding($contents, self::ENCODING_WINDOWS_1251)) {
                throw ImportUnsupportedFileException::forReason(
                    'Unsupported 1C ClientBankExchange file: cannot detect text encoding.',
                );
            }

            $converted = mb_convert_encoding($contents, self::ENCODING_UTF8, self::ENCODING_WINDOWS_1251);

            if ($converted === false) {
                throw ImportUnsupportedFileException::forReason(
                    'Unsupported 1C ClientBankExchange file: cannot convert Windows-1251 to UTF-8.',
                );
            }

            $contents = $converted;
            $encoding = self::ENCODING_WINDOWS_1251;
        }

        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        [$accounts, $documents] = $this->readSections($contents);

        $rows = [];

        foreach ($documents as $document) {
            $row = $this->normalize($document['fields'], $document['line'], $accounts);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        if ($rows === []) {
            throw ImportUnsupportedFileException::forReason('1C ClientBankExchange file has no payment documents.');
        }

        return new ParsedDocument(self::COLUMNS, $rows, $encoding, null);
    }

    /**
     * Разбор по секциям: расчётные счета из шапки/секций + блоки `СекцияДокумент`.
     *
     * @return array{list<string>, list<array{line: int, fields: array<string, string>}>}
     */
    private function readSections(string $contents): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $contents) ?: [];

        /** @var list<string> $accounts */
        $accounts = [];
        /** @var list<array{line: int, fields: array<string, string>}> $documents */
        $documents = [];

        $currentLine = 0;
        $currentFields = [];
        $inDocument = false;

        foreach ($lines as $index => $rawLine) {
            $line = trim($rawLine);

            if ($line === '') {
                continue;
            }

            if (str_starts_with($line, 'СекцияДокумент')) {
                $currentLine = $index + 1;
                $currentFields = [];
                $inDocument = true;
                continue;
            }

            if ($line === 'КонецДокумента') {
                if ($inDocument) {
                    $documents[] = ['line' => $currentLine, 'fields' => $currentFields];
                }

                $inDocument = false;
                $currentFields = [];
                continue;
            }

            $equals = strpos($line, '=');

            if ($equals === false) {
                continue;
            }

            $key = substr($line, 0, $equals);
            $value = trim(substr($line, $equals + 1));

            if ($inDocument) {
                $currentFields[$key] = $value;
            } elseif ($key === 'РасчСчет' && $value !== '') {
                $accounts[] = $value;
            }
        }

        return [$accounts, $documents];
    }

    /**
     * Нормализует блок документа в одну строку стандартных колонок.
     *
     * @param array<string, string> $fields
     * @param list<string> $accounts Наши расчётные счета
     */
    private function normalize(array $fields, int $lineNumber, array $accounts): ?ParsedRow
    {
        $amount = trim($fields['Сумма'] ?? '');

        if ($amount === '') {
            return null;
        }

        $payerAccount = trim($fields['ПлательщикСчет'] ?? '');
        $payeeAccount = trim($fields['ПолучательСчет'] ?? '');

        $payerIsUs = $payerAccount !== '' && array_search($payerAccount, $accounts, true) !== false;
        $payeeIsUs = $payeeAccount !== '' && array_search($payeeAccount, $accounts, true) !== false;

        $received = trim($fields['ДатаПоступило'] ?? '');
        $writtenOff = trim($fields['ДатаСписано'] ?? '');

        if ($payeeIsUs && !$payerIsUs) {
            // Деньги пришли нам: контрагент — плательщик.
            $type = 'доход';
            $date = $received !== '' ? $received : trim($fields['Дата'] ?? '');
            $counterparty = $this->joinName($fields, 'Плательщик');
            $inn = trim($fields['ПлательщикИНН'] ?? '');
        } elseif ($payerIsUs && !$payeeIsUs) {
            // Деньги ушли от нас: контрагент — получатель.
            $type = 'расход';
            $date = $writtenOff !== '' ? $writtenOff : trim($fields['Дата'] ?? '');
            $counterparty = $this->joinName($fields, 'Получатель');
            $inn = trim($fields['ПолучательИНН'] ?? '');
        } elseif ($received !== '') {
            // Оба счета наши или оба чужие — полагаемся на дату исполнения.
            $type = 'доход';
            $date = $received;
            $counterparty = $this->joinName($fields, 'Плательщик');
            $inn = trim($fields['ПлательщикИНН'] ?? '');
        } elseif ($writtenOff !== '') {
            $type = 'расход';
            $date = $writtenOff;
            $counterparty = $this->joinName($fields, 'Получатель');
            $inn = trim($fields['ПолучательИНН'] ?? '');
        } else {
            // Направление не определено — строка не является операцией.
            return null;
        }

        if ($date === '') {
            return null;
        }

        return new ParsedRow($lineNumber, [
            $date,
            $type,
            $amount,
            $counterparty,
            $inn,
            trim($fields['НазначениеПлатежа'] ?? ''),
            trim($fields['Номер'] ?? ''),
        ]);
    }

    /**
     * Длинные реквизиты в 1С разрезаются на `Плательщик1/2/3` — склеиваем.
     *
     * @param array<string, string> $fields
     */
    private function joinName(array $fields, string $prefix): string
    {
        $parts = [];

        foreach ([1, 2, 3] as $number) {
            $value = trim($fields[$prefix . $number] ?? '');

            if ($value !== '') {
                $parts[] = $value;
            }
        }

        return implode(' ', $parts);
    }
}
