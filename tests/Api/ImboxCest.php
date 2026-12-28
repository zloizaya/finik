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

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\Helper\ImboxAmoConnectionStub;
use App\Tests\Support\Helper\ImboxTalkSourceStub;
use Codeception\Util\HttpCode;

use function bin2hex;
use function is_array;
use function random_bytes;

/**
 * Imbox: read-only синхронизация чатов, история, локальные действия и доступ.
 */
final class ImboxCest
{
    /** @var list<int> */
    private array $contactIds = [];

    private string $suffix = '';

    public function _before(ApiTester $I): void
    {
        $this->suffix = bin2hex(random_bytes(4));
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->contactIds as $contactId) {
            $I->sendDELETE('/contacts/' . $contactId);
        }
        $this->contactIds = [];
        ImboxTalkSourceStub::clear();
        ImboxAmoConnectionStub::clear();
    }

    public function syncStoresConversationAndHistory(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $this->configureStub();

        $I->sendPOST('/imbox/sync', ['full' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'conversationsCreated' => 1,
                'messagesCreated' => 2,
            ],
        ]);

        $I->sendGET('/imbox/conversations');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    [
                        'externalConversationId' => 'talk-' . $this->suffix,
                        'channel' => 'telegram',
                        'status' => 'open',
                        'lastMessagePreview' => 'Добрый день!',
                    ],
                ],
            ],
        ]);
        $conversationId = $this->conversationId($I, 'talk-' . $this->suffix);
        $I->assertGreaterThan(0, $conversationId);

        $I->sendGET('/imbox/conversations/' . $conversationId . '/messages');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                ['externalMessageId' => 'msg-2-' . $this->suffix, 'direction' => 'out'],
                ['externalMessageId' => 'msg-1-' . $this->suffix, 'direction' => 'in'],
            ],
        ]);

        $I->sendGET('/imbox/conversations/' . $conversationId . '/participants');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                ['externalParticipantId' => 'client-1-' . $this->suffix, 'participantType' => 'client'],
                ['externalParticipantId' => 'user-7-' . $this->suffix, 'participantType' => 'user'],
            ],
        ]);
    }

    public function oauthStatusIsAdminOnly(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/imbox/amocrm/oauth/status');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'reauthUrl' => '/imbox/amocrm/oauth/start',
            ],
        ]);
        $I->dontSeeResponseContains('clientSecret');

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/imbox/amocrm/oauth/status');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function oauthStartRequiresCrmSettings(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Accept', 'application/json');

        $I->sendGET('/imbox/amocrm/oauth/start');

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson([
            'error_data' => [
                'code' => 'amocrm_oauth_not_configured',
            ],
        ]);
        $I->seeResponseContains('Настройки → CRM → Подключение amoCRM');
        $I->dontSeeResponseContains('AMOCRM_OAUTH');
    }

    public function syncRequiresOAuthScopeForChatHistory(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        ImboxAmoConnectionStub::configure(['accountId' => 42]);
        ImboxTalkSourceStub::configure(['error' => 'scope']);

        $I->sendPOST('/imbox/sync', ['full' => true]);

        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->seeResponseContainsJson([
            'error_data' => [
                'code' => 'amocrm_scope_missing',
                'scope' => 'external_chat_history',
                'reauthUrl' => '/imbox/amocrm/oauth/start',
            ],
        ]);
        $I->seeResponseContains('external_chat_history');
    }

    public function localActionsAndIncrementalSync(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $this->configureStub();

        $I->sendPOST('/imbox/sync', ['full' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $conversationId = $this->conversationId($I, 'talk-' . $this->suffix);

        $I->sendPATCH('/imbox/conversations/' . $conversationId . '/status', ['status' => 'closed']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'closed']]);

        $I->sendPATCH('/imbox/conversations/' . $conversationId . '/favorite', ['isFavorite' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['isFavorite' => true]]);

        $I->sendPATCH('/imbox/conversations/' . $conversationId . '/responsible', ['responsibleUserId' => 1]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['responsibleUserId' => 1]]);

        $I->sendPATCH('/imbox/conversations/' . $conversationId . '/responsible', ['responsibleUserId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['responsibleUserId' => null]]);

        $I->sendPATCH('/imbox/conversations/' . $conversationId . '/responsible', ['responsibleUserId' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/imbox/conversations/' . $conversationId . '/responsible', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/imbox/conversations/' . $conversationId . '/responsible', ['responsibleUserId' => 99999999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/imbox/conversations/bulk-status', [
            'ids' => [$conversationId],
            'status' => 'needs_reply',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['updated' => 1]]);

        $I->sendGET('/imbox/conversations/poll?since=2020-01-01T00%3A00%3A00%2B00%3A00');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $conversationId]]]);

        $this->configureStub(withNewMessage: true);
        $I->sendPOST('/imbox/sync', [
            'full' => false,
            'since' => '2026-01-01T11:00:00+00:00',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['messagesCreated' => 1]]);

        $I->sendGET('/imbox/conversations/' . $conversationId);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'needs_reply',
                'unreadCount' => 1,
                'lastMessagePreview' => 'Есть свободное время?',
            ],
        ]);

        $I->sendPOST('/imbox/conversations/' . $conversationId . '/read');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['unreadCount' => 0]]);

        $I->sendGET('/imbox/conversations?isFavorite=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $conversationId]]]]);
    }

    public function linkedContactRespectsPermissions(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $this->configureStub();
        $I->sendPOST('/imbox/sync', ['full' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $conversationId = $this->conversationId($I, 'talk-' . $this->suffix);

        $suffix = bin2hex(random_bytes(3));
        $I->sendPOST('/contacts', ['fullName' => 'Клиент Imbox ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $contactId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->contactIds[] = $contactId;

        $I->sendPOST('/imbox/conversations/' . $conversationId . '/link', [
            'entityType' => 'contact',
            'entityId' => $contactId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['contactId' => $contactId]]);

        $I->sendGET('/imbox/conversations/recent?contactId=' . $contactId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $conversationId]]]);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/imbox/conversations?contactId=' . $contactId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $conversationId]]]]);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/imbox/conversations?contactId=' . $contactId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $conversationId]]]]);

        $restricted = $this->createRestrictedUser($I);
        $this->loginAs($I, $restricted['email'], 'pass123');
        $I->sendGET('/imbox/conversations?contactId=' . $contactId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseContainsJson(['data' => ['items' => [['id' => $conversationId]]]]);

        $I->sendGET('/imbox/conversations/' . $conversationId);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function syncIsAdminOnly(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendPOST('/imbox/sync', ['full' => true]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendPOST('/imbox/sync', ['full' => true]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    /**
     * @return array{email: string, role: string}
     */
    private function createRestrictedUser(ApiTester $I): array
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $suffix = bin2hex(random_bytes(4));
        $role = 'imbox-only-' . $suffix;
        $email = $role . '@example.com';

        $I->sendPOST('/rbac/roles', [
            'name' => $role,
            'description' => 'Imbox without CRM access.',
            'permissions' => [
                'imbox/conversation/index',
                'imbox/conversation/view',
                'imbox/conversation/recent',
                'imbox/message/index',
                'imbox/participant/index',
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST('/users', ['email' => $email, 'password' => 'pass123', 'role' => $role]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return ['email' => $email, 'role' => $role];
    }

    private function configureStub(bool $withNewMessage = false): void
    {
        ImboxAmoConnectionStub::configure(['accountId' => 42]);
        $messages = [
            [
                'talkId' => 'talk-' . $this->suffix,
                'id' => 'msg-1-' . $this->suffix,
                'direction' => 'incoming',
                'authorType' => 'external',
                'authorId' => 'client-1-' . $this->suffix,
                'senderName' => 'Клиент',
                'text' => 'Здравствуйте!',
                'createdAt' => '2026-01-01T11:00:00+00:00',
            ],
            [
                'talkId' => 'talk-' . $this->suffix,
                'id' => 'msg-2-' . $this->suffix,
                'direction' => 'outgoing',
                'authorType' => 'internal',
                'authorId' => 'user-7-' . $this->suffix,
                'senderName' => 'Менеджер',
                'text' => 'Добрый день!',
                'createdAt' => '2026-01-01T12:00:00+00:00',
            ],
        ];
        if ($withNewMessage) {
            $messages[] = [
                'talkId' => 'talk-' . $this->suffix,
                'id' => 'msg-3-' . $this->suffix,
                'direction' => 'incoming',
                'authorType' => 'external',
                'authorId' => 'client-1-' . $this->suffix,
                'senderName' => 'Клиент',
                'text' => 'Есть свободное время?',
                'createdAt' => '2026-01-01T12:05:00+00:00',
            ];
        }

        ImboxTalkSourceStub::configure([
            'talks' => [
                [
                    'id' => 'talk-' . $this->suffix,
                    'channel' => 'telegram',
                    'subject' => 'Telegram',
                    'contactId' => 'contact-1-' . $this->suffix,
                    'isInWork' => true,
                    'updatedAt' => $withNewMessage
                        ? '2026-01-01T12:05:00+00:00'
                        : '2026-01-01T12:00:00+00:00',
                ],
            ],
            'messages' => $messages,
        ]);
    }

    private function conversationId(ApiTester $I, string $externalId): int
    {
        $I->sendGET('/imbox/conversations?perPage=100');
        $I->seeResponseCodeIs(HttpCode::OK);
        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0] ?? [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (is_array($item) && ($item['externalConversationId'] ?? null) === $externalId) {
                return (int) ($item['id'] ?? 0);
            }
        }

        return 0;
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }
}
