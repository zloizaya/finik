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
use App\Module\Bank\Domain\Exception\BankInvalidPeriodException;
use App\Module\Bank\Domain\Service\BankStatementSyncServiceInterface;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;

/**
 * Синхронизация банковских выписок.
 */
final readonly class BankStatementController
{
    public function __construct(
        private BankStatementSyncServiceInterface $syncService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Post(
        path: '/bank/statements/sync',
        summary: 'Синхронизация выписки банка за период',
        tags: ['Bank'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'connectionId', type: 'integer', description: 'ID банковского подключения'),
                    new OA\Property(property: 'from', type: 'string', example: '2026-09-01', description: 'Дата начала (Y-m-d)'),
                    new OA\Property(property: 'to', type: 'string', example: '2026-09-30', description: 'Дата окончания (Y-m-d)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат синхронизации'),
            new OA\Response(response: 401, description: 'Ошибка аутентификации у провайдера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Подключение не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации/периода', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function sync(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'connectionId' => [new Required(), new Integer(min: 1)],
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = $this->parseDate((string) $data['from']);
        $to = $this->parseDate((string) $data['to']);

        try {
            $syncResult = $this->syncService->syncConnection(
                (int) $data['connectionId'],
                $from,
                $to,
            );
        } catch (BankConnectionNotFoundException) {
            return $this->responseFactory->notFound('Bank connection not found.');
        } catch (BankInvalidPeriodException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (BankAuthenticationException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::UNAUTHORIZED,
            );
        }

        return $this->responseFactory->success($syncResult->toArray());
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false ? $date : new DateTimeImmutable($value);
    }
}