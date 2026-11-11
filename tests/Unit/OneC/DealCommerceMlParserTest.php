<?php

declare(strict_types=1);

namespace App\Tests\Unit\OneC;

use App\Module\Job\OneC\Domain\Exception\OneCInvalidDocumentException;
use App\Module\Job\OneC\Infrastructure\Xml\DealCommerceMlParser;
use Codeception\Test\Unit;

use function str_repeat;

final class DealCommerceMlParserTest extends Unit
{
    public function testParsesDealFieldsAndTags(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <CommerceML version="3.10">
              <Сделки>
                <Сделка>
                  <Ид>1c-deal-1</Ид>
                  <Номер>42</Номер>
                  <Дата>2026-11-01</Дата>
                  <Наименование>Крупная сделка</Наименование>
                  <Сумма>150000</Сумма>
                  <Валюта>RUB</Валюта>
                  <Стадия>Новая</Стадия>
                  <Статус>open</Статус>
                  <Контрагент><Ид>cp-1</Ид><Наименование>ООО Ромашка</Наименование></Контрагент>
                  <Ответственный>Иван Петров</Ответственный>
                  <Договор><Ид>d-1</Ид><Номер>Д-1</Номер></Договор>
                  <Проект><Наименование>Проект</Наименование></Проект>
                  <Тип>Новый клиент</Тип>
                  <Теги><Тег>VIP</Тег><Тег>Важный</Тег></Теги>
                  <ДатаЗавершения>2026-12-01</ДатаЗавершения>
                </Сделка>
              </Сделки>
            </CommerceML>
            XML;

        $items = (new DealCommerceMlParser())->parse($xml);

        $this->assertCount(1, $items);
        $item = $items[0];
        $this->assertSame('1c-deal-1', $item->externalId);
        $this->assertSame('42', $item->number);
        $this->assertSame('2026-11-01', $item->date);
        $this->assertSame('Крупная сделка', $item->title);
        $this->assertSame('150000', $item->amount);
        $this->assertSame('RUB', $item->currency);
        $this->assertSame('Новая', $item->stage);
        $this->assertSame('open', $item->status);
        $this->assertSame('ООО Ромашка', $item->counterparty);
        $this->assertSame('Иван Петров', $item->responsible);
        $this->assertSame('Д-1', $item->contract);
        $this->assertSame('Проект', $item->project);
        $this->assertSame('Новый клиент', $item->type);
        $this->assertSame(['VIP', 'Важный'], $item->tags);
        $this->assertSame('2026-12-01', $item->closedAt);
    }

    public function testMissingTagsAreNullAndEmptyTagsAreEmptyArray(): void
    {
        $parser = new DealCommerceMlParser();

        $withoutTags = $parser->parse(
            '<CommerceML><Сделки><Сделка><Ид>1</Ид><Наименование>Без тегов</Наименование></Сделка></Сделки></CommerceML>',
        );
        $this->assertNull($withoutTags[0]->tags);

        $withEmptyTags = $parser->parse(
            '<CommerceML><Сделки><Сделка><Ид>2</Ид><Наименование>Пустые</Наименование><Теги/></Сделка></Сделки></CommerceML>',
        );
        $this->assertSame([], $withEmptyTags[0]->tags);
    }

    public function testRejectsDoctypeAndEntityDeclarations(): void
    {
        $this->expectException(OneCInvalidDocumentException::class);

        (new DealCommerceMlParser())->parse(
            '<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><CommerceML><Сделки/></CommerceML>',
        );
    }

    public function testRejectsDocumentLargerThanTenMegabytes(): void
    {
        $this->expectException(OneCInvalidDocumentException::class);

        (new DealCommerceMlParser())->parse(
            '<CommerceML><Сделки>' . str_repeat(' ', 10_485_761) . '</Сделки></CommerceML>',
        );
    }

    public function testRejectsWrongRootAndMalformedXml(): void
    {
        $parser = new DealCommerceMlParser();

        try {
            $parser->parse('<Root><Сделки/></Root>');
            $this->fail('Wrong root must be rejected.');
        } catch (OneCInvalidDocumentException) {
            // expected
        }

        $this->expectException(OneCInvalidDocumentException::class);
        $parser->parse('<CommerceML><Сделки>');
    }
}
