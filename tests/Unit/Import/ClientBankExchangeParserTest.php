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

namespace App\Tests\Unit\Import;

use App\Module\Import\Domain\Exception\ImportUnsupportedFileException;
use App\Module\Import\Domain\ValueObject\ImportMapping;
use App\Module\Import\Infrastructure\Parser\ClientBankExchangeParser;
use Codeception\Test\Unit;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

use function array_filter;
use function count;
use function dirname;
use function file_exists;
use function file_get_contents;
use function implode;
use function mb_convert_encoding;
use function reset;
use function sort;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * Парсер 1С «Клиент-Банк»: направление по счетам, дата исполнения,
 * склейка Плательщик1/2/3, CP1251, дробная сумма.
 */
final class ClientBankExchangeParserTest extends Unit
{
    private ClientBankExchangeParser $parser;

    protected function _before(): void
    {
        $this->parser = new ClientBankExchangeParser();
    }

    public function testSupportsOnlyClientBankMarker(): void
    {
        self::assertTrue($this->parser->supports("1CClientBankExchange\nКонецФайла\n", 'kl.txt'));
        self::assertFalse($this->parser->supports("Дата;Сумма\n15.01.2026;100\n", 'kl.csv'));
    }

    public function testParsesUtf8Fixture(): void
    {
        $document = $this->parser->parse($this->fixtureUtf8(), 'kl.txt');

        self::assertSame(
            ['Дата', 'Тип', 'Сумма', 'Контрагент', 'ИНН контрагента', 'Назначение платежа', 'Номер'],
            $document->columns,
        );
        self::assertSame('UTF-8', $document->detectedEncoding);
        self::assertSame(3, $document->rowCount());

        // Получатель — наш счёт → доход; контрагент-плательщик, дата поступления.
        $income = $document->rows[0];
        self::assertSame('15.01.2026', $income->valueAt(0));
        self::assertSame('доход', $income->valueAt(1));
        self::assertSame('15000.00', $income->valueAt(2));
        self::assertSame('ООО "ЭКО-ПАРК" Служба поддержки', $income->valueAt(3));
        self::assertSame('2301111766', $income->valueAt(4));
        self::assertSame('142072', $income->valueAt(6));

        // Плательщик — наш счёт → расход; контрагент-получатель, дата списания.
        $expense = $document->rows[1];
        self::assertSame('16.01.2026', $expense->valueAt(0));
        self::assertSame('расход', $expense->valueAt(1));
        self::assertSame('10381.24', $expense->valueAt(2));
        self::assertSame('ИП Иванов Иван Иванович', $expense->valueAt(3));

        // Дробная сумма-целое и склейка трёх частей имени получателя.
        $third = $document->rows[2];
        self::assertSame('17.01.2026', $third->valueAt(0));
        self::assertSame('150.00', $third->valueAt(2));
        self::assertSame('АО Длинное Название Организации Ещё Часть', $third->valueAt(3));
    }

    public function testFallsBackToDocumentDateWhenExecutionDatesMissing(): void
    {
        $document = $this->parser->parse($this->fixtureWithoutExecutionDates(), 'kl.txt');

        self::assertSame(1, $document->rowCount());
        self::assertSame('14.12.2025', $document->rows[0]->valueAt(0));
        self::assertSame('доход', $document->rows[0]->valueAt(1));
    }

    public function testSkipsDocumentsWithoutDirection(): void
    {
        // Оба счета чужие, дат исполнения нет — операция не определяется.
        $document = $this->parser->parse($this->fixtureWithoutDirection(), 'kl.txt');

        self::assertSame(1, $document->rowCount());
        self::assertSame('доход', $document->rows[0]->valueAt(1));
    }

    public function testParsesCp1251Encoding(): void
    {
        $utf8 = $this->fixtureUtf8();
        $cp1251 = (string) mb_convert_encoding($utf8, 'Windows-1251', 'UTF-8');

        $document = $this->parser->parse($cp1251, 'kl.txt');

        self::assertSame('Windows-1251', $document->detectedEncoding);
        self::assertSame(3, $document->rowCount());
        self::assertSame('ООО "ЭКО-ПАРК" Служба поддержки', $document->rows[0]->valueAt(3));
    }

    public function testRejectsFileWithoutDocuments(): void
    {
        $this->expectException(ImportUnsupportedFileException::class);

        $this->parser->parse("1CClientBankExchange\nКонецФайла\n", 'kl.txt');
    }

    public function testDoesNotClaimGenericXlsx(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-generic-');
        self::assertNotFalse($path);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->setCellValue('A1', 'Дата');
        (new Xlsx($spreadsheet))->save($path);
        $contents = (string) file_get_contents($path);
        unlink($path);
        $spreadsheet->disconnectWorksheets();

        self::assertFalse($this->parser->supports($contents, 'data.xlsx'));
    }

    public function testParsesRealDemoFileWhenPresent(): void
    {
        $path = $this->realClientBankExchangePath();

        if ($path === null) {
            self::markTestSkipped('files_demo/kl_to_1c.txt not found.');
        }

        $document = $this->parser->parse((string) file_get_contents($path), 'kl_to_1c.txt');

        self::assertSame(ClientBankExchangeParser::COLUMNS, $document->columns);
        self::assertSame('Windows-1251', $document->detectedEncoding);
        self::assertSame(155, $document->rowCount());
        self::assertSame('15.01.2026', $document->rows[0]->valueAt(0));
        self::assertSame('доход', $document->rows[0]->valueAt(1));
        self::assertSame('15000.00', $document->rows[0]->valueAt(2));

        // Реальный файл подтверждает автоматический маппинг в стандартные колонки.
        $mapping = ImportMapping::suggest($document->columns);

        self::assertSame(0, $mapping['date']);
        self::assertSame(1, $mapping['type']);
        self::assertSame(2, $mapping['amount']);
        self::assertSame(3, $mapping['counterpartyName']);
        self::assertSame(4, $mapping['counterpartyInn']);
        self::assertSame(5, $mapping['description']);
        self::assertSame(6, $mapping['documentNumber']);
    }

    public function testRealDemoFileKeepsDistinctDocumentNumbersForIdenticalPayments(): void
    {
        $path = $this->realClientBankExchangePath();

        if ($path === null) {
            self::markTestSkipped('files_demo/kl_to_1c.txt not found.');
        }

        $document = $this->parser->parse((string) file_get_contents($path), 'kl_to_1c.txt');

        // Группируем строки по реквизитам, из которых строится отпечаток
        // (кроме номера). В реальном файле ровно одна пара документов
        // совпадает по дате/типу/сумме/контрагенту/назначению и различается
        // только номером поручения (п/п №54 и №15, пополнение 300 ₽).
        $groups = [];
        foreach ($document->rows as $row) {
            $key = implode('|', [
                (string) $row->valueAt(0),
                (string) $row->valueAt(1),
                (string) $row->valueAt(2),
                (string) $row->valueAt(3),
                (string) $row->valueAt(4),
                (string) $row->valueAt(5),
            ]);
            $groups[$key][] = $row->valueAt(6);
        }

        $collisions = array_filter($groups, static fn(array $numbers): bool => count($numbers) > 1);

        self::assertCount(1, $collisions);

        $numbers = (array) reset($collisions);
        sort($numbers);

        self::assertSame(['15', '54'], $numbers);
    }

    private function realClientBankExchangePath(): ?string
    {
        $candidates = [
            dirname(__DIR__, 3) . '/files_demo/kl_to_1c.txt',
            dirname(__DIR__, 3) . '/kl_to_1c.txt',
        ];

        foreach ($candidates as $candidate) {
            if (file_exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function fixtureUtf8(): string
    {
        return <<<'TXT'
1CClientBankExchange
ВерсияФормата=1.01
Кодировка=Windows-1251
ДатаСоздания=2026-01-20
ВремяСоздания=10:00:00
РасчСчет=40702810570010391067
НачалоПериода=2026-01-15
КонецПериода=2026-01-17
СекцияДокумент=Платежное поручение
Номер=142072
Дата=2026-01-14
Сумма=15000.00
Плательщик1=ООО "ЭКО-ПАРК"
Плательщик2=Служба поддержки
ПлательщикИНН=2301111766
ПлательщикСчет=40702810100000012345
Получатель1=ООО ФИНИК
ПолучательИНН=7727406020
ПолучательСчет=40702810570010391067
НазначениеПлатежа=Оплата за абонентское обслуживание
ДатаПоступило=15.01.2026
КонецДокумента
СекцияДокумент=Платежное поручение
Номер=142073
Дата=2026-01-15
Сумма=10381.24
Плательщик1=ООО ФИНИК
ПлательщикИНН=7727406020
ПлательщикСчет=40702810570010391067
Получатель1=ИП Иванов Иван Иванович
ПолучательИНН=123456789012
ПолучательСчет=40702810100000099999
НазначениеПлатежа=Аренда офиса
ДатаСписано=16.01.2026
КонецДокумента
СекцияДокумент=Платежное поручение
Номер=142074
Дата=2026-01-16
Сумма=150.00
Плательщик1=ООО ФИНИК
ПлательщикСчет=40702810570010391067
Получатель1=АО Длинное Название
Получатель2=Организации Ещё
Получатель3=Часть
ПолучательСчет=40702810100000088888
НазначениеПлатежа=Канцелярия
ДатаСписано=17.01.2026
КонецДокумента
КонецФайла

TXT;
    }

    private function fixtureWithoutExecutionDates(): string
    {
        return <<<'TXT'
1CClientBankExchange
РасчСчет=40702810570010391067
СекцияДокумент=Платежное поручение
Номер=142072
Дата=14.12.2025
Сумма=1000
Плательщик1=ООО Контрагент
ПлательщикИНН=7701234567
ПлательщикСчет=40702810100000011111
Получатель1=ООО ФИНИК
ПолучательСчет=40702810570010391067
НазначениеПлатежа=Оплата по договору
КонецДокумента
КонецФайла

TXT;
    }

    private function fixtureWithoutDirection(): string
    {
        return <<<'TXT'
1CClientBankExchange
РасчСчет=40702810570010391067
СекцияДокумент=Платежное поручение
Номер=142072
Дата=14.12.2025
Сумма=1000
Плательщик1=ООО Первый
ПлательщикСчет=40702810100000011111
Получатель1=ООО Второй
ПолучательСчет=40702810100000022222
НазначениеПлатежа=Между двумя чужими
ДатаПоступило=15.12.2025
КонецДокумента
КонецФайла

TXT;
    }
}
