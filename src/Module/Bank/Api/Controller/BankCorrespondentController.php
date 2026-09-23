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

namespace App\Module\Bank\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Bank\Domain\Exception\BankAuthenticationException;
use App\Module\Bank\Domain\Exception\BankConnectionNotFoundException;
use App\Module\Bank\Domain\Service\BankCorrespondentSyncServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;

/**
 * Синхронизация справочника контрагентов банка.
 */
final readonly class BankCorrespondentController
{
    public function __construct(
        private BankCorrespondentSyncServiceInterface $syncService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Post(
        path: '/bank/correspondents/sync',
        summary: 'Синхронизация справочника контрагентов банка',
        tags: ['Bank'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'connectionId', type: 'integer', description: 'ID банковского подключения'),
                    new OA\Property(property: 'dryRun', type: 'boolean', default: false, description: 'Не сохранять изменения, только посчитать'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат синхронизации'),
            new OA\Response(response: 401, description: 'Ошибка аутентификации у провайдера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Подключение не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function sync(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'connectionId' => [new Required(), new Integer(min: 1)],
            'dryRun' => [new BooleanValue(skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $syncResult = $this->syncService->syncCorrespondents(
                (int) $data['connectionId'],
                isset($data['dryRun']) ? (bool) $data['dryRun'] : false,
            );
        } catch (BankConnectionNotFoundException) {
            return $this->responseFactory->notFound('Bank connection not found.');
        } catch (BankAuthenticationException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::UNAUTHORIZED,
            );
        }

        return $this->responseFactory->success($syncResult->toArray());
    }
}