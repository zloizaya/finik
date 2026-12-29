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
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Domain\Service\TemplateRendererInterface;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIoFactory;
use PhpOffice\PhpSpreadsheet\Writer\Html as SpreadsheetHtmlWriter;
use PhpOffice\PhpWord\IOFactory as WordIoFactory;
use PhpOffice\PhpWord\TemplateProcessor;
use PhpOffice\PhpWord\Writer\HTML as WordHtmlWriter;
use RuntimeException;
use Throwable;
use ZipArchive;

use function array_keys;
use function array_merge;
use function count;
use function is_array;
use function is_bool;
use function preg_match_all;
use function array_key_exists;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function is_dir;
use function mkdir;
use function preg_match;
use function preg_replace;
use function rename;
use function rmdir;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function stripos;
use function strlen;
use function substr;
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
 *
 * ### Безопасность: внешние связи вычищаются
 *
 * PhpWord при чтении `w:pict` с `TargetMode="External"` грузит образ по
 * URL напрямую (`Image` → `getimagesize($source)`), то есть .docx может
 * содержать SSRF/чтение локальных файлов (`http://169.254.169.254/…`,
 * `file:///etc/passwd`). Поэтому при пересборке пакета из всех `*.rels`
 * удаляются Relationship с `TargetMode="External"` — reader их просто не
 * увидит. Внутренние картинки (`media/…`) остаются нетронутыми.
 */
final readonly class OfficeTemplateRenderer implements TemplateRendererInterface
{
    public const MIME_DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public const MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const READER_DOCX = 'Word2007';

    /** Лимит распакованного объёма ZIP (DoS «zip bomb»). */
    private const MAX_UNCOMPRESSED_SIZE = 104_857_600;

    /** Лимит числа записей в ZIP-пакете (DoS «zip bomb»). */
    private const MAX_ZIP_ENTRIES = 10_000;

    /** Поля строки табличной части, поддерживаемые в макросах `item.*` / `items.*`. */
    public const ROW_PLACEHOLDER_FIELDS = [
        'index', 'number', 'name', 'productName', 'productId', 'sku', 'unit', 'uom',
        'quantity', 'price', 'price_raw', 'priceMinor', 'amount', 'amount_raw', 'amountMinor',
        'vatRate', 'vat_rate', 'vatAmount', 'vat_amount', 'vatAmount_raw', 'vat_amount_raw',
    ];

    /**
     * Плоские ключи `item.field`/`items.field`, допустимые при наличии строк.
     *
     * @return list<string>
     */
    public static function rowPlaceholderKeys(): array
    {
        $keys = [];
        foreach (['item', 'items'] as $prefix) {
            foreach (self::ROW_PLACEHOLDER_FIELDS as $field) {
                $keys[] = $prefix . '.' . $field;
            }
        }

        return $keys;
    }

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

            $this->fillPlaceholders($path, self::stringifyValues($values));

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
     * DOCX-рендер: возвращает готовый бинарный .docx с подставленными значениями.
     *
     * Плейсхолдеры проекта записываются как `{{key}}`; дополнительно
     * поддерживается синтаксис PhpWord `${key}` — так шаблон можно править
     * и в Word, и старыми средствами PhpWord.
     *
     * @param array<string, mixed> $values
     *
     * @throws DocumentTemplateUnsupportedTypeException не DOCX
     * @throws DocumentTemplateRenderFailedException битый пакет, макросы, ошибка рендера
     */
    public function renderToDocx(string $fileContents, string $mimeType, array $values): string
    {
        if ($mimeType !== self::MIME_DOCX) {
            throw DocumentTemplateUnsupportedTypeException::forMimeType($mimeType);
        }

        $directory = $this->makeTempDirectory();

        try {
            $path = $directory . '/template.docx';

            if (file_put_contents($path, $fileContents) === false) {
                throw new RuntimeException('Failed to write template to temporary file.');
            }

            $this->assertDocxPackage($path);
            $rows = self::rowsFromValues($values);
            $scalarValues = self::stringifyValues($values);
            $placeholderValues = $scalarValues;
            if ($rows !== null) {
                foreach (self::rowSentinels() as $key => $sentinel) {
                    if (!array_key_exists($key, $placeholderValues)) {
                        $placeholderValues[$key] = $sentinel;
                    }
                }
            }
            $this->fillPlaceholders($path, $placeholderValues);
            $this->fillPhpWordMacros($path, $scalarValues, $rows);

            $contents = file_get_contents($path);

            if ($contents === false) {
                throw new RuntimeException('Failed to read rendered DOCX.');
            }

            return $contents;
        } catch (DocumentTemplateUnsupportedTypeException|DocumentTemplateRenderFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw DocumentTemplateRenderFailedException::fromThrowable($exception);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    /**
     * Структурная проверка DOCX и запрет макросов.
     *
     * Макро-включённый документ (`.docm`) — это исполняемый код в файле,
     * который приходит от пользователя; такой шаблон не принимается.
     */
    private function assertDocxPackage(string $path): void
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuntimeException('Template is not a readable ZIP/OOXML package.');
        }

        try {
            if (
                $zip->locateName('[Content_Types].xml') === false
                || $zip->locateName('_rels/.rels') === false
                || $zip->locateName('word/document.xml') === false
            ) {
                throw new RuntimeException('Template is not a complete DOCX package.');
            }

            if ($zip->locateName('word/vbaProject.bin') !== false) {
                throw new RuntimeException('Macro-enabled templates are not allowed.');
            }

            $contentTypes = $zip->getFromName('[Content_Types].xml');

            if ($contentTypes !== false && stripos($contentTypes, 'macroEnabled') !== false) {
                throw new RuntimeException('Macro-enabled templates are not allowed.');
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Поддержка `${key}` из PhpWord\TemplateProcessor и повторяющихся строк
     * таблицы (макросы `${item.name}`, `${item.quantity}`, ...).
     *
     * `{{key}}` уже заменён `OfficeXmlPlaceholderReplacer`; здесь проход
     * только по макросам PhpWord. Если синтаксиса нет, файл не трогаем.
     *
     * @param array<string, mixed> $values
     * @param list<array<string, string>>|null $rows
     */
    private function fillPhpWordMacros(string $path, array $values, ?array $rows = null): void
    {
        if (!$this->hasPhpWordMacros($path)) {
            return;
        }

        $processor = new TemplateProcessor($path);

        if ($rows !== null) {
            $this->fillPhpWordRows($processor, $rows);
        }

        foreach ($processor->getVariables() as $variable) {
            if (array_key_exists($variable, $values) && !is_array($values[$variable])) {
                $processor->setValue($variable, (string) $values[$variable]);
            }
        }

        $output = $path . '.phpword';
        $processor->saveAs($output);

        if (!rename($output, $path)) {
            throw new RuntimeException('Failed to replace template with PhpWord-rendered copy.');
        }
    }

    /**
     * @param list<array<string, string>> $rows
     */
    private function fillPhpWordRows(TemplateProcessor $processor, array $rows): void
    {
        $variables = $processor->getVariables();
        $prefix = null;
        $anchor = null;
        foreach (['item', 'items'] as $candidate) {
            foreach (self::ROW_PLACEHOLDER_FIELDS as $field) {
                $variable = $candidate . '.' . $field;
                if (in_array($variable, $variables, true)) {
                    $prefix = $candidate;
                    $anchor = $variable;
                    break 2;
                }
            }
        }

        if ($prefix === null || $anchor === null) {
            return;
        }

        try {
            $processor->cloneRow('${' . $anchor . '}', count($rows));
        } catch (Throwable) {
            // Макрос в обычном абзаце, а не в таблице: подставляем первую строку.
            $first = $rows[0] ?? [];
            foreach ($variables as $variable) {
                if (!str_starts_with($variable, $prefix . '.')) {
                    continue;
                }
                $field = substr($variable, strlen($prefix) + 1);
                if (array_key_exists($field, $first)) {
                    $processor->setValue($variable, $first[$field]);
                }
            }

            return;
        }

        foreach ($processor->getVariables() as $variable) {
            if (preg_match('/^(item|items)\.([A-Za-z0-9_]+)#(\d+)$/', $variable, $matches) !== 1) {
                continue;
            }
            $rowIndex = (int) $matches[3] - 1;
            $field = $matches[2];
            $row = $rows[$rowIndex] ?? null;
            if ($row !== null && array_key_exists($field, $row)) {
                $processor->setValue($variable, $row[$field]);
            }
        }
    }

    /**
     * Приводит значения к строкам для OOXML-подстановки. Булевы режимные
     * флаги становятся '1'/'' — как и раньше для прочих значений.
     *
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    private static function stringifyValues(array $values): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            if ($key === '' || is_array($value) || is_object($value)) {
                continue;
            }
            if ($value === null) {
                $result[$key] = '';
            } elseif (is_bool($value)) {
                $result[$key] = $value ? '1' : '';
            } else {
                $result[$key] = (string) $value;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $values
     * @return list<array<string, string>>|null
     */
    private static function rowsFromValues(array $values): ?array
    {
        $raw = $values['items'] ?? null;
        if (!is_array($raw)) {
            return null;
        }

        $rows = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $stringRow = [];
            foreach ($row as $field => $value) {
                $stringRow[(string) $field] = $value === null ? '' : (string) $value;
            }
            $rows[] = $stringRow;
        }

        return $rows;
    }

    /** @return array<string, string> */
    private static function rowSentinels(): array
    {
        $result = [];
        foreach (['item', 'items'] as $prefix) {
            foreach (self::ROW_PLACEHOLDER_FIELDS as $field) {
                $key = $prefix . '.' . $field;
                $result[$key] = '${' . $key . '}';
            }
        }

        return $result;
    }

    /**
     * Есть ли в текстовых частях DOCX синтаксис PhpWord `${key}`.
     */
    private function hasPhpWordMacros(string $path): bool
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            return false;
        }

        try {
            for ($index = 0; $index < $zip->numFiles; ++$index) {
                $name = $zip->getNameIndex($index);

                if ($name === false || preg_match('#^word/(?:document|header\d*|footer\d*|footnotes|endnotes)\.xml$#', $name) !== 1) {
                    continue;
                }

                $part = $zip->getFromIndex($index);

                if ($part !== false && str_contains($part, '${')) {
                    return true;
                }
            }
        } finally {
            $zip->close();
        }

        return false;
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

        if ($source->numFiles > self::MAX_ZIP_ENTRIES) {
            $source->close();
            throw new RuntimeException('Template ZIP has too many entries.');
        }

        $uncompressedSize = 0;

        for ($index = 0; $index < $source->numFiles; ++$index) {
            $name = $source->getNameIndex($index);
            $contents = $source->getFromIndex($index);

            if ($name === false || $contents === false) {
                continue;
            }

            $uncompressedSize += strlen($contents);

            if ($uncompressedSize > self::MAX_UNCOMPRESSED_SIZE) {
                $source->close();
                throw new RuntimeException('Template ZIP uncompressed size exceeds limit.');
            }

            $entries[$name] = $contents;
        }

        $source->close();

        foreach (array_keys($entries) as $name) {
            if ($this->isRelationshipPart($name)) {
                $entries[$name] = $this->stripExternalRelationships($entries[$name]);
                continue;
            }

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

    /** Любой `.rels` внутри папки `_rels` пакета (word, xl, корень `.rels`). */
    private function isRelationshipPart(string $name): bool
    {
        return preg_match('#(?:^|/)_rels/[^/]*\.rels$#', $name) === 1;
    }

    /**
     * Удаляет Relationship с `TargetMode="External"`: внешние картинки и
     * OLE-объекты иначе читаются reader'ом по URL/файловому пути (SSRF,
     * чтение локальных файлов). Гиперссылки тоже вычищаются — в печатной
     * форме они не нужны. Порядок атрибутов и вид кавычек не важны
     * (lookahead по `TargetMode`).
     */
    private function stripExternalRelationships(string $contents): string
    {
        $stripped = preg_replace(
            '#<Relationship\b(?=[^>]*\bTargetMode\s*=\s*["\']External["\'])[^>]*?(?:/>|></Relationship>)#iu',
            '',
            $contents,
        );

        return $stripped ?? $contents;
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
