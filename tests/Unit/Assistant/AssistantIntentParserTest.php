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

namespace Tests\Unit\Assistant;

use App\Module\Assistant\Application\Service\AssistantIntentParser;
use App\Module\Assistant\Domain\ValueObject\ParsedIntent;
use Codeception\Test\Unit;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Детерминированный разбор вопроса ассистента: намерение, период, предмет.
 * Чистый класс — без БД и сервисов.
 */
final class AssistantIntentParserTest extends Unit
{
    private AssistantIntentParser $parser;

    protected function _before(): void
    {
        $this->parser = new AssistantIntentParser();
    }

    public function testSpendWithMonthAndYear(): void
    {
        $intent = $this->parser->parse('Сколько потратили на аренду за январь 2026?');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('spend_by_category', $intent->name);
        self::assertSame('2026-01-01', $intent->from->format('Y-m-d'));
        self::assertSame('2026-01-31', $intent->to->format('Y-m-d'));
        self::assertSame('аренду', $intent->subject);
    }

    public function testSpendSubjectCutsOnPeriodWord(): void
    {
        // «в январе» без года — текущий год; предмет обрезается до «ремонт».
        $intent = $this->parser->parse('сколько потратили на ремонт в январе');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('spend_by_category', $intent->name);
        self::assertSame('ремонт', $intent->subject);
        self::assertSame('01', $intent->from->format('d'));
        self::assertSame('31', $intent->to->format('d'));
        self::assertSame('01-31', $intent->to->format('m-d'));
    }

    public function testSpendInCategoryWithYear(): void
    {
        $intent = $this->parser->parse('расходы в категории Реклама за 2026 год');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('spend_by_category', $intent->name);
        self::assertSame('2026-01-01', $intent->from->format('Y-m-d'));
        self::assertSame('2026-12-31', $intent->to->format('Y-m-d'));
        self::assertSame('реклама', $intent->subject);
    }

    public function testSpendWithExplicitDateRange(): void
    {
        $intent = $this->parser->parse('с 01.09.2026 по 30.09.2026 потратили на софт');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('spend_by_category', $intent->name);
        self::assertSame('2026-09-01', $intent->from->format('Y-m-d'));
        self::assertSame('2026-09-30', $intent->to->format('Y-m-d'));
        self::assertSame('софт', $intent->subject);
    }

    public function testSpendWithoutCategoryIsRecognized(): void
    {
        // Раньше отвечал «Не понял вопрос» — категория теперь опциональна.
        $intent = $this->parser->parse('сколько потратили за январь');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('spend_by_category', $intent->name);
        self::assertNull($intent->subject);
        self::assertSame('01', $intent->from->format('d'));
        self::assertSame('31', $intent->to->format('d'));
        self::assertSame('01-31', $intent->to->format('m-d'));
    }

    public function testSpendThisMonthQuickChip(): void
    {
        // Подсказка на дашборде: «Сколько потратили в этом месяце?».
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $intent = $this->parser->parse('Сколько потратили в этом месяце?');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('spend_by_category', $intent->name);
        self::assertNull($intent->subject);
        self::assertSame($today->format('Y-m-01'), $intent->from->format('Y-m-d'));
        self::assertSame($today->format('Y-m-d'), $intent->to->format('Y-m-d'));
    }

    public function testSpendLastMonth(): void
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $intent = $this->parser->parse('сколько потратили в прошлом месяце');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('spend_by_category', $intent->name);
        self::assertNull($intent->subject);
        self::assertSame($today->modify('first day of last month')->format('Y-m-d'), $intent->from->format('Y-m-d'));
        self::assertSame($today->modify('last day of last month')->format('Y-m-d'), $intent->to->format('Y-m-d'));
    }

    public function testSpendSinceStartOfYear(): void
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $intent = $this->parser->parse('сколько потратили с начала года');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame($today->format('Y') . '-01-01', $intent->from->format('Y-m-d'));
        self::assertSame($today->format('Y-m-d'), $intent->to->format('Y-m-d'));
    }

    public function testSpendThisYear(): void
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $intent = $this->parser->parse('расходы в этом году');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('spend_by_category', $intent->name);
        self::assertNull($intent->subject);
        self::assertSame($today->format('Y') . '-01-01', $intent->from->format('Y-m-d'));
        self::assertSame($today->format('Y-m-d'), $intent->to->format('Y-m-d'));
    }

    public function testSpendLastYear(): void
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $year = (int) $today->format('Y') - 1;
        $intent = $this->parser->parse('сколько потратили в прошлом году');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame($year . '-01-01', $intent->from->format('Y-m-d'));
        self::assertSame($year . '-12-31', $intent->to->format('Y-m-d'));
    }

    public function testSpendThisWeek(): void
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $intent = $this->parser->parse('на этой неделе потратили на аренду');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame($today->modify('-7 days')->format('Y-m-d'), $intent->from->format('Y-m-d'));
        self::assertSame($today->format('Y-m-d'), $intent->to->format('Y-m-d'));
        self::assertSame('аренду', $intent->subject);
    }

    public function testReceivablesQuestions(): void
    {
        foreach (['Кто нам должен?', 'сколько нам должны', 'дебиторская задолженность'] as $question) {
            $intent = $this->parser->parse($question);

            self::assertInstanceOf(ParsedIntent::class, $intent, $question);
            self::assertSame('receivables', $intent->name, $question);
        }
    }

    public function testForecastDefaultsToLastThirtyDays(): void
    {
        $intent = $this->parser->parse('прогноз на месяц');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('forecast', $intent->name);

        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        self::assertSame($today->format('Y-m-d'), $intent->to->format('Y-m-d'));
        self::assertSame($today->modify('-30 days')->format('Y-m-d'), $intent->from->format('Y-m-d'));
    }

    public function testTopCounterpartiesWithMonth(): void
    {
        $intent = $this->parser->parse('топ-5 контрагентов по обороту за март 2026');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('top_counterparties', $intent->name);
        self::assertSame('2026-03-01', $intent->from->format('Y-m-d'));
        self::assertSame('2026-03-31', $intent->to->format('Y-m-d'));
    }

    public function testAnomaliesWithRelativeDays(): void
    {
        $intent = $this->parser->parse('покажи аномалии за 7 дней');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('anomalies', $intent->name);

        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        self::assertSame($today->format('Y-m-d'), $intent->to->format('Y-m-d'));
        self::assertSame($today->modify('-7 days')->format('Y-m-d'), $intent->from->format('Y-m-d'));
    }

    public function testAnomaliesBurstKeyword(): void
    {
        $intent = $this->parser->parse('были всплески расходов?');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('anomalies', $intent->name);
    }

    public function testBalancesQuestions(): void
    {
        foreach (['остатки на кошельках', 'сколько денег осталось', 'покажи баланс'] as $question) {
            $intent = $this->parser->parse($question);

            self::assertInstanceOf(ParsedIntent::class, $intent, $question);
            self::assertSame('balances', $intent->name, $question);
        }
    }

    public function testUnknownQuestionReturnsNull(): void
    {
        self::assertNull($this->parser->parse('что такое инфляция'));
        self::assertNull($this->parser->parse(''));
        self::assertNull($this->parser->parse('   ?! '));
    }

    public function testBalancesDoesNotMatchBalanceSheet(): void
    {
        // «балансовый отчёт» — не вопрос об остатках кошельков.
        self::assertNull($this->parser->parse('балансовый отчёт за 2026 год'));
    }

    public function testParsingIsCaseAndPunctuationInsensitive(): void
    {
        $intent = $this->parser->parse('  ТОП КОНТРАГЕНТОВ ПО ОБОРОТУ ЗА 2026 ГОД?! ');

        self::assertInstanceOf(ParsedIntent::class, $intent);
        self::assertSame('top_counterparties', $intent->name);
        self::assertSame('2026-01-01', $intent->from->format('Y-m-d'));
        self::assertSame('2026-12-31', $intent->to->format('Y-m-d'));
    }
}
