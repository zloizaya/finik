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

namespace App\Module\Imbox\Infrastructure\Amo;

use App\Module\Imbox\Application\Service\ImboxAmoOAuthServiceInterface;
use App\Module\Imbox\Domain\Exception\ImboxAttachmentDownloadException;
use App\Module\Imbox\Domain\Service\ImboxAttachmentDownloaderInterface;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthAccessToken;
use App\Module\Imbox\Domain\ValueObject\ImboxDownloadedFile;
use finfo;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Throwable;

use function basename;
use function ctype_digit;
use function dirname;
use function dns_get_record;
use function explode;
use function filter_var;
use function in_array;
use function is_array;
use function is_string;
use function mb_substr;
use function parse_url;
use function preg_match;
use function preg_replace;
use function rawurldecode;
use function rtrim;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strtolower;
use function trim;

use const DNS_A;
use const DNS_AAAA;
use const FILEINFO_MIME_TYPE;
use const FILTER_FLAG_NO_PRIV_RANGE;
use const FILTER_FLAG_NO_RES_RANGE;
use const FILTER_VALIDATE_IP;

final readonly class AmoImboxAttachmentDownloader implements ImboxAttachmentDownloaderInterface
{
    public const DEFAULT_MAX_BYTES = 52_428_800;

    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requestFactory,
        private ImboxAmoOAuthServiceInterface $oauth,
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
    ) {
    }

    public function download(string $url): ImboxDownloadedFile
    {
        $currentUrl = $this->assertSafeUrl($url);
        $token = $this->tryAccessToken();
        $authRetried = false;
        $redirects = 0;

        while (true) {
            $isAmoHost = $this->isAmoHost($currentUrl, $token);
            $request = $this->requestFactory
                ->createRequest('GET', $currentUrl)
                ->withHeader('Accept', '*/*')
                ->withHeader('User-Agent', 'Finik Imbox');

            if ($isAmoHost && $token !== null) {
                $request = $request->withHeader('Authorization', 'Bearer ' . $token->accessToken);
            }

            try {
                $response = $this->client->sendRequest($request);
            } catch (Throwable $exception) {
                throw new ImboxAttachmentDownloadException('Не удалось подключиться к серверу вложения.', 0, $exception);
            }

            $status = $response->getStatusCode();

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                ++$redirects;
                if ($redirects > 5) {
                    throw new ImboxAttachmentDownloadException('Слишком много перенаправлений при скачивании.');
                }

                $location = trim($response->getHeaderLine('Location'));
                if ($location === '') {
                    throw new ImboxAttachmentDownloadException('Сервер вложения вернул пустое перенаправление.');
                }

                $currentUrl = $this->assertSafeUrl($this->resolveRedirect($currentUrl, $location));
                continue;
            }

            if (in_array($status, [401, 403], true) && $isAmoHost && !$authRetried) {
                $authRetried = true;
                $freshToken = $this->tryAccessToken();
                if ($freshToken !== null && ($token === null || $freshToken->accessToken !== $token->accessToken)) {
                    $token = $freshToken;
                    continue;
                }
            }

            if ($status < 200 || $status >= 300) {
                throw new ImboxAttachmentDownloadException('Скачивание вложения завершилось с HTTP ' . $status . '.');
            }

            $lengthHeader = trim($response->getHeaderLine('Content-Length'));
            if ($lengthHeader !== '' && ctype_digit($lengthHeader) && (int) $lengthHeader > $this->maxBytes) {
                throw new ImboxAttachmentDownloadException('Размер вложения превышает допустимый лимит.');
            }

            $body = $response->getBody();
            if ($body->isSeekable()) {
                $body->rewind();
            }

            $contents = '';
            while (!$body->eof()) {
                $chunk = $body->read(65_536);
                if ($chunk === '') {
                    break;
                }
                $contents .= $chunk;
                if (strlen($contents) > $this->maxBytes) {
                    throw new ImboxAttachmentDownloadException('Размер вложения превышает допустимый лимит.');
                }
            }

            $size = strlen($contents);
            if ($size > $this->maxBytes) {
                throw new ImboxAttachmentDownloadException('Размер вложения превышает допустимый лимит.');
            }

            $mimeType = $this->detectMimeType($contents, $response->getHeaderLine('Content-Type'));
            $fileName = $this->resolveFileName($response->getHeaderLine('Content-Disposition'), $currentUrl);

            return new ImboxDownloadedFile($fileName, $mimeType, $size, $contents);
        }
    }

    private function tryAccessToken(): ?AmoOAuthAccessToken
    {
        try {
            return $this->oauth->accessToken();
        } catch (Throwable) {
            return null;
        }
    }

    private function isAmoHost(string $url, ?AmoOAuthAccessToken $token): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }

        if ($token !== null) {
            $subdomain = strtolower(trim($token->subdomain));
            if ($subdomain !== '' && str_contains($subdomain, '.')
                && ($host === $subdomain || str_ends_with($host, '.' . $subdomain))
            ) {
                return true;
            }
        }

        return false;
    }

    private function assertSafeUrl(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new ImboxAttachmentDownloadException('Некорректная ссылка на вложение.');
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new ImboxAttachmentDownloadException('Недопустимая схема ссылки на вложение.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new ImboxAttachmentDownloadException('Ссылка на вложение не должна содержать учётные данные.');
        }

        $host = strtolower($parts['host'] ?? '');
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            throw new ImboxAttachmentDownloadException('Недопустимый адрес сервера вложения.');
        }

        $ip = trim($host, '[]');
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            if (!$this->isPublicIp($ip)) {
                throw new ImboxAttachmentDownloadException('Недопустимый адрес сервера вложения.');
            }

            return $url;
        }

        $resolved = dns_get_record($host, DNS_A | DNS_AAAA);
        if ($resolved === false || $resolved === []) {
            throw new ImboxAttachmentDownloadException('Не удалось определить адрес сервера вложения.');
        }

        $addresses = [];
        foreach ($resolved as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($address) && $address !== '') {
                $addresses[] = $address;
            }
        }

        if ($addresses === []) {
            throw new ImboxAttachmentDownloadException('Не удалось определить адрес сервера вложения.');
        }

        foreach ($addresses as $address) {
            if (!$this->isPublicIp($address)) {
                throw new ImboxAttachmentDownloadException('Недопустимый адрес сервера вложения.');
            }
        }

        return $url;
    }

    private function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }

    private function resolveRedirect(string $baseUrl, string $location): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($baseUrl);
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $authority = $scheme . '://' . $host . $port;

        if (str_starts_with($location, '//')) {
            return $scheme . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $authority . $location;
        }

        $basePath = $parts['path'] ?? '/';
        $directory = rtrim(dirname($basePath), '/');

        return $authority . ($directory === '' ? '' : $directory) . '/' . $location;
    }

    private function detectMimeType(string $contents, string $contentTypeHeader): string
    {
        $detected = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if (is_string($detected) && $detected !== '') {
            return $detected;
        }

        $header = strtolower(trim($contentTypeHeader));
        if ($header !== '') {
            return trim(explode(';', $header)[0]);
        }

        return 'application/octet-stream';
    }

    private function resolveFileName(string $contentDisposition, string $url): string
    {
        $name = '';
        if ($contentDisposition !== '') {
            if (preg_match("/filename\\*\\s*=\\s*([^']*)'[^']*'([^;]+)/i", $contentDisposition, $matches) === 1) {
                $name = rawurldecode(trim($matches[2], "\"' "));
            } elseif (preg_match('/filename\\s*=\\s*(?:"([^"]+)"|([^;]+))/i', $contentDisposition, $matches) === 1) {
                $name = trim($matches[1] !== '' ? $matches[1] : ($matches[2] ?? ''));
            }
        }

        if ($name === '') {
            $path = (string) parse_url($url, PHP_URL_PATH);
            $name = rawurldecode(basename($path));
        }

        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $name) ?? '';
        $name = trim($name, " \t\n\r\0\x0B\"'");
        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'file';
        }

        return mb_substr($name, 0, 255);
    }
}
