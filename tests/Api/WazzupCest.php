<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\DealApiTrait;
use App\Tests\Support\Helper\WazzupClientStub;
use Codeception\Util\HttpCode;

use function bin2hex;
use function is_array;
use function json_decode;
use function ltrim;
use function random_bytes;
use function random_int;
use function strrpos;
use function substr;
use function time;

final class WazzupCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $contactIds = [];
    /** @var list<int> */
    private array $counterpartyIds = [];
    /** @var list<int> */
    private array $dealIds = [];
    private string $suffix = '';

    public function _before(ApiTester $I): void
    {
        $this->suffix = bin2hex(random_bytes(4));
        WazzupClientStub::clear();
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->dealIds as $id) {
            $this->deleteDeal($I, $id);
        }
        foreach ($this->contactIds as $id) {
            $I->sendDELETE('/contacts/' . $id);
        }
        foreach ($this->counterpartyIds as $id) {
            $I->sendDELETE('/counterparties/' . $id);
        }
        $this->contactIds = [];
        $this->counterpartyIds = [];
        $this->dealIds = [];
        WazzupClientStub::clear();
    }

    public function settingsRegistrationChannelsAndAdminOnly(ApiTester $I): void
    {
        WazzupClientStub::configure([
            'channels' => [[
                'channelId' => 'ch-main-' . $this->suffix,
                'transport' => 'whatsapp',
                'plainId' => '+79990001122',
                'state' => 'active',
            ]],
        ]);
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendPUT('/wazzup/settings', ['apiKey' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['apiKeyConfigured' => false]]);

        $I->sendPUT('/wazzup/settings', ['apiKey' => 'wz-key-' . $this->suffix]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'apiKeyConfigured' => true,
                'webhookRegistered' => true,
                'webhookError' => null,
            ],
        ]);
        $config = WazzupClientStub::config();
        $I->assertStringContainsString('/wazzup/webhook/', (string) ($config['lastWebhookUri'] ?? ''));
        $I->assertGreaterThanOrEqual(1, (int) ($config['webhookCalls'] ?? 0));

        $I->sendPOST('/wazzup/channels/sync');
        $I->seeResponseCodeIs(HttpCode::OK);
        $decoded = json_decode($I->grabResponse(), true);
        $items = is_array($decoded) && is_array($decoded['data']['items'] ?? null) ? $decoded['data']['items'] : [];
        $found = false;
        foreach ($items as $channel) {
            if (is_array($channel) && ($channel['channelId'] ?? null) === 'ch-main-' . $this->suffix) {
                $found = ($channel['transport'] ?? null) === 'whatsapp'
                    && ($channel['status'] ?? null) === 'active'
                    && ($channel['needsAttention'] ?? null) === false;
            }
        }
        $I->assertTrue($found);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/wazzup/settings');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/wazzup/channels');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST('/wazzup/channels/sync');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function webhookStoresIncomingMatchesContactAndUpdatesStatus(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        [$secret, $apiKey] = $this->enableWazzup($I);

        $phone = '+7999' . random_int(1000000, 9999999);
        $I->sendPOST('/counterparties', [
            'name' => 'WZ CP ' . $this->suffix,
            'phone' => $phone,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendPOST('/contacts', [
            'fullName' => 'Клиент WZ ' . $this->suffix,
            'phone' => $phone,
            'counterpartyId' => $counterpartyId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $contactId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->contactIds[] = $contactId;
        $dealId = $this->createDeal($I, [
            'contactId' => $contactId,
            'counterpartyId' => $counterpartyId,
        ]);
        $this->dealIds[] = $dealId;

        $messageId = 'wz-msg-' . $this->suffix;
        $channelId = 'ch-in-' . $this->suffix;
        $chatId = ltrim($phone, '+');
        $payload = [
            'messages' => [[
                'messageId' => $messageId,
                'channelId' => $channelId,
                'chatType' => 'whatsapp',
                'chatId' => $chatId,
                'dateTime' => (string) (time() * 1000),
                'type' => 'text',
                'text' => 'Привет из Wazzup ' . $this->suffix,
                'contact' => ['name' => 'Клиент WZ ' . $this->suffix, 'phone' => $phone],
            ]],
            'channelsUpdates' => [[
                'channelId' => 'ch-qr-' . $this->suffix,
                'state' => 'qr',
                'qr' => 'base64qr',
            ]],
        ];
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wazzup/webhook/wrong-secret', $payload);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->deleteHeader('Authorization');
        $I->sendPOST('/wazzup/webhook/' . $secret, $payload);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->deleteHeader('Authorization');
        $I->amBearerAuthenticated('wrong-token');
        $I->sendPOST('/wazzup/webhook/' . $secret, $payload);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->deleteHeader('Authorization');
        $I->amBearerAuthenticated($apiKey);
        $I->sendPOST('/wazzup/webhook/' . $secret, $payload);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['ok' => true, 'messages' => 1, 'channels' => 1]]);

        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/imbox/conversations', ['provider' => 'wazzup', 'search' => 'Клиент WZ ' . $this->suffix, 'perPage' => 50]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $item = $this->firstItem($I);
        $I->assertNotEmpty($item);
        $I->assertSame('wazzup', $item['provider'] ?? null);
        $I->assertSame('whatsapp', $item['channel'] ?? null);
        $I->assertSame($chatId, $item['chatId'] ?? null);
        $I->assertSame('whatsapp', $item['chatType'] ?? null);
        $I->assertSame($contactId, $item['contactId'] ?? null);
        $I->assertSame($dealId, $item['dealId'] ?? null);
        $I->assertTrue($item['canReply'] ?? false);
        $conversationId = (int) ($item['id'] ?? 0);
        $I->assertGreaterThan(0, $conversationId);

        $I->sendGET('/imbox/conversations/' . $conversationId . '/messages');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [[
            'externalMessageId' => $messageId,
            'direction' => 'in',
            'text' => 'Привет из Wazzup ' . $this->suffix,
        ]]]);

        $I->deleteHeader('Authorization');
        $I->amBearerAuthenticated($apiKey);
        $I->sendPOST('/wazzup/webhook/' . $secret, [
            'statuses' => [['messageId' => $messageId, 'status' => 'delivered', 'timestamp' => time() * 1000]],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['statuses' => 1]]);
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/imbox/conversations/' . $conversationId . '/messages');
        $I->seeResponseContainsJson(['data' => [['externalMessageId' => $messageId, 'deliveryStatus' => 'delivered']]]);

        $I->deleteHeader('Authorization');
        $I->amBearerAuthenticated($apiKey);
        $I->sendPOST('/wazzup/webhook/' . $secret, ['messages' => $payload['messages']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/imbox/conversations/' . $conversationId . '/messages');
        $decoded = json_decode($I->grabResponse(), true);
        $messages = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $count = 0;
        foreach ($messages as $message) {
            if (($message['externalMessageId'] ?? null) === $messageId) {
                ++$count;
            }
        }
        $I->assertSame(1, $count);

        $I->sendGET('/wazzup/channels');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [[
            'channelId' => 'ch-qr-' . $this->suffix,
            'status' => 'qr',
            'needsAttention' => true,
            'hasQr' => true,
        ]]]]);
    }

    public function outgoingMessageIsIdempotentAndManagerCanReply(ApiTester $I): void
    {
        WazzupClientStub::configure([]);
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        [$secret, $apiKey] = $this->enableWazzup($I);
        $conversationId = $this->createIncomingConversation($I, $secret, $apiKey);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $crmMessageId = 'crm-' . $this->suffix;
        $body = ['conversationId' => $conversationId, 'text' => 'Ответ менеджера ' . $this->suffix, 'crmMessageId' => $crmMessageId];
        $I->sendPOST('/wazzup/message', $body);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['idempotent' => false, 'deliveryStatus' => 'sent']]);
        $first = json_decode($I->grabResponse(), true);
        $firstMessageId = is_array($first) && is_array($first['data'] ?? null) ? ($first['data']['messageId'] ?? null) : null;
        $I->assertNotNull($firstMessageId);

        $stubConfig = WazzupClientStub::config();
        $I->assertSame(1, (int) ($stubConfig['messageCalls'] ?? 0));
        $I->assertSame('Ответ менеджера ' . $this->suffix, $stubConfig['lastMessagePayload']['text'] ?? null);
        $I->assertSame($crmMessageId, $stubConfig['lastMessagePayload']['crmMessageId'] ?? null);

        $I->sendPOST('/wazzup/message', $body);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['idempotent' => true, 'messageId' => $firstMessageId]]);
        $stubConfig = WazzupClientStub::config();
        $I->assertSame(1, (int) ($stubConfig['messageCalls'] ?? 0));

        $I->sendGET('/imbox/conversations/' . $conversationId . '/messages');
        $I->seeResponseContainsJson(['data' => [[
            'direction' => 'out',
            'text' => 'Ответ менеджера ' . $this->suffix,
            'senderType' => 'user',
            'deliveryStatus' => 'sent',
        ]]]);

        $I->sendPOST('/wazzup/message', ['conversationId' => $conversationId, 'text' => '   ']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    /** @return array{0: string, 1: string} */
    private function enableWazzup(ApiTester $I): array
    {
        $apiKey = 'wz-key-' . $this->suffix . '-' . bin2hex(random_bytes(2));
        $I->sendPUT('/wazzup/settings', ['apiKey' => $apiKey]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $path = (string) ($I->grabDataFromResponseByJsonPath('$.data.webhookPath')[0] ?? '');
        $secret = substr($path, (int) strrpos($path, '/') + 1);
        $I->assertNotEmpty($secret);

        return [$secret, $apiKey];
    }

    private function createIncomingConversation(ApiTester $I, string $secret, string $apiKey): int
    {
        $channelId = 'ch-out-' . $this->suffix;
        $chatId = 'chat-' . $this->suffix;
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Authorization');
        $I->amBearerAuthenticated($apiKey);
        $I->sendPOST('/wazzup/webhook/' . $secret, [
            'messages' => [[
                'messageId' => 'wz-in-' . $this->suffix,
                'channelId' => $channelId,
                'chatType' => 'telegram',
                'chatId' => $chatId,
                'dateTime' => (string) (time() * 1000),
                'type' => 'text',
                'text' => 'Здравствуйте',
                'contact' => ['name' => 'Клиент для ответа ' . $this->suffix],
            ]],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/imbox/conversations', ['provider' => 'wazzup', 'search' => 'Клиент для ответа ' . $this->suffix, 'perPage' => 50]);
        $item = $this->firstItem($I);
        $I->assertNotEmpty($item);

        return (int) ($item['id'] ?? 0);
    }

    /** @return array<string, mixed> */
    private function firstItem(ApiTester $I): array
    {
        $decoded = json_decode($I->grabResponse(), true);
        $items = is_array($decoded) && is_array($decoded['data']['items'] ?? null) ? $decoded['data']['items'] : [];

        return is_array($items[0] ?? null) ? $items[0] : [];
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Authorization');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }
}
