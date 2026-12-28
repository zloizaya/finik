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
 */

namespace App\Module\Wazzup\Application\Service;

use App\Environment;
use Psr\Http\Message\ServerRequestInterface;

use function getenv;
use function is_string;
use function rtrim;
use function trim;

final readonly class WazzupPublicBaseUrlResolver
{
    public function resolve(ServerRequestInterface $request, ?bool $allowRequestFallback = null): ?string
    {
        foreach (['APP_PUBLIC_BASE_URL', 'APP_URL'] as $key) {
            $value = $this->envValue($key);
            if ($value !== null) {
                return rtrim($value, '/');
            }
        }

        if (!($allowRequestFallback ?? !Environment::isProd())) {
            return null;
        }

        $uri = $request->getUri();
        if ($uri->getHost() !== '') {
            $scheme = $uri->getScheme() !== '' ? $uri->getScheme() : 'http';

            return rtrim($scheme . '://' . $uri->getAuthority(), '/');
        }

        return null;
    }

    private function envValue(string $key): ?string
    {
        $value = getenv($key, true);
        if (!is_string($value) || trim($value) === '') {
            $value = getenv($key);
        }
        if (!is_string($value) || trim($value) === '') {
            $env = $_ENV[$key] ?? null;
            $value = is_string($env) ? $env : null;
        }
        if (!is_string($value) || trim($value) === '') {
            $server = $_SERVER[$key] ?? null;
            $value = is_string($server) ? $server : null;
        }
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }
}
