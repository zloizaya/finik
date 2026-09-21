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

namespace App\Module\Settings\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Settings\Domain\Exception\SettingInvalidValueException;
use App\Module\Settings\Domain\Exception\UnknownSettingKeyException;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;

use OpenApi\Attributes as OA;

final readonly class SettingsController
{
    public function __construct(
        private SettingsServiceInterface $settingsService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/settings',
        summary: 'Список настроек',
        tags: ['Settings'],
        responses: [
            new OA\Response(response: 200, description: 'Список ключей и значений'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success($this->settingsService->all());
    }

    #[OA\Get(
        path: '/settings/{key}',
        summary: 'Получить настройку по ключу',
        tags: ['Settings'],
        parameters: [
            new OA\Parameter(name: 'key', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Ключ настройки'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Настройка найдена'),
            new OA\Response(response: 404, description: 'Настройка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] string $key): ResponseInterface
    {
        if (!$this->settingsService->has($key)) {
            return $this->responseFactory->notFound('Setting not found.');
        }

        return $this->responseFactory->success($this->settingsService->describe($key));
    }

    #[OA\Patch(
        path: '/settings/{key}',
        summary: 'Обновить настройку',
        tags: ['Settings'],
        parameters: [
            new OA\Parameter(name: 'key', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Ключ настройки'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['value'],
                properties: [
                    new OA\Property(property: 'value', oneOf: [
                        new OA\Schema(type: 'string'),
                        new OA\Schema(type: 'integer'),
                    ], description: 'Новое значение'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Настройка обновлена'),
            new OA\Response(response: 404, description: 'Настройка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] string $key, ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->settingsService->has($key)) {
            return $this->responseFactory->notFound('Setting not found.');
        }

        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'value' => [new Required()],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $value = $data['value'];

        if (!is_int($value) && !is_string($value)) {
            return $this->responseFactory->fail(
                'Setting value must be a string or an integer.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $this->settingsService->set($key, $value);
        } catch (UnknownSettingKeyException) {
            return $this->responseFactory->notFound('Setting not found.');
        } catch (SettingInvalidValueException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($this->settingsService->describe($key));
    }

    #[OA\Delete(
        path: '/settings/{key}',
        summary: 'Сбросить настройку к дефолту',
        tags: ['Settings'],
        parameters: [
            new OA\Parameter(name: 'key', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Ключ настройки'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Настройка сброшена'),
            new OA\Response(response: 404, description: 'Настройка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] string $key): ResponseInterface
    {
        if (!$this->settingsService->has($key)) {
            return $this->responseFactory->notFound('Setting not found.');
        }

        $this->settingsService->reset($key);

        return $this->responseFactory->success($this->settingsService->describe($key));
    }
}