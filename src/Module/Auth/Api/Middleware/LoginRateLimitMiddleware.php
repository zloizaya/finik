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

namespace App\Module\Auth\Api\Middleware;

use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Exception\TooManyLoginAttemptsException;
use App\Module\Auth\Domain\Service\LoginRateLimitServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Http\Status;

use function is_array;
use function is_string;

/**
 * Rate limiting на POST /auth/tokens: считает неудачные попытки входа
 * по паре email+ip (5 за 15 минут → 429 с Retry-After); успех сбрасывает
 * счётчик. Вешается на роут, не глобально — остальные POST не ходят в БД.
 */
final class LoginRateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly LoginRateLimitServiceInterface $rateLimiter,
        private readonly ResponseFactory $responseFactory,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $email = $this->extractEmail($request);
        $ip = $this->extractIp($request);

        if ($email === null || $ip === null) {
            return $handler->handle($request);
        }

        try {
            $this->rateLimiter->assertAllowed($email, $ip);
        } catch (TooManyLoginAttemptsException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::TOO_MANY_REQUESTS,
            )->withHeader('Retry-After', (string) $exception->getRetryAfterSeconds());
        }

        $response = $handler->handle($request);

        if ($response->getStatusCode() === Status::UNAUTHORIZED) {
            $this->rateLimiter->recordFailure($email, $ip);
        } elseif ($response->getStatusCode() === Status::OK) {
            $this->rateLimiter->recordSuccess($email, $ip);
        }

        return $response;
    }

    private function extractEmail(ServerRequestInterface $request): ?string
    {
        $body = $request->getParsedBody();

        if (!is_array($body)) {
            return null;
        }

        $email = $body['email'] ?? null;

        return is_string($email) && $email !== '' ? $email : null;
    }

    private function extractIp(ServerRequestInterface $request): ?string
    {
        $server = $request->getServerParams();
        $ip = $server['REMOTE_ADDR'] ?? null;

        return is_string($ip) && $ip !== '' ? $ip : null;
    }
}
