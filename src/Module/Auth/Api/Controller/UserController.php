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

namespace App\Module\Auth\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Exception\CannotDeleteSelfException;
use App\Module\Auth\Domain\Exception\UserAlreadyExistsException;
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Rbac\Domain\Exception\RoleNotFoundException;
use App\Module\Auth\Domain\Service\UserManagementServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Email;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;
use function is_string;

use OpenApi\Attributes as OA;

final readonly class UserController
{
    public function __construct(
        private UserManagementServiceInterface $userManagementService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/users',
        summary: 'Список пользователей',
        description: 'Список пользователей с профилем и ролями. Доступно только администратору.',
        tags: ['Auth'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Список пользователей',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(
                                properties: [
                                    new OA\Property(property: 'userId', type: 'string'),
                                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                                    new OA\Property(property: 'firstName', type: 'string', nullable: true),
                                    new OA\Property(property: 'lastName', type: 'string', nullable: true),
                                    new OA\Property(property: 'middleName', type: 'string', nullable: true),
                                    new OA\Property(property: 'phone', type: 'string', nullable: true),
                                    new OA\Property(
                                        property: 'roles',
                                        type: 'array',
                                        items: new OA\Items(type: 'string'),
                                        example: ['admin'],
                                    ),
                                ],
                                type: 'object',
                            ),
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success($this->userManagementService->listUsers());
    }

    #[OA\Get(
        path: '/users/{id}',
        summary: 'Пользователь',
        description: 'Детальная информация о пользователе: профиль и роли.',
        tags: ['Auth'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID пользователя'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пользователь',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'userId', type: 'string'),
                                new OA\Property(property: 'email', type: 'string', format: 'email'),
                                new OA\Property(property: 'firstName', type: 'string', nullable: true),
                                new OA\Property(property: 'lastName', type: 'string', nullable: true),
                                new OA\Property(property: 'middleName', type: 'string', nullable: true),
                                new OA\Property(property: 'phone', type: 'string', nullable: true),
                                new OA\Property(property: 'roles', type: 'array', items: new OA\Items(type: 'string')),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Пользователь не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $user = $this->userManagementService->getUser((string) $id);
        if ($user === null) {
            return $this->responseFactory->notFound('User not found.');
        }

        return $this->responseFactory->success($user);
    }

    #[OA\Post(
        path: '/users',
        summary: 'Создать пользователя',
        description: 'Создание пользователя с профилем и опциональной ролью. Email — идентификатор пользователя (уникален), пароль обязателен.',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'auditor@example.com'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 6),
                    new OA\Property(property: 'firstName', type: 'string', nullable: true, example: 'Иван'),
                    new OA\Property(property: 'lastName', type: 'string', nullable: true, example: 'Иванов'),
                    new OA\Property(property: 'middleName', type: 'string', nullable: true, example: 'Иванович'),
                    new OA\Property(property: 'phone', type: 'string', nullable: true, example: '+7 900 123-45-67'),
                    new OA\Property(property: 'role', type: 'string', nullable: true, example: 'manager', description: 'Роль из RBAC, например admin|manager|accountant'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Пользователь создан', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Email уже занят', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или неизвестная роль', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $result = $this->validator->validate($data, [
            'email' => [new Required(), new StringValue(), new Email(), new Length(max: 255)],
            'password' => [new Required(), new StringValue(), new Length(min: 6, max: 255)],
            'firstName' => [new StringValue(skipOnEmpty: true), new Length(max: 100, skipOnEmpty: true)],
            'lastName' => [new StringValue(skipOnEmpty: true), new Length(max: 100, skipOnEmpty: true)],
            'middleName' => [new StringValue(skipOnEmpty: true), new Length(max: 100, skipOnEmpty: true)],
            'phone' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'role' => [new StringValue(skipOnEmpty: true), new Length(min: 1, max: 126, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $user = $this->userManagementService->createUser(
                (string) $data['email'],
                (string) $data['password'],
                self::nullableField($data, 'firstName'),
                self::nullableField($data, 'lastName'),
                self::nullableField($data, 'middleName'),
                self::nullableField($data, 'phone'),
                self::nullableField($data, 'role'),
            );
        } catch (UserAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (RoleNotFoundException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($user)->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/users/{id}',
        summary: 'Обновить пользователя',
        description: 'Обновляет профиль, пароль и/или роль пользователя. Email — идентификатор, очистить его нельзя; при смене проверяется уникальность. Поля опциональны; пустая строка очищает значение (кроме email, role и password).',
        tags: ['Auth'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID пользователя'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'firstName', type: 'string', nullable: true, example: 'Иван'),
                    new OA\Property(property: 'lastName', type: 'string', nullable: true, example: 'Иванов'),
                    new OA\Property(property: 'middleName', type: 'string', nullable: true, example: 'Иванович'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'user@example.com', description: 'Опционально; пустое значение недопустимо'),
                    new OA\Property(property: 'phone', type: 'string', nullable: true, example: '+7 900 123-45-67'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 6, description: 'Новый пароль'),
                    new OA\Property(property: 'role', type: 'string', nullable: true, example: 'manager', description: 'Единственная роль после обновления'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Пользователь обновлён', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Пользователь не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Email уже занят', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или неизвестная роль', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $rules = [
            'firstName' => [new StringValue(skipOnEmpty: true), new Length(max: 100, skipOnEmpty: true)],
            'lastName' => [new StringValue(skipOnEmpty: true), new Length(max: 100, skipOnEmpty: true)],
            'middleName' => [new StringValue(skipOnEmpty: true), new Length(max: 100, skipOnEmpty: true)],
            'phone' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'password' => [new StringValue(skipOnEmpty: true), new Length(min: 6, max: 255, skipOnEmpty: true)],
            'role' => [new StringValue(skipOnEmpty: true), new Length(min: 1, max: 126, skipOnEmpty: true)],
        ];

        if (array_key_exists('email', $data)) {
            $rules['email'] = [new Required(), new Email(), new Length(max: 255)];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $user = $this->userManagementService->updateUser(
                (string) $id,
                self::profileChanges($data),
                self::nullableField($data, 'email'),
                self::nullableField($data, 'password'),
                self::nullableField($data, 'role'),
            );
        } catch (UserNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (UserAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (RoleNotFoundException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($user);
    }

    #[OA\Delete(
        path: '/users/{id}',
        summary: 'Удалить пользователя',
        description: 'Снимает все роли и удаляет учётную запись пользователя. Удаление самого себя запрещено (409).',
        tags: ['Auth'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID пользователя'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Пользователь удалён'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Пользователь не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Нельзя удалить самого себя', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $currentUserId = $this->authenticatedUserId($request);
        if ($currentUserId === null) {
            return $this->responseFactory->fail(
                'Authentication required.',
                httpCode: Status::UNAUTHORIZED,
            );
        }

        try {
            $this->userManagementService->deleteUser((string) $id, $currentUserId);
        } catch (UserNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (CannotDeleteSelfException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(['deleted' => (string) $id]);
    }

    /**
     * Профиль для частичного обновления: только переданные ключи, `''` → `null` (очистка).
     * Отсутствующие в теле поля не попадают в карту и не затрагиваются сервисом.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<string, string|null>
     */
    private static function profileChanges(array $data): array
    {
        $changes = [];

        foreach (['firstName', 'lastName', 'middleName', 'phone'] as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                $changes[$field] = is_string($value) && $value !== '' ? $value : null;
            }
        }

        return $changes;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function nullableField(array $data, string $key): string|null
    {
        $value = $data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function parsedBody(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    private function authenticatedUserId(ServerRequestInterface $request): string|null
    {
        $userId = $request->getAttribute('userId');

        return is_string($userId) && $userId !== '' ? $userId : null;
    }
}
