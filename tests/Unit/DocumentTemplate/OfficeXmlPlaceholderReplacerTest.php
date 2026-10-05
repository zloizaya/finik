<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use App\Module\DocumentTemplate\Infrastructure\Office\OfficeXmlPlaceholderReplacer;
use Codeception\Test\Unit;

/**
 * Подстановка значений в OOXML-части шаблона.
 *
 * Главная сложность — плейсхолдер, разорванный форматированием: Word и Excel
 * режут текст на узлы, и `{{document.number}}` может оказаться в трёх подряд.
 */
final class OfficeXmlPlaceholderReplacerTest extends Unit
{
    private OfficeXmlPlaceholderReplacer $replacer;

    protected function _before(): void
    {
        $this->replacer = new OfficeXmlPlaceholderReplacer();
    }

    public function testIsTextPart(): void
    {
        $this->assertTrue($this->replacer->isTextPart('word/document.xml'));
        $this->assertTrue($this->replacer->isTextPart('word/header1.xml'));
        $this->assertTrue($this->replacer->isTextPart('xl/sharedStrings.xml'));
        $this->assertTrue($this->replacer->isTextPart('xl/worksheets/sheet1.xml'));

        $this->assertFalse($this->replacer->isTextPart('word/styles.xml'));
        $this->assertFalse($this->replacer->isTextPart('[Content_Types].xml'));
        $this->assertFalse($this->replacer->isTextPart('word/media/image1.png'));
    }

    public function testExtractKeysFromDocx(): void
    {
        $xml = $this->docx(
            '<w:p><w:r><w:t>Счёт № {{document.number}}</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t>от {{counterparty.name}}</w:t></w:r></w:p>',
        );

        $this->assertSame(['document.number', 'counterparty.name'], $this->replacer->extractKeys($xml));
    }

    public function testExtractKeysAcrossSplitNodes(): void
    {
        // Word разрывает форматирование прямо внутри плейсхолдера.
        $xml = $this->docx(
            '<w:p>'
            . '<w:r><w:t xml:space="preserve">{{document.</w:t></w:r>'
            . '<w:r><w:t>number}}</w:t></w:r>'
            . '<w:r><w:t xml:space="preserve"> от {{counterparty.name}}</w:t></w:r>'
            . '</w:p>',
        );

        $this->assertSame(['document.number', 'counterparty.name'], $this->replacer->extractKeys($xml));
    }

    public function testExtractKeysFromXlsxSharedStrings(): void
    {
        $xml = '<?xml version="1.0"?><sst>'
            . '<si><r><t>Номер</t></r><r><t>{{document.number}}</t></r></si>'
            . '<si><t>Сумма {{amount.total}}</t></si>'
            . '</sst>';

        $this->assertSame(['document.number', 'amount.total'], $this->replacer->extractKeys($xml));
    }

    public function testNoPlaceholdersYieldsNoKeys(): void
    {
        $this->assertSame([], $this->replacer->extractKeys($this->docx('<w:p><w:r><w:t>Без плейсхолдеров</w:t></w:r></w:p>')));
    }

    public function testReplaceInsideSingleNodeKeepsMarkup(): void
    {
        $xml = $this->docx('<w:p><w:r><w:t>Счёт № {{document.number}}</w:t></w:r></w:p>');

        $this->assertSame(
            $this->docx('<w:p><w:r><w:t>Счёт № INV-1</w:t></w:r></w:p>'),
            $this->replacer->replaceInPart($xml, ['document.number' => 'INV-1']),
        );
    }

    public function testReplaceAcrossSplitNodes(): void
    {
        $xml = $this->docx(
            '<w:p>'
            . '<w:r><w:t xml:space="preserve">{{document.</w:t></w:r>'
            . '<w:r><w:t>number}}</w:t></w:r>'
            . '<w:r><w:t xml:space="preserve"> — {{counterparty.name}}</w:t></w:r>'
            . '</w:p>',
        );

        $result = $this->replacer->replaceInPart($xml, [
            'document.number' => 'INV-42',
            'counterparty.name' => 'ООО «Ромашка»',
        ]);

        // Разметка узлов сохранена, значения склеены в один узел.
        $this->assertStringContainsString('INV-42', $result);
        $this->assertStringContainsString('ООО «Ромашка»', $result);
        $this->assertStringNotContainsString('{{', $result);
        $this->assertSame(3, substr_count($result, '<w:r>'));
    }

    public function testUnknownKeyIsReplacedWithEmptyString(): void
    {
        $xml = $this->docx('<w:p><w:r><w:t>Кому: {{no.such.key}}</w:t></w:r></w:p>');

        $result = $this->replacer->replaceInPart($xml, ['document.number' => 'INV-1']);

        // «Сырых» плейсхолдеров в готовом документе не остаётся.
        $this->assertStringNotContainsString('{{', $result);
        $this->assertStringContainsString('Кому: ', $result);
    }

    public function testValueIsXmlEncodedOnce(): void
    {
        $xml = $this->docx('<w:p><w:r><w:t>{{counterparty.name}}</w:t></w:r></w:p>');

        $result = $this->replacer->replaceInPart($xml, ['counterparty.name' => 'ООО «Ромашка» & Co']);

        // `&` экранирован один раз — без двойного кодирования.
        $this->assertStringContainsString('ООО «Ромашка» &amp; Co', $result);
        $this->assertStringNotContainsString('&amp;amp;', $result);
    }

    public function testPartWithoutPlaceholdersIsReturnedUnchanged(): void
    {
        $xml = $this->docx('<w:p><w:r><w:t>Ничего тут нет</w:t></w:r></w:p>');

        $this->assertSame($xml, $this->replacer->replaceInPart($xml, ['document.number' => 'INV-1']));
    }

    public function testReplaceInXlsxInlineString(): void
    {
        $xml = '<row><c><is><t>{{amount.total}}</t></is></c></row>';

        $this->assertSame(
            '<row><c><is><t>1 234,56 ₽</t></is></c></row>',
            $this->replacer->replaceInPart($xml, ['amount.total' => '1 234,56 ₽']),
        );
    }

    public function testWhitespaceInsidePlaceholderAllowed(): void
    {
        $xml = $this->docx('<w:p><w:r><w:t>{{ document.number }}</w:t></w:r></w:p>');

        $this->assertSame(['document.number'], $this->replacer->extractKeys($xml));
        $this->assertStringNotContainsString('{{', $this->replacer->replaceInPart($xml, ['document.number' => '1']));
    }

    private function docx(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="w"><w:body>' . $body . '</w:body></w:document>';
    }
}