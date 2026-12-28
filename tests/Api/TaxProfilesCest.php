<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class TaxProfilesCest
{
    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function createListFilterAndUpdateProfile(ApiTester $I): void
    {
        $I->sendPOST('/tax/profiles', [
            'name' => 'ОСНО основная',
            'regime' => 'osno',
            'rate' => 20,
            'region' => '77',
            'periodStart' => '2032-01-01',
            'periodEnd' => '2032-12-31',
            'isActive' => true,
            'note' => 'Тестовый профиль',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => [
            'name' => 'ОСНО основная',
            'regime' => 'osno',
            'rate' => 20,
            'periodStart' => '2032-01-01',
            'periodEnd' => '2032-12-31',
            'note' => 'Тестовый профиль',
            'isActive' => true,
        ]]);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/tax/profiles?search=ОСНО&regime=osno&status=active&sort=name&order=desc');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);
        $I->seeResponseJsonMatchesJsonPath('$.data.items[0].id');

        $I->sendPATCH('/tax/profiles/' . $id, [
            'name' => 'ОСНО обновлённая',
            'rate' => 0,
            'periodEnd' => '2032-06-30',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'id' => $id,
            'name' => 'ОСНО обновлённая',
            'rate' => 0,
            'periodEnd' => '2032-06-30',
        ]]);

        $I->sendGET('/tax/profiles/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'name' => 'ОСНО обновлённая']]);
    }

    public function validationErrors(ApiTester $I): void
    {
        $I->sendPOST('/tax/profiles', ['regime' => 'osno', 'rate' => 20]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/tax/profiles', ['name' => 'Без режима', 'rate' => 20]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/tax/profiles', ['name' => 'Без ставки', 'regime' => 'usn_income']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/tax/profiles', ['name' => 'Кривая ставка', 'regime' => 'usn_income', 'rate' => 101]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/tax/profiles', [
            'name' => 'Кривой период',
            'regime' => 'usn_income',
            'rate' => 6,
            'periodStart' => '2032-12-31',
            'periodEnd' => '2032-01-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function archiveRestoreAndDeleteUnused(ApiTester $I): void
    {
        $I->sendPOST('/tax/profiles', ['name' => 'УСН архивный', 'regime' => 'usn_income', 'rate' => 6]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/tax/profiles/' . $id . '/archive');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'isActive' => false]]);
        $I->seeResponseJsonMatchesJsonPath('$.data.archivedAt');

        $I->sendGET('/tax/profiles?status=archived&search=УСН архивный');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);

        $I->sendPOST('/tax/profiles/' . $id . '/restore');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'isActive' => false]]);

        $I->sendDELETE('/tax/profiles/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => true]]);
    }

    public function generateRulesCalendarAndDeletionConflict(ApiTester $I): void
    {
        $I->sendPOST('/legal-entities', [
            'name' => 'Tax profile LE ' . bin2hex(random_bytes(4)),
            'inn' => (string) random_int(1_000_000_000, 9_999_999_999),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $entityId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/tax/profiles', [
            'name' => 'Нулевой УСН 2034',
            'regime' => 'usn_income',
            'rate' => 0,
            'periodStart' => '2034-01-01',
            'periodEnd' => '2034-12-31',
            'legalEntityId' => $entityId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/tax/profiles/' . $id . '/generate-rules');
        $I->seeResponseCodeIs(HttpCode::OK);
        $first = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertArrayHasKey('created', $first);
        $I->assertArrayHasKey('activated', $first);
        $I->assertArrayHasKey('skipped', $first);

        $I->sendPOST('/tax/profiles/' . $id . '/generate-rules');
        $I->seeResponseCodeIs(HttpCode::OK);
        $second = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertSame(0, $second['created']);
        $I->assertSame(0, $second['activated']);

        $I->sendPOST('/tax/calendar/generate', ['year' => 2034, 'profile_id' => $id]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $created = (int) $I->grabDataFromResponseByJsonPath('$.data.created')[0];
        $I->assertGreaterThan(0, $created);

        $I->sendGET('/tax/calendar?year=2034');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['obligations' => [['taxProfileId' => $id, 'amount' => 0]]]]);

        $I->sendDELETE('/tax/profiles/' . $id);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendPOST('/tax/profiles/' . $id . '/archive');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/tax/profiles/' . $id . '/generate-rules');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function rbacAdminMutationsAccountantReadOnly(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendGET('/tax/profiles');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/tax/profiles', ['name' => 'Запрещено', 'regime' => 'osno', 'rate' => 20]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendGET('/tax/profiles');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->sendGET('/tax/profiles');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Authorization');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
