<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Contact\Api\Presenter\ContactPresenter;
use App\Module\Contact\Domain\Exception\ContactConflictException;
use App\Module\Contact\Domain\Exception\ContactNotFoundException;
use App\Module\Contact\Domain\Exception\ContactValidationException;
use App\Module\Contact\Domain\Service\ContactServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use App\Shared\CustomField\Api\CustomFieldApiExceptionMapper;
use App\Shared\CustomField\Domain\Exception\CustomFieldValidationException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Email;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;
use function is_scalar;
use function trim;

final readonly class ContactController
{
    public function __construct(
        private ContactServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ContactPresenter $presenter,
        private CustomFieldApiExceptionMapper $customFieldsErrors,
    ) {
    }

    #[OA\Get(
        path: '/contacts',
        summary: 'Список контактов',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'counterpartyId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'archived'])),
            new OA\Parameter(name: 'standalone', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['true', 'false'])),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список контактов'),
            new OA\Response(
                response: 422,
                description: 'Ошибка валидации',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(['active', 'archived'], skipOnEmpty: true)],
            'standalone' => [new In(['true', 'false'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $search = isset($query['search']) && is_scalar($query['search'])
            ? trim((string) $query['search'])
            : '';

        $page = $this->service->searchPage(
            PaginationParams::fromQuery($query),
            $search,
            isset($query['counterpartyId']) ? (int) $query['counterpartyId'] : null,
            isset($query['status']) ? (string) $query['status'] : null,
            ($query['standalone'] ?? '') === 'true',
        );

        return $this->responseFactory->paginated($page, $this->presenter->forList());
    }

    #[OA\Post(
        path: '/contacts',
        summary: 'Создать контакт',
        tags: ['Contact'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['fullName'],
                properties: [
                    new OA\Property(property: 'fullName', type: 'string', maxLength: 255),
                    new OA\Property(property: 'position', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'phone', type: 'string', maxLength: 20, nullable: true),
                    new OA\Property(property: 'email', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'counterpartyId', type: 'integer', nullable: true),
                    new OA\Property(property: 'responsibleId', type: 'integer', nullable: true),
                    new OA\Property(property: 'tags', type: 'array', items: new OA\Items(type: 'string')),
                    new OA\Property(property: 'notes', type: 'string', nullable: true),
                    new OA\Property(
                        property: 'customFields',
                        type: 'object',
                        additionalProperties: true,
                        description: 'Карта {code: value} активных пользовательских полей контакта',
                    ),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Контакт создан'),
            new OA\Response(response: 409, description: 'Дубликат телефона или email'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'fullName' => [new Required(), new StringValue(), new Length(min: 2, max: 255)],
            'position' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'phone' => [new StringValue(skipOnEmpty: true), new Length(max: 20, skipOnEmpty: true)],
            'email' => [
                new StringValue(skipOnEmpty: true),
                new Email(skipOnEmpty: true),
                new Length(max: 255, skipOnEmpty: true),
            ],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'responsibleId' => [new Integer(min: 1, skipOnEmpty: true)],
            'isAvailableForAll' => [new BooleanValue(skipOnEmpty: true)],
            'notes' => [new StringValue(skipOnEmpty: true), new Length(max: 5000, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $customFields = $data['customFields'] ?? null;
        if ($customFields !== null && !is_array($customFields)) {
            return $this->customFieldsErrors->toResponse(CustomFieldValidationException::forPath(
                'customFields',
                'customFields must be an object keyed by custom field code.',
            ));
        }
        /** @var array<string, mixed>|null $customFields */
        try {
            $contact = $this->service->create(
                (string) $data['fullName'],
                $this->stringOrNull($data, 'position'),
                $this->stringOrNull($data, 'phone'),
                $this->stringOrNull($data, 'email'),
                isset($data['counterpartyId']) ? (int) $data['counterpartyId'] : null,
                isset($data['responsibleId']) ? (int) $data['responsibleId'] : $this->currentUser->get(),
                !isset($data['isAvailableForAll']) || (bool) $data['isAvailableForAll'],
                $this->tags($data),
                $this->stringOrNull($data, 'notes'),
                $customFields,
            );
        } catch (CustomFieldValidationException $exception) {
            return $this->customFieldsErrors->toResponse($exception);
        } catch (ContactNotFoundException | ContactValidationException | ContactConflictException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($contact, $this->presenter)->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/contacts/{id}',
        summary: 'Детали контакта',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контакт найден'),
            new OA\Response(response: 404, description: 'Контакт не найден'),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $contact = $this->service->findById($id);

        if ($contact === null) {
            return $this->responseFactory->notFound('Контакт не найден.');
        }

        return $this->responseFactory->success($contact, $this->presenter);
    }

    #[OA\Patch(
        path: '/contacts/{id}',
        summary: 'Обновить контакт',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(
                        property: 'customFields',
                        type: 'object',
                        additionalProperties: true,
                        description: 'Переданные коды полей; null очищает необязательное значение',
                    ),
                ],
                type: 'object',
                additionalProperties: true,
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Контакт обновлён'),
            new OA\Response(response: 404, description: 'Контакт не найден'),
            new OA\Response(response: 409, description: 'Дубликат телефона или email'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        if ($this->service->findById($id) === null) {
            return $this->responseFactory->notFound('Контакт не найден.');
        }

        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];

        if (array_key_exists('fullName', $data)) {
            $rules['fullName'] = [new Required(), new StringValue(), new Length(min: 2, max: 255)];
        }
        if (array_key_exists('position', $data)) {
            $rules['position'] = [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)];
        }
        if (array_key_exists('phone', $data)) {
            $rules['phone'] = [new StringValue(skipOnEmpty: true), new Length(max: 20, skipOnEmpty: true)];
        }
        if (array_key_exists('email', $data)) {
            $rules['email'] = [
                new StringValue(skipOnEmpty: true),
                new Email(skipOnEmpty: true),
                new Length(max: 255, skipOnEmpty: true),
            ];
        }
        if (array_key_exists('counterpartyId', $data)) {
            $rules['counterpartyId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('responsibleId', $data)) {
            $rules['responsibleId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('isAvailableForAll', $data)) {
            $rules['isAvailableForAll'] = [new BooleanValue()];
        }
        if (array_key_exists('status', $data)) {
            $rules['status'] = [new In(['active', 'archived'], skipOnEmpty: true)];
        }
        if (array_key_exists('notes', $data)) {
            $rules['notes'] = [new StringValue(skipOnEmpty: true), new Length(max: 5000, skipOnEmpty: true)];
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $contact = $this->service->update($id, $data);
        } catch (CustomFieldValidationException $exception) {
            return $this->customFieldsErrors->toResponse($exception);
        } catch (ContactNotFoundException | ContactValidationException | ContactConflictException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($contact, $this->presenter);
    }

    #[OA\Delete(
        path: '/contacts/{id}',
        summary: 'Удалить контакт (soft delete)',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контакт удалён'),
            new OA\Response(response: 404, description: 'Контакт не найден'),
            new OA\Response(response: 409, description: 'Контакт уже удалён'),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (ContactNotFoundException | ContactConflictException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/contacts/{id}/restore',
        summary: 'Восстановить контакт',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контакт восстановлен'),
            new OA\Response(response: 404, description: 'Контакт не найден'),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->restore($id);
        } catch (ContactNotFoundException | ContactConflictException $exception) {
            return $this->fail($exception);
        }

        return $this->view($id);
    }

    #[OA\Get(
        path: '/counterparties/{id}/contacts',
        summary: 'Контакты контрагента',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список контактов контрагента'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function byCounterparty(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, PaginationParams::rules());

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $search = isset($query['search']) && is_scalar($query['search'])
            ? trim((string) $query['search'])
            : '';

        $page = $this->service->searchPage(
            PaginationParams::fromQuery($query),
            $search,
            $id,
            null,
            false,
        );

        return $this->responseFactory->paginated($page, $this->presenter->forList());
    }

    #[OA\Post(
        path: '/contacts/{id}/link',
        summary: 'Привязать контакт к контрагенту',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контакт привязан'),
            new OA\Response(response: 404, description: 'Контакт не найден'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function link(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'counterpartyId' => [new Required(), new Integer(min: 1)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $contact = $this->service->linkToCounterparty($id, (int) $data['counterpartyId']);
        } catch (ContactNotFoundException | ContactValidationException | ContactConflictException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($contact, $this->presenter);
    }

    #[OA\Post(
        path: '/contacts/{id}/unlink',
        summary: 'Отвязать контакт от контрагента',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контакт отвязан'),
            new OA\Response(response: 404, description: 'Контакт не найден'),
        ],
    )]
    public function unlink(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $contact = $this->service->linkToCounterparty($id, null);
        } catch (ContactNotFoundException | ContactValidationException | ContactConflictException $exception) {
            return $this->fail($exception);
        }

        return $this->responseFactory->success($contact, $this->presenter);
    }

    private function fail(ContactNotFoundException | ContactValidationException | ContactConflictException $exception): ResponseInterface
    {
        return match (true) {
            $exception instanceof ContactNotFoundException => $this->responseFactory->notFound($exception->getMessage()),
            $exception instanceof ContactConflictException => $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::CONFLICT,
            ),
            default => $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            ),
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    private function stringOrNull(array $data, string $key): ?string
    {
        if (!isset($data[$key]) || !is_scalar($data[$key])) {
            return null;
        }

        return (string) $data[$key];
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>|null
     */
    private function tags(array $data): ?array
    {
        if (!isset($data['tags']) || !is_array($data['tags'])) {
            return null;
        }

        $tags = [];
        foreach ($data['tags'] as $tag) {
            if (is_scalar($tag)) {
                $tags[] = (string) $tag;
            }
        }

        return $tags;
    }
}
