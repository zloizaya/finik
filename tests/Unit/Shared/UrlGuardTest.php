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

namespace App\Tests\Unit\Shared;

use App\Shared\Domain\Network\UrlGuard;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SSRF-защита: URL на приватные/резервные адреса должны быть отвергнуты.
 * Host-литералы (IP) не резолвятся — тесты не зависят от DNS.
 */
final class UrlGuardTest extends TestCase
{
    #[Test]
    public function acceptsPublicHttpUrl(): void
    {
        UrlGuard::assertSafeExternalUrl('https://example.com/hook');
    }

    #[Test]
    public function acceptsPublicIpv4Literal(): void
    {
        UrlGuard::assertSafeExternalUrl('http://93.184.216.34/path');
    }

    #[Test]
    public function rejectsLoopbackIpv4(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('http://127.0.0.1/hook');
    }

    #[Test]
    public function rejectsPrivateRange10(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('http://10.0.0.5/hook');
    }

    #[Test]
    public function rejectsPrivateRange172(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('http://172.16.0.1/hook');
    }

    #[Test]
    public function rejectsPrivateRange192(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('http://192.168.1.10/hook');
    }

    #[Test]
    public function rejectsLinkLocalMetadata(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('http://169.254.169.254/latest/meta-data');
    }

    #[Test]
    public function rejectsCgnat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('http://100.64.0.1/hook');
    }

    #[Test]
    public function rejectsIpv6Loopback(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('http://[::1]/hook');
    }

    #[Test]
    public function rejectsIpv6UniqueLocal(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('http://[fd12:3456::1]/hook');
    }

    #[Test]
    public function rejectsIpv6LinkLocal(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('http://[fe80::1]/hook');
    }

    #[Test]
    public function rejectsNonHttpScheme(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('ftp://example.com/hook');
    }

    #[Test]
    public function rejectsNonUrl(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('not a url');
    }

    #[Test]
    public function rejectsEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlGuard::assertSafeExternalUrl('');
    }
}
