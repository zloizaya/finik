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

namespace App\Shared\Domain\Network;

use InvalidArgumentException;

use function filter_var;
use function gethostbynamel;
use function inet_ntop;
use function inet_pton;
use function ip2long;
use function ord;
use function pack;
use function parse_url;
use function str_contains;
use function str_ends_with;
use function str_repeat;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use function unpack;

/**
 * Защита от SSRF: запрещает URL, указывающие на приватные/служебные сети.
 * Применяется к webhook-адресам получателей уведомлений и URL-полям
 * банковских учётных данных (например, `base_url` у Sber).
 */
final class UrlGuard
{
    /**
     * @throws InvalidArgumentException если URL непригоден для внешнего запроса
     */
    public static function assertSafeExternalUrl(string $url): void
    {
        $parts = parse_url($url);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException('Invalid URL.');
        }

        $scheme = strtolower($parts['scheme']);

        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new InvalidArgumentException('URL scheme must be http or https.');
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('Invalid URL.');
        }

        $host = $parts['host'];

        if ($host === '') {
            throw new InvalidArgumentException('Invalid URL.');
        }

        // parse_url отдаёт IPv6 в скобках ([::1]) — убираем их перед проверкой.
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        // Хост-литералы — IP, проверяем напрямую; домены — resolve + проверка IP.
        if (self::looksLikeIp($host)) {
            if (self::isPrivateIp($host)) {
                throw new InvalidArgumentException('URL host points to a private or reserved address.');
            }

            return;
        }

        $ips = self::resolveHost($host);

        if ($ips === []) {
            throw new InvalidArgumentException('Unable to resolve URL host.');
        }

        foreach ($ips as $ip) {
            if (self::isPrivateIp($ip)) {
                throw new InvalidArgumentException('URL host resolves to a private or reserved address.');
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function resolveHost(string $host): array
    {
        $ips = gethostbynamel($host);

        if ($ips === false) {
            return [];
        }

        /** @var list<string> $ips */
        return $ips;
    }

    private static function looksLikeIp(string $host): bool
    {
        // Берётся хост из parse_url без скобок, поэтому IPv6 сверяем через inet_pton.
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        return inet_pton($host) !== false;
    }

    private static function isPrivateIp(string $ip): bool
    {
        // IPv6: ::1, fc00::/7, fe80::/10 и маппинг IPv4 (::ffff:x.x.x.x).
        if (str_contains($ip, ':')) {
            $packed = inet_pton($ip);

            if ($packed === false || strlen($packed) !== 16) {
                return true;
            }

            // ::1 loopback
            if ($packed === str_repeat("\0", 15) . "\x01") {
                return true;
            }

            $b0 = ord($packed[0]);
            $b1 = ord($packed[1]);

            // fc00::/7 (unique local)
            if (($b0 & 0xFE) === 0xFC) {
                return true;
            }

            // fe80::/10 (link-local)
            if ($b0 === 0xFE && ($b1 & 0xC0) === 0x80) {
                return true;
            }

            // ::ffff:0:0/96 — IPv4-mapped, проверяем нижние 4 байта как IPv4.
            $v4mapped = substr($packed, 0, 12) === str_repeat("\0", 10) . "\xFF\xFF";

            if ($v4mapped) {
                $v4 = inet_ntop(substr($packed, 12, 4));

                return $v4 !== false && self::isPrivateIpv4($v4);
            }

            // ::/96, прочие нестандартные — считаем приватными (осторожность).
            $allTopZero = $b0 === 0 && $b1 === 0 && substr($packed, 0, 12) === str_repeat("\0", 12);

            return $allTopZero;
        }

        return self::isPrivateIpv4($ip);
    }

    private static function isPrivateIpv4(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return true;
        }

        $long = ip2long($ip);

        if ($long === false) {
            return true;
        }

        $long = unpack('N', pack('N', $long)); // unsigned
        $n = $long === false ? 0 : (int) $long[1];

        return match (true) {
            // 0.0.0.0/8
            ($n & 0xFF000000) === 0x00000000 => true,
            // 10.0.0.0/8
            ($n & 0xFF000000) === 0x0A000000 => true,
            // 127.0.0.0/8 loopback
            ($n & 0xFF000000) === 0x7F000000 => true,
            // 169.254.0.0/16 link-local
            ($n & 0xFFFF0000) === 0xA9FE0000 => true,
            // 172.16.0.0/12
            ($n & 0xFFF00000) === 0xAC100000 => true,
            // 192.0.0.0/24 IETF protocol assignments
            ($n & 0xFFFFFF00) === 0xC0000000 => true,
            // 192.168.0.0/16
            ($n & 0xFFFF0000) === 0xC0A80000 => true,
            // 198.18.0.0/15 benchmarking
            ($n & 0xFFFE0000) === 0xC6120000 => true,
            // 100.64.0.0/10 CGNAT
            ($n & 0xFFC00000) === 0x64400000 => true,
            // 192.0.2.0/24 TEST-NET-1, 198.51.100.0/24 TEST-NET-2, 203.0.113.0/24 TEST-NET-3
            ($n & 0xFFFFFF00) === 0xC0000200 => true,
            ($n & 0xFFFFFF00) === 0xC6336400 => true,
            ($n & 0xFFFFFF00) === 0xCB007100 => true,
            // 240.0.0.0/4 reserved
            ($n & 0xF0000000) === 0xF0000000 => true,
            default => false,
        };
    }
}
