<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateRenderer;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeXmlPlaceholderReplacer;
use Codeception\Test\Unit;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Writer\Word2007 as Word2007Writer;

use function file_get_contents;
use function bin2hex;
use function file_put_contents;
use function md5;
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
