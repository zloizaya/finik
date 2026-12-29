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

use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Domain\Service\TemplateInspectorInterface;
use App\Module\DocumentTemplate\Domain\ValueObject\OfficeTemplateInfo;
use RuntimeException;
use ZipArchive;

use function array_keys;
use function file_put_contents;
use function sprintf;
use function str_starts_with;
use function strlen;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * Проверка загруженного файла шаблона.
 *
 * Тип определяется по СОДЕРЖИМОМУ (это OOXML-архив — zip с обязательной
 * `[Content_Types].xml` и каталогом `word/` либо `xl/`), а не по расширению и не
 * по заголовку `Content-Type` из браузера: и то и другое задаёт клиент. Это тот
 * же приём, что в модуле `Attachment`.
 */
final class OfficeTemplateInspector implements TemplateInspectorInterface
{
    private const REQUIRED_PARTS = [
        '[Content_Types].xml',
        '_rels/.rels',
    ];

    /** Корневой элемент пакета: `word/` у DOCX, `xl/` у XLSX. */
    private const DOCX_MAIN_PART = 'word/document.xml';

    private const XLSX_MAIN_PART = 'xl/workbook.xml';

    public function __construct(
        private OfficeXmlPlaceholderReplacer $replacer,
    ) {
    }

    /**
     * Валидирует содержимое файла и собирает справку по шаблону.
     *
     * @throws DocumentTemplateUnsupportedTypeException не OOXML
     * @throws DocumentTemplateInvalidDocumentException повреждённый пакет
     */
    public function inspect(string $fileContents, string $fileName = 'template'): OfficeTemplateInfo
    {
        $mimeType = $this->detectMimeType($fileContents, $fileName);
        $zip = $this->open($fileContents, $fileName);

        try {
            $this->assertStructure($zip, $mimeType);

            $keys = [];
            $partCount = 0;

            for ($index = 0; $index < $zip->numFiles; ++$index) {
                $name = $zip->getNameIndex($index);

                if ($name === false || !$this->replacer->isTextPart($name)) {
                    continue;
                }

                $part = $zip->getFromIndex($index);

                if ($part === false) {
                    continue;
                }

                ++$partCount;
                foreach ($this->replacer->extractKeys($part) as $key) {
                    $keys[$key] = true;
                }
            }

            return new OfficeTemplateInfo(
                $mimeType,
                array_keys($keys),
                $partCount,
            );
        } finally {
            $zip->close();
        }
    }

    /**
     * MIME-тип по содержимому: DOCX или XLSX, иначе исключение.
     *
     * @throws DocumentTemplateUnsupportedTypeException
     * @throws DocumentTemplateInvalidDocumentException
     */
    public function detectMimeType(string $fileContents, string $fileName = 'template'): string
    {
        if (strlen($fileContents) === 0 || !str_starts_with($fileContents, "PK\x03\x04")) {
            throw DocumentTemplateUnsupportedTypeException::forExtension(['docx', 'xlsx']);
        }

        $zip = $this->open($fileContents, $fileName);

        try {
            $hasWord = $zip->locateName(self::DOCX_MAIN_PART) !== false;
            $hasExcel = $zip->locateName(self::XLSX_MAIN_PART) !== false;

            if ($hasWord === $hasExcel) {
                // Ни того, ни другого — не наш OOXML; оба сразу — не бывает.
                throw DocumentTemplateUnsupportedTypeException::forExtension(['docx', 'xlsx']);
            }

            return $hasWord ? OfficeTemplateRenderer::MIME_DOCX : OfficeTemplateRenderer::MIME_XLSX;
        } finally {
            $zip->close();
        }
    }

    /**
     * Расширение файла для mime-типа — его использует сервис при сборке
     * технического пути в хранилище.
     */
    public function extensionFor(string $mimeType): string
    {
        if ($mimeType === OfficeTemplateRenderer::MIME_DOCX) {
            return 'docx';
        }
        if ($mimeType === OfficeTemplateRenderer::MIME_XLSX) {
            return 'xlsx';
        }

        throw DocumentTemplateUnsupportedTypeException::forMimeType($mimeType);
    }

    /** @throws DocumentTemplateInvalidDocumentException */
    private function assertStructure(ZipArchive $zip, string $mimeType): void
    {
        foreach (self::REQUIRED_PARTS as $required) {
            if ($zip->locateName($required) === false) {
                throw DocumentTemplateInvalidDocumentException::missingPart($required);
            }
        }

        $mainPart = $mimeType === OfficeTemplateRenderer::MIME_DOCX
            ? self::DOCX_MAIN_PART
            : self::XLSX_MAIN_PART;

        if ($zip->locateName($mainPart) === false) {
            throw DocumentTemplateInvalidDocumentException::missingPart($mainPart);
        }
    }

    /** @throws DocumentTemplateInvalidDocumentException */
    private function open(string $fileContents, string $fileName): ZipArchive
    {
        $zip = new ZipArchive();

        // Дамп во временный файл: ZipArchive читает поток, а не строку.
        $path = tempnam(sys_get_temp_dir(), 'finik-office-');

        if ($path === false || file_put_contents($path, $fileContents) === false) {
            throw new RuntimeException('Failed to buffer template for inspection.');
        }

        $opened = $zip->open($path);

        if ($opened !== true) {
            unlink($path);

            throw DocumentTemplateInvalidDocumentException::notAnArchive(
                sprintf('%s (zip error %d)', $fileName, (int) $opened),
            );
        }

        // Файл нужен только на время открытия — удаляем сразу (POSIX держит inode).
        unlink($path);

        return $zip;
    }
}