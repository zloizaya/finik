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

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Bank\Api\Presenter\BankConnectionPresenter;
use App\Module\Bank\Application\Service\BankProviderRegistry;
use App\Module\Bank\Domain\Exception\BankAuthenticationException;
use App\Module\Bank\Domain\Exception\BankConnectionAlreadyExistsException;
use App\Module\Bank\Domain\Exception\BankConnectionNotFoundException;
use App\Module\Bank\Domain\Exception\BankInvalidCredentialsException;
use App\Module\Bank\Domain\Exception\BankProviderSystemException;
use App\Module\Bank\Domain\Exception\ModulbankAccountNotFoundException;
use App\Module\Bank\Domain\Exception\ModulbankInvalidCredentialsException;
use App\Module\Bank\Domain\Exception\ModulbankRateLimitException;
use App\Module\Bank\Domain\Exception\UnknownBankProviderException;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;
use Throwable;

use function array_key_exists;
use function is_array;
use function is_bool;
use function is_string;
use function trim;

/**
 * Подключения к банковским счетам.
 */
final readonly class BankConnectionController
{
    public function __construct(
        private BankConnectionServiceInterface $connectionService,
        private BankProviderRegistry $providerRegistry,
        private BankConnectionPresenter $presenter,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
        private LoggerInterface $logger,
    ) {
    }

    #[OA\Get(
        path: '/bank/connections',
        summary: 'Список банковских подключений',
        tags: ['Bank'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Список подключений'),
        ],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->connectionService->findAll(),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Get(
        path: '/bank/connections/{id}',
        summary: 'Банковское подключение',
        tags: ['Bank'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Подключение'),
            new OA\Response(response: 404, description: 'Подключение не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $connection = $this->connectionService->findById($id);
        if ($connection === null) {
            return $this->responseFactory->notFound('Bank connection not found.');
        }

        return $this->responseFactory->success($connection, $this->presenter);
    }

    #[OA\Post(
        path: '/bank/connections',
        summary: 'Создать банковское подключение',
        tags: ['Bank'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'providerCode', type: 'string', example: 'sber'),
                    new OA\Property(property: 'walletId', type: 'integer'),
                    new OA\Property(property: 'externalAccountNumber', type: 'string'),
                    new OA\Property(property: 'displayName', type: 'string', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean', default: true),
                    new OA\Property(property: 'credentials', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'string')),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Подключение создано'),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Подключение уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        // Булевы значения учётных данных ({"sandbox": true}) приходят из JSON
        // как bool — приводим к '1'/'0' до валидации Each(StringValue).
        if (array_key_exists('credentials', $data)) {
            $data['credentials'] = $this->normalizeCredentialBooleans($data['credentials']);
        }

        $result = $this->validator->validate($data, [
            'providerCode' => [new Required(), new StringValue(), new Length(min: 2, max: 32)],
            'walletId' => [new Required(), new Integer(min: 1)],
            'externalAccountNumber' => [new Required(), new StringValue(), new Length(min: 1, max: 32)],
            'displayName' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'credentials' => [new Each(new StringValue(), skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $credentials = $this->stringCredentials($data['credentials'] ?? null);

        try {
            $connection = $this->connectionService->create(
                (string) $data['providerCode'],
                (int) $data['walletId'],
                (string) $data['externalAccountNumber'],
                isset($data['displayName']) ? (string) $data['displayName'] : null,
                isset($data['isActive']) ? (bool) $data['isActive'] : true,
                $credentials,
            );
        } catch (UnknownBankProviderException) {
            return $this->responseFactory->fail('Unknown bank provider.', httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (BankConnectionAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (BankInvalidCredentialsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($connection, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/bank/connections/{id}',
        summary: 'Обновить банковское подключение',
        tags: ['Bank'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true),
                    new OA\Property(property: 'externalAccountNumber', type: 'string', nullable: true),
                    new OA\Property(property: 'displayName', type: 'string', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean', nullable: true),
                    new OA\Property(property: 'credentials', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'string'), nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Подключение обновлено'),
            new OA\Response(response: 404, description: 'Подключение не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Подключение уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $rules = [];
        if (array_key_exists('walletId', $data)) {
            $rules['walletId'] = [new Required(), new Integer(min: 1)];
        }
        if (array_key_exists('externalAccountNumber', $data)) {
            $rules['externalAccountNumber'] = [new Required(), new StringValue(), new Length(min: 1, max: 32)];
        }
        if (array_key_exists('displayName', $data)) {
            $rules['displayName'] = [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)];
        }
        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue(skipOnEmpty: true)];
        }
        if (array_key_exists('credentials', $data)) {
            $data['credentials'] = $this->normalizeCredentialBooleans($data['credentials']);
            $rules['credentials'] = [new Each(new StringValue(), skipOnEmpty: true)];
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $credentials = array_key_exists('credentials', $data)
                ? $this->stringCredentials($data['credentials'])
                : null;

            $rawDisplayName = $data['displayName'] ?? null;
            $displayNameExists = array_key_exists('displayName', $data);
            $clearDisplayName = $displayNameExists
                && ($rawDisplayName === null || (is_string($rawDisplayName) && trim($rawDisplayName) === ''));
            $displayName = $displayNameExists && !$clearDisplayName
                ? $this->nullableString($rawDisplayName)
                : null;

            $connection = $this->connectionService->update(
                $id,
                isset($data['walletId']) ? (int) $data['walletId'] : null,
                array_key_exists('externalAccountNumber', $data) ? (string) $data['externalAccountNumber'] : null,
                $displayName,
                isset($data['isActive']) ? (bool) $data['isActive'] : null,
                $credentials === null || $credentials === [] ? null : $credentials,
                $clearDisplayName,
            );
        } catch (BankConnectionNotFoundException) {
            return $this->responseFactory->notFound('Bank connection not found.');
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (BankConnectionAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (BankInvalidCredentialsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($connection, $this->presenter);
    }

    #[OA\Delete(
        path: '/bank/connections/{id}',
        summary: 'Удалить банковское подключение',
        tags: ['Bank'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Подключение удалено'),
            new OA\Response(response: 404, description: 'Подключение не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->connectionService->delete($id);
        } catch (BankConnectionNotFoundException) {
            return $this->responseFactory->notFound('Bank connection not found.');
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/bank/connections/{id}/test',
        summary: 'Проверка подключения (аутентификация у провайдера)',
        tags: ['Bank'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(example: ['ok' => true])),
            new OA\Response(response: 404, description: 'Подключение не найдено / счёт не найден у провайдера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Аутентификация не удалась', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Неверный токен провайдера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 502, description: 'Ошибка API провайдера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Лимит запросов / сервисные работы API', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function test(#[RouteArgument] int $id): ResponseInterface
    {
        $connection = $this->connectionService->findById($id);
        if ($connection === null) {
            return $this->responseFactory->notFound('Bank connection not found.');
        }

        try {
            $credentials = $this->connectionService->decryptCredentials($connection);
            $provider = $this->providerRegistry->get($connection->getProviderCode());
            $accessToken = $provider->authenticate($credentials);

            // Лёгкий запрос к провайдеру, чтобы убедиться в живой связи.
            foreach ($provider->fetchCorrespondents($credentials, $accessToken) as $correspondent) {
                unset($correspondent);
                break;
            }
        } catch (BankAuthenticationException $e) {
            $this->logger->warning('Bank connection test failed.', ['error' => $e->getMessage()]);

            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNAUTHORIZED);
        } catch (BankProviderSystemException $e) {
            $this->logger->warning('Bank connection test failed.', ['error' => $e->getMessage()]);

            return $this->providerErrorResponse($e);
        } catch (Throwable $e) {
            $this->logger->warning('Bank connection test failed.', ['error' => $e->getMessage()]);

            return $this->responseFactory->fail(
                'Bank connection test failed: ' . $e->getMessage(),
                httpCode: Status::BAD_GATEWAY,
            );
        }

        return $this->responseFactory->success(['ok' => true]);
    }

    /**
     * @param mixed $value
     *
     * @return array<string, string>
     */
    private function stringCredentials(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && is_string($item)) {
                $result[$key] = $item;
            }
        }

        return $result;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * Учётные данные из JSON: булевы значения ({"sandbox": true}) приводятся
     * к строкам '1'/'0', остальное не трогаем. Не массив — отдаём как есть
     * (валидация Each(StringValue) сама вернёт корректную 422).
     *
     * @param mixed $value
     *
     * @return mixed
     */
    private function normalizeCredentialBooleans(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $result = [];
        foreach ($value as $key => $item) {
            if (!is_string($key)) {
                continue;
            }
            $result[$key] = is_bool($item) ? ($item ? '1' : '0') : $item;
        }

        return $result;
    }

    /**
     * Системная ошибка провайдера банка → HTTP-ответ.
     *
     * Маппинг статусов: неверный токен → 422 (не 401, иначе фронт разлогинит
     * сессию Finik), счёт не найден у провайдера → 404, лимит запросов → 503,
     * сервисные работы API (503) → 503, прочие сбои → 502.
     */
    private function providerErrorResponse(BankProviderSystemException $e): ResponseInterface
    {
        $status = match (true) {
            $e instanceof ModulbankInvalidCredentialsException => Status::UNPROCESSABLE_ENTITY,
            $e instanceof ModulbankAccountNotFoundException => Status::NOT_FOUND,
            $e instanceof ModulbankRateLimitException => Status::SERVICE_UNAVAILABLE,
            $e->getCode() === 503 => Status::SERVICE_UNAVAILABLE,
            default => Status::BAD_GATEWAY,
        };

        return $this->responseFactory->fail($e->getMessage(), httpCode: $status);
    }
}