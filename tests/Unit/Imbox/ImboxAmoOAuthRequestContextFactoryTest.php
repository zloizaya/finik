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

use App\Module\Imbox\Application\Service\ImboxAmoOAuthRequestContextFactory;
use Codeception\Test\Unit;
use GuzzleHttp\Psr7\ServerRequest;

final class ImboxAmoOAuthRequestContextFactoryTest extends Unit
{
    public function testDerivesCallbackFromRequestAndFrontendFromReferer(): void
    {
        $request = new ServerRequest(
            'GET',
            'https://api.finik.test/imbox/amocrm/oauth/start',
            ['Referer' => 'https://finik.test/settings#/crm'],
        );

        $context = (new ImboxAmoOAuthRequestContextFactory())->fromRequest($request);

        $this->assertSame(
            'https://api.finik.test/imbox/amocrm/oauth/callback',
            $context->callbackUri,
        );
        $this->assertSame(
            'https://finik.test/#/imbox?amocrm=connected',
            $context->frontendReturnUrl,
        );
    }

    public function testUsesForwardedHostAndProto(): void
    {
        $request = new ServerRequest(
            'GET',
            'http://app:80/imbox/amocrm/oauth/start',
            [
                'Host' => 'app:80',
                'X-Forwarded-Host' => 'finik.example',
                'X-Forwarded-Proto' => 'https',
                'Origin' => 'https://finik.example',
            ],
        );

        $context = (new ImboxAmoOAuthRequestContextFactory())->fromRequest($request);

        $this->assertSame(
            'https://finik.example/imbox/amocrm/oauth/callback',
            $context->callbackUri,
        );
        $this->assertSame(
            'https://finik.example/#/imbox?amocrm=connected',
            $context->frontendReturnUrl,
        );
    }

    public function testAcceptsSameOriginReturnUrlAndRejectsExternal(): void
    {
        $factory = new ImboxAmoOAuthRequestContextFactory();
        $request = new ServerRequest(
            'GET',
            'https://api.finik.test/imbox/amocrm/oauth/start',
            ['Origin' => 'https://finik.test'],
        );

        $accepted = $factory->fromRequest(
            $request,
            'https://finik.test/#/imbox?amocrm=connected&from=oauth',
        );
        $this->assertSame(
            'https://finik.test/#/imbox?amocrm=connected&from=oauth',
            $accepted->frontendReturnUrl,
        );

        $rejected = $factory->fromRequest($request, 'https://evil.test/phishing');
        $this->assertSame(
            'https://finik.test/#/imbox?amocrm=connected',
            $rejected->frontendReturnUrl,
        );
    }

    public function testFallsBackToRequestOriginWithoutHeaders(): void
    {
        $request = new ServerRequest(
            'GET',
            'http://localhost:8080/imbox/amocrm/oauth/start',
        );

        $context = (new ImboxAmoOAuthRequestContextFactory())->fromRequest($request);

        $this->assertSame(
            'http://localhost:8080/imbox/amocrm/oauth/callback',
            $context->callbackUri,
        );
        $this->assertSame(
            'http://localhost:8080/#/imbox?amocrm=connected',
            $context->frontendReturnUrl,
        );
    }
}
