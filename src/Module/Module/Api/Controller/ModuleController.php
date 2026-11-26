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

namespace App\Module\Module\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Module\Application\Service\ModuleService;
use App\Module\Module\Domain\Exception\CoreModuleException;
use App\Module\Module\Domain\Exception\ModuleInUseException;
use App\Module\Module\Domain\Exception\ModuleNotFoundException;
use App\Shared\Module\ModuleRegistryInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

final readonly class ModuleController
{
    public function __construct(
        private ModuleRegistryInterface $registry,
        private ModuleService $moduleService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/modules',
        summary: 'Список модулей и их состояние',
        tags: ['Modules'],
        responses: [
            new OA\Response(response: 200, description: 'Список модулей'),
            new OA\Response(response: 401, description: 'Требуется аутентификация'),
        ],
    )]
    public function index(): ResponseInterface
    {
        $enabled = $this->moduleService->getEnabled();
        $modules = [];

        foreach ($this->registry->all() as $key => $definition) {
            $modules[] = $definition->toArray($enabled[$key] ?? true);
        }

        return $this->responseFactory->success($modules);
    }

    #[OA\Patch(
        path: '/modules/{key}',
        summary: 'Включить или выключить модуль',
        tags: ['Modules'],
        parameters: [
            new OA\Parameter(name: 'key', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['enabled'],
                properties: [
                    new OA\Property(property: 'enabled', type: 'boolean'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Состояние обновлено'),
            new OA\Response(response: 404, description: 'Модуль не найден'),
            new OA\Response(response: 409, description: 'Ядро или зависимость не позволяют выключить модуль'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
            new OA\Response(response: 401, description: 'Требуется аутентификация'),
            new OA\Response(response: 403, description: 'Доступ запрещён'),
        ],
    )]
    public function update(#[RouteArgument] string $key, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];

        $result = $this->validator->validate($data, [
            'enabled' => [new Required(), new BooleanValue()],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $enabled = (bool) $data['enabled'];
        $userId = $request->getAttribute('userId');
        $userId = is_string($userId) || is_int($userId) ? (int) $userId : null;

        try {
            $definition = $this->moduleService->setEnabled($key, $enabled, $userId);
        } catch (ModuleNotFoundException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                ['code' => 'module_not_found'],
                httpCode: Status::NOT_FOUND,
            );
        } catch (CoreModuleException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                ['code' => 'core_module'],
                httpCode: Status::CONFLICT,
            );
        } catch (ModuleInUseException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                ['code' => 'module_in_use'],
                httpCode: Status::CONFLICT,
            );
        }

        return $this->responseFactory->success($definition->toArray($enabled));
    }
}
