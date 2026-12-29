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

namespace App\Module\DocumentTemplate\Application\Service;

use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateNotFoundException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateNotSelectableException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateTooLargeException;
use App\Module\DocumentTemplate\Domain\Exception\MultipleTemplatesException;
use App\Module\DocumentTemplate\Domain\Exception\NoActiveTemplateException;
use App\Module\DocumentTemplate\Domain\ValueObject\RenderedDocument;
use App\Module\DocumentTemplate\Domain\ValueObject\TemplateUpload;
use App\Module\DocumentTemplate\Domain\ValueObject\TemplateUploadResult;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

/**
 * Прикладные сценарии модуля шаблонов документов (API настроек).
 *
 * Генерация PDF из шаблона живёт не здесь, а в модуле `Pdf`: он запрашивает
 * разрешённый шаблон через {@see self::resolveTemplate()} и обращается к рендереру.
 * Этот сервис отвечает за управление шаблонами: загрузку файла, его проверку,
 * хранение и активацию.
 */
interface DocumentTemplateServiceInterface
{
    /** Максимальный размер файла шаблона — 10 МБ (как и у вложений). */
    public const MAX_FILE_SIZE = 10_485_760;

    /** MIME-тип DOCX-шаблона. */
    public const DOCX_MIME_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    /** MIME-тип HTML-шаблона. */
    public const HTML_MIME_TYPE = 'text/html';

    /**
     * @return PaginatedResult<DocumentTemplate>
     */
    public function listTemplates(
        PaginationParams $params,
        ?string $documentType = null,
        ?bool $isActive = null,
    ): PaginatedResult;

    /** @throws DocumentTemplateNotFoundException */
    public function getTemplate(int $id): DocumentTemplate;

    /**
     * Возвращает шаблон, из которого нужно печатать документ.
     *
     * Без `$templateId` используется единственный активный шаблон типа. Если
     * активного шаблона нет или активных несколько, выбрасывается исключение
     * с данными для выбора шаблона на клиенте.
     *
     * @throws NoActiveTemplateException
     * @throws MultipleTemplatesException
     * @throws DocumentTemplateNotSelectableException
     */
    public function resolveTemplate(string $documentType, ?int $templateId = null): DocumentTemplate;

    /**
     * Загрузка шаблона: проверка по содержимому, запись в хранилище, карточка в БД.
     *
     * @throws DocumentTemplateTooLargeException файл больше {@see self::MAX_FILE_SIZE}
     * @throws DocumentTemplateInvalidDocumentException не DOCX/XLSX/HTML, битый пакет или небезопасный HTML
     */
    public function createTemplate(TemplateUpload $upload): TemplateUploadResult;

    /** @throws DocumentTemplateNotFoundException */
    public function renameTemplate(int $id, string $name): DocumentTemplate;

    /**
     * Смена типа документа.
     *
     * Активность при этом снимается: переименованный шаблон не должен молча
     * остаться активным для нового типа — решение принимает пользователь явно.
     *
     * @throws DocumentTemplateNotFoundException
     */
    public function changeDocumentType(int $id, DocumentType $documentType): DocumentTemplate;

    /**
     * Замена файла шаблона на новую версию; прежний файл удаляется из хранилища.
     *
     * @throws DocumentTemplateNotFoundException
     * @throws DocumentTemplateTooLargeException
     * @throws DocumentTemplateInvalidDocumentException
     */
    public function replaceTemplateFile(
        int $id,
        TemplateUpload $upload,
        ?bool $isActive = null,
    ): TemplateUploadResult;

    /** Включение шаблона: он становится единственным активным для своего типа. */
    public function activateTemplate(int $id): DocumentTemplate;

    /** Снятие активности — на этот тип снова печатается встроенная форма. */
    public function deactivateTemplate(int $id): DocumentTemplate;

    public function deleteTemplate(int $id): void;

    /** Содержимое файла шаблона для скачивания. */
    public function downloadTemplate(int $id): string;

    /**
     * DOCX-рендер шаблона по требованию: бинарь не сохраняется.
     *
     * Принимаются только DOCX-шаблоны. Если в файле есть плейсхолдеры, для
     * которых не передано значение, бросается исключение со списком ключей.
     *
     * @param array<string, mixed> $values карта `ключ плейсхолдера → значение`; `items` — строки позиций
     *
     * @throws DocumentTemplateNotFoundException
     * @throws \App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException
     * @throws \App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnknownPlaceholderException
     * @throws \App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateRenderFailedException
     */
    public function renderDocx(
        int $templateId,
        array $values,
        ?string $fileName = null,
    ): RenderedDocument;

    /**
     * Справка по плейсхолдерам: `$documentType === null` — по всем типам сразу.
     *
     * @return array<string, list<array{key: string, label: string, description: string, example: string}>>
     */
    public function placeholders(?DocumentType $documentType = null): array;

    /**
     * Ключи плейсхолдеров файла, которых нет в каталоге типа документа.
     * Неизвестные ключи не запрещают загрузку — пользователь может залить основу
     * формы и дописать её, но API их показывает, чтобы опечатку было видно.
     *
     * @return list<string>
     */
    public function unknownPlaceholders(DocumentType $documentType, string $contents, string $fileName): array;
}