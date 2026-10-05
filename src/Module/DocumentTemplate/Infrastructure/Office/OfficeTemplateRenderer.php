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

namespace App\Module\DocumentTemplate\Infrastructure\Office;

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException;
use App\Module\DocumentTemplate\Domain\Service\TemplateRendererInterface;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIoFactory;
use PhpOffice\PhpSpreadsheet\Writer\Html as SpreadsheetHtmlWriter;
use PhpOffice\PhpWord\IOFactory as WordIoFactory;
use PhpOffice\PhpWord\Writer\HTML as WordHtmlWriter;
use RuntimeException;
use Throwable;
use ZipArchive;

use function array_keys;
use function file_put_contents;
use function glob;
use function is_dir;
use function mkdir;
use function rename;
use function rmdir;
use function sprintf;
use function sys_get_temp_dir;
use function unlink;
use function uniqid;
use function var_export;

/**
 * Рендер пользовательского шаблона .docx/.xlsx в HTML.
 *
 * ### Схема
 *
 * Файл шаблона распаковывается, в текстовых частях пакета подставляются
 * значения (`OfficeXmlPlaceholderReplacer`), пакет собирается обратно, файл
 * открывается через PhpWord/PhpSpreadsheet и переводится в HTML. PDF из HTML
 * собирает модуль `Pdf`.
 *
 * ### Границы точности (осознанно, LibreOffice в проекте нет)
 *
 * HTML — промежуточный формат, и он передаёт не всё, что умеет OOXML:
 *  - колонтитулы DOCX подставляются в файл, но в HTML не попадают: у
 *    `PhpWord\Writer\Html` нет writer-части для них, `generateContent()` их не
 *    вызывает;
 *  - не переносятся разрывы страниц, колонки, плавающие рамки, диаграммы и
 *    часть стилей.
 *
 * То есть шаблон задаёт состав и порядок блоков документа, а не его
 * пиксельную вёрстку. Все значения при этом подставляются полностью и
 * экранируются.
 */
final readonly class OfficeTemplateRenderer implements TemplateRendererInterface
{
    public const MIME_DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public const MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const READER_DOCX = 'Word2007';

    public function __construct(
        private OfficeXmlPlaceholderReplacer $replacer,
    ) {
    }

    public function renderToHtml(string $fileContents, string $mimeType, array $values): string
    {
        $directory = $this->makeTempDirectory();

        try {
            $path = sprintf('%s/template%s', $directory, self::extension($mimeType));

            if (file_put_contents($path, $fileContents) === false) {
                throw new RuntimeException('Failed to write template to temporary file.');
            }

            $this->fillPlaceholders($path, $values);

            return $mimeType === self::MIME_DOCX
                ? $this->docxToHtml($path)
                : $this->xlsxToHtml($path);
        } catch (DocumentTemplateRenderFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw DocumentTemplateRenderFailedException::fromThrowable($exception);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    /**
     * Пересобирает пакет с подставленными значениями. Исходник не меняется:
     * PhpWord/PhpSpreadsheet читают файл, а не память, поэтому собираем новый.
     *
     * @param array<string, string> $values
     */
    private function fillPlaceholders(string $path, array $values): void
    {
        $source = new ZipArchive();

        if ($source->open($path) !== true) {
            throw new RuntimeException('Template is not a readable ZIP/OOXML package.');
        }

        $entries = [];

        for ($index = 0; $index < $source->numFiles; ++$index) {
            $name = $source->getNameIndex($index);
            $contents = $source->getFromIndex($index);

            if ($name === false || $contents === false) {
                continue;
            }

            $entries[$name] = $contents;
        }

        $source->close();

        foreach (array_keys($entries) as $name) {
            if ($this->replacer->isTextPart($name)) {
                $entries[$name] = $this->replacer->replaceInPart($entries[$name], $values);
            }
        }

        $filledPath = $path . '.filled';
        $target = new ZipArchive();

        if ($target->open($filledPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Failed to create filled template package.');
        }

        foreach ($entries as $name => $contents) {
            $target->addFromString($name, $contents);
        }

        $target->close();

        if (!rename($filledPath, $path)) {
            throw new RuntimeException('Failed to replace template with filled copy.');
        }
    }

    private function docxToHtml(string $path): string
    {
        $phpWord = WordIoFactory::load($path, self::READER_DOCX);
        $writer = new WordHtmlWriter($phpWord);

        return $writer->getContent();
    }

    private function xlsxToHtml(string $path): string
    {
        $spreadsheet = SpreadsheetIoFactory::load($path);
        $writer = new SpreadsheetHtmlWriter($spreadsheet);

        return $writer->generateHTMLAll();
    }

    private static function extension(string $mimeType): string
    {
        return $mimeType === self::MIME_DOCX ? '.docx' : '.xlsx';
    }

    private function makeTempDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/finik-template-' . uniqid('', true);

        if (!mkdir($directory, 0o770, true) && !is_dir($directory)) {
            throw new RuntimeException(
                sprintf('Failed to create temporary directory %s.', var_export($directory, true)),
            );
        }

        return $directory;
    }

    private function removeDirectory(string $directory): void
    {
        /** @var list<string>|false $items */
        $items = glob($directory . '/*');

        foreach ($items === false ? [] : $items as $item) {
            if (is_dir($item)) {
                $this->removeDirectory($item);
                continue;
            }

            unlink($item);
        }

        rmdir($directory);
    }
}