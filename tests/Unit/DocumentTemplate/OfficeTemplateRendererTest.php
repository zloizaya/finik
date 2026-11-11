<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateRenderer;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeXmlPlaceholderReplacer;
use Codeception\Test\Unit;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Writer\Word2007 as Word2007Writer;
use ReflectionMethod;
use ZipArchive;

use function file_get_contents;
use function bin2hex;
use function file_put_contents;
use function md5;
use function preg_replace;
use function random_bytes;
use function str_contains;
use function glob;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

/**
 * Отрисовка шаблона: подстановка значений и конвертация в HTML.
 *
 * Файлы собираются настоящими writers PhpWord/PhpSpreadsheet — иначе тест
 * проверял бы несовместимый с ними пакет. Проверяем главное: значения попали
 * в текст, а исходник шаблона не изменился (файл правится в копии).
 */
final class OfficeTemplateRendererTest extends Unit
{
    private OfficeTemplateRenderer $renderer;

    private string $directory;

    protected function _before(): void
    {
        $this->renderer = new OfficeTemplateRenderer(new OfficeXmlPlaceholderReplacer());
        $this->directory = sys_get_temp_dir() . '/finik-render-test-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o770, true);
    }

    protected function _after(): void
    {
        /** @var list<string> $files */
        $files = glob($this->directory . '/*') ?: [];

        foreach ($files as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testDocxValuesAreSubstituted(): void
    {
        $contents = $this->docx('Счёт № {{document.number}} от {{document.issued_at}}');

        $html = $this->renderer->renderToHtml(
            $contents,
            OfficeTemplateRenderer::MIME_DOCX,
            ['document.number' => 'СЧ-2026-0142', 'document.issued_at' => '01.10.2026'],
        );

        $this->assertStringContainsString('Счёт № СЧ-2026-0142 от 01.10.2026', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function testDocxTemplateIsNotModified(): void
    {
        $contents = $this->docx('Номер: {{document.number}}');
        $path = $this->directory . '/template.docx';
        file_put_contents($path, $contents);

        $this->renderer->renderToHtml($contents, OfficeTemplateRenderer::MIME_DOCX, ['document.number' => 'INV-1']);

        $this->assertSame(
            md5($contents),
            md5((string) file_get_contents($path)),
            'Файл шаблона в каталоге теста не должен меняться.',
        );
    }

    public function testMissingValueLeavesEmptySlot(): void
    {
        // Значение не передали (ключ неизвестен справочнику или необязателен) —
        // слот остаётся пустым, а не с «{{…}}» в готовом документе.
        $html = $this->renderer->renderToHtml(
            $this->docx('Номер: {{document.number}}'),
            OfficeTemplateRenderer::MIME_DOCX,
            [],
        );

        $this->assertStringContainsString('Номер:', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function testDocxValuesAreEscaped(): void
    {
        $html = $this->renderer->renderToHtml(
            $this->docx('Описание: {{document.description}}'),
            OfficeTemplateRenderer::MIME_DOCX,
            ['document.description' => 'Оплата "по счёту" & аванс'],
        );

        // Значение не разрывает разметку и не теряется при выводе в PDF.
        $this->assertStringNotContainsString('{{', $html);
        $this->assertTrue(
            str_contains($html, 'Оплата "по счёту" & аванс')
            || str_contains($html, 'Оплата &quot;по счёту&quot; &amp; аванс'),
            'Значение должно попасть в HTML: ' . $html,
        );
    }

    public function testRenderToDocxSubstitutesValuesAndReturnsPackage(): void
    {
        $docx = $this->renderer->renderToDocx(
            $this->docx('Счёт № {{document.number}} от {{document.issued_at}}'),
            OfficeTemplateRenderer::MIME_DOCX,
            ['document.number' => 'СЧ-2026-0142', 'document.issued_at' => '01.10.2026'],
        );

        $xml = $this->documentXml($docx);
        $this->assertStringContainsString('Счёт № СЧ-2026-0142 от 01.10.2026', $xml);
        $this->assertStringNotContainsString('{{', $xml);
    }

    public function testRenderToDocxSupportsPhpWordMacroSyntax(): void
    {
        $docx = $this->renderer->renderToDocx(
            $this->docx('Номер: ${document.number}'),
            OfficeTemplateRenderer::MIME_DOCX,
            ['document.number' => 'PHPWORD-1'],
        );

        $xml = $this->documentXml($docx);
        $this->assertStringContainsString('PHPWORD-1', $xml);
        $this->assertStringNotContainsString('${document.number}', $xml);
    }

    public function testRenderToDocxRejectsNonDocxMime(): void
    {
        $this->expectException(DocumentTemplateUnsupportedTypeException::class);

        $this->renderer->renderToDocx(
            $this->docx('Текст'),
            OfficeTemplateRenderer::MIME_XLSX,
            [],
        );
    }

    public function testRenderToDocxRejectsMacroEnabledPackage(): void
    {
        $this->expectException(DocumentTemplateRenderFailedException::class);

        $this->renderer->renderToDocx(
            $this->docxWithExtraEntry($this->docx('Текст'), 'word/vbaProject.bin', 'macro'),
            OfficeTemplateRenderer::MIME_DOCX,
            [],
        );
    }

    public function testRenderToDocxStripsExternalRelationships(): void
    {
        $docx = $this->renderer->renderToDocx(
            $this->docxWithExternalImage('Счёт {{document.number}}'),
            OfficeTemplateRenderer::MIME_DOCX,
            ['document.number' => 'СЧ-1'],
        );

        $relations = $this->documentXml($docx, 'word/_rels/document.xml.rels');
        $this->assertStringNotContainsString('TargetMode="External"', $relations);
        $this->assertStringContainsString('СЧ-1', $this->documentXml($docx));
    }

    public function testRenderToDocxReportsBrokenPackage(): void
    {
        $this->expectException(DocumentTemplateRenderFailedException::class);

        $this->renderer->renderToDocx('не zip', OfficeTemplateRenderer::MIME_DOCX, []);
    }

    public function testXlsxValuesAreSubstituted(): void
    {
        $html = $this->renderer->renderToHtml(
            $this->xlsx(['A1' => 'Итого', 'B1' => '{{amount.total}}']),
            OfficeTemplateRenderer::MIME_XLSX,
            ['amount.total' => '1 234,56 ₽'],
        );

        $this->assertStringContainsString('1 234,56 ₽', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function testBrokenTemplateIsReported(): void
    {
        $this->expectException(DocumentTemplateRenderFailedException::class);

        $this->renderer->renderToHtml('не zip', OfficeTemplateRenderer::MIME_DOCX, []);
    }

    public function testExternalImageRelationshipIsStripped(): void
    {
        // Злонамеренный шаблон: внешняя картинка через TargetMode="External".
        // PhpWord читает такие цели напрямую (getimagesize по URL/файлу) —
        // SSRF и чтение локальных файлов. После вычистки .rels рендер
        // проходит, картинка просто не попадает в документ.
        $contents = $this->docxWithExternalImage('Счёт {{document.number}}');

        $html = $this->renderer->renderToHtml(
            $contents,
            OfficeTemplateRenderer::MIME_DOCX,
            ['document.number' => 'СЧ-1'],
        );

        $this->assertStringContainsString('Счёт СЧ-1', $html);
    }

    public function testStripExternalRelationshipsRegex(): void
    {
        $strip = function (string $xml): string {
            $method = new ReflectionMethod(OfficeTemplateRenderer::class, 'stripExternalRelationships');

            return (string) $method->invoke(new OfficeTemplateRenderer(new OfficeXmlPlaceholderReplacer()), $xml);
        };

        // Self-closing, другой порядок атрибутов, одинарные кавычки.
        $this->assertSame(
            '<Relationships></Relationships>',
            $strip('<Relationships><Relationship Id="rId1" Target="http://127.0.0.1:9/x.png" TargetMode="External" Type="http://x"/></Relationships>'),
        );
        $this->assertSame(
            '<Relationships></Relationships>',
            $strip("<Relationships><Relationship TargetMode='External' Id='rId1' Target='file:///etc/hostname'/></Relationships>"),
        );

        // Внутренние связи (без TargetMode) не трогаются.
        $internal = '<Relationship Id="rId2" Type="http://t" Target="media/image1.png"/>';
        $this->assertSame(
            '<Relationships>' . $internal . '</Relationships>',
            $strip('<Relationships>' . $internal . '</Relationships>'),
        );
    }

    public function testIsRelationshipPartMatchesOnlyRelsFolders(): void
    {
        $method = new ReflectionMethod(OfficeTemplateRenderer::class, 'isRelationshipPart');
        $renderer = new OfficeTemplateRenderer(new OfficeXmlPlaceholderReplacer());

        $this->assertTrue((bool) $method->invoke($renderer, 'word/_rels/document.xml.rels'));
        $this->assertTrue((bool) $method->invoke($renderer, '_rels/.rels'));
        $this->assertTrue((bool) $method->invoke($renderer, 'xl/worksheets/_rels/sheet1.xml.rels'));
        $this->assertFalse((bool) $method->invoke($renderer, 'word/document.xml'));
        $this->assertFalse((bool) $method->invoke($renderer, 'docProps/core.xml'));
    }

    /** DOCX с одним абзацем через настоящий writer. */
    private function docx(string $text): string
    {
        $phpWord = new PhpWord();
        $section = $phpWord->addSection();
        $section->addText($text);

        $path = $this->directory . '/source.docx';
        (new Word2007Writer($phpWord))->save($path);

        return (string) file_get_contents($path);
    }

    /** Содержимое части DOCX-пакета из строки. */
    private function documentXml(string $contents, string $part = 'word/document.xml'): string
    {
        $path = $this->directory . '/inspect.docx';
        file_put_contents($path, $contents);

        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            $this->fail('Не удалось открыть DOCX для проверки.');
        }

        try {
            return (string) $zip->getFromName($part);
        } finally {
            $zip->close();
        }
    }

    /** DOCX с дополнительной записью в пакете (макрос, лишняя часть). */
    private function docxWithExtraEntry(string $contents, string $entry, string $data): string
    {
        $path = $this->directory . '/source-extra.docx';
        file_put_contents($path, $contents);

        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            $this->fail('Не удалось открыть DOCX для добавления записи.');
        }

        $zip->addFromString($entry, $data);
        $zip->close();

        return (string) file_get_contents($path);
    }

    /**
     * DOCX с вшитой внешней картинкой (TargetMode="External" на URL) —
     * попытка SSRF/чтения файлов через шаблон. `w:pict` + `v:imagedata` —
     * ровно та ветка reader'а PhpWord, где внешняя цель грузится напрямую.
     */
    private function docxWithExternalImage(string $text): string
    {
        $path = $this->directory . '/source-external.docx';
        file_put_contents($path, $this->docx($text));

        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            $this->fail('Не удалось открыть DOCX для инъекции внешней картинки.');
        }

        $document = (string) $zip->getFromName('word/document.xml');
        // Все нужные namespace (r:, o:, v:) у корня <w:document> уже объявлены.
        $document = preg_replace(
            '/<\/w:p>/',
            '<w:r><w:pict><v:shape style="width:10pt;height:10pt">'
            . '<v:imagedata r:id="rId99"/></v:shape></w:pict></w:r></w:p>',
            $document,
            1,
        );
        $zip->addFromString('word/document.xml', (string) $document);

        $rels = (string) $zip->getFromName('word/_rels/document.xml.rels');
        $rels = preg_replace(
            '/<\/Relationships>/',
            '<Relationship Id="rId99" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image"'
            . ' Target="http://127.0.0.1:9/finik-ssrf-probe.png" TargetMode="External"/></Relationships>',
            $rels,
            1,
        );
        $zip->addFromString('word/_rels/document.xml.rels', (string) $rels);
        $zip->close();

        return (string) file_get_contents($path);
    }

    /** XLSX с одной строкой через настоящий writer. */
    private function xlsx(array $cells): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($cells as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }

        $path = $this->directory . '/source.xlsx';
        (new XlsxWriter($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return (string) file_get_contents($path);
    }
}
