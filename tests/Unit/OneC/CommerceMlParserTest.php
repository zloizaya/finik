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

namespace App\Tests\Unit\OneC;

use App\Module\Job\OneC\Domain\Exception\OneCInvalidDocumentException;
use App\Module\Job\OneC\Infrastructure\Xml\CommerceMlParser;
use PHPUnit\Framework\TestCase;

/**
 * Разбор CommerceML: контейнеры не путаются с элементами, значения и вложенные
 * элементы различаются.
 */
final class CommerceMlParserTest extends TestCase
{
    public function testParsesCounterpartiesFromCatalogWithItemsWrapper(): void
    {
        $items = (new CommerceMlParser())->parse(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <CommerceML version="3.10">
              <Каталог>
                <Тип>Справочник</Тип>
                <Ид>catalog-1</Ид>
                <Наименование>Контрагенты</Наименование>
                <Товары>
                  <СправочникЭлемент>
                    <Ид>ext-1</Ид>
                    <Наименование>ООО Ромашка</Наименование>
                    <ИНН>7701234567</ИНН>
                    <Покупатель>true</Покупатель>
                  </СправочникЭлемент>
                  <СправочникЭлемент>
                    <Ид>ext-2</Ид>
                    <Наименование>ИП Иванов</Наименование>
                  </СправочникЭлемент>
                </Товары>
              </Каталог>
            </CommerceML>
            XML);

        // Каталог с собственным `Ид` не должен становиться элементом справочника.
        $this->assertCount(2, $items);
        $this->assertSame(CommerceMlParser::TYPE_COUNTERPARTY, $items[0]->type);
        $this->assertSame('ext-1', $items[0]->id);
        $this->assertSame('ООО Ромашка', $items[0]->value('Наименование'));
        $this->assertSame('7701234567', $items[0]->value('ИНН'));
        $this->assertNull($items[0]->value('КПП'));
        $this->assertTrue($items[0]->boolValue('Покупатель'));
        $this->assertNull($items[1]->boolValue('Покупатель'));
    }

    public function testParsesItemsWithoutItemsWrapper(): void
    {
        $items = (new CommerceMlParser())->parse(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <CommerceML version="3.10">
              <Каталог>
                <Тип>Справочник</Тип>
                <Наименование>Номенклатура</Наименование>
                <СправочникЭлемент>
                  <Ид>SKU-1</Ид>
                  <Артикул>SKU-1</Артикул>
                  <Наименование>Болт</Наименование>
                  <ЦенаПродажи>25900</ЦенаПродажи>
                </СправочникЭлемент>
              </Каталог>
            </CommerceML>
            XML);

        $this->assertCount(1, $items);
        $this->assertSame(CommerceMlParser::TYPE_PRODUCT, $items[0]->type);
        $this->assertSame('SKU-1', $items[0]->value('Артикул'));
        $this->assertSame(25900, $items[0]->intValue('ЦенаПродажи'));
    }

    public function testReadsObjectTypeFromTypeTag(): void
    {
        $items = (new CommerceMlParser())->parse(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <CommerceML version="3.10">
              <Отчет>
                <Тип>ПлатёжныеДокументы</Тип>
                <Документы>
                  <Пакет>
                    <Ид>10</Ид>
                    <Сумма>-500</Сумма>
                  </Пакет>
                </Документы>
              </Отчет>
            </CommerceML>
            XML);

        $this->assertCount(1, $items);
        $this->assertSame('ПлатёжныеДокументы', $items[0]->type);
        $this->assertSame('-500', $items[0]->value('Сумма'));
    }

    public function testEmptyValueIsNull(): void
    {
        $items = (new CommerceMlParser())->parse(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <CommerceML version="3.10">
              <Каталог>
                <Наименование>Контрагенты</Наименование>
                <СправочникЭлемент>
                  <Ид>1</Ид>
                  <Наименование>ООО Пустое</Наименование>
                  <КПП>   </КПП>
                </СправочникЭлемент>
              </Каталог>
            </CommerceML>
            XML);

        $this->assertNull($items[0]->value('КПП'));
        $this->assertSame('ООО Пустое', $items[0]->requiredValue('Наименование'));
    }

    public function testRequiredValueThrowsWhenMissing(): void
    {
        $items = (new CommerceMlParser())->parse(
            '<CommerceML><Каталог><Наименование>Контрагенты</Наименование>'
            . '<СправочникЭлемент><Ид>1</Ид></СправочникЭлемент></Каталог></CommerceML>',
        );

        $this->expectException(OneCInvalidDocumentException::class);
        $items[0]->requiredValue('Наименование');
    }

    public function testMalformedXmlThrows(): void
    {
        $this->expectException(OneCInvalidDocumentException::class);
        (new CommerceMlParser())->parse('<CommerceML><Каталог></CommerceML>');
    }

    public function testWrongRootThrows(): void
    {
        $this->expectException(OneCInvalidDocumentException::class);
        (new CommerceMlParser())->parse('<?xml version="1.0"?><root><a>1</a></root>');
    }

    public function testEmptyDocumentThrows(): void
    {
        $this->expectException(OneCInvalidDocumentException::class);
        (new CommerceMlParser())->parse('   ');
    }
}
