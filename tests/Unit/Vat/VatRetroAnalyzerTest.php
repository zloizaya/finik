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

namespace App\Tests\Unit\Vat;

use App\Module\Transaction\Domain\ValueObject\VatRetroCandidateRow;
use App\Module\Vat\Application\Service\VatRetroAnalyzer;
use App\Module\Vat\Domain\ValueObject\VatRetroRules;
use Codeception\Test\Unit;

/**
 * Чистый ретро-разбор НДС: приоритет источников, встроенные паттерны
 * описания, кратность суммы. Вся логика на VO, без БД.
 */
final class VatRetroAnalyzerTest extends Unit
{
    private VatRetroAnalyzer $analyzer;

    protected function _setUp(): void
    {
        $this->analyzer = new VatRetroAnalyzer();
    }

    public function testCounterpartyRuleByIdWins(): void
    {
        $rules = VatRetroRules::fromArray([
            'priority' => ['counterparty', 'category', 'description', 'amount'],
            'counterpartyRules' => [['counterpartyId' => 7, 'rate' => 0, 'included' => true]],
        ]);

        $match = $this->analyzer->match($this->candidate(counterpartyId: 7, counterpartyName: 'ООО Ромашка'), $rules);

        self::assertNotNull($match);
        self::assertSame(VatRetroRules::SOURCE_COUNTERPARTY, $match->source);
        self::assertSame(0, $match->rate);
        self::assertSame(VatRetroAnalyzer::CONFIDENCE_COUNTERPARTY, $match->confidence);
        self::assertStringContainsString('ООО Ромашка', $match->reason);
    }

    public function testCounterpartyRuleByInn(): void
    {
        $rules = VatRetroRules::fromArray([
            'counterpartyRules' => [['inn' => '7707083893', 'rate' => 20]],
        ]);

        $match = $this->analyzer->match($this->candidate(counterpartyId: 3, counterpartyInn: '7707083893'), $rules);

        self::assertNotNull($match);
        self::assertSame(20, $match->rate);
        self::assertStringContainsString('ИНН 7707083893', $match->reason);
    }

    public function testCategoryRuleMatchesConfiguredRate(): void
    {
        $rules = VatRetroRules::fromArray([
            'categoryRules' => [['categoryId' => 5, 'rate' => 10]],
        ]);

        $match = $this->analyzer->match($this->candidate(categoryId: 5, categoryName: 'Аренда'), $rules);

        self::assertNotNull($match);
        self::assertSame(VatRetroRules::SOURCE_CATEGORY, $match->source);
        self::assertSame(10, $match->rate);
        self::assertStringContainsString('Аренда', $match->reason);
    }

    public function testDescriptionExplicitRatePattern(): void
    {
        $rules = VatRetroRules::fromArray([]);

        $match = $this->analyzer->match($this->candidate(description: 'Оплата услуг, НДС 20%'), $rules);

        self::assertNotNull($match);
        self::assertSame(VatRetroRules::SOURCE_DESCRIPTION, $match->source);
        self::assertSame(20, $match->rate);
        self::assertTrue($match->included);
        self::assertStringContainsString('НДС 20%', $match->reason);
    }

    public function testDescriptionNoVatPatternGivesZeroRate(): void
    {
        $rules = VatRetroRules::fromArray([]);

        $match = $this->analyzer->match($this->candidate(description: 'Консультация, без НДС'), $rules);

        self::assertNotNull($match);
        self::assertSame(0, $match->rate);
        self::assertStringContainsString('без НДС', $match->reason);
    }

    public function testConfiguredDescriptionRuleBeatsBuiltin(): void
    {
        // В конфиге явное правило на «НДС 20%» → другая ставка: конфиг важнее встроенного.
        $rules = VatRetroRules::fromArray([
            'descriptionRules' => [['pattern' => 'НДС 20%', 'rate' => 0]],
        ]);

        $match = $this->analyzer->match($this->candidate(description: 'Акция, НДС 20%'), $rules);

        self::assertNotNull($match);
        self::assertSame(0, $match->rate);
        self::assertStringContainsString('правилом', $match->reason);
    }

    public function testAmountDivisibilitySuggestsIncludedVat(): void
    {
        $rules = VatRetroRules::fromArray([]);

        // 120000 коп. % 120 === 0 → вероятно, НДС 20% включён.
        $match = $this->analyzer->match($this->candidate(amount: 120000), $rules);

        self::assertNotNull($match);
        self::assertSame(VatRetroRules::SOURCE_AMOUNT, $match->source);
        self::assertSame(20, $match->rate);
        self::assertSame(VatRetroAnalyzer::CONFIDENCE_AMOUNT, $match->confidence);
        self::assertStringContainsString('кратна 120', $match->reason);
    }

    public function testAmountNotDivisibleMatchesNothing(): void
    {
        $rules = VatRetroRules::fromArray([]);

        // 123456 коп. не кратно 120/118/110/122/105 → правила не сработали.
        $match = $this->analyzer->match($this->candidate(amount: 123456), $rules);

        self::assertNull($match);
    }

    public function testPriorityFirstSourceWins(): void
    {
        // Контрагент задаёт 0%, описание говорит «НДС 20%» — срабатывает контрагент.
        $rules = VatRetroRules::fromArray([
            'priority' => ['counterparty', 'description'],
            'counterpartyRules' => [['counterpartyId' => 7, 'rate' => 0]],
        ]);

        $match = $this->analyzer->match(
            $this->candidate(description: 'Услуги, НДС 20%', counterpartyId: 7),
            $rules,
        );

        self::assertNotNull($match);
        self::assertSame(VatRetroRules::SOURCE_COUNTERPARTY, $match->source);
        self::assertSame(0, $match->rate);
    }

    public function testTransferNeverMatches(): void
    {
        $rules = VatRetroRules::fromArray([]);

        $match = $this->analyzer->match($this->candidate(type: 'transfer', description: 'НДС 20%'), $rules);

        self::assertNull($match);
    }

    public function testNoRulesNoPatternsNoMatch(): void
    {
        $rules = VatRetroRules::fromArray([]);

        $match = $this->analyzer->match($this->candidate(description: 'Обычный расход'), $rules);

        self::assertNull($match);
    }

    public function testRulesFromArrayToleratesGarbage(): void
    {
        // Мусор в конфиге отбрасывается, дефолты сохраняются — анализ не падает.
        $rules = VatRetroRules::fromArray([
            'priority' => ['amount', 'unknown-source', 'amount'],
            'counterpartyRules' => [
                ['rate' => 20], // без id/inn — пропуск
                ['counterpartyId' => 2, 'rate' => 999], // вне 0..100 — пропуск
                ['counterpartyId' => 2, 'rate' => 20, 'included' => false],
            ],
            'categoryRules' => 'not-an-array',
            'descriptionRules' => [['pattern' => '/([unclosed', 'rate' => 10]],
            'amountRates' => [20, 'abc', -5, 18],
        ]);

        self::assertSame(['amount'], $rules->priority);
        self::assertCount(1, $rules->counterpartyRules);
        self::assertFalse($rules->counterpartyRules[0]['included']);
        self::assertSame([], $rules->categoryRules);
        self::assertSame([], $rules->descriptionRules);
        self::assertSame([20, 18], $rules->amountRates);
    }

    private function candidate(
        string $type = 'expense',
        int $amount = 100000,
        ?string $description = null,
        ?int $counterpartyId = null,
        ?string $counterpartyName = null,
        ?string $counterpartyInn = null,
        ?int $categoryId = null,
        ?string $categoryName = null,
    ): VatRetroCandidateRow {
        return new VatRetroCandidateRow(
            id: 1,
            type: $type,
            date: '2026-09-15',
            amount: $amount,
            currency: 'RUB',
            description: $description,
            currentRate: null,
            currentIncluded: true,
            counterpartyId: $counterpartyId,
            counterpartyName: $counterpartyName,
            counterpartyInn: $counterpartyInn,
            categoryId: $categoryId,
            categoryName: $categoryName,
        );
    }
}
