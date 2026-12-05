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
use App\Module\Crm\Api\Presenter\AmoConnectionPresenter;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function is_string;

/**
 * Подключение к amoCRM по долгоживущему токену (только admin).
 */
final readonly class AmoConnectionController
{
    public function __construct(
        private AmoConnectionServiceInterface $connection,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private CurrentUserIdHolder $currentUser,
    ) {
    }

    #[OA\Get(
        path: '/crm/amocrm/connection',
        summary: 'Состояние подключения к amoCRM',
        tags: ['Crm'],
        responses: [
            new OA\Response(response: 200, description: 'Состояние подключения (токен замаскирован)'),
        ],
    )]
    public function show(): ResponseInterface
    {
        return $this->responseFactory->success(
            (new AmoConnectionPresenter())->present($this->connection->getState()),
        );
    }

    #[OA\Put(
        path: '/crm/amocrm/connection',
        summary: 'Подключить amoCRM по долгоживущему токену',
        tags: ['Crm'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['subdomain', 'token'],
                properties: [
                    new OA\Property(property: 'subdomain', type: 'string', example: 'mycompany'),
                    new OA\Property(property: 'token', type: 'string', format: 'password'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Подключение сохранено'),
            new OA\Response(response: 422, description: 'Неверный токен/субдомен', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function connect(ServerRequestInterface $request): ResponseInterface
    {
        $data = (array) $request->getParsedBody();
        $result = $this->validator->validate($data, $this->rules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $state = $this->connection->connect(
                (string) $data['subdomain'],
                (string) $data['token'],
                $this->currentUser->get(),
            );
        } catch (AmoConnectionException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success(
            (new AmoConnectionPresenter())->present($state),
        );
    }

    #[OA\Put(
        path: '/crm/amocrm/connection/oauth',
        summary: 'Сохранить OAuth client_id/client_secret приложения amoCRM',
        tags: ['Crm'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['clientId'],
                properties: [
                    new OA\Property(property: 'clientId', type: 'string', example: 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx'),
                    new OA\Property(property: 'clientSecret', type: 'string', format: 'password', description: 'Пусто — оставить сохранённый секрет'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'OAuth-приложение сохранено (секрет замаскирован)'),
            new OA\Response(response: 422, description: 'Нет подключения или неверные данные', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function saveOAuth(ServerRequestInterface $request): ResponseInterface
    {
        $data = (array) $request->getParsedBody();
        $result = $this->validator->validate($data, $this->oauthRules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $secret = isset($data['clientSecret']) && is_string($data['clientSecret'])
            ? trim($data['clientSecret'])
            : null;

        try {
            $state = $this->connection->saveOAuthCredentials(
                (string) $data['clientId'],
                $secret === '' ? null : $secret,
                $this->currentUser->get(),
            );
        } catch (AmoConnectionException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success(
            (new AmoConnectionPresenter())->present($state),
        );
    }

    #[OA\Post(
        path: '/crm/amocrm/connection/test',
        summary: 'Проверить токен amoCRM без сохранения',
        tags: ['Crm'],
        responses: [
            new OA\Response(response: 200, description: 'Токен действителен'),
            new OA\Response(response: 422, description: 'Неверный токен/субдомен', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function test(ServerRequestInterface $request): ResponseInterface
    {
        $data = (array) $request->getParsedBody();
        $token = isset($data['token']) && is_string($data['token']) ? trim($data['token']) : '';

        if ($token === '') {
            try {
                $account = $this->connection->testSaved();
            } catch (AmoConnectionException $exception) {
                return $this->responseFactory->fail(
                    $exception->getMessage(),
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }

            return $this->responseFactory->success([
                'accountId' => $account->accountId,
                'name' => $account->name,
                'subdomain' => $account->subdomain,
            ]);
        }

        $result = $this->validator->validate($data, $this->rules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $account = $this->connection->test(
                (string) $data['subdomain'],
                (string) $data['token'],
            );
        } catch (AmoConnectionException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success([
            'accountId' => $account->accountId,
            'name' => $account->name,
            'subdomain' => $account->subdomain,
        ]);
    }

    #[OA\Delete(
        path: '/crm/amocrm/connection',
        summary: 'Отключить amoCRM и удалить сохранённый токен',
        tags: ['Crm'],
        responses: [
            new OA\Response(response: 200, description: 'Подключение удалено'),
        ],
    )]
    public function disconnect(): ResponseInterface
    {
        $this->connection->disconnect();

        return $this->responseFactory->success([
            'configured' => false,
            'status' => 'disabled',
        ]);
    }

    /**
     * @return array<string, list<object>>
     */
    private function rules(): array
    {
        return [
            'subdomain' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'token' => [new Required(), new StringValue(), new Length(min: 20, max: 8192)],
        ];
    }

    /**
     * @return array<string, list<object>>
     */
    private function oauthRules(): array
    {
        return [
            'clientId' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'clientSecret' => [
                new StringValue(skipOnEmpty: true),
                new Length(min: 1, max: 8192, skipOnEmpty: true),
            ],
        ];
    }
}
