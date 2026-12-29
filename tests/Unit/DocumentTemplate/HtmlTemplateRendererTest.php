<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Domain\ValueObject\TrustedHtml;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateRenderer;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateSanitizer;
use Codeception\Test\Unit;

final class HtmlTemplateRendererTest extends Unit
{
    private HtmlTemplateRenderer $renderer;

    protected function _before(): void
    {
        $this->renderer = new HtmlTemplateRenderer(new HtmlTemplateSanitizer());
    }

    public function testFlatValuesAreHtmlEscaped(): void
    {
        $html = $this->renderer->renderToHtml(
            '<html><body>{{counterparty.name}} / {{legal_entity.inn}}</body></html>',
            HtmlTemplateRenderer::MIME_HTML,
            ['counterparty.name' => '<b>ООО "Ромашка" & K</b>', 'legal_entity.inn' => '7701234567'],
        );

        $this->assertStringContainsString(
            '&lt;b&gt;ООО &quot;Ромашка&quot; &amp; K&lt;/b&gt; / 7701234567',
            $html,
        );
    }

    public function testTrustedHtmlIsInsertedRaw(): void
    {
        $html = $this->renderer->renderToHtml(
            '<html><body><div class="items">{{invoice.items_table}}</div></body></html>',
            HtmlTemplateRenderer::MIME_HTML,
            ['invoice.items_table' => new TrustedHtml('<table><tr><td>A & B</td></tr></table>')],
        );

        $this->assertStringContainsString('<table><tr><td>A & B</td></tr></table>', $html);
    }

    public function testConditionalsAndInverseWithBooleans(): void
    {
        $template = '<html><body>'
            . '{{#forPDF}}[PDF-ON]{{/forPDF}}'
            . '{{^forPDF}}[PDF-OFF]{{/forPDF}}'
            . '{{#forPRINT}}[PRINT-ON]{{/forPRINT}}'
            . '{{^forPRINT}}[PRINT-OFF]{{/forPRINT}}'
            . '</body></html>';

        $pdf = $this->renderer->renderToHtml(
            $template,
            HtmlTemplateRenderer::MIME_HTML,
            ['forPDF' => true, 'forPRINT' => false],
        );
        $this->assertStringContainsString('[PDF-ON]', $pdf);
        $this->assertStringNotContainsString('[PDF-OFF]', $pdf);
        $this->assertStringNotContainsString('[PRINT-ON]', $pdf);
        $this->assertStringContainsString('[PRINT-OFF]', $pdf);

        $print = $this->renderer->renderToHtml(
            $template,
            HtmlTemplateRenderer::MIME_HTML,
            ['forPDF' => false, 'forPRINT' => true],
        );
        $this->assertStringContainsString('[PDF-OFF]', $print);
        $this->assertStringNotContainsString('[PDF-ON]', $print);
        $this->assertStringContainsString('[PRINT-ON]', $print);
        $this->assertStringNotContainsString('[PRINT-OFF]', $print);
    }

    public function testNestedConditionalsAndEmptyValues(): void
    {
        $template = '<html><body>'
            . '{{#legal_entity.logo}}LOGO:{{#forPDF}}PDF{{/forPDF}}{{/legal_entity.logo}}'
            . '{{^legal_entity.logo}}NO-LOGO{{/legal_entity.logo}}'
            . '{{#empty}}X{{/empty}}{{^empty}}Y{{/empty}}'
            . '{{missing}}'
            . '</body></html>';

        $html = $this->renderer->renderToHtml($template, HtmlTemplateRenderer::MIME_HTML, [
            'legal_entity.logo' => 'data:image/png;base64,AAA',
            'forPDF' => true,
            'empty' => '',
        ]);

        $this->assertStringContainsString('LOGO:PDF', $html);
        $this->assertStringNotContainsString('NO-LOGO', $html);
        $this->assertStringContainsString('Y', $html);
    }

    public function testUnknownPlaceholderIsEmptyAndUnknownConditionIsFalse(): void
    {
        $html = $this->renderer->renderToHtml(
            '<html><body>[{{no.such}}]{{#no.such}}X{{/no.such}}{{^no.such}}Y{{/no.such}}</body></html>',
            HtmlTemplateRenderer::MIME_HTML,
            [],
        );

        $this->assertStringContainsString('[]Y', $html);
    }

    public function testMismatchedClosingConditionalThrows(): void
    {
        $this->expectException(DocumentTemplateRenderFailedException::class);

        $this->renderer->renderToHtml(
            '<html><body>{{#a}}x{{/b}}</body></html>',
            HtmlTemplateRenderer::MIME_HTML,
            ['a' => true, 'b' => true],
        );
    }

    public function testUnclosedConditionalThrows(): void
    {
        $this->expectException(DocumentTemplateRenderFailedException::class);

        $this->renderer->renderToHtml(
            '<html><body>{{#a}}x</body></html>',
            HtmlTemplateRenderer::MIME_HTML,
            ['a' => true],
        );
    }

    public function testUnsafeTemplateIsRejectedOnRender(): void
    {
        $this->expectException(DocumentTemplateRenderFailedException::class);

        $this->renderer->renderToHtml(
            '<html><body><script>alert(1)</script></body></html>',
            HtmlTemplateRenderer::MIME_HTML,
            [],
        );
    }

    public function testUnsupportedMimeIsRejected(): void
    {
        $this->expectException(DocumentTemplateUnsupportedTypeException::class);

        $this->renderer->renderToHtml('<html></html>', 'application/pdf', []);
    }
}
