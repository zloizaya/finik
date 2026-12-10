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

namespace App\Tests\Unit\Imbox;

use App\Module\Imbox\Domain\Service\AmoAccessTokenScopeParser;
use Codeception\Test\Unit;

use function base64_encode;
use function json_encode;
use function rtrim;
use function strtr;

final class AmoAccessTokenScopeParserTest extends Unit
{
    public function testParsesSpaceSeparatedScopeClaimFromJwt(): void
    {
        $token = $this->jwt([
            'scope' => 'push_notifications files crm files_delete notifications',
        ]);

        $this->assertSame(
            ['push_notifications', 'files', 'crm', 'files_delete', 'notifications'],
            (new AmoAccessTokenScopeParser())->parse($token),
        );
    }

    public function testParsesArrayScopeClaimAndDeduplicates(): void
    {
        $token = $this->jwt([
            'scope' => ['crm', 'files', 'crm'],
        ]);

        $this->assertSame(
            ['crm', 'files'],
            (new AmoAccessTokenScopeParser())->parse($token),
        );
    }

    public function testParsesScopesArrayClaimFromJwt(): void
    {
        $token = $this->jwt([
            'scopes' => ['push_notifications', 'files', 'crm', 'files_delete', 'notifications'],
        ]);

        $this->assertSame(
            ['push_notifications', 'files', 'crm', 'files_delete', 'notifications'],
            (new AmoAccessTokenScopeParser())->parse($token),
        );
    }

    public function testPrefersScopesArrayOverScopeString(): void
    {
        $token = $this->jwt([
            'scopes' => ['crm', 'files'],
            'scope' => 'notifications',
        ]);

        $this->assertSame(
            ['crm', 'files'],
            (new AmoAccessTokenScopeParser())->parse($token),
        );
    }

    public function testReturnsNullForOpaqueToken(): void
    {
        $this->assertNull((new AmoAccessTokenScopeParser())->parse('opaque-access-token'));
    }

    public function testReturnsNullWhenJwtHasNoScopeClaim(): void
    {
        $token = $this->jwt(['sub' => '42']);

        $this->assertNull((new AmoAccessTokenScopeParser())->parse($token));
    }

    public function testReturnsNullForMalformedPayload(): void
    {
        $token = $this->base64Url('{"alg":"none","typ":"JWT"}')
            . '.' . $this->base64Url('{"scope":')
            . '.sig';

        $this->assertNull((new AmoAccessTokenScopeParser())->parse($token));
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function jwt(array $claims): string
    {
        return $this->base64Url('{"alg":"none","typ":"JWT"}')
            . '.' . $this->base64Url((string) json_encode($claims))
            . '.signature';
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
