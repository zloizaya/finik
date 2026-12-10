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
use App\Tests\Support\DealApiTrait;
use Codeception\Util\HttpCode;

use function bin2hex;
use function is_array;
use function json_decode;
use function random_bytes;

/**
 * Сделки: CRUD, фильтры, пагинация, переходы стадий и RBAC.
 */
final class DealCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

    /** @var list<int> */
    private array $contactIds = [];

    /** @var list<int> */
    private array $customFieldIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        foreach ($this->customFieldIds as $fieldId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/deal-custom-fields/' . $fieldId);
        }
        $this->customFieldIds = [];

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];

        foreach ($this->counterpartyIds as $id) {
            $I->sendDELETE('/counterparties/' . $id);
        }
        $this->counterpartyIds = [];

        foreach ($this->contactIds as $id) {
            $I->sendDELETE('/contacts/' . $id);
        }
        $this->contactIds = [];
    }

    public function createDealWithAllFields(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $suffix = bin2hex(random_bytes(4));

        $I->sendPOST('/counterparties', ['name' => 'Контрагент сделки ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deal-types');
        $typeId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);
        $I->sendGET('/deal-tags');
        $tagId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);

        $title = 'Полная сделка ' . $suffix;
        $I->sendPOST('/deals', [
            'title' => $title,
            'pipelineId' => $pipeline['id'],
            'stageId' => $pipeline['stages']['Квалификация'],
            'amount' => 123_450_00,
            'currency' => 'RUB',
            'description' => 'Все поля заполнены',
            'typeId' => $typeId,
            'counterpartyId' => $counterpartyId,
            'dueDate' => '2031-12-31',
            'externalId' => 'api-deal-' . $suffix,
            'tags' => [$tagId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'title' => $title,
                'amount' => 12_345_000,
                'currency' => 'RUB',
                'status' => 'open',
                'dueDate' => '2031-12-31',
                'externalId' => 'api-deal-' . $suffix,
                'pipelineId' => $pipeline['id'],
                'stageId' => $pipeline['stages']['Квалификация'],
                'typeId' => $typeId,
                'counterpartyId' => $counterpartyId,
                'counterparty' => ['id' => $counterpartyId, 'name' => 'Контрагент сделки ' . $suffix],
                'stage' => ['name' => 'Квалификация', 'group' => 'open'],
                'tags' => [['id' => $tagId]],
            ],
        ]);

        $dealId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->dealIds[] = $dealId;

        // Деталка отдаёт воронку со стадиями и autoWonStageId.
        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $dealId,
                'pipeline' => [
                    'id' => $pipeline['id'],
                    'isDefault' => true,
                ],
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data.pipeline.stages[6]');
    }

    public function listDealsSupportsFiltersSearchAndPagination(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $prefix = 'Фильтр ' . bin2hex(random_bytes(3));

        $first = $this->createDeal($I, [
            'title' => $prefix . ' первая',
            'stageId' => $pipeline['stages']['Новый лид'],
            'amount' => 100,
        ]);
        $second = $this->createDeal($I, [
            'title' => $prefix . ' вторая',
            'stageId' => $pipeline['stages']['Новый лид'],
            'amount' => 200,
        ]);
        $this->dealIds[] = $first;
        $this->dealIds[] = $second;

        $I->sendGET('/deals', [
            'search' => $prefix,
            'pipelineId' => $pipeline['id'],
            'stageId' => $pipeline['stages']['Новый лид'],
            'status' => 'open',
            'page' => 1,
            'perPage' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'total' => 2,
                'page' => 1,
                'perPage' => 1,
                'pages' => 2,
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data.items[0].id');

        $I->sendGET('/deals', [
            'search' => $prefix,
            'page' => 2,
            'perPage' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['page' => 2, 'total' => 2]]);

        // Фильтр по несуществующей воронке даёт пустую страницу, не ошибку.
        $I->sendGET('/deals', ['search' => $prefix, 'pipelineId' => 99_999_999]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0, 'items' => []]]);
    }

    public function listDealsFiltersByContact(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $suffix = bin2hex(random_bytes(4));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contacts', ['fullName' => 'Контакт сделки ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $contactId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->contactIds[] = $contactId;

        $first = $this->createDeal($I, [
            'title' => 'Сделка контакта ' . $suffix . ' первая',
            'stageId' => $pipeline['stages']['Новый лид'],
            'amount' => 100,
            'contactId' => $contactId,
        ]);
        $second = $this->createDeal($I, [
            'title' => 'Сделка контакта ' . $suffix . ' вторая',
            'stageId' => $pipeline['stages']['Новый лид'],
            'amount' => 200,
            'contactId' => $contactId,
        ]);
        $other = $this->createDeal($I, [
            'title' => 'Сделка без контакта ' . $suffix,
            'stageId' => $pipeline['stages']['Новый лид'],
            'amount' => 300,
        ]);
        $this->dealIds[] = $first;
        $this->dealIds[] = $second;
        $this->dealIds[] = $other;

        // total считается после фильтра, а не по всей выборке.
        $I->sendGET('/deals', ['contactId' => $contactId, 'page' => 1, 'perPage' => 1]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['total' => 2, 'page' => 1, 'perPage' => 1, 'pages' => 2],
        ]);

        $I->sendGET('/deals', ['contactId' => $contactId, 'perPage' => 50]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $decoded = json_decode($I->grabResponse(), true);
        $items = is_array($decoded) && is_array($decoded['data']['items'] ?? null)
            ? $decoded['data']['items']
            : [];
        $I->assertCount(2, $items);
        foreach ($items as $item) {
            $I->assertSame($contactId, (int) ($item['contactId'] ?? 0));
        }

        // Лента контакта считает тот же deals.contact_id.
        $I->sendGET('/contacts/' . $contactId . '/feed');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['counts' => ['deals' => 2]]]);

        // Несуществующий контакт даёт пустую страницу, не ошибку.
        $I->sendGET('/deals', ['contactId' => 99_999_999]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0, 'items' => []]]);
    }

    public function updateDealRecalculatesStatusOnStageChange(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $dealId = $this->createDeal($I, ['stageId' => $pipeline['stages']['Новый лид']]);
        $this->dealIds[] = $dealId;

        $I->sendPATCH('/deals/' . $dealId, [
            'title' => 'Обновлённая сделка',
            'amount' => 2_500_000,
            'currency' => 'USD',
            'stageId' => $pipeline['stages']['Успешно реализовано'],
            'automationPaused' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'title' => 'Обновлённая сделка',
                'amount' => 2_500_000,
                'currency' => 'USD',
                'status' => 'won',
                'automationPaused' => true,
                'stage' => ['name' => 'Успешно реализовано', 'group' => 'won'],
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data.closedAt');

        $I->sendPATCH('/deals/' . $dealId, ['stageId' => $pipeline['stages']['Провалено']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'lost', 'stage' => ['group' => 'lost']]]);

        $I->sendPATCH('/deals/' . $dealId, ['stageId' => $pipeline['stages']['Переговоры']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'open', 'closedAt' => null]]);
    }

    public function deleteDealHidesItFromDefaultList(ApiTester $I): void
    {
        $dealId = $this->createDeal($I);

        $I->sendDELETE('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // Мягко удалённые сделки видны только в списке с includeDeleted.
        $I->sendGET('/deals', ['includeDeleted' => 'true', 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $dealId]]]]);
    }

    public function customFieldsAreAdditiveAndPreserveSystemFields(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $code = 'source_' . $suffix;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deal-custom-fields', [
            'code' => $code,
            'name' => 'Источник сделки ' . $suffix,
            'type' => 'select',
            'options' => [
                ['value' => 'web', 'label' => 'Сайт'],
                ['value' => 'call', 'label' => 'Звонок'],
            ],
            'defaultValue' => 'web',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $fieldId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->customFieldIds[] = $fieldId;

        $dealId = $this->createDeal($I, [
            'title' => 'Сделка с кастомным полем ' . $suffix,
            'amount' => 500_00,
            'customFields' => [$code => 'call'],
        ]);
        $this->dealIds[] = $dealId;

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $dealId,
                'title' => 'Сделка с кастомным полем ' . $suffix,
                'amount' => 500_00,
                'customFields' => [$code => 'call'],
            ],
        ]);

        $I->sendPATCH('/deals/' . $dealId, ['amount' => 700_00]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson([
            'data' => [
                'amount' => 700_00,
                'status' => 'open',
                'customFields' => [$code => 'call'],
            ],
        ]);
    }

    public function invalidDealPayloadIsRejected(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);

        $I->sendPOST('/deals', ['title' => '', 'pipelineId' => $pipeline['id']]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deals', ['title' => 'Без воронки']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deals', [
            'title' => 'Неизвестная валюта',
            'pipelineId' => $pipeline['id'],
            'currency' => 'XXX',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deals', [
            'title' => 'Неизвестная воронка',
            'pipelineId' => 99_999_999,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/deals/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/deals/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function managerCanCreateButAccountantCanOnlyRead(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);

        // Manager: создание сделки разрешено, externalId — только admin.
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $dealId = $this->createDeal($I);
        $this->dealIds[] = $dealId;

        $I->sendPOST('/deals', [
            'title' => 'Сделка manager с externalId',
            'pipelineId' => $pipeline['id'],
            'externalId' => 'forbidden-' . bin2hex(random_bytes(3)),
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Accountant: чтение разрешено, создание — нет.
        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/deals', [
            'title' => 'Сделка бухгалтера',
            'pipelineId' => $pipeline['id'],
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }
}
