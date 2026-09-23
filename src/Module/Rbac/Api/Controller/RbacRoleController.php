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

namespace App\Module\Rbac\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Rbac\Domain\Exception\AssignmentNotFoundException;
use App\Module\Rbac\Domain\Exception\RoleAlreadyExistsException;
use App\Module\Rbac\Domain\Exception\RoleCannotBeDeletedException;
use App\Module\Rbac\Domain\Exception\RoleHasAssignmentsException;
use App\Module\Rbac\Domain\Exception\RoleNotFoundException;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function array_map;
use function is_array;
use function array_values;

use OpenApi\Attributes as OA;

final readonly class RbacRoleController
{
    public function __construct(
        private readonly RbacServiceInterface $rbacService,
        private readonly ResponseFactory $responseFactory,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/rbac/roles',
        summary: 'Список ролей',
        tags: ['Rbac'],
        responses: [
            new OA\Response(response: 200, description: 'Список ролей'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success($this->rbacService->getRoles());
    }

    #[OA\Get(
        path: '/rbac/roles/{name}',
        summary: 'Получить роль по имени',
        description: 'Возвращает права роли.',
        tags: ['Rbac'],
        parameters: [
            new OA\Parameter(name: 'name', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Имя роли'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Роль найдена с правами'),
            new OA\Response(response: 404, description: 'Роль не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] string $name): ResponseInterface
    {
        $role = $this->rbacService->getRole($name);
        if ($role === null) {
            return $this->responseFactory->notFound('Role not found.');
        }

        return $this->responseFactory->success($role);
    }

    #[OA\Post(
        path: '/rbac/roles',
        summary: 'Создать роль',
        tags: ['Rbac'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'description'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', description: 'Имя роли: латиница, начиная с буквы'),
                    new OA\Property(property: 'description', type: 'string', description: 'Описание роли'),
                    new OA\Property(property: 'permissions', type: 'array', items: new OA\Items(type: 'string'), description: 'Права роли (имена маршрутов)'),
                    new OA\Property(property: 'walletIds', type: 'array', items: new OA\Items(type: 'integer'), description: 'ID кошельков, к которым ограничена роль (пусто — полный доступ)'),
                    new OA\Property(property: 'budgetIds', type: 'array', items: new OA\Items(type: 'integer'), description: 'ID бюджетов, к которым ограничена роль (пусто — полный доступ)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Роль создана'),
            new OA\Response(response: 409, description: 'Роль уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $result = $this->validator->validate($data, [
            'name' => [
                new Required(),
                new StringValue(),
                new Length(min: 2, max: 50),
                new Regex(pattern: '/^[a-z][a-z0-9._-]*$/'),
            ],
            'description' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'permissions' => [new Each(new StringValue(), skipOnEmpty: true)],
            'walletIds' => [new Each(new Integer(min: 1), skipOnEmpty: true)],
            'budgetIds' => [new Each(new Integer(min: 1), skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $role = $this->rbacService->createRole(
                (string) $data['name'],
                trim((string) $data['description']),
                $this->extractPermissions($data),
                $this->extractResourceIds($data, 'walletIds'),
                $this->extractResourceIds($data, 'budgetIds'),
            );
        } catch (RoleAlreadyExistsException) {
            return $this->responseFactory->fail(
                'Role already exists.',
                httpCode: Status::CONFLICT,
            );
        }

        return $this->responseFactory
            ->success($role)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/rbac/roles/{name}',
        summary: 'Обновить роль',
        description: 'Изменяет описание и/или права роли.',
        tags: ['Rbac'],
        parameters: [
            new OA\Parameter(name: 'name', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Имя роли'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'description', type: 'string', description: 'Новое описание роли'),
                    new OA\Property(property: 'permissions', type: 'array', items: new OA\Items(type: 'string'), description: 'Новый список прав'),
                    new OA\Property(property: 'walletIds', type: 'array', items: new OA\Items(type: 'integer'), description: 'ID кошельков (передавать целиком; пусто — полный доступ)'),
                    new OA\Property(property: 'budgetIds', type: 'array', items: new OA\Items(type: 'integer'), description: 'ID бюджетов (передавать целиком; пусто — полный доступ)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Роль обновлена'),
            new OA\Response(response: 404, description: 'Роль не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] string $name, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $hasUpdatable = array_key_exists('description', $data)
            || array_key_exists('permissions', $data)
            || array_key_exists('walletIds', $data)
            || array_key_exists('budgetIds', $data);
        if (!$hasUpdatable) {
            return $this->responseFactory->fail(
                'Nothing to update: provide description, permissions, walletIds and/or budgetIds.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];
        if (array_key_exists('description', $data)) {
            $rules['description'] = [new StringValue(), new Length(min: 1, max: 255)];
        }
        if (array_key_exists('permissions', $data)) {
            $rules['permissions'] = [new Each(new StringValue(), skipOnEmpty: true)];
        }
        if (array_key_exists('walletIds', $data)) {
            $rules['walletIds'] = [new Each(new Integer(min: 1), skipOnEmpty: true)];
        }
        if (array_key_exists('budgetIds', $data)) {
            $rules['budgetIds'] = [new Each(new Integer(min: 1), skipOnEmpty: true)];
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $role = $this->rbacService->updateRole(
                $name,
                array_key_exists('description', $data) ? trim((string) $data['description']) : null,
                array_key_exists('permissions', $data) ? $this->extractPermissions($data) : null,
                array_key_exists('walletIds', $data) ? $this->extractResourceIds($data, 'walletIds') : null,
                array_key_exists('budgetIds', $data) ? $this->extractResourceIds($data, 'budgetIds') : null,
            );
        } catch (RoleNotFoundException) {
            return $this->responseFactory->notFound('Role not found.');
        }

        return $this->responseFactory->success($role);
    }

    #[OA\Delete(
        path: '/rbac/roles/{name}',
        summary: 'Удалить роль',
        description: 'Системные роли и роли, назначенные пользователям, удалить нельзя.',
        tags: ['Rbac'],
        parameters: [
            new OA\Parameter(name: 'name', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Имя роли'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Роль удалена'),
            new OA\Response(response: 404, description: 'Роль не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Роль системная или назначена пользователям', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] string $name): ResponseInterface
    {
        try {
            $this->rbacService->deleteRole($name);
        } catch (RoleNotFoundException) {
            return $this->responseFactory->notFound('Role not found.');
        } catch (RoleCannotBeDeletedException) {
            return $this->responseFactory->fail(
                'Role is a system role and cannot be deleted.',
                httpCode: Status::CONFLICT,
            );
        } catch (RoleHasAssignmentsException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::CONFLICT,
            );
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/rbac/roles/{name}/assign',
        summary: 'Назначить роль пользователю (единственную: прежние роли снимаются)',
        tags: ['Rbac'],
        parameters: [
            new OA\Parameter(name: 'name', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Имя роли'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['userId'],
                properties: [
                    new OA\Property(property: 'userId', type: 'string', description: 'ID пользователя'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Роль назначена'),
            new OA\Response(response: 404, description: 'Роль не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'userId не указан', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function assign(#[RouteArgument] string $name, ServerRequestInterface $request): ResponseInterface
    {
        $userId = $this->extractUserId($request);
        if ($userId === null) {
            return $this->notValidUserId();
        }

        try {
            $this->rbacService->assignRole($name, $userId);
        } catch (RoleNotFoundException) {
            return $this->responseFactory->notFound('Role not found.');
        }

        return $this->responseFactory->success([
            'userId' => $userId,
            'roles' => $this->rbacService->getRolesByUser($userId),
        ]);
    }

    #[OA\Post(
        path: '/rbac/roles/{name}/revoke',
        summary: 'Отозвать роль у пользователя',
        tags: ['Rbac'],
        parameters: [
            new OA\Parameter(name: 'name', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Имя роли'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['userId'],
                properties: [
                    new OA\Property(property: 'userId', type: 'string', description: 'ID пользователя'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Роль отозвана'),
            new OA\Response(response: 404, description: 'Роль не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'userId не указан или роль не назначена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function revoke(#[RouteArgument] string $name, ServerRequestInterface $request): ResponseInterface
    {
        $userId = $this->extractUserId($request);
        if ($userId === null) {
            return $this->notValidUserId();
        }

        try {
            $this->rbacService->revokeRole($name, $userId);
        } catch (RoleNotFoundException) {
            return $this->responseFactory->notFound('Role not found.');
        } catch (AssignmentNotFoundException) {
            return $this->responseFactory->fail(
                'Role is not assigned to the user.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success([
            'userId' => $userId,
            'roles' => $this->rbacService->getRolesByUser($userId),
        ]);
    }

    private function extractUserId(ServerRequestInterface $request): string|null
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        if (!array_key_exists('userId', $data)) {
            return null;
        }

        return (string) $data['userId'];
    }

    private function notValidUserId(): ResponseInterface
    {
        return $this->responseFactory->fail(
            'Missing required parameter: userId.',
            httpCode: Status::UNPROCESSABLE_ENTITY,
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    private function parsedBody(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<string>
     */
    private function extractPermissions(array $data): array
    {
        $permissions = $data['permissions'] ?? [];
        if (!is_array($permissions)) {
            return [];
        }

        return array_values(array_map(static fn(mixed $permission): string => (string) $permission, $permissions));
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<int>
     */
    private function extractResourceIds(array $data, string $key): array
    {
        $ids = $data[$key] ?? [];
        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_map(
            static fn(mixed $id): int => (int) $id,
            $ids,
        ));
    }
}