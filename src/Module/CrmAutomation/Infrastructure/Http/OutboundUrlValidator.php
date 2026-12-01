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

namespace App\Module\CrmAutomation\Infrastructure\Http;

use App\Module\CrmAutomation\Domain\Service\OutboundUrlValidatorInterface;
use App\Shared\Domain\Network\UrlGuard;
use InvalidArgumentException;

use function dns_get_record;
use function filter_var;
use function gethostbynamel;
use function in_array;
use function is_array;
use function is_string;
use function mb_strtolower;
use function parse_url;
use function rtrim;
use function sprintf;
use function str_ends_with;
use function str_starts_with;
use function strtolower;
use function substr;
use function trim;

use const DNS_A;
use const DNS_AAAA;
use const FILTER_VALIDATE_IP;
use const FILTER_VALIDATE_URL;

/**
 * SSRF-валидатор исходящих URL автоматизации.
 *
 * Жёстче общего `UrlGuard`: только HTTPS, без userinfo, без localhost и
 * служебных доменов. Полная проверка резолвит A/AAAA и проверяет каждый IP
 * (защита от DNS-rebinding: клиент затем закрепляет IP через CURLOPT_RESOLVE).
 */
final readonly class OutboundUrlValidator implements OutboundUrlValidatorInterface
{
    private const BLOCKED_SUFFIXES = [
        '.localhost',
        '.local',
        '.internal',
        '.home',
        '.lan',
        '.localdomain',
        '.intranet',
        '.corp',
    ];

    public function assertSafeSyntax(string $url): void
    {
        $url = trim($url);
        $parts = parse_url($url);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException('URL must be absolute.');
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw new InvalidArgumentException('Only HTTPS URLs are allowed.');
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('Invalid URL.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('URL must not contain credentials.');
        }

        $host = $parts['host'];
        if ($host === '') {
            throw new InvalidArgumentException('URL host is required.');
        }

        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        $lower = mb_strtolower(rtrim($host, '.'));
        if ($lower === 'localhost' || in_array($lower, ['localhost.localdomain'], true)) {
            throw new InvalidArgumentException('Localhost URLs are not allowed.');
        }

        foreach (self::BLOCKED_SUFFIXES as $suffix) {
            if (str_ends_with($lower, $suffix)) {
                throw new InvalidArgumentException('Private/serve domain names are not allowed.');
            }
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false || str_contains($host, ':')) {
            $this->assertPublicIp($host);
        }
    }

    public function resolveAndAssert(string $url): array
    {
        $this->assertSafeSyntax($url);
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $ips = [];
        $records = dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                $ip = $record['ip'] ?? $record['ipv6'] ?? null;
                if (is_string($ip) && $ip !== '') {
                    $ips[] = $ip;
                }
            }
        }

        if ($ips === []) {
            $resolved = gethostbynamel($host);
            if (is_array($resolved)) {
                $ips = $resolved;
            }
        }

        $ips = array_values(array_unique($ips));
        if ($ips === []) {
            throw new InvalidArgumentException(sprintf('Unable to resolve host "%s".', $host));
        }

        foreach ($ips as $ip) {
            $this->assertPublicIp($ip);
        }

        /** @var list<string> $ips */
        return $ips;
    }

    private function assertPublicIp(string $ip): void
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false && !str_contains($ip, ':')) {
            throw new InvalidArgumentException('Invalid IP address.');
        }

        $url = str_contains($ip, ':') ? 'https://[' . $ip . ']' : 'https://' . $ip;
        try {
            UrlGuard::assertSafeExternalUrl($url);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException(
                sprintf('URL resolves to a private or reserved address (%s).', $ip),
                0,
                $exception,
            );
        }
    }
}
