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
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Http\Status;

use function explode;
use function in_array;
use function is_string;
use function parse_url;
use function preg_replace;
use function strtolower;
use function strtoupper;
use function trim;

/**
 * CSRF-защита для cookie-аутентификации (REPORT #19).
 *
 * Основная защита — `SameSite=Strict` у auth-cookie: браузер не шлёт её на
 * кросс-сайтовых запросах. Этот middleware — вторичный барьер (defense in
 * depth) для небезопасных методов:
 * - `Sec-Fetch-Site: cross-site` → 403 (браузерные кросс-сайтовые запросы);
 * - заголовок `Origin` с хостом, отличным от хоста запроса → 403.
 *
 * Запросы без `Origin`/`Sec-Fetch-Site` (curl, Postman, серверные клиенты)
 * пропускаются: CSRF применим только к браузеру, а API-клиенты шлют явный
 * `Authorization: Bearer`, который атакующий подделать не может.
 */
final readonly class CsrfProtectionMiddleware implements MiddlewareInterface
{
    private const UNSAFE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private ResponseFactory $responseFactory,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $method = strtoupper($request->getMethod());
        if (!in_array($method, self::UNSAFE_METHODS, true)) {
            return $handler->handle($request);
        }

        $origin = $request->getHeaderLine('Origin');
        if ($origin !== '' && $this->isCrossOrigin($origin, $request)) {
            return $this->crossSiteRejected();
        }

        if ($request->getHeaderLine('Sec-Fetch-Site') === 'cross-site') {
            return $this->crossSiteRejected();
        }

        return $handler->handle($request);
    }

    /** Origin кросс-сайтовый, если его хост (без порта) не совпал ни с одним хостом запроса. */
    private function isCrossOrigin(string $origin, ServerRequestInterface $request): bool
    {
        $originHost = parse_url($origin, PHP_URL_HOST);
        if (!is_string($originHost) || $originHost === '') {
            // Origin: null (sandboxed iframe, file://) и прочие непрозрачные
            // значения — считаем кросс-сайтовыми.
            return true;
        }
        $originHost = strtolower($originHost);

        // Хосты запроса: X-Forwarded-Host (исходный хост браузера, который
        // Next.js rewrites пробрасывает на бэкенд за прокси /finik-api/*;
        // без него Host = app:80 внутри docker-сети и сверка с Origin
        // браузера всегда проваливалась бы) и Host. Порт отбрасывается.
        // Браузер не может подставить X-Forwarded-Host на кросс-сайтовом
        // запросе: заголовок не CORS-safelisted → preflight блокирует его.
        foreach (['X-Forwarded-Host', 'Host'] as $header) {
            $value = $request->getHeaderLine($header);
            if ($value === '') {
                continue;
            }

            // X-Forwarded-Host может содержать цепочку через запятую — берём первый.
            $parts = explode(',', $value);
            $host = preg_replace('/:\d+$/', '', trim($parts[0])) ?? trim($parts[0]);
            if (strtolower($host) === $originHost) {
                return false;
            }
        }

        return true;
    }

    private function crossSiteRejected(): ResponseInterface
    {
        return $this->responseFactory->fail(
            'Cross-site request rejected.',
            httpCode: Status::FORBIDDEN,
        );
    }
}
