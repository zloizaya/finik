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

namespace App\Module\Crm\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Exception\CrmUserMappingException;
use App\Module\Crm\Domain\Service\CrmUserMappingServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Result;

use function array_key_exists;
use function is_array;
use function is_int;

/**
 * Admin-only сопоставление пользователей amoCRM с сотрудниками Finik.
 */
final readonly class CrmUserMappingController
{
    public function __construct(
        private CrmUserMappingServiceInterface $mappings,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/crm/amocrm/user-mappings',
        summary: 'Пользователи amoCRM и их сопоставление с Finik',
        description: 'Список берётся из сырого архива amoCRM; если архив пуст, items пустой, '
            . 'а users содержит всех сотрудников Finik.',
        tags: ['Crm'],
        responses: [
            new OA\Response(response: 200, description: 'Список сопоставлений и сотрудников Finik'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success($this->mappings->listMappings());
    }

    #[OA\Put(
        path: '/crm/amocrm/user-mappings/{amoUserId}',
        summary: 'Сопоставить пользователя amoCRM с сотрудником Finik',
        description: '`finikUserId: null` очищает сопоставление, сохраняя строку явного «не сопоставлен».',
        tags: ['Crm'],
        parameters: [
            new OA\Parameter(name: 'amoUserId', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['finikUserId'],
                properties: [
                    new OA\Property(property: 'finikUserId', type: 'integer', nullable: true, minimum: 1),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Сохранённое сопоставление'),
            new OA\Response(response: 404, description: 'Пользователь amoCRM не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или сотрудник Finik не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(
        ServerRequestInterface $request,
        #[RouteArgument] int $amoUserId,
    ): ResponseInterface {
        $validation = $this->validateAmoUserId($amoUserId);
        if ($validation !== null) {
            return $this->responseFactory->failValidation($validation);
        }

        $data = $request->getParsedBody();
        if (!is_array($data)) {
            return $this->responseFactory->fail(
                'Request body must be a JSON object.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        if (!array_key_exists('finikUserId', $data)) {
            return $this->responseFactory->failValidation(
                $this->validationError('finikUserId', 'Поле finikUserId обязательно (число или null).'),
            );
        }

        $finikUserId = $data['finikUserId'];
        if ($finikUserId !== null && (!is_int($finikUserId) || $finikUserId < 1)) {
            return $this->responseFactory->failValidation(
                $this->validationError('finikUserId', 'finikUserId должен быть целым числом ≥ 1 или null.'),
            );
        }
        $mappedUserId = $finikUserId === null ? null : (int) $finikUserId;

        try {
            return $this->responseFactory->success($this->mappings->saveMapping($amoUserId, $mappedUserId));
        } catch (CrmUserMappingException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: $exception->getHttpStatus(),
            );
        } catch (AmoConnectionException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }
    }

    #[OA\Delete(
        path: '/crm/amocrm/user-mappings/{amoUserId}',
        summary: 'Удалить сопоставление пользователя amoCRM',
        tags: ['Crm'],
        parameters: [
            new OA\Parameter(name: 'amoUserId', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Сопоставление удалено'),
            new OA\Response(response: 404, description: 'Сопоставление не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $amoUserId): ResponseInterface
    {
        $validation = $this->validateAmoUserId($amoUserId);
        if ($validation !== null) {
            return $this->responseFactory->failValidation($validation);
        }

        if (!$this->mappings->deleteMapping($amoUserId)) {
            return $this->responseFactory->notFound('Сопоставление не найдено.');
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    private function validateAmoUserId(int $amoUserId): ?Result
    {
        return $amoUserId < 1
            ? $this->validationError('amoUserId', 'amoUserId должен быть целым числом ≥ 1.')
            : null;
    }

    private function validationError(string $field, string $message): Result
    {
        $result = new Result();
        $result->addError($message, valuePath: [$field]);

        return $result;
    }
}
