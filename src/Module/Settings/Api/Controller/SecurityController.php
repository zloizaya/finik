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
use App\Module\Settings\Domain\Exception\DatabasePurgeException;
use App\Module\Settings\Domain\Service\DatabasePurgeServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;
use function is_string;

use OpenApi\Attributes as OA;

/**
 * Опасные операции безопасности: полная очистка базы данных.
 */
final readonly class SecurityController
{
    public function __construct(
        private DatabasePurgeServiceInterface $purgeService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Post(
        path: '/settings/security/purge',
        summary: 'Полностью очистить базу данных',
        description: 'Удаляет все бизнес-данные и всех пользователей, кроме первого администратора. Требует контрольную фразу.',
        tags: ['Settings'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['confirmation'],
                properties: [
                    new OA\Property(
                        property: 'confirmation',
                        type: 'string',
                        example: DatabasePurgeServiceInterface::CONFIRMATION_PHRASE,
                        description: 'Контрольная фраза подтверждения',
                    ),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'База данных очищена'),
            new OA\Response(response: 409, description: 'Не найден администратор для сохранения', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Неверная контрольная фраза', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function purge(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'confirmation' => [new Required()],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $confirmation = $data['confirmation'];

        if (!is_string($confirmation)) {
            return $this->responseFactory->fail(
                'Confirmation must be a string.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $purgeResult = $this->purgeService->purge($confirmation);
        } catch (DatabasePurgeException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: $e->getCode() > 0 ? $e->getCode() : Status::BAD_REQUEST,
            );
        }

        return $this->responseFactory->success($purgeResult->toArray());
    }
}
