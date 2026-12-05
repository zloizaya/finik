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

namespace App\Module\Imbox\Application\Service;

use App\Module\Imbox\Domain\ValueObject\AmoOAuthRequestContext;
use Psr\Http\Message\ServerRequestInterface;

use function explode;
use function in_array;
use function is_string;
use function parse_url;
use function str_contains;
use function str_starts_with;
use function strtolower;
use function trim;

use const PHP_URL_HOST;
use const PHP_URL_PORT;
use const PHP_URL_SCHEME;

/**
 * Строит callback URI и URL возврата во frontend из текущего HTTP-запроса.
 *
 * Callback всегда указывает на backend (`/imbox/amocrm/oauth/callback`),
 * а frontend URL берётся из returnUrl/Origin/Referer. Это позволяет не
 * задавать оба адреса через env и корректно работать за reverse proxy.
 */
final readonly class ImboxAmoOAuthRequestContextFactory
{
    private const CALLBACK_PATH = '/imbox/amocrm/oauth/callback';

    private const DEFAULT_FRONTEND_PATH = '/#/imbox?amocrm=connected';

    public function fromRequest(
        ServerRequestInterface $request,
        ?string $returnUrl = null,
    ): AmoOAuthRequestContext {
        $requestOrigin = $this->requestOrigin($request);
        $preferredOrigin = $this->originFromHeader($request->getHeaderLine('Origin'))
            ?? $this->originFromHeader($request->getHeaderLine('Referer'));

        $frontendReturnUrl = $this->normalizeReturnUrl(
            $returnUrl,
            $preferredOrigin ?? $requestOrigin,
        ) ?? (($preferredOrigin ?? $requestOrigin) . self::DEFAULT_FRONTEND_PATH);

        return new AmoOAuthRequestContext(
            callbackUri: $requestOrigin . self::CALLBACK_PATH,
            frontendReturnUrl: $frontendReturnUrl,
        );
    }

    private function requestOrigin(ServerRequestInterface $request): string
    {
        $host = $this->firstHeaderValue($request->getHeaderLine('X-Forwarded-Host'));
        if ($host === '') {
            $host = $this->firstHeaderValue($request->getHeaderLine('Host'));
        }
        if ($host === '') {
            $host = $request->getUri()->getHost();
        }
        $host = trim($host);
        if ($host === '' || str_contains($host, '/') || str_contains($host, ' ')) {
            $host = 'localhost';
        }

        $scheme = strtolower($this->firstHeaderValue($request->getHeaderLine('X-Forwarded-Proto')));
        if ($scheme === '') {
            $scheme = strtolower($request->getUri()->getScheme());
        }
        if (!in_array($scheme, ['http', 'https'], true)) {
            $scheme = str_starts_with($host, 'localhost') || str_starts_with($host, '127.')
                ? 'http'
                : 'https';
        }

        return $scheme . '://' . $host;
    }

    private function normalizeReturnUrl(?string $returnUrl, string $trustedOrigin): ?string
    {
        if ($returnUrl === null || trim($returnUrl) === '') {
            return null;
        }

        $returnUrl = trim($returnUrl);
        $scheme = parse_url($returnUrl, PHP_URL_SCHEME);
        $host = parse_url($returnUrl, PHP_URL_HOST);
        if (!is_string($scheme) || !is_string($host) || !in_array(strtolower($scheme), ['http', 'https'], true)) {
            return null;
        }

        $port = parse_url($returnUrl, PHP_URL_PORT);
        $returnOrigin = strtolower($scheme) . '://' . strtolower($host) . (is_int($port) ? ':' . $port : '');
        if ($returnOrigin !== $trustedOrigin) {
            return null;
        }

        return $returnUrl;
    }

    private function originFromHeader(string $header): ?string
    {
        $value = $this->firstHeaderValue($header);
        if ($value === '') {
            return null;
        }

        $scheme = parse_url($value, PHP_URL_SCHEME);
        $host = parse_url($value, PHP_URL_HOST);
        if (!is_string($scheme) || !is_string($host) || !in_array(strtolower($scheme), ['http', 'https'], true)) {
            return null;
        }

        $port = parse_url($value, PHP_URL_PORT);

        return strtolower($scheme) . '://' . strtolower($host) . (is_int($port) ? ':' . $port : '');
    }

    private function firstHeaderValue(string $value): string
    {
        $parts = explode(',', $value);

        return trim($parts[0] ?? '');
    }
}
