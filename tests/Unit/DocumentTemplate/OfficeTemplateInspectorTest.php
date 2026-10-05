<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateInspector;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateRenderer;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeXmlPlaceholderReplacer;
use Codeception\Test\Unit;
use ZipArchive;

/**
 * Проверка загружаемого файла шаблона.
 *
 * Тип определяется по содержимому (это zip с `word/` либо `xl/`), а не по
 * расширению: расширение задаёт клиент.
 */
final class OfficeTemplateInspectorTest extends Unit
{
    private OfficeTemplateInspector $inspector;

    protected function _before(): void
    {
        $this->inspector = new OfficeTemplateInspector(new OfficeXmlPlaceholderReplacer());
    }

    public function testDetectsDocxByContent(): void
    {
        $info = $this->inspector->inspect($this->docx('<w:p><w:r><w:t>{{document.number}}</w:t></w:r></w:p>'), 'blank.docx');

        $this->assertSame(OfficeTemplateRenderer::MIME_DOCX, $info->mimeType);
        $this->assertSame(['document.number'], $info->keys);
        $this->assertFalse($info->withoutPlaceholders());
    }

    public function testExtensionIsIgnored(): void
    {
        // Название в .txt, содержимое — настоящий DOCX: пропускаем.
        $info = $this->inspector->inspect($this->docx('<w:p><w:r><w:t>текст</w:t></w:r></w:p>'), 'blank.txt');

        $this->assertSame(OfficeTemplateRenderer::MIME_DOCX, $info->mimeType);
    }

    public function testDetectsXlsxByContent(): void
    {
        $info = $this->inspector->inspect($this->xlsx('<si><t>{{amount.total}}</t></si>'), 'blank.xlsx');

        $this->assertSame(OfficeTemplateRenderer::MIME_XLSX, $info->mimeType);
        $this->assertSame(['amount.total'], $info->keys);
    }

    public function testWithoutPlaceholdersIsReported(): void
    {
        $info = $this->inspector->inspect($this->docx('<w:p><w:r><w:t>Голый бланк</w:t></w:r></w:p>'), 'blank.docx');

        $this->assertTrue($info->withoutPlaceholders());
        $this->assertSame([], $info->keys);
    }

    public function testKeysAreCollectedFromAllTextParts(): void
    {
        $contents = $this->docx('<w:p><w:r><w:t>{{document.number}}</w:t></w:r></w:p>');
        $contents = $this->appendPart(
            $contents,
            'word/header1.xml',
            '<w:hdr><w:p><w:r><w:t>{{counterparty.name}}</w:t></w:r></w:p></w:hdr>',
        );

        $info = $this->inspector->inspect($contents, 'blank.docx');

        $this->assertSame(['document.number', 'counterparty.name'], $info->keys);
    }

    public function testNonOfficeFileIsRejected(): void
    {
        $this->expectException(DocumentTemplateUnsupportedTypeException::class);

        $this->inspector->inspect('Это обычный текст, а не Office.', 'note.txt');
    }

    public function testEmptyFileIsRejected(): void
    {
        $this->expectException(DocumentTemplateUnsupportedTypeException::class);

        $this->inspector->inspect('', 'empty.docx');
    }

    public function testZipWithoutOfficeRootIsRejected(): void
    {
        // zip есть, но это не Office: нет ни `word/document.xml`, ни `xl/workbook.xml`.
        $this->expectException(DocumentTemplateUnsupportedTypeException::class);

        $this->inspector->inspect($this->plainZip(['hello.txt' => 'hello']), 'archive.zip');
    }

    public function testBrokenArchiveIsRejected(): void
    {
        $this->expectException(DocumentTemplateInvalidDocumentException::class);

        $this->inspector->inspect("PK\x03\x04\x00\x00broken", 'broken.docx');
    }

    public function testCorruptedDeflateStreamIsRejected(): void
    {
        // Заголовок zip верный, но тело пакетов битое — открыть нельзя.
        $contents = $this->docx('<w:p/>');

        $this->expectException(DocumentTemplateInvalidDocumentException::class);

        $this->inspector->inspect(substr($contents, 0, 40) . str_repeat("\x00", 200), 'broken.docx');
    }

    public function testExtensionForMime(): void
    {
        // Без точки: точку ставит сервис при сборке пути в хранилище.
        $this->assertSame('docx', $this->inspector->extensionFor(OfficeTemplateRenderer::MIME_DOCX));
        $this->assertSame('xlsx', $this->inspector->extensionFor(OfficeTemplateRenderer::MIME_XLSX));
    }

    /**
     * Минимальный DOCX: обязательные части пакета + `word/document.xml`.
     */
    private function docx(string $body): string
    {
        return $this->zip([
            '[Content_Types].xml' => '<?xml version="1.0"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="xml" ContentType="application/xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="officeDocument" Target="word/document.xml"/>'
                . '</Relationships>',
            'word/document.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                . '<w:document xmlns:w="w"><w:body>' . $body . '</w:body></w:document>',
        ]);
    }

    /**
     * Минимальный XLSX: обязательные части пакета + `xl/workbook.xml`.
     */
    private function xlsx(string $strings): string
    {
        return $this->zip([
            '[Content_Types].xml' => '<?xml version="1.0"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="xml" ContentType="application/xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets/></workbook>',
            'xl/sharedStrings.xml' => '<?xml version="1.0"?><sst>' . $strings . '</sst>',
        ]);
    }

    /** @param array<string, string> $parts */
    private function zip(array $parts): string
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-template-test-');
        $this->assertIsString($path);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));

        foreach ($parts as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();
        $contents = file_get_contents($path);
        unlink($path);
        $this->assertIsString($contents);

        return $contents;
    }

    private function appendPart(string $contents, string $name, string $part): string
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-template-test-');
        $this->assertIsString($path);
        file_put_contents($path, $contents);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $zip->addFromString($name, $part);
        $zip->close();

        $result = file_get_contents($path);
        unlink($path);
        $this->assertIsString($result);

        return $result;
    }

    /** @param array<string, string> $parts */
    private function plainZip(array $parts): string
    {
        return $this->zip($parts);
    }
}