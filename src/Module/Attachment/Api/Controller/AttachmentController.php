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

namespace App\Module\Attachment\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Attachment\Api\Presenter\AttachmentPresenter;
use App\Module\Attachment\Application\Service\AttachmentService;
use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Attachment\Domain\Exception\AttachmentEntityNotFoundException;
use App\Module\Attachment\Domain\Exception\AttachmentFileMissingException;
use App\Module\Attachment\Domain\Exception\AttachmentFileTooLargeException;
use App\Module\Attachment\Domain\Exception\AttachmentNotFoundException;
use App\Module\Attachment\Domain\Exception\AttachmentUnsupportedTypeException;
use App\Module\Attachment\Domain\Exception\AttachmentUploadFailedException;
use App\Module\Attachment\Domain\Exception\AttachmentValidationException;
use App\Module\Attachment\Domain\Service\AttachmentServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function ctype_digit;
use function is_array;
use function json_decode;
use function is_scalar;
use function rawurlencode;
use function str_replace;

use OpenApi\Attributes as OA;

final readonly class AttachmentController
{
    public function __construct(
        private AttachmentServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
    ) {
    }

    #[OA\Get(
        path: '/attachments',
        summary: 'Список вложений',
        tags: ['Attachment'],
        parameters: [
            new OA\Parameter(name: 'entityType', in: 'query', schema: new OA\Schema(type: 'string', enum: ['transaction', 'invoice', 'vat-invoice', 'contract', 'counterparty', 'contact', 'document', 'employee', 'payroll-report', 'stock-receipt'])),
            new OA\Parameter(name: 'entityId', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница вложений'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'entityType' => [new In(Attachment::ENTITY_TYPES, skipOnEmpty: true)],
            'entityId' => [new Regex('/^[0-9]{1,18}$/', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $attachments = $this->service->findPage(
            PaginationParams::fromQuery($query),
            isset($query['entityType']) ? (string) $query['entityType'] : null,
            isset($query['entityId']) ? (string) $query['entityId'] : null,
        );

        return $this->responseFactory->paginated($attachments, new AttachmentPresenter());
    }

    #[OA\Post(
        path: '/attachments',
        summary: 'Загрузить вложение',
        description: 'multipart/form-data: file, entityType, entityId. Лимит — 10 МБ, pdf/jpeg/png/webp/csv/xlsx/docx и другие документы.',
        tags: ['Attachment'],
        requestBody: new OA\RequestBody(
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    type: 'object',
                    required: ['file', 'entityType', 'entityId'],
                    properties: [
                        new OA\Property(property: 'file', type: 'string', format: 'binary'),
                        new OA\Property(property: 'entityType', type: 'string', enum: ['transaction', 'invoice', 'vat-invoice', 'contract', 'counterparty', 'contact', 'document', 'employee', 'payroll-report', 'stock-receipt']),
                        new OA\Property(property: 'entityId', type: 'string', example: '1'),
                        new OA\Property(property: 'meta', type: 'string', description: 'JSON-объект метаданных, например {"documentId":1,"documentType":"receipt"}', nullable: true),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Вложение загружено'),
            new OA\Response(response: 404, description: 'Сущность-владелец не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 413, description: 'Файл больше лимита 10 МБ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или неподдерживаемый тип файла', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function upload(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'entityType' => [new Required(), new In(Attachment::ENTITY_TYPES)],
            'entityId' => [new Required(), new Regex('/^[1-9][0-9]{0,17}$/')],
        ]);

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

        $meta = null;
        if (array_key_exists('meta', $data) && $data['meta'] !== null && $data['meta'] !== '') {
            $decoded = is_array($data['meta']) ? $data['meta'] : json_decode((string) $data['meta'], true);
            if (!is_array($decoded)) {
                return $this->responseFactory->fail('meta: must be a JSON object.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $meta = $decoded;
        }

        $userId = $request->getAttribute('userId');

        try {
            $attachment = $this->service->upload(
                $file,
                (string) $data['entityType'],
                (string) $data['entityId'],
                is_scalar($userId) ? (string) $userId : '0',
                $meta,
            );
        } catch (AttachmentFileTooLargeException) {
            return $this->responseFactory->fail(
                'File is too large (limit: ' . AttachmentService::MAX_FILE_SIZE . ' bytes).',
                httpCode: Status::PAYLOAD_TOO_LARGE,
            );
        } catch (AttachmentUnsupportedTypeException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (AttachmentValidationException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (AttachmentEntityNotFoundException) {
            return $this->responseFactory->notFound('Entity not found.');
        } catch (AttachmentUploadFailedException) {
            return $this->responseFactory->fail('File upload failed.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($attachment, new AttachmentPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/attachments/{id}',
        summary: 'Скачать вложение',
        tags: ['Attachment'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Файл вложения', content: new OA\MediaType(mediaType: 'application/octet-stream')),
            new OA\Response(response: 404, description: 'Вложение или файл не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $attachment = $this->service->get($id);
            $contents = $this->service->readContents($attachment);
        } catch (AttachmentNotFoundException) {
            return $this->responseFactory->notFound('Attachment not found.');
        } catch (AttachmentFileMissingException) {
            return $this->responseFactory->notFound('Attachment file not found.');
        }

        $fileName = $attachment->getFileName();
        $asciiName = str_replace(['"', "\r", "\n"], '', $fileName);

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($contents);

        return $response
            ->withHeader('Content-Type', $attachment->getMimeType())
            ->withHeader('Content-Length', (string) $attachment->getSize())
            ->withHeader(
                'Content-Disposition',
                'attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($fileName),
            );
    }

    #[OA\Patch(
        path: '/attachments/{id}',
        summary: 'Обновить метаданные вложения',
        description: 'Можно передать meta как JSON-объект (в т.ч. documentType: receipt|invoice|upd|other) или верхнеуровневый documentType.',
        tags: ['Attachment'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'meta', type: 'object', nullable: true),
                new OA\Property(property: 'documentType', type: 'string', enum: ['receipt', 'invoice', 'upd', 'other']),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Метаданные вложения обновлены'),
            new OA\Response(response: 404, description: 'Вложение не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];
        $hasMeta = array_key_exists('meta', $data);
        $hasDocumentType = array_key_exists('documentType', $data);
        if (!$hasMeta && !$hasDocumentType) {
            return $this->responseFactory->fail(
                'Поле meta или documentType обязательно.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $meta = null;
        if ($hasMeta && $data['meta'] !== null && $data['meta'] !== '') {
            $decoded = is_array($data['meta']) ? $data['meta'] : json_decode((string) $data['meta'], true);
            if (!is_array($decoded)) {
                return $this->responseFactory->fail(
                    'meta: должен быть JSON-объектом.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
            $meta = $decoded;
        }

        if ($hasDocumentType) {
            if (!$hasMeta) {
                try {
                    $current = $this->service->get($id);
                    $meta = $current->getMeta() ?? [];
                } catch (AttachmentNotFoundException) {
                    return $this->responseFactory->notFound('Attachment not found.');
                }
            }
            if ($meta === null) {
                $meta = [];
            }
            $meta['documentType'] = $data['documentType'];
        }

        $userId = $request->getAttribute('userId');
        $actorId = is_scalar($userId) && ctype_digit((string) $userId) ? (int) $userId : null;

        try {
            $attachment = $this->service->updateMeta($id, $meta, $actorId);
        } catch (AttachmentNotFoundException) {
            return $this->responseFactory->notFound('Attachment not found.');
        } catch (AttachmentValidationException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($attachment, new AttachmentPresenter());
    }

    #[OA\Delete(
        path: '/attachments/{id}',
        summary: 'Удалить вложение',
        tags: ['Attachment'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Вложение удалено'),
            new OA\Response(response: 404, description: 'Вложение не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (AttachmentNotFoundException) {
            return $this->responseFactory->notFound('Attachment not found.');
        }

        return $this->responseFactory->success(['deleted' => true]);
    }
}
