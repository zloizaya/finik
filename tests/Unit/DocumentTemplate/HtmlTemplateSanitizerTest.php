<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateSanitizer;
use Codeception\Test\Unit;

use function file_get_contents;

final class HtmlTemplateSanitizerTest extends Unit
{
    private HtmlTemplateSanitizer $sanitizer;

    protected function _before(): void
    {
        $this->sanitizer = new HtmlTemplateSanitizer();
    }

    public function testAllowsSafeHtmlTableInlineCssAndDataImage(): void
    {
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            . 'body { font-family: dejavusans; } table { width: 100%; }'
            . '</style></head><body><table><tr><td style="padding:4px;color:#333">Ячейка</td></tr></table>'
            . '<img src="data:image/png;base64,iVBORw0KGgo=" alt="Логотип">'
            . '<a href="#top">Вверх</a><img src="{{legal_entity.logo}}" alt="Логотип"></body></html>';

        $this->assertSame($html, $this->sanitizer->sanitize($html));
    }

    public function testBuiltInDefaultsPassSanitizer(): void
    {
        foreach (['invoice-qr.html', 'act.html'] as $file) {
            $html = (string) file_get_contents(__DIR__ . '/../../../src/Module/DocumentTemplate/Resources/defaults/' . $file);
            $this->assertSame($html, $this->sanitizer->sanitize($html));
        }
    }

    /**
     * @dataProvider unsafeHtmlProvider
     */
    public function testUnsafeHtmlIsRejected(string $html): void
    {
        $this->expectException(DocumentTemplateInvalidDocumentException::class);

        $this->sanitizer->sanitize($html);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unsafeHtmlProvider(): array
    {
        return [
            'script tag' => ['<html><body><script>alert(1)</script></body></html>'],
            'iframe' => ['<html><body><iframe src="https://evil.test"></iframe></body></html>'],
            'object' => ['<html><body><object data="x"></object></body></html>'],
            'embed' => ['<html><body><embed src="x"></body></html>'],
            'inline event handler' => ['<html><body><div onclick="alert(1)">x</div></body></html>'],
            'javascript url' => ['<html><body><a href="javascript:alert(1)">x</a></body></html>'],
            'external http link' => ['<html><body><a href="https://example.com">x</a></body></html>'],
            'external http image' => ['<html><body><img src="http://example.com/a.png"></body></html>'],
            'external css import' => ['<html><head><style>@import url("https://example.com/a.css");</style></head><body></body></html>'],
            'external css url' => ['<html><head><style>body { background: url(https://example.com/a.png); }</style></head><body></body></html>'],
            'style expression' => ['<html><body><div style="width: expression(alert(1))">x</div></body></html>'],
            'meta refresh' => ['<html><head><meta http-equiv="refresh" content="0;url=https://evil.test"></head></html>'],
            'form tag' => ['<html><body><form action="https://evil.test"></form></body></html>'],
            'svg data uri' => ['<html><body><img src="data:image/svg+xml;base64,PHN2Zz4="></body></html>'],
            'php instruction' => ['<html><body><?php echo 1; ?></body></html>'],
        ];
    }
}
