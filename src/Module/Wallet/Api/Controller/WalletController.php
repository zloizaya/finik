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

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Wallet\Api\Presenter\WalletPresenter;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Exception\WalletHasTransactionsException;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Service\WalletServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_filter;
use function array_values;
use function in_array;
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
        tags: ['Wallet'],
        responses: [
            new OA\Response(response: 200, description: 'Список кошельков'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $allowedIds = $request->getAttribute('allowedWalletIds');
        $includeDeleted = ($request->getQueryParams()['includeDeleted'] ?? '') === 'true';
        $wallets = $this->walletService->findAll($includeDeleted);

        if (is_array($allowedIds)) {
            /** @var list<Wallet> $wallets */
            $wallets = array_values(array_filter(
                $wallets,
                static fn(Wallet $wallet): bool => in_array($wallet->getId(), $allowedIds, true),
            ));
        }

        return $this->responseFactory->success(
            $wallets,
            new CollectionPresenter(new WalletPresenter()),
        );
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
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $wallet = $this->walletService->create(
            (string) $data['name'],
            strtoupper((string) $data['currency']),
            isset($data['isActive']) ? (bool) $data['isActive'] : true,
        );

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

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $this->walletService->rename($id, (string) $data['name']);
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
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