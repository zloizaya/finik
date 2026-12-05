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

namespace App\Module\Imbox\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Imbox\Application\Service\ImboxAmoOAuthRequestContextFactory;
use App\Module\Imbox\Application\Service\ImboxAmoOAuthServiceInterface;
use App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthConnectionState;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;

use function is_string;
use function str_contains;
use function strtolower;
use function trim;

/**
 * OAuth-авторизация Imbox в amoCRM (scope external_chat_history).
 *
 * Callback публичный: доступ защищён одноразовым state. Старт и статус —
 * admin-only (права маршрута `imbox/amocrm/oauth/*`).
 */
final readonly class ImboxAmoOAuthController
{
    public function __construct(
        private ImboxAmoOAuthServiceInterface $oauth,
        private ImboxAmoOAuthRequestContextFactory $contextFactory,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $httpResponseFactory,
        private CurrentUserIdHolder $currentUser,
    ) {
    }

    #[OA\Get(
        path: '/imbox/amocrm/oauth/status',
        summary: 'Состояние OAuth-подключения Imbox к amoCRM',
        tags: ['Imbox'],
        responses: [
            new OA\Response(response: 200, description: 'Настройки OAuth и состояние токена (без секретов)'),
            new OA\Response(response: 403, description: 'Нет прав администратора'),
        ],
    )]
    public function status(): ResponseInterface
    {
        return $this->responseFactory->success($this->oauth->getStatus()->toArray());
    }

    #[OA\Get(
        path: '/imbox/amocrm/oauth/start',
        summary: 'Начать OAuth-авторизацию Imbox в amoCRM',
        tags: ['Imbox'],
        responses: [
            new OA\Response(response: 302, description: 'Редирект на страницу авторизации amoCRM'),
            new OA\Response(response: 422, description: 'OAuth-приложение amoCRM не настроено'),
        ],
    )]
    public function start(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $context = $this->contextFactory->fromRequest(
            $request,
            $this->queryString($query, 'returnUrl'),
        );

        try {
            $authorizeUrl = $this->oauth->authorizeUrl(
                $this->currentUser->get(),
                $context->callbackUri,
                $context->frontendReturnUrl,
            );
        } catch (ImboxAmoOAuthException $exception) {
            return $this->fail($exception);
        }

        if ($this->wantsJson($request)) {
            return $this->responseFactory->success([
                'authorizeUrl' => $authorizeUrl,
                'callbackUri' => $context->callbackUri,
                'frontendReturnUrl' => $context->frontendReturnUrl,
                'reauthUrl' => AmoOAuthConnectionState::reauthUrl(),
            ]);
        }

        return $this->httpResponseFactory
            ->createResponse(Status::FOUND)
            ->withHeader('Location', $authorizeUrl);
    }

    #[OA\Get(
        path: '/imbox/amocrm/oauth/callback',
        summary: 'Callback OAuth amoCRM (публичный, защищён state)',
        tags: ['Imbox'],
        responses: [
            new OA\Response(response: 200, description: 'Токены сохранены'),
            new OA\Response(response: 302, description: 'Редирект обратно в интерфейс Imbox'),
            new OA\Response(response: 422, description: 'Неверный state, code или настройки OAuth'),
        ],
    )]
    public function callback(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $state = $this->queryString($query, 'state');
        $code = $this->queryString($query, 'code');
        $referer = $this->queryString($query, 'referer');
        $error = $this->queryString($query, 'error');

        try {
            $result = $this->oauth->handleCallback($state, $code, $referer, $error);
        } catch (ImboxAmoOAuthException $exception) {
            return $this->fail($exception);
        }

        if ($this->wantsJson($request)) {
            return $this->responseFactory->success([
                ...$result->connection->toArray(),
                'frontendReturnUrl' => $result->frontendReturnUrl,
            ]);
        }

        return $this->httpResponseFactory
            ->createResponse(Status::FOUND)
            ->withHeader('Location', $result->frontendReturnUrl);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function queryString(array $query, string $key): string
    {
        $value = $query[$key] ?? null;

        return is_string($value) ? trim($value) : '';
    }

    private function wantsJson(ServerRequestInterface $request): bool
    {
        return str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json');
    }

    private function fail(ImboxAmoOAuthException $exception): ResponseInterface
    {
        return $this->responseFactory->fail(
            $exception->getMessage(),
            data: $exception->getErrorData(),
            httpCode: $exception->getHttpStatusCode(),
        );
    }
}
