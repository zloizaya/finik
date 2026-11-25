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

namespace App\Module\Module\Api\Middleware;

use App\Api\Shared\ResponseFactory;
use App\Shared\Module\ModuleStateInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Router\CurrentRoute;
use Yiisoft\Http\Status;

use function str_starts_with;

/**
 * Blocks routes of disabled modules with 404 so the feature looks absent.
 */
final readonly class ModuleAccessMiddleware implements MiddlewareInterface
{
    private const ALWAYS_ALLOWED_PREFIXES = [
        'module/',
        'auth/',
        'health/',
        'swagger/',
    ];

    public function __construct(
        private ModuleStateInterface $moduleState,
        private ResponseFactory $responseFactory,
        private CurrentRoute $currentRoute,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $routeName = $this->currentRoute->getName();
        if ($routeName === null || $this->isAlwaysAllowed($routeName)) {
            return $handler->handle($request);
        }

        if ($this->moduleState->isRouteAllowed($routeName)) {
            return $handler->handle($request);
        }

        return $this->responseFactory->fail(
            'Module is disabled.',
            ['code' => 'module_disabled'],
            httpCode: Status::NOT_FOUND,
        );
    }

    private function isAlwaysAllowed(string $routeName): bool
    {
        if ($routeName === 'app/index') {
            return true;
        }

        foreach (self::ALWAYS_ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($routeName, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
