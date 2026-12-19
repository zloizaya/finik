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

namespace App\Module\Employee\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Employee\Domain\Exception\EmployeeDocumentConflictException;
use App\Module\Employee\Domain\Exception\EmployeeDocumentKindNotFoundException;
use App\Module\Employee\Domain\Exception\EmployeeDocumentNotFoundException;
use App\Module\Employee\Domain\Service\EmployeeDocumentServiceInterface;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use DateTimeImmutable;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;
use function is_string;
use function trim;

final readonly class EmployeeDocumentController
{
    public function __construct(
        private EmployeeDocumentServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/employees/documents/expiring',
        summary: 'Документы сотрудников с истекающим сроком действия',
        tags: ['EmployeeDocument'],
        parameters: [
            new OA\Parameter(name: 'days', in: 'query', schema: new OA\Schema(type: 'integer', default: 30, minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Документы с истекающим или истёкшим сроком'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function expiring(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'days' => [new Integer(min: 1, max: 3650, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $days = isset($query['days']) && $query['days'] !== '' ? (int) $query['days'] : 30;

        return $this->responseFactory->success($this->service->findExpiring($days));
    }

    #[OA\Get(
        path: '/employees/{id}/documents',
        summary: 'Документы сотрудника',
        tags: ['EmployeeDocument'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'activeOnly', in: 'query', schema: new OA\Schema(type: 'boolean')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список документов'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'activeOnly' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $activeOnly = ($query['activeOnly'] ?? false) === true || ($query['activeOnly'] ?? '') === '1';

        try {
            return $this->responseFactory->success($this->service->findDocuments($id, $activeOnly));
        } catch (EmployeeNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }
    }

    #[OA\Post(
        path: '/employees/{id}/documents',
        summary: 'Добавить документ сотрудника',
        tags: ['EmployeeDocument'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['kindId', 'number'],
            properties: [
                new OA\Property(property: 'kindId', type: 'integer', example: 1),
                new OA\Property(property: 'number', type: 'string', example: '4510 123456'),
                new OA\Property(property: 'series', type: 'string', nullable: true),
                new OA\Property(property: 'issuedAt', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'issuedBy', type: 'string', nullable: true),
                new OA\Property(property: 'expiresAt', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'fileAttachmentId', type: 'integer', nullable: true),
                new OA\Property(property: 'status', type: 'string', enum: ['active', 'archived']),
                new OA\Property(property: 'comment', type: 'string', nullable: true),
            ],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Документ создан'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник или вид документа не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Документ с таким номером уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $this->body($request);
        if ($body === null) {
            return $this->responseFactory->fail('body: Invalid JSON body.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $allRules = [
            'kindId' => [new Required(), new Integer(min: 1)],
            'number' => [new Required(), new StringValue(), new Length(min: 1, max: 64)],
            'series' => [new StringValue(), new Length(max: 64)],
            'issuedAt' => [new Date(format: 'php:Y-m-d')],
            'issuedBy' => [new StringValue(), new Length(max: 255)],
            'expiresAt' => [new Date(format: 'php:Y-m-d')],
            'fileAttachmentId' => [new Integer(min: 1)],
            'status' => [new In(['active', 'archived'])],
            'comment' => [new StringValue(), new Length(max: 2000)],
        ];
        $rules = [];
        foreach ($allRules as $field => $fieldRules) {
            if (array_key_exists($field, $body) || $field === 'kindId' || $field === 'number') {
                if (($body[$field] ?? null) !== null) {
                    $rules[$field] = $fieldRules;
                }
            }
        }
        $result = $this->validator->validate($body, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $document = $this->service->createDocument(
                $id,
                $this->documentPayload($body, false),
                $this->currentUser->get(),
            );
        } catch (EmployeeNotFoundException | EmployeeDocumentKindNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (EmployeeDocumentConflictException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($document)->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/employees/{id}/documents/{docId}',
        summary: 'Изменить документ сотрудника',
        tags: ['EmployeeDocument'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'docId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Документ изменён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник, документ или вид не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Документ с таким номером уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id, #[RouteArgument] int $docId): ResponseInterface
    {
        $body = $this->body($request);
        if ($body === null || $body === []) {
            return $this->responseFactory->fail(
                'body: Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $allRules = [
            'kindId' => [new Integer(min: 1)],
            'number' => [new StringValue(), new Length(min: 1, max: 64)],
            'series' => [new StringValue(skipOnEmpty: true), new Length(max: 64)],
            'issuedAt' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'issuedBy' => [new StringValue(skipOnEmpty: true), new Length(max: 255)],
            'expiresAt' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'fileAttachmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(['active', 'archived'])],
            'comment' => [new StringValue(skipOnEmpty: true), new Length(max: 2000)],
        ];
        $rules = [];
        foreach ($allRules as $field => $fieldRules) {
            if (array_key_exists($field, $body) && $body[$field] !== null) {
                $rules[$field] = $fieldRules;
            }
        }
        $result = $this->validator->validate($body, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $document = $this->service->updateDocument(
                $id,
                $docId,
                $this->documentPayload($body, true),
                $this->currentUser->get(),
            );
        } catch (EmployeeNotFoundException | EmployeeDocumentNotFoundException | EmployeeDocumentKindNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (EmployeeDocumentConflictException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($document);
    }

    #[OA\Delete(
        path: '/employees/{id}/documents/{docId}',
        summary: 'Удалить документ сотрудника',
        tags: ['EmployeeDocument'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'docId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Документ удалён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Документ не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id, #[RouteArgument] int $docId): ResponseInterface
    {
        try {
            $this->service->deleteDocument($id, $docId, $this->currentUser->get());
        } catch (EmployeeDocumentNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function body(ServerRequestInterface $request): ?array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : null;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function documentPayload(array $body, bool $partial): array
    {
        $payload = [];
        if (array_key_exists('kindId', $body)) {
            $payload['kindId'] = (int) $body['kindId'];
        }
        if (array_key_exists('number', $body)) {
            $payload['number'] = (string) $body['number'];
        }
        if (array_key_exists('series', $body)) {
            $payload['series'] = $this->nullableString($body['series']);
        }
        if (array_key_exists('issuedAt', $body)) {
            $payload['issuedAt'] = $this->dateOrNull($body['issuedAt']);
        }
        if (array_key_exists('issuedBy', $body)) {
            $payload['issuedBy'] = $this->nullableString($body['issuedBy']);
        }
        if (array_key_exists('expiresAt', $body)) {
            $payload['expiresAt'] = $this->dateOrNull($body['expiresAt']);
        }
        if (array_key_exists('fileAttachmentId', $body)) {
            $payload['fileAttachmentId'] = $body['fileAttachmentId'] === null || $body['fileAttachmentId'] === ''
                ? null
                : (int) $body['fileAttachmentId'];
        }
        if (array_key_exists('status', $body)) {
            $payload['status'] = (string) $body['status'];
        }
        if (array_key_exists('comment', $body)) {
            $payload['comment'] = $this->nullableString($body['comment']);
        }

        if (!$partial && !isset($payload['number'])) {
            $payload['number'] = '';
        }

        return $payload;
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function dateOrNull(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('date: must be a string in Y-m-d format.');
        }

        return new DateTimeImmutable($value);
    }
}
