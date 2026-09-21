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

namespace App\Module\SberStatement\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\SberStatement\Api\Presenter\SberAccountPresenter;
use App\Module\SberStatement\Domain\Exception\SberAccountNotFoundException;
use App\Module\SberStatement\Domain\Exception\SberInvalidPeriodException;
use App\Module\SberStatement\Domain\Service\SberStatementAccountServiceInterface;
use App\Module\SberStatement\Domain\Service\SberStatementSyncServiceInterface;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;
use function is_string;

final readonly class SberStatementController
{
    public function __construct(
        private SberStatementSyncServiceInterface $syncService,
        private SberStatementAccountServiceInterface $accountService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Post(
        path: '/sber/sync',
        summary: 'Синхронизация выписки Sber за период',
        tags: ['Sber'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'accountId', type: 'integer', description: 'ID счёта Sber'),
                    new OA\Property(property: 'from', type: 'string', example: '2026-09-01', description: 'Дата начала (Y-m-d)'),
                    new OA\Property(property: 'to', type: 'string', example: '2026-09-30', description: 'Дата окончания (Y-m-d)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат синхронизации'),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации/периода', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function sync(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'accountId' => [new Required(), new Integer(min: 1)],
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = $this->parseDate((string) $data['from']);
        $to = $this->parseDate((string) $data['to']);

        try {
            $syncResult = $this->syncService->syncAccount(
                (int) $data['accountId'],
                $from,
                $to,
            );
        } catch (SberAccountNotFoundException) {
            return $this->responseFactory->notFound('Sber account not found.');
        } catch (SberInvalidPeriodException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($syncResult->toArray());
    }

    #[OA\Get(
        path: '/sber/accounts',
        summary: 'Список настроенных счетов Sber',
        tags: ['Sber'],
        responses: [
            new OA\Response(response: 200, description: 'Список счетов'),
        ],
    )]
    public function accountsIndex(): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->accountService->findAll(),
            new CollectionPresenter(new SberAccountPresenter()),
        );
    }

    #[OA\Post(
        path: '/sber/accounts',
        summary: 'Привязка кошелька к счёту Sber',
        tags: ['Sber'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'walletId', type: 'integer', description: 'ID кошелька'),
                    new OA\Property(property: 'accountNumber', type: 'string', maxLength: 20, description: 'Номер счёта Sber'),
                    new OA\Property(property: 'bankName', type: 'string', description: 'Наименование банка (опционально)'),
                    new OA\Property(property: 'isActive', type: 'boolean', default: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Счёт создан'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function accountCreate(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'walletId' => [new Required(), new Integer(min: 1)],
            'accountNumber' => [new Required(), new StringValue(), new Length(min: 1, max: 20)],
            'bankName' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $account = $this->accountService->create(
                (int) $data['walletId'],
                trim((string) $data['accountNumber']),
                isset($data['bankName']) ? (string) $data['bankName'] : null,
                isset($data['isActive']) ? (bool) $data['isActive'] : true,
            );
        } catch (SberAccountNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        }

        return $this->responseFactory
            ->success($account, new SberAccountPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Delete(
        path: '/sber/accounts/{id}',
        summary: 'Удалить счёт Sber',
        tags: ['Sber'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID счёта'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт удалён'),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function accountDelete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->accountService->delete($id);
        } catch (SberAccountNotFoundException) {
            return $this->responseFactory->notFound('Sber account not found.');
        }

        return $this->responseFactory->success();
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false ? $date : new DateTimeImmutable($value);
    }
}