<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class TaxCalendarCest
{
    public function generateIsIdempotentAndKeepsLegacyKeys(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tax/calendar/generate', ['year' => 2026]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['year' => 2026]]);

        $I->sendPOST('/tax/calendar/generate', ['year' => 2026]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['created' => 0]]);

        // Год без ранее созданных обязательств: генерация должна создавать записи,
        // а повторный запуск — пропускать их (защита от пустого справочника правил).
        $I->sendPOST('/tax/calendar/generate', ['year' => 2031]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['year' => 2031, 'skipped' => 0]]);
        $created = (int) $I->grabDataFromResponseByJsonPath('$.data.created')[0];
        $I->assertGreaterThan(0, $created);

        $I->sendPOST('/tax/calendar/generate', ['year' => 2031]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['year' => 2031, 'created' => 0]]);
        $skipped = (int) $I->grabDataFromResponseByJsonPath('$.data.skipped')[0];
        $I->assertSame($created, $skipped);

        $I->sendGET('/tax/calendar?year=2031');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['year' => 2031]]);
        // Календарь года содержит обязательства с due_date внутри года:
        // декабрьские/годовые сроки уходят на следующий год, поэтому total < created.
        $total = (int) $I->grabDataFromResponseByJsonPath('$.data.total')[0];
        $I->assertGreaterThan(0, $total);

        $I->sendGET('/tax/calendar?year=2026');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['year' => 2026]]);
        $I->seeResponseJsonMatchesJsonPath('$.data.dueDates');
        $I->seeResponseJsonMatchesJsonPath('$.data.obligations');
        $I->seeResponseJsonMatchesJsonPath('$.data.total');
        $I->seeResponseJsonMatchesJsonPath('$.data.upcoming');
    }

    public function rulesAreAdminOnly(ApiTester $I): void
    {
        $I->sendGET('/tax/calendar/rules');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data[0].regime');

        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendGET('/tax/calendar/rules');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendGET('/tax/calendar/rules');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function createUpdateCancelObligation(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tax/obligations', [
            'kind' => 'other',
            'period_start' => '2026-01-01',
            'period_end' => '2026-03-31',
            'due_date' => '2026-04-28',
            'amount' => 100000,
            'note' => 'Тест',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/tax/obligations/{$id}", ['amount' => 120000]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['amount' => 120000]]);

        $I->sendPOST("/tax/obligations/{$id}/cancel", []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled']]);
    }

    public function payRequiresExpenseTransaction(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tax/obligations', [
            'kind' => 'other',
            'period_start' => '2026-04-01',
            'period_end' => '2026-06-30',
            'due_date' => '2026-07-28',
            'amount' => 50000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/tax/obligations/{$id}/pay", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/wallets', ['name' => 'Налоговый кошелёк', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 50000,
            'date' => '2026-07-28',
            'categoryId' => 5,
            'description' => 'Уплата налога',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $transactionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/tax/obligations/{$id}/pay", ['transaction_id' => $transactionId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'paid', 'transactionId' => $transactionId]]);

        $I->sendPOST("/tax/obligations/{$id}/pay", ['transaction_id' => $transactionId]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendPOST("/tax/obligations/{$id}/cancel", []);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
    }
}
