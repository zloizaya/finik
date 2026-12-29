<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateInspector;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateSanitizer;
use Codeception\Test\Unit;

final class HtmlTemplateInspectorTest extends Unit
{
    private HtmlTemplateInspector $inspector;

    protected function _before(): void
    {
        $this->inspector = new HtmlTemplateInspector(new HtmlTemplateSanitizer());
    }

    public function testDetectsHtmlAndExtractsFlatAndConditionalKeys(): void
    {
        $html = '<!doctype html><html><body>'
            . '{{document.number}} {{legal_entity.name}} '
            . '{{#forPDF}}{{invoice.qr_code}}{{/forPDF}}'
            . '{{^forPRINT}}{{#legal_entity.inn}}{{legal_entity.inn}}{{/legal_entity.inn}}{{/forPRINT}}'
            . '</body></html>';

        $info = $this->inspector->inspect($html, 'blank.htm');

        $this->assertSame(HtmlTemplateInspector::MIME_HTML, $info->mimeType);
        $this->assertSame(
            ['document.number', 'legal_entity.name', 'forPDF', 'invoice.qr_code', 'forPRINT', 'legal_entity.inn'],
            $info->keys,
        );
        $this->assertFalse($info->withoutPlaceholders());
        $this->assertSame(1, $info->inspectedParts);
    }

    public function testWithoutPlaceholdersIsReported(): void
    {
        $info = $this->inspector->inspect('<html><body><p>Бланк</p></body></html>', 'blank.html');

        $this->assertTrue($info->withoutPlaceholders());
    }

    public function testExtensionForHtml(): void
    {
        $this->assertSame('html', $this->inspector->extensionFor(HtmlTemplateInspector::MIME_HTML));
    }

    public function testNonHtmlContentIsRejected(): void
    {
        $this->expectException(DocumentTemplateUnsupportedTypeException::class);

        $this->inspector->inspect('Просто текст без разметки', 'note.html');
    }

    public function testUnsafeHtmlIsRejected(): void
    {
        $this->expectException(DocumentTemplateInvalidDocumentException::class);

        $this->inspector->inspect('<html><body><script>alert(1)</script></body></html>', 'bad.html');
    }

    public function testMismatchedConditionalIsRejected(): void
    {
        $this->expectException(DocumentTemplateInvalidDocumentException::class);

        $this->inspector->inspect('<html><body>{{#forPDF}}x{{/forPRINT}}</body></html>', 'bad.html');
    }

    public function testUnclosedConditionalIsRejected(): void
    {
        $this->expectException(DocumentTemplateInvalidDocumentException::class);

        $this->inspector->inspect('<html><body>{{#forPDF}}x</body></html>', 'bad.html');
    }
}
