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

namespace App\Module\DocumentTemplate\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\DocumentTemplate\Api\Presenter\DocumentTemplatePresenter;
use App\Module\DocumentTemplate\Application\Service\DocumentTemplateServiceInterface;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateNotFoundException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateTooLargeException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Domain\ValueObject\TemplateUpload;
use App\Module\DocumentTemplate\Domain\ValueObject\TemplateUploadResult;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\RuleInterface;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function in_array;
use function is_array;
use function is_bool;
use function is_scalar;
use function rawurlencode;
use function str_replace;
use function strtolower;
use function strlen;

/**
 * Управление пользовательскими шаблонами печатных форм.
 *
 * Доступ только для администратора: шаблон влияет на бланк, который уходит
 * контрагентам, и на его основе формируются PDF по всем документам вида.
 */
final readonly class DocumentTemplateController
{
    public function __construct(
        private DocumentTemplateServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
    ) {
    }

    #[OA\Get(
        path: '/document-templates',
        summary: 'Список шаблонов документов',
        tags: ['DocumentTemplate'],
        parameters: [
            new OA\Parameter(name: 'documentType', in: 'query', schema: new OA\Schema(type: 'string', enum: ['invoice', 'act', 'contract', 'vat-invoice', 'dividend-decision', 'reconciliation-statement', 'upd', 'torg12', 'ttn', 'other'])),
            new OA\Parameter(name: 'isActive', in: 'query', schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница шаблонов'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        /** @var array<string, list<RuleInterface>> $rules */
        $rules = [
            ...PaginationParams::rules(),
            'documentType' => [new In(DocumentType::values(), skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ];

        $result = $this->validator->validate($query, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $templates = $this->service->listTemplates(
            PaginationParams::fromQuery($query),
            isset($query['documentType']) ? (string) $query['documentType'] : null,
            isset($query['isActive']) ? $this->toBool($query['isActive']) : null,
        );

        return $this->responseFactory->paginated($templates, new DocumentTemplatePresenter());
    }

    #[OA\Get(
        path: '/document-templates/placeholders',
        summary: 'Справочник плейсхолдеров шаблона',
        description: 'Ключи вида {{ключ}}, доступные в шаблонах. Без documentType — по всем видам документов.',
        tags: ['DocumentTemplate'],
        parameters: [
            new OA\Parameter(name: 'documentType', in: 'query', schema: new OA\Schema(type: 'string', enum: ['invoice', 'act', 'contract', 'vat-invoice', 'dividend-decision', 'reconciliation-statement', 'upd', 'torg12', 'ttn', 'other'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Справочник плейсхолдеров по видам документов'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function placeholders(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'documentType' => [new In(DocumentType::values(), skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $documentType = isset($query['documentType'])
            ? DocumentType::from((string) $query['documentType'])
            : null;

        return $this->responseFactory->success($this->service->placeholders($documentType));
    }

    #[OA\Get(
        path: '/document-templates/{id}',
        summary: 'Карточка шаблона',
        tags: ['DocumentTemplate'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Карточка шаблона'),
            new OA\Response(response: 404, description: 'Шаблон не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $template = $this->service->getTemplate($id);
        } catch (DocumentTemplateNotFoundException) {
            return $this->responseFactory->notFound('Document template not found.');
        }

        return $this->responseFactory->success($template, new DocumentTemplatePresenter());
    }

    #[OA\Post(
        path: '/document-templates',
        summary: 'Загрузить шаблон',
        description: 'multipart/form-data: file, name, documentType, опционально isActive. Принимаются DOCX, XLSX и HTML (.html/.htm, text/html), тип определяется по содержимому; небезопасный HTML отклоняется. Ответ содержит предупреждения: unknownPlaceholders (ключи, которых нет в справочнике) и withoutPlaceholders.',
        tags: ['DocumentTemplate'],
        requestBody: new OA\RequestBody(
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    type: 'object',
                    required: ['file', 'name', 'documentType'],
                    properties: [
                        new OA\Property(property: 'file', type: 'string', format: 'binary'),
                        new OA\Property(property: 'name', type: 'string', maxLength: 255),
                        new OA\Property(property: 'documentType', type: 'string', enum: ['invoice', 'act', 'contract', 'vat-invoice', 'dividend-decision', 'reconciliation-statement', 'upd', 'torg12', 'ttn', 'other']),
                        new OA\Property(property: 'isActive', type: 'boolean', description: 'Сразу сделать единственным активным для этого вида документа'),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Шаблон загружен'),
            new OA\Response(response: 413, description: 'Файл больше лимита 10 МБ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или неподдерживаемый тип файла', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        /** @var array<string, list<RuleInterface>> $rules */
        $rules = [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'documentType' => [new Required(), new In(DocumentType::values())],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ];

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $file = $request->getUploadedFiles()['file'] ?? null;

        if (!$file instanceof UploadedFileInterface) {
            return $this->responseFactory->fail(
                '"file" is required.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $userId = $request->getAttribute('userId');

        try {
            $outcome = $this->service->createTemplate(new TemplateUpload(
                (string) $data['name'],
                DocumentType::from((string) $data['documentType']),
                $this->clientFileName($file),
                $this->readContents($file),
                is_scalar($userId) ? (string) $userId : '0',
                isset($data['isActive']) ? $this->toBool($data['isActive']) : false,
            ));
        } catch (DocumentTemplateTooLargeException) {
            return $this->responseFactory->fail(
                'Template file is too large (limit: '
                    . DocumentTemplateServiceInterface::MAX_FILE_SIZE
                    . ' bytes).',
                httpCode: Status::PAYLOAD_TOO_LARGE,
            );
        } catch (DocumentTemplateUnsupportedTypeException | DocumentTemplateInvalidDocumentException) {
            return $this->responseFactory->fail(
                'Template file must be a valid DOCX, XLSX or HTML document.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        // `presentOutcome()` уже отдаёт готовый массив — презентер второй раз
        // применять нельзя: он ждёт сущность и на массиве вернул бы пустоту.
        return $this->responseFactory
            ->success($this->presentOutcome($outcome))
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/document-templates/{id}',
        summary: 'Изменить шаблон',
        description: 'Передаются только те поля, которые меняются: name, documentType, isActive. Файл здесь не принимается — замена версии отдельным эндпоинтом POST /document-templates/{id}/file (multipart PHP разбирается только для POST). Смена documentType снимает активность, isActive: true активирует шаблон (прежний активный этого вида гаснет). Без полей — 422.',
        tags: ['DocumentTemplate'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'documentType', type: 'string', enum: ['invoice', 'act', 'contract', 'vat-invoice', 'dividend-decision', 'reconciliation-statement', 'upd', 'torg12', 'ttn', 'other']),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Шаблон изменён'),
            new OA\Response(response: 404, description: 'Шаблон не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 413, description: 'Файл больше лимита 10 МБ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или неподдерживаемый тип файла', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        // Файл шаблона меняется отдельным эндпоинтом `POST .../{id}/file`:
        // multipart-тело PHP разбирает только для POST, поэтому в PATCH такой
        // запрос молча игнорировался бы.
        // Правила собираются по наличию полей: пустая строка в `name` обязана
        // валидироваться, а отсутствующее поле — нет (иначе `skipOnEmpty`
        // проглотил бы и пустую строку тоже).
        /** @var array<string, list<RuleInterface>> $rules */
        $rules = [];

        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 255)];
        }

        if (array_key_exists('documentType', $data)) {
            $rules['documentType'] = [new In(DocumentType::values())];
        }

        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }

        if ($rules !== []) {
            $result = $this->validator->validate($data, $rules);

            if (!$result->isValid()) {
                return $this->responseFactory->failValidation($result);
            }
        }

        if ($rules === []) {
            return $this->responseFactory->fail(
                'Nothing to update: pass name, documentType or isActive.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $template = $this->service->getTemplate($id);

            if (isset($data['name'])) {
                $template = $this->service->renameTemplate($id, (string) $data['name']);
            }

            if (isset($data['documentType'])) {
                $template = $this->service->changeDocumentType(
                    $id,
                    DocumentType::from((string) $data['documentType']),
                );
            }

            if (isset($data['isActive'])) {
                $template = $this->toBool($data['isActive'])
                    ? $this->service->activateTemplate($id)
                    : $this->service->deactivateTemplate($id);
            }
        } catch (DocumentTemplateNotFoundException) {
            return $this->responseFactory->notFound('Document template not found.');
        } catch (DocumentTemplateTooLargeException) {
            return $this->responseFactory->fail(
                'Template file is too large (limit: '
                    . DocumentTemplateServiceInterface::MAX_FILE_SIZE
                    . ' bytes).',
                httpCode: Status::PAYLOAD_TOO_LARGE,
            );
        } catch (DocumentTemplateUnsupportedTypeException | DocumentTemplateInvalidDocumentException) {
            return $this->responseFactory->fail(
                'Template file must be a valid DOCX, XLSX or HTML document.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($template, new DocumentTemplatePresenter());
    }

    /**
     * Замена файла шаблона: отдельный эндпоинт, потому что multipart-тело PHP
     * разбирает только для POST — в PATCH `$_FILES` пуст, и запрос вышел бы
     * «успешным» ни с чем.
     */
    #[OA\Post(
        path: '/document-templates/{id}/file',
        summary: 'Заменить файл шаблона',
        description: 'multipart/form-data: file (обязателен), опционально name и isActive. Новая версия вытесняет прежнюю (прежний файл удаляется из хранилища), а активность сохраняется, если isActive не передан. Ответ содержит предупреждения о плейсхолдерах, как и при загрузке.',
        tags: ['DocumentTemplate'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    type: 'object',
                    properties: [
                        new OA\Property(property: 'name', type: 'string', maxLength: 255),
                        new OA\Property(property: 'isActive', type: 'boolean'),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Файл заменён'),
            new OA\Response(response: 404, description: 'Шаблон не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 413, description: 'Файл больше лимита 10 МБ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Файл не передан, слишком большой или неподдерживаемый тип', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function replaceFile(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        /** @var array<string, list<RuleInterface>> $rules */
        $rules = [];

        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 255)];
        }

        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }

        if ($rules !== []) {
            $result = $this->validator->validate($data, $rules);

            if (!$result->isValid()) {
                return $this->responseFactory->failValidation($result);
            }
        }

        $file = $request->getUploadedFiles()['file'] ?? null;

        if (!$file instanceof UploadedFileInterface) {
            return $this->responseFactory->fail(
                '"file" is required.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $template = $this->service->getTemplate($id);
            $outcome = $this->service->replaceTemplateFile(
                $id,
                new TemplateUpload(
                    isset($data['name']) ? (string) $data['name'] : $template->getName(),
                    $template->getDocumentType(),
                    $this->clientFileName($file),
                    $this->readContents($file),
                    $template->getUploadedBy(),
                ),
                isset($data['isActive']) ? $this->toBool($data['isActive']) : null,
            );
        } catch (DocumentTemplateNotFoundException) {
            return $this->responseFactory->notFound('Document template not found.');
        } catch (DocumentTemplateTooLargeException) {
            return $this->responseFactory->fail(
                'Template file is too large (limit: '
                    . DocumentTemplateServiceInterface::MAX_FILE_SIZE
                    . ' bytes).',
                httpCode: Status::PAYLOAD_TOO_LARGE,
            );
        } catch (DocumentTemplateUnsupportedTypeException | DocumentTemplateInvalidDocumentException) {
            return $this->responseFactory->fail(
                'Template file must be a valid DOCX, XLSX or HTML document.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($this->presentOutcome($outcome));
    }

    #[OA\Get(
        path: '/document-templates/{id}/download',
        summary: 'Скачать файл шаблона',
        tags: ['DocumentTemplate'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Файл шаблона', content: new OA\MediaType(mediaType: 'application/octet-stream')),
            new OA\Response(response: 404, description: 'Шаблон или файл не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function download(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $template = $this->service->getTemplate($id);
            $contents = $this->service->downloadTemplate($id);
        } catch (DocumentTemplateNotFoundException) {
            return $this->responseFactory->notFound('Document template not found.');
        } catch (Throwable) {
            // Файл записи потерян — шаблон не годен для печати.
            return $this->responseFactory->notFound('Document template file not found.');
        }

        $fileName = $template->getFileName();
        $asciiName = str_replace(['"', "\r", "\n"], '', $fileName);

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($contents);

        return $response
            ->withHeader('Content-Type', $template->getMimeType())
            ->withHeader('Content-Length', (string) strlen($contents))
            ->withHeader(
                'Content-Disposition',
                'attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($fileName),
            );
    }

    #[OA\Delete(
        path: '/document-templates/{id}',
        summary: 'Удалить шаблон',
        tags: ['DocumentTemplate'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Шаблон удалён'),
            new OA\Response(response: 404, description: 'Шаблон не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->deleteTemplate($id);
        } catch (DocumentTemplateNotFoundException) {
            return $this->responseFactory->notFound('Document template not found.');
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    /**
     * Ответ загрузки: карточка шаблона + предупреждения о плейсхолдерах.
     */
    private function presentOutcome(TemplateUploadResult $outcome): array
    {
        return [
            'template' => (new DocumentTemplatePresenter())->present($outcome->template),
            'unknownPlaceholders' => $outcome->unknownPlaceholders,
            'withoutPlaceholders' => $outcome->withoutPlaceholders,
        ];
    }

    /** Имя файла от клиента может быть пустым — подставляем техническое. */
    private function clientFileName(UploadedFileInterface $file): string
    {
        return $file->getClientFilename() ?? 'template';
    }

    /**
     * Разбор булева значения запроса/тела: `true/false`, `1/0`, `on/off`, `yes/no`.
     */
    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return !in_array(strtolower((string) $value), ['false', 'off', 'no', '0', ''], true);
    }

    private function readContents(UploadedFileInterface $file): string
    {
        $contents = $file->getStream()->getContents();

        if ($contents === '') {
            throw DocumentTemplateInvalidDocumentException::notAnArchive($this->clientFileName($file));
        }

        return $contents;
    }
}