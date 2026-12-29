<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

use function bin2hex;
use function random_bytes;

final class InvoiceRedesignCest
{
    public function searchExportAndBulkActions(ApiTester $I): void
    {
        $this->login($I);
        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'Поиск-Счёт-' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $cpId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $ids = [];
        foreach ([1, 2] as $index) {
            $I->sendPOST('/invoices', [
                'number' => 'SR-' . $suffix . '-' . $index,
                'counterpartyId' => $cpId,
                'kind' => 'receivable',
                'issuedAt' => '2026-11-0' . $index,
                'amount' => 1000 * $index,
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $ids[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        }

        $I->sendGET('/invoices?q=Поиск-Счёт-' . $suffix . '&sort=amount&order=desc');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);
        $I->sendGET('/invoices?q=' . rawurlencode('SR-' . $suffix . '-2'));
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);

        $I->sendGET('/invoices/export?q=' . rawurlencode('Поиск-Счёт-' . $suffix));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'text/csv; charset=utf-8');

        $I->sendPOST('/invoices/bulk-status', ['ids' => $ids, 'status' => 'sent']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 2, 'skipped' => 0]]);
        $I->sendGET('/invoices/' . $ids[0]);
        $I->seeResponseContainsJson(['data' => ['status' => 'sent']]);

        $I->sendPOST('/invoices/bulk-status', ['ids' => $ids, 'status' => 'cancelled']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['applied' => 2, 'skipped' => 0]]);

        $I->sendPOST('/invoices/bulk-delete', ['ids' => $ids]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => 2, 'skipped' => 0]]);
        $I->sendDELETE('/counterparties/' . $cpId);
    }

    private function login(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Authorization');
        $I->sendPOST('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);
    }
}
