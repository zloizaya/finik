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
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Shared\Module\ModuleRegistryInterface;
use Psr\Http\Message\ResponseInterface;

use OpenApi\Attributes as OA;

final readonly class RbacPermissionController
{
    public function __construct(
        private readonly RbacServiceInterface $rbacService,
        private readonly ResponseFactory $responseFactory,
        private readonly ModuleRegistryInterface $moduleRegistry,
    ) {
    }

    #[OA\Get(
        path: '/rbac/permissions',
        summary: 'Список прав',
        tags: ['Rbac'],
        responses: [
            new OA\Response(response: 200, description: 'Список прав'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(): ResponseInterface
    {
        $modules = [];
        foreach ($this->moduleRegistry->all() as $key => $definition) {
            $modules[] = [
                'key' => $key,
                'title' => $definition->title,
                'group' => $definition->group,
                'core' => $definition->core,
            ];
        }

        $permissions = $this->rbacService->getPermissionNames();
        $permissionModules = [];
        foreach ($permissions as $permission) {
            $moduleKey = $this->moduleRegistry->keyForRoute($permission);
            if ($moduleKey !== null) {
                $permissionModules[$permission] = $moduleKey;
            }
        }

        return $this->responseFactory->success([
            'permissions' => $permissions,
            'modules' => $modules,
            'permissionModules' => $permissionModules,
        ]);
    }

    #[OA\Post(
        path: '/rbac/sync',
        summary: 'Синхронизировать права из маршрутов',
        description: 'Идемпотентно создаёт права для маршрутов и связки для ролей.',
        tags: ['Rbac'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Синхронизация выполнена',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'created', type: 'integer', example: 4),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function sync(): ResponseInterface
    {
        $changed = $this->rbacService->sync();

        return $this->responseFactory->success(['created' => $changed]);
    }
}