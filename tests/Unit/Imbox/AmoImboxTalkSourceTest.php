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

use AmoCRM\Exceptions\AmoCRMApiException;
use App\Module\Crm\Domain\Service\AmoReadApiInterface;
use App\Module\Imbox\Application\Service\ImboxAmoOAuthServiceInterface;
use App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException;
use App\Module\Imbox\Domain\Service\ImboxAmoReadApiFactoryInterface;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthAccessToken;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthCallbackResult;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthConnectionState;
use App\Module\Imbox\Infrastructure\Amo\AmoImboxTalkSource;
use App\Tests\Support\Crm\FakeAmoReadApi;
use Codeception\Test\Unit;
use LogicException;

final class AmoImboxTalkSourceTest extends Unit
{
    public function testForbiddenInvalidScopeMarksOauthScopeMissing(): void
    {
        $api = new FakeAmoReadApi([]);
        $api->talkMessagesError = new AmoCRMApiException('Invalid scope', 403, [], 'Invalid scope');
        $oauth = new RecordingImboxAmoOAuthService();
        $source = new AmoImboxTalkSource(
            new class ($api) implements ImboxAmoReadApiFactoryInterface {
                public function __construct(private readonly AmoReadApiInterface $api) {}

                public function create(): AmoReadApiInterface
                {
                    return $this->api;
                }
            },
            $oauth,
        );

        try {
            $source->fetchMessages('123');
            $this->fail('Expected ImboxAmoOAuthException.');
        } catch (ImboxAmoOAuthException $exception) {
            $this->assertSame('amocrm_scope_missing', $exception->getErrorData()['code'] ?? null);
        }

        $this->assertCount(1, $oauth->scopeMissingErrors);
        $this->assertStringContainsString('403 Invalid scope', $oauth->scopeMissingErrors[0]);
        $this->assertCount(0, $oauth->invalidErrors);
    }

    public function testTariffForbiddenDoesNotMarkScopeMissing(): void
    {
        $api = new FakeAmoReadApi([]);
        $api->talkMessagesError = new AmoCRMApiException(
            'Tariff plan does not include chat history',
            403,
            [],
            'Tariff plan does not include chat history',
        );
        $oauth = new RecordingImboxAmoOAuthService();
        $source = new AmoImboxTalkSource(
            new class ($api) implements ImboxAmoReadApiFactoryInterface {
                public function __construct(private readonly AmoReadApiInterface $api) {}

                public function create(): AmoReadApiInterface
                {
                    return $this->api;
                }
            },
            $oauth,
        );

        try {
            $source->fetchMessages('123');
            $this->fail('Expected ImboxAmoOAuthException.');
        } catch (ImboxAmoOAuthException $exception) {
            $this->assertSame('amocrm_tariff_scope_unavailable', $exception->getErrorData()['code'] ?? null);
        }

        $this->assertCount(0, $oauth->scopeMissingErrors);
    }
}

final class RecordingImboxAmoOAuthService implements ImboxAmoOAuthServiceInterface
{
    /** @var list<string> */
    public array $scopeMissingErrors = [];

    /** @var list<string> */
    public array $invalidErrors = [];

    public function getStatus(): AmoOAuthConnectionState
    {
        return new AmoOAuthConnectionState(
            configured: false,
            missingConfiguration: [],
            status: 'disconnected',
            accountId: null,
            subdomain: null,
            tokenMask: null,
            scopes: [],
            hasChatHistoryScope: false,
            accessExpiresAt: null,
            lastError: null,
            reauthRequired: true,
        );
    }

    public function authorizeUrl(?int $userId, string $redirectUri, string $frontendReturnUrl): string
    {
        throw new LogicException('Not used in tests.');
    }

    public function handleCallback(
        string $state,
        string $code,
        ?string $referer = null,
        ?string $error = null,
    ): AmoOAuthCallbackResult {
        throw new LogicException('Not used in tests.');
    }

    public function accessToken(): AmoOAuthAccessToken
    {
        throw new LogicException('Not used in tests.');
    }

    public function markInvalid(string $error): void
    {
        $this->invalidErrors[] = $error;
    }

    public function markScopeMissing(string $error): void
    {
        $this->scopeMissingErrors[] = $error;
    }

    public function disconnect(): void {}
}
