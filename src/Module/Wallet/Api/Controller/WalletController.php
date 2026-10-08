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

namespace App\Module\Wallet\Api\Controller;

use App\Api\Shared\LegalEntityScope;
use App\Api\Shared\ResponseFactory;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\Wallet\Api\Presenter\WalletPresenter;
use App\Module\Wallet\Domain\Exception\WalletHasTransactionsException;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Service\WalletServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_map;
use function array_values;
use function intval;
use function is_array;

final readonly class WalletController
{
    public function __construct(
        private WalletServiceInterface $walletService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/wallets',
        summary: 'Список кошельков',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Wallet'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка кошельков', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'includeDeleted' => [new In(['true', 'false'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $includeDeleted = ($query['includeDeleted'] ?? '') === 'true';
        $allowedIds = $request->getAttribute('allowedWalletIds');

        $page = $this->walletService->findPage(
            PaginationParams::fromQuery($query),
            $includeDeleted,
            is_array($allowedIds) ? array_values(array_map(intval(...), $allowedIds)) : null,
            LegalEntityScope::effectiveList($request),
        );

        return $this->responseFactory->paginated($page, new WalletPresenter());
    }

    #[OA\Get(
        path: '/wallets/{id}',
        summary: 'Получить кошелёк по id',
        tags: ['Wallet'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID кошелька'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Кошелёк найден'),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $wallet = $this->walletService->findById($id);

        if ($wallet === null) {
            return $this->responseFactory->notFound('Wallet not found.');
        }

        return $this->responseFactory->success($wallet, new WalletPresenter());
    }

    #[OA\Post(
        path: '/wallets',
        summary: 'Создать кошелёк',
        tags: ['Wallet'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, description: 'Название кошелька'),
                    new OA\Property(property: 'currency', type: 'string', maxLength: 3, example: 'RUB', description: 'Валюта (ISO-4217)'),
                    new OA\Property(property: 'isActive', type: 'boolean', default: true),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица (группа компаний, Этап N4)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Кошелёк создан'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'currency' => [new Required(), new StringValue(), new Length(exactly: 3)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $wallet = $this->walletService->create(
                (string) $data['name'],
                strtoupper((string) $data['currency']),
                isset($data['isActive']) ? (bool) $data['isActive'] : true,
                isset($data['legalEntityId']) ? (int) $data['legalEntityId'] : null,
            );
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        }

        return $this->responseFactory
            ->success($wallet, new WalletPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/wallets/{id}',
        summary: 'Переименовать кошелёк',
        tags: ['Wallet'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID кошелька'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, description: 'Новое название'),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица (null — снять привязку, Этап N4)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Кошелёк переименован'),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function rename(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $rules = [];
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new Required(), new StringValue(), new Length(min: 1, max: 255)];
        }
        if (array_key_exists('legalEntityId', $data)) {
            $rules['legalEntityId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }

        if ($rules === []) {
            return $this->responseFactory->fail(
                'Nothing to update: no fields provided.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            if (array_key_exists('name', $data)) {
                $this->walletService->rename($id, (string) $data['name']);
            }
            if (array_key_exists('legalEntityId', $data)) {
                $this->walletService->changeLegalEntity(
                    $id,
                    $data['legalEntityId'] === null || $data['legalEntityId'] === ''
                        ? null
                        : (int) $data['legalEntityId'],
                );
            }
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        }

        return $this->view($id);
    }

    #[OA\Post(
        path: '/wallets/{id}/activate',
        summary: 'Активировать кошелёк',
        tags: ['Wallet'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID кошелька'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Кошелёк активирован'),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function activate(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->walletService->activate($id);
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        }

        return $this->view($id);
    }

    #[OA\Post(
        path: '/wallets/{id}/deactivate',
        summary: 'Деактивировать кошелёк',
        tags: ['Wallet'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID кошелька'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Кошелёк деактивирован'),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function deactivate(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->walletService->deactivate($id);
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        }

        return $this->view($id);
    }

    #[OA\Delete(
        path: '/wallets/{id}',
        summary: 'Удалить кошелёк',
        tags: ['Wallet'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID кошелька'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Кошелёк удалён'),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Кошелёк имеет транзакции', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->walletService->delete($id);
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (WalletHasTransactionsException) {
            return $this->responseFactory->fail(
                'Wallet has transactions and cannot be deleted.',
                httpCode: Status::CONFLICT,
            );
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/wallets/{id}/restore',
        summary: 'Восстановить кошелёк (soft delete)',
        tags: ['Wallet'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID кошелька'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Кошелёк восстановлен'),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->walletService->restore($id);
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        }

        return $this->view($id);
    }

    #[OA\Get(
        path: '/wallets/{id}/balance',
        summary: 'Баланс кошелька',
        tags: ['Wallet'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID кошелька'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Баланс в копейках'),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function balance(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $balance = $this->walletService->getBalance($id);
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        }

        return $this->responseFactory->success(['balance' => $balance]);
    }
}