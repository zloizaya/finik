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
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateNotFoundException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateTooLargeException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnknownPlaceholderException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Domain\Repository\DocumentTemplateRepositoryInterface;
use App\Module\DocumentTemplate\Domain\Service\DocumentTemplateResolver;
use App\Module\DocumentTemplate\Domain\Service\PlaceholderCatalogInterface;
use App\Module\DocumentTemplate\Domain\Service\TemplateInspectorInterface;
use App\Module\DocumentTemplate\Domain\Service\TemplateRendererInterface;
use App\Module\DocumentTemplate\Domain\Service\TemplateStorageInterface;
use App\Module\DocumentTemplate\Domain\ValueObject\OfficeTemplateInfo;
use App\Module\DocumentTemplate\Domain\ValueObject\RenderedDocument;
use App\Module\DocumentTemplate\Domain\ValueObject\TemplateUpload;
use App\Module\DocumentTemplate\Domain\ValueObject\TemplateUploadResult;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateRenderer;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

use function array_diff;
use function array_keys;
use function array_values;
use function basename;
use function bin2hex;
use function date;
use function is_array;
use function is_bool;
use function preg_replace;
use function random_bytes;
use function sprintf;
use function str_ends_with;
use function strtolower;
use function trim;

final readonly class DocumentTemplateService implements DocumentTemplateServiceInterface
{
    /** Режимные флаги HTML-шаблонов, не входящие в точечный каталог. */
    private const HTML_MODE_KEYS = ['forPDF', 'forPRINT'];

    public function __construct(
        private DocumentTemplateRepositoryInterface $repository,
        private TemplateStorageInterface $storage,
        private TemplateInspectorInterface $inspector,
        private PlaceholderCatalogInterface $catalog,
        private TemplateRendererInterface $renderer,
        private DocumentTemplateResolver $resolver,
    ) {
    }

    public function listTemplates(
        PaginationParams $params,
        ?string $documentType = null,
        ?bool $isActive = null,
    ): PaginatedResult {
        return $this->repository->findPage($params, $documentType, $isActive);
    }

    public function getTemplate(int $id): DocumentTemplate
    {
        $template = $this->repository->findById($id);

        if ($template === null) {
            throw DocumentTemplateNotFoundException::forId($id);
        }

        return $template;
    }

    public function resolveTemplate(string $documentType, ?int $templateId = null): DocumentTemplate
    {
        return $this->resolver->resolve($documentType, $templateId);
    }

    public function createTemplate(TemplateUpload $upload): TemplateUploadResult
    {
        $info = $this->inspectUpload($upload);
        $relativePath = $this->buildStoragePath($upload->documentType, $info->mimeType);

        $this->storage->write($relativePath, $upload->contents);

        $template = new DocumentTemplate(
            $upload->name,
            $upload->documentType,
            $upload->fileName,
            $info->mimeType,
            $upload->size(),
            $relativePath,
            $upload->uploadedBy,
        );

        if ($upload->isActive) {
            $template->activate();
        }

        // Активность снимается до сохранения карточки: карточка ещё без id, поэтому
        // она не попадает в выборку и не мешает сама себе.
        if ($upload->isActive) {
            $this->deactivateSiblings($template);
        }

        $this->repository->save($template);

        return $this->result($template, $info);
    }

    public function renameTemplate(int $id, string $name): DocumentTemplate
    {
        $template = $this->getTemplate($id);
        $template->changeName($name);
        $this->repository->save($template);

        return $template;
    }

    public function changeDocumentType(int $id, DocumentType $documentType): DocumentTemplate
    {
        $template = $this->getTemplate($id);

        if ($template->getDocumentType() === $documentType) {
            return $template;
        }

        $template->changeDocumentType($documentType);
        // Тип сменился — активность снимаем: решение «печатать по этому шаблону
        // нового вида документов» пользователь принимает отдельным действием.
        $template->deactivate();
        $this->repository->save($template);

        return $template;
    }

    public function replaceTemplateFile(
        int $id,
        TemplateUpload $upload,
        ?bool $isActive = null,
    ): TemplateUploadResult {
        $template = $this->getTemplate($id);
        $info = $this->inspectUpload($upload);
        $relativePath = $this->buildStoragePath($template->getDocumentType(), $info->mimeType);

        $this->storage->write($relativePath, $upload->contents);

        $previousPath = $template->replaceFile(
            $upload->fileName,
            $info->mimeType,
            $upload->size(),
            $relativePath,
        );

        if ($upload->name !== '') {
            $template->changeName($upload->name);
        }

        if ($isActive !== null) {
            $isActive ? $template->activate() : $template->deactivate();
        }

        $this->repository->save($template);

        // Прежний файл удаляем только после сохранения карточки: при откате БД
        // шаблон остался бы битым — в хранилище уже нет нужного файла.
        if ($previousPath !== $relativePath) {
            $this->storage->delete($previousPath);
        }

        if ($isActive === true) {
            $this->deactivateSiblings($template);
        }

        return $this->result($template, $info);
    }

    public function activateTemplate(int $id): DocumentTemplate
    {
        $template = $this->getTemplate($id);

        if (!$template->isActive()) {
            $template->activate();
            $this->repository->save($template);
        }

        $this->deactivateSiblings($template);

        return $template;
    }

    public function deactivateTemplate(int $id): DocumentTemplate
    {
        $template = $this->getTemplate($id);

        if ($template->isActive()) {
            $template->deactivate();
            $this->repository->save($template);
        }

        return $template;
    }

    public function deleteTemplate(int $id): void
    {
        $template = $this->getTemplate($id);
        $path = $template->getStoragePath();

        $this->repository->delete($template);
        $this->storage->delete($path);
    }

    public function downloadTemplate(int $id): string
    {
        return $this->storage->read($this->getTemplate($id)->getStoragePath());
    }

    public function renderDocx(int $templateId, array $values, ?string $fileName = null): RenderedDocument
    {
        $template = $this->getTemplate($templateId);
        $contents = $this->storage->read($template->getStoragePath());
        $info = $this->inspector->inspect($contents, $template->getFileName());

        if ($info->mimeType !== OfficeTemplateRenderer::MIME_DOCX) {
            throw DocumentTemplateUnsupportedTypeException::forMimeType($info->mimeType);
        }

        $stringValues = $this->stringValues($values);
        $rows = $this->structuredRows($values);
        $knownKeys = array_keys($stringValues);
        if ($rows !== null) {
            $knownKeys = [...$knownKeys, ...OfficeTemplateRenderer::rowPlaceholderKeys()];
        }
        $unknown = array_values(array_diff($info->keys, $knownKeys));

        if ($unknown !== []) {
            throw DocumentTemplateUnknownPlaceholderException::forKeys($unknown);
        }

        $renderValues = $stringValues;
        if ($rows !== null) {
            $renderValues['items'] = $rows;
        }

        return new RenderedDocument(
            $this->renderer->renderToDocx($contents, $info->mimeType, $renderValues),
            $info->mimeType,
            $this->resolveFileName($fileName, $template),
        );
    }

    public function placeholders(?DocumentType $documentType = null): array
    {
        $types = $documentType === null ? DocumentType::templateCases() : [$documentType];
        $result = [];

        foreach ($types as $type) {
            $definitions = [];

            foreach ($this->catalog->definitions($type) as $definition) {
                $definitions[] = $definition->toArray();
            }

            $result[$type->value] = $definitions;
        }

        return $result;
    }

    public function unknownPlaceholders(
        DocumentType $documentType,
        string $contents,
        string $fileName,
    ): array {
        $info = $this->inspector->inspect($contents, $fileName);

        return $this->diffFromCatalog($documentType, $info->keys);
    }

    /**
     * Проверка загрузки: лимит размера, формат и структура пакета.
     *
     * @throws DocumentTemplateTooLargeException
     */
    private function inspectUpload(TemplateUpload $upload): OfficeTemplateInfo
    {
        $size = $upload->size();

        if ($size > DocumentTemplateServiceInterface::MAX_FILE_SIZE) {
            throw DocumentTemplateTooLargeException::forSize(
                $size,
                DocumentTemplateServiceInterface::MAX_FILE_SIZE,
            );
        }

        return $this->inspector->inspect($upload->contents, $upload->fileName);
    }

    private function result(DocumentTemplate $template, OfficeTemplateInfo $info): TemplateUploadResult
    {
        return new TemplateUploadResult(
            $template,
            $this->diffFromCatalog($template->getDocumentType(), $info->keys),
            $info->withoutPlaceholders(),
        );
    }

    /**
     * Ключи из файла, отсутствующие в каталоге типа документа.
     *
     * @param list<string> $keysInFile
     * @return list<string>
     */
    private function diffFromCatalog(DocumentType $documentType, array $keysInFile): array
    {
        if ($keysInFile === []) {
            return [];
        }

        $known = [...$this->catalog->keys($documentType), ...self::HTML_MODE_KEYS];

        return array_values(array_diff($keysInFile, $known));
    }

    /**
     * Снимает активность со всех прочих шаблонов типа — инвариант
     * «активен ровно один на тип». Сохранение делает вызывающий код.
     */
    private function deactivateSiblings(DocumentTemplate $template): void
    {
        $siblings = $this->repository->deactivateOthers(
            $template->getDocumentType()->value,
            $template->getId(),
        );

        foreach ($siblings as $sibling) {
            $this->repository->save($sibling);
        }
    }

    /**
     * Приводит значения к строковому виду: рендерер подставляет только строки.
     *
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    private function stringValues(array $values): array
    {
        $result = [];

        foreach ($values as $key => $value) {
            if ($key === '' || is_array($value)) {
                continue;
            }

            if ($value === null) {
                $result[$key] = '';
                continue;
            }

            if (is_bool($value)) {
                $result[$key] = $value ? '1' : '';
                continue;
            }

            $result[$key] = (string) $value;
        }

        return $result;
    }

    /**
     * Строки табличной части (позиции) для повторяющихся плейсхолдеров.
     *
     * @param array<string, mixed> $values
     * @return list<array<string, string>>|null
     */
    private function structuredRows(array $values): ?array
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

    /**
     * Имя файла ответа: явное, иначе имя файла шаблона; расширение всегда .docx.
     */
    private function resolveFileName(?string $fileName, DocumentTemplate $template): string
    {
        $name = $fileName === null || trim($fileName) === ''
            ? $template->getFileName()
            : basename(trim($fileName));

        if (!str_ends_with(strtolower($name), '.docx')) {
            $name = (string) preg_replace('/\.[^.]+$/', '', $name);
            $name = $name === '' ? 'document' : $name;
            $name .= '.docx';
        }

        return $name;
    }

    /**
     * Технический путь в хранилище: `<тип>/<год>/<месяц>/<случайный-id>.<ext>`.
     * Имя файла пользователя в путь не попадает — ни коллизий, ни path traversal.
     */
    private function buildStoragePath(DocumentType $documentType, string $mimeType): string
    {
        return sprintf(
            '%s/%s/%s.%s',
            $documentType->value,
            date('Y/m'),
            bin2hex(random_bytes(16)),
            $this->inspector->extensionFor($mimeType),
        );
    }
}