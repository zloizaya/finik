<?php

declare(strict_types=1);

namespace Tests\Unit\Money;

use App\Shared\Domain\Money\MoneyInWords;
use Codeception\Test\Unit;

/**
 * Сумма прописью — ключи плейсхолдера `amount.*_in_words` в шаблонах документов
 * и вывод в PDF-счетах.
 */
final class MoneyInWordsTest extends Unit
{
    public function testRublesAndKopecks(): void
    {
        $this->assertSame('один рубль пятьдесят две копейки', MoneyInWords::format(152, 'RUB'));
    }

    public function testZeroAmount(): void
    {
        $this->assertSame('ноль рублей', MoneyInWords::format(0, 'RUB'));
        // Хвостовые нули в копейках не пишутся: 5,00 ₽ → «пять рублей».
        $this->assertSame('пять рублей', MoneyInWords::format(500, 'RUB'));
    }

    public function testPluralForms(): void
    {
        // 1, 2-4, 5+ — и рубли, и копейки.
        $this->assertSame('один рубль одиннадцать копеек', MoneyInWords::format(111, 'RUB'));
        $this->assertSame('два рубля двадцать две копейки', MoneyInWords::format(222, 'RUB'));
        $this->assertSame('пять рублей пять копеек', MoneyInWords::format(505, 'RUB'));
        $this->assertSame('ноль рублей пятьдесят одна копейка', MoneyInWords::format(51, 'RUB'));
    }

    public function testTeensIgnoreOnes(): void
    {
        $this->assertSame('одиннадцать рублей четырнадцать копеек', MoneyInWords::format(1114, 'RUB'));
    }

    public function testHundreds(): void
    {
        $this->assertSame('сто двадцать три рубля сорок пять копеек', MoneyInWords::format(12345, 'RUB'));
    }

    public function testThousandsFeminine(): void
    {
        // Разряд тысяч женского рода: «одна тысяча», «две тысячи».
        $this->assertSame('одна тысяча рублей', MoneyInWords::format(100000, 'RUB'));
        $this->assertSame('две тысячи рублей', MoneyInWords::format(200000, 'RUB'));
    }

    public function testMillions(): void
    {
        $this->assertSame('один миллион рублей', MoneyInWords::format(100000000, 'RUB'));
    }

    public function testUsdMinorUnit(): void
    {
        $this->assertSame('один доллар двадцать один цент', MoneyInWords::format(121, 'USD'));
    }

    public function testUnknownCurrencyFallsBackToNumber(): void
    {
        // Неизвестный код не должен ломать вывод прописей: подставляется число с кодом.
        $this->assertSame('0,01 XXX', MoneyInWords::format(1, 'XXX'));
        $this->assertSame('1 XXX', MoneyInWords::format(100, 'XXX'));
        $this->assertSame('-1,50 XXX', MoneyInWords::format(-150, 'XXX'));
    }

    public function testCurrencyWithoutMinorUnitName(): void
    {
        // У EUR минорная единица не названа отдельно: количество есть, названия нет.
        $this->assertSame('два евро пять', MoneyInWords::format(205, 'EUR'));
    }

    public function testNegativeAmount(): void
    {
        $this->assertStringStartsWith('минус', MoneyInWords::format(-100, 'RUB'));
    }
}