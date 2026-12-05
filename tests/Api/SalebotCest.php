<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

use function bin2hex;
use function is_array;
use function random_bytes;
use function random_int;
use function strrpos;
use function substr;

/**
 * Salebot: настройки, webhook, сообщения, матчинг и маппинг этапов.
 */
final class SalebotCest
{
    /** @var list<int> */
    private array $counterpartyIds = [];

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $mappingIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->mappingIds as $mappingId) {
            $I->sendDELETE('/salebot/stage-mappings/' . $mappingId);
        }
        foreach ($this->dealIds as $dealId) {
            $I->sendDELETE('/deals/' . $dealId);
        }
        foreach ($this->counterpartyIds as $counterpartyId) {
            $I->sendDELETE('/counterparties/' . $counterpartyId);
        }
        $this->mappingIds = [];
        $this->dealIds = [];
        $this->counterpartyIds = [];
    }

    public function settingsAreAdminOnly(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendPATCH('/salebot/settings', ['enabled' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['enabled' => true]]);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/salebot/settings');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/salebot/settings');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function invalidWebhookTokenRejected(ApiTester $I): void
    {
        $this->enableAndGetWebhookToken($I);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/salebot/webhook/definitely-wrong-token', [
            'id' => 1,
            'client' => ['id' => 1],
            'message' => 'test',
            'is_input' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function nativeMessageCreatesClientAndIsIdempotent(ApiTester $I): void
    {
        $token = $this->enableAndGetWebhookToken($I);
        $clientId = (string) random_int(1000000, 9999999);
        $phone = '7' . (string) random_int(1000000000, 9999999999);
        $messageId = random_int(1000000, 9999999);
        $payload = [
            'id' => $messageId,
            'client' => [
                'id' => (int) $clientId,
                'recepient' => $phone,
                'client_type' => 1,
                'name' => 'API Salebot ' . bin2hex(random_bytes(3)),
                'group' => 'test_bot',
            ],
            'message' => 'Привет из API-теста',
            'message_id' => 1,
            'project_id' => 1,
            'is_input' => 1,
            'delivered' => 1,
        ];

        $this->postWebhook($I, $token, $payload);
        $I->seeResponseContainsJson(['data' => ['ok' => true, 'event' => ['status' => 'processed']]]);

        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/salebot/clients', ['search' => $clientId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [[
                    'externalClientId' => $clientId,
                    'matched' => true,
                    'name' => $payload['client']['name'],
                ]],
            ],
        ]);
        $salebotClientId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0] ?? 0);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].counterpartyId')[0] ?? 0);
        $contactId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].contactId')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendGET('/salebot/clients/' . $salebotClientId . '/messages');
        $I->seeResponseContainsJson([
            'data' => [
                'total' => 1,
                'items' => [[
                    'direction' => 'in',
                    'text' => 'Привет из API-теста',
                    'externalMessageId' => (string) $messageId,
                ]],
            ],
        ]);

        // Повторный webhook не должен создать ни клиента, ни сообщение.
        $this->postWebhook($I, $token, $payload);

        $I->sendGET('/salebot/clients/' . $salebotClientId . '/messages');
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);

        if ($contactId > 0) {
            $I->sendDELETE('/contacts/' . $contactId);
        }
    }

    public function sendMessageWithoutApiKeyFailsCleanly(ApiTester $I): void
    {
        $token = $this->enableAndGetWebhookToken($I);
        $clientId = (string) random_int(1000000, 9999999);
        $this->postWebhook($I, $token, [
            'event_type' => 'client_created',
            'event_id' => 'evt-send-' . bin2hex(random_bytes(4)),
            'client' => [
                'id' => (int) $clientId,
                'platform_id' => '7999' . random_int(100000, 999999),
                'name' => 'Salebot send test ' . bin2hex(random_bytes(3)),
                'phone' => '+7999' . random_int(1000000, 9999999),
            ],
        ]);

        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/salebot/clients', ['search' => $clientId]);
        $salebotClientId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0] ?? 0);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].counterpartyId')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendPOST('/salebot/clients/' . $salebotClientId . '/send-message', ['text' => 'Hello']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_message' => 'API-ключ Salebot не настроен.']);
    }

    public function customStageChangeMovesDeal(ApiTester $I): void
    {
        $token = $this->enableAndGetWebhookToken($I);
        $suffix = bin2hex(random_bytes(4));
        $phone = '7999' . random_int(100000, 999999);

        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendPOST('/counterparties', [
            'name' => 'Salebot stage counterparty ' . $suffix,
            'phone' => $phone,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendPOST('/deals', [
            'title' => 'Salebot stage deal ' . $suffix,
            'pipelineId' => 1,
            'stageId' => 2,
            'counterpartyId' => $counterpartyId,
            'amount' => 10000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $dealId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->dealIds[] = $dealId;

        $clientId = (string) random_int(1000000, 9999999);
        $funnelId = 'test-funnel-' . $suffix;
        $stageId = 'test-stage-' . $suffix;

        $this->postWebhook($I, $token, [
            'event_type' => 'client_created',
            'event_id' => 'evt-client-' . $suffix,
            'client' => [
                'id' => (int) $clientId,
                'phone' => $phone,
                'name' => 'Salebot stage client ' . $suffix,
            ],
        ]);

        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/salebot/clients', ['search' => $clientId]);
        $salebotClientId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0] ?? 0);
        $I->seeResponseContainsJson(['data' => ['items' => [['counterpartyId' => $counterpartyId]]]]);

        $stagePayload = [
            'event_type' => 'deal_stage_changed',
            'event_id' => 'evt-stage-1-' . $suffix,
            'client' => ['id' => (int) $clientId, 'name' => 'Salebot stage client ' . $suffix],
            'data' => [
                'funnel_id' => $funnelId,
                'funnel_stage_id' => $stageId,
                'funnel_stage_name' => 'Оплата',
            ],
        ];
        $this->postWebhook($I, $token, $stagePayload);

        $I->sendGET('/salebot/stage-mappings');
        $I->seeResponseCodeIs(HttpCode::OK);
        $mappingId = 0;
        $mappings = $I->grabDataFromResponseByJsonPath('$.data');
        if (isset($mappings[0]) && is_array($mappings[0])) {
            foreach ($mappings[0] as $mapping) {
                if (is_array($mapping) && ($mapping['salebotStageId'] ?? null) === $stageId) {
                    $mappingId = (int) ($mapping['id'] ?? 0);
                    break;
                }
            }
        }
        $I->assertGreaterThan(0, $mappingId, 'Несматченный этап должен появиться в маппинге.');
        $this->mappingIds[] = $mappingId;

        $I->sendPATCH('/salebot/stage-mappings/' . $mappingId, ['pipelineId' => 1, 'stageId' => 4]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $stagePayload['event_id'] = 'evt-stage-2-' . $suffix;
        $this->postWebhook($I, $token, $stagePayload);

        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['stageId' => 4]]);

        $I->sendGET('/salebot/clients', ['search' => $clientId]);
        $I->seeResponseContainsJson(['data' => ['items' => [['dealId' => $dealId]]]]);
    }

    private function enableAndGetWebhookToken(ApiTester $I): string
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendPATCH('/salebot/settings', ['enabled' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/salebot/settings');
        $I->seeResponseCodeIs(HttpCode::OK);
        $path = (string) ($I->grabDataFromResponseByJsonPath('$.data.webhookPath')[0] ?? '');

        return substr($path, (int) strrpos($path, '/') + 1);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postWebhook(ApiTester $I, string $token, array $payload): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/salebot/webhook/' . $token, $payload);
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
