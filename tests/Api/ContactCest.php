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
use function random_bytes;
use function random_int;
use function sprintf;

/**
 * Тесты модуля «Контакты» (CRUD, связь с контрагентом, комментарии, лента).
 */
final readonly class ContactCest
{
    public function createContact(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contacts', [
            'fullName' => 'Иванов Иван ' . $suffix,
            'position' => 'Директор',
            'phone' => '+7 (999) 123-45-67',
            'email' => 'contact-' . $suffix . '@example.com',
            'tags' => ['VIP', 'Клиент'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'fullName' => 'Иванов Иван ' . $suffix,
                'phone' => '+79991234567',
                'email' => 'contact-' . $suffix . '@example.com',
                'tags' => ['VIP', 'Клиент'],
                'status' => 'active',
            ],
        ]);

        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->assertGreaterThan(0, $id);

        $I->sendGET('/contacts/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id]]);

        $I->sendDELETE('/contacts/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/contacts/' . $id);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function duplicatePhoneConflicts(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $phone = sprintf('+79%09d', random_int(0, 999999999));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contacts', ['fullName' => 'Первый ' . $suffix, 'phone' => $phone]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST('/contacts', ['fullName' => 'Второй ' . $suffix, 'phone' => $phone]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function rejectsInvalidFullName(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contacts', ['fullName' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function linksCounterparty(ApiTester $I): void
    {
        $I->sendGET('/counterparties?page=1&perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0] ?? 0);
        $I->assertGreaterThan(0, $counterpartyId);

        $suffix = bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contacts', ['fullName' => 'Связанный ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPOST('/contacts/' . $id . '/link', ['counterpartyId' => $counterpartyId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $id,
                'counterpartyId' => $counterpartyId,
            ],
        ]);

        $I->sendGET('/counterparties/' . $counterpartyId . '/contacts?page=1&perPage=100');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $id]]]]);

        $I->sendPOST('/contacts/' . $id . '/unlink');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['counterpartyId' => null]]);

        $I->sendDELETE('/contacts/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function commentsFeedAndUpdate(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contacts', ['fullName' => 'Комментарий ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPOST('/contacts/' . $id . '/comments', ['content' => 'Первичный контакт']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $commentId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->assertGreaterThan(0, $commentId);

        $I->sendPATCH('/contacts/' . $id . '/comments/' . $commentId, ['content' => 'Обновлённый контакт']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['content' => 'Обновлённый контакт']]);

        $I->sendGET('/contacts/' . $id . '/feed');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['counts' => ['comments' => 1]]]);

        $I->sendGET('/contacts/' . $id . '/comments');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $commentId]]]);

        $I->sendDELETE('/contacts/' . $id . '/comments/' . $commentId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/contacts/' . $id . '/feed');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['counts' => ['comments' => 0]]]);

        $I->sendDELETE('/contacts/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function listFiltersBySearchAndStandalone(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contacts', ['fullName' => 'Поиск ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendGET('/contacts?search=' . $suffix . '&standalone=true&page=1&perPage=10');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $id]]]]);

        $I->sendDELETE('/contacts/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }
}
