<?php

declare(strict_types=1);

namespace App\Tests\Unit\OneC;

use App\Module\Job\OneC\Domain\ValueObject\OneCDealExportRow;
use App\Module\Job\OneC\Infrastructure\Format\DealCommerceMlFormatter;
use Codeception\Test\Unit;

use function simplexml_load_string;
use function str_contains;

final class DealCommerceMlFormatterTest extends Unit
{
    public function testFormatsDealWithTagsAndCdataEscaping(): void
    {
        $row = new OneCDealExportRow(
            id: 'ext-1',
            number: '42',
            date: '2026-11-01',
            title: 'Сделка ]]> с CDATA',
            amount: 150000,
            currency: 'RUB',
            stage: 'Новая',
            status: 'open',
            counterparty: 'ООО Ромашка',
            responsible: 'Иван Петров',
            contract: 'Д-1',
            project: 'Проект',
            type: 'Новый клиент',
            tags: ['VIP', 'Важный'],
            closedAt: null,
        );

        $xml = (new DealCommerceMlFormatter())->format('2026-11-01', '2026-11-30', [$row]);

        $parsed = simplexml_load_string($xml);
        $this->assertNotFalse($parsed, 'Deal export must be well-formed XML');
        $this->assertSame('CommerceML', $parsed->getName());
        $this->assertSame('3.10', (string) $parsed['version']);
        $this->assertStringContainsString(']]]]><![CDATA[>', $xml);

        $document = new \DOMDocument();
        $document->loadXML($xml);
        $title = $document->getElementsByTagName('Наименование')->item(0);
        $this->assertNotNull($title);
        $this->assertSame('Сделка ]]> с CDATA', $title->textContent);

        $deals = $parsed->xpath('//Сделки/Сделка');
        $this->assertIsArray($deals);
        $this->assertCount(1, $deals);

        $deal = $deals[0];
        $this->assertSame('ext-1', (string) $deal->Ид);
        $this->assertSame('42', (string) $deal->Номер);
        $this->assertSame('2026-11-01', (string) $deal->Дата);
        $this->assertSame('150000', (string) $deal->Сумма);
        $this->assertSame('RUB', (string) $deal->Валюта);
        $this->assertSame('open', (string) $deal->Статус);
        $this->assertSame('ООО Ромашка', (string) $deal->Контрагент);

        $tags = $deal->xpath('Теги/Тег');
        $this->assertIsArray($tags);
        $this->assertSame(['VIP', 'Важный'], array_map(static fn($tag): string => (string) $tag, $tags));
    }

    public function testOmitsEmptyOptionalFields(): void
    {
        $row = new OneCDealExportRow(
            id: '1',
            number: '1',
            date: '2026-11-01',
            title: 'Сделка',
            amount: 0,
            currency: 'RUB',
            stage: null,
            status: 'open',
            counterparty: null,
            responsible: null,
            contract: null,
            project: null,
            type: null,
            tags: [],
            closedAt: null,
        );

        $xml = (new DealCommerceMlFormatter())->format('2026-11-01', '2026-11-30', [$row]);

        $this->assertFalse(str_contains($xml, '<Сделки/>'));
        $this->assertStringNotContainsString('<Контрагент>', $xml);
        $this->assertStringNotContainsString('<Теги>', $xml);
        $this->assertStringNotContainsString('<ДатаЗавершения>', $xml);
    }
}
