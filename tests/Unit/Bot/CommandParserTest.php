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

namespace Tests\Unit\Bot;

use App\Module\Bot\Application\Service\CommandParser;
use App\Module\Bot\Domain\ValueObject\ParsedCommand;
use Codeception\Test\Unit;

/**
 * Разбор сообщений бота: команды, суммы в разной записи, явные параметры.
 */
final class CommandParserTest extends Unit
{
    public function testParsesPlainAmountAsExpense(): void
    {
        $parsed = CommandParser::parse('5000 такси');

        self::assertTrue($parsed->isTransaction());
        self::assertSame(500_000, $parsed->amount);
        self::assertSame('expense', $parsed->transactionType);
        self::assertSame('такси', $parsed->description);
    }

    public function testMinusSignMeansExpenseAndPlusMeansIncome(): void
    {
        self::assertSame('expense', CommandParser::parse('-5000 такси')->transactionType);
        self::assertSame('income', CommandParser::parse('+5000 клиент')->transactionType);
    }

    public function testDefaultDirectionIsUsedWithoutSign(): void
    {
        $parsed = CommandParser::parse('5000 поступление', 'income');

        self::assertSame('income', $parsed->transactionType);
    }

    public function testParsesRussianDecimalComma(): void
    {
        $parsed = CommandParser::parse('5000,50 такси');

        self::assertSame(500_050, $parsed->amount);
        self::assertSame('такси', $parsed->description);
    }

    public function testParsesThousandsSeparatedBySpace(): void
    {
        $parsed = CommandParser::parse('5 000,50 такси');

        self::assertSame(500_050, $parsed->amount);
        self::assertSame('такси', $parsed->description);
    }

    public function testParsesThousandsWithNarrowSpace(): void
    {
        $parsed = CommandParser::parse("5\u{00A0}000 такси");

        self::assertSame(500_000, $parsed->amount);
        self::assertSame('такси', $parsed->description);
    }

    public function testParsesThousandsSuffix(): void
    {
        $parsed = CommandParser::parse('5к такси');

        self::assertSame(500_000, $parsed->amount);
        self::assertSame('такси', $parsed->description);
    }

    public function testParsesThousandsSuffixWithKopecks(): void
    {
        $parsed = CommandParser::parse('5к500 такси');

        self::assertSame(550_000, $parsed->amount);
        self::assertSame('такси', $parsed->description);
    }

    public function testParsesFractionalThousandsSuffix(): void
    {
        $parsed = CommandParser::parse('1,5к такси');

        self::assertSame(150_000, $parsed->amount);
    }

    public function testCyrillicKInsideWordIsNotThousandsSuffix(): void
    {
        // «Кофе» начинается с «к», но суффикс тысячи это не: сумма не
        // умножается на 1000, а из описания не пропадает первая буква.
        $parsed = CommandParser::parse('-777 кофе');

        self::assertSame(77_700, $parsed->amount);
        self::assertSame('кофе', $parsed->description);
    }

    public function testThousandsSuffixStillWorksWhenNotPartOfWord(): void
    {
        self::assertSame(500_000, CommandParser::parse('5 к такси')->amount);
        self::assertSame(500_000, CommandParser::parse('5K такси')->amount);
        self::assertSame(550_000, CommandParser::parse('5к500 такси')->amount);
    }

    public function testLatinKInsideWordIsNotThousandsSuffix(): void
    {
        // Пробег: 25000km — латинская «k» внутри слова, не суффикс тысячи.
        $parsed = CommandParser::parse('25000km пробег');

        self::assertSame(2_500_000, $parsed->amount);
        self::assertSame('km пробег', $parsed->description);
    }

    public function testParsesAmountInTheMiddleOfText(): void
    {
        $parsed = CommandParser::parse('Такси 5000');

        self::assertSame(500_000, $parsed->amount);
        self::assertSame('Такси', $parsed->description);
    }

    public function testExtractsExplicitOptions(): void
    {
        $parsed = CommandParser::parse('5000 такси /категория Транспорт /кошелёк Сбер');

        self::assertSame(500_000, $parsed->amount);
        self::assertSame('такси', $parsed->description);
        self::assertSame('Транспорт', $parsed->categoryName);
        self::assertSame('Сбер', $parsed->walletName);
    }

    public function testExtractsProjectOption(): void
    {
        $parsed = CommandParser::parse('120000 аренда /проект Ремонт офиса');

        self::assertSame(12_000_000, $parsed->amount);
        self::assertSame('Ремонт офиса', $parsed->projectName);
        self::assertSame('аренда', $parsed->description);
    }

    public function testParsesIsoDateOption(): void
    {
        $parsed = CommandParser::parse('5000 такси /дата 2026-10-01');

        self::assertSame('2026-10-01', $parsed->date);
        self::assertSame(500_000, $parsed->amount);
    }

    public function testParsesRussianDotDateOption(): void
    {
        $parsed = CommandParser::parse('5000 такси /дата 01.10.2026');

        self::assertSame('2026-10-01', $parsed->date);
    }

    public function testInvalidDateOptionIsDropped(): void
    {
        $parsed = CommandParser::parse('5000 такси /дата 2026-13-45');

        self::assertNull($parsed->date);
        self::assertSame(500_000, $parsed->amount);
    }

    public function testParsesCommands(): void
    {
        self::assertSame('start', CommandParser::parse('/start')->command);
        self::assertSame('help', CommandParser::parse('/help')->command);
        self::assertSame('unlink', CommandParser::parse('/unlink')->command);
        self::assertSame('balance', CommandParser::parse('/balance')->command);
        self::assertSame('whoami', CommandParser::parse('/whoami')->command);
    }

    public function testStripsBotMentionFromCommand(): void
    {
        self::assertSame('balance', CommandParser::parse('/balance@finik_bot')->command);
    }

    public function testParsesCommandArguments(): void
    {
        $link = CommandParser::parse('/link 123456');

        self::assertSame('link', $link->command);
        self::assertSame(['123456'], $link->arguments);

        $balance = CommandParser::parse('/balance Сбер');

        self::assertSame('balance', $balance->command);
        self::assertSame(['Сбер'], $balance->arguments);
    }

    public function testParsesLastCommandWithCount(): void
    {
        $parsed = CommandParser::parse('/last 5');

        self::assertSame('last', $parsed->command);
        self::assertSame(['5'], $parsed->arguments);
    }

    public function testUnknownCommandWithAmountIsTransaction(): void
    {
        $parsed = CommandParser::parse('/5000 такси');

        self::assertTrue($parsed->isTransaction());
        self::assertSame(500_000, $parsed->amount);
    }

    public function testGarbageFallsBackToHelp(): void
    {
        $parsed = CommandParser::parse('просто текст без суммы');

        self::assertSame('help', $parsed->command);
        self::assertTrue($parsed->isCommand());
    }

    public function testEmptyTextFallsBackToHelp(): void
    {
        self::assertSame('help', CommandParser::parse('   ')->command);
    }

    public function testPercentageInDescriptionIsNotTreatedAsOption(): void
    {
        $parsed = CommandParser::parse('5000 скидка 10%');

        self::assertSame(500_000, $parsed->amount);
        self::assertNull($parsed->categoryName);
        self::assertSame('скидка 10%', $parsed->description);
    }

    public function testTransactionWithoutDescriptionKeepsNull(): void
    {
        $parsed = CommandParser::parse('5000');

        self::assertSame(500_000, $parsed->amount);
        self::assertNull($parsed->description);
    }

    public function testAllParametersTogether(): void
    {
        $parsed = CommandParser::parse(
            '-1500,75 такси до аэропорта /категория Транспорт /кошелёк Основной /проект Командировки /дата 2026-10-01',
        );

        self::assertSame(150_075, $parsed->amount);
        self::assertSame('expense', $parsed->transactionType);
        self::assertSame('такси до аэропорта', $parsed->description);
        self::assertSame('Транспорт', $parsed->categoryName);
        self::assertSame('Основной', $parsed->walletName);
        self::assertSame('Командировки', $parsed->projectName);
        self::assertSame('2026-10-01', $parsed->date);
    }

    public function testKindConstantsAreStable(): void
    {
        self::assertSame(ParsedCommand::KIND_TRANSACTION, CommandParser::parse('100')->kind);
        self::assertSame(ParsedCommand::KIND_COMMAND, CommandParser::parse('/start')->kind);
    }
}