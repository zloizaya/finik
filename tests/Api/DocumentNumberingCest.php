<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

use function bin2hex;
use function random_bytes;

final class DocumentNumberingCest
{
    public function settingsGenerationAndRbac(ApiTester $I): void
    {
        $this->login($I, 'admin@finik.local', 'secret123');
        $suffix = strtoupper(bin2hex(random_bytes(3)));
        $I->sendDELETE('/document-numbering/invoice');

        $I->sendGET('/document-numbering');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['documentType' => 'invoice', 'enabled' => false]]]]);

        $I->sendPUT('/document-numbering/invoice', [
            'enabled' => true,
            'template' => 'N' . $suffix . '-{year}',
            'prefix' => '',
            'padding' => 4,
            'startNumber' => 1,
            'resetPeriod' => 'monthly',
            'separator' => '-',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPUT('/document-numbering/invoice', [
            'enabled' => true,
            'template' => 'N' . $suffix . '-{yy}{month}-{number}',
            'prefix' => '',
            'padding' => 4,
            'startNumber' => 2,
            'resetPeriod' => 'monthly',
            'separator' => '-',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['enabled' => true, 'resetPeriod' => 'monthly', 'padding' => 4]]);
        $I->seeResponseMatchesJsonType(['data' => ['example' => 'string']]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'Нумерация-' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $cpId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/invoices', [
            'counterpartyId' => $cpId,
            'kind' => 'receivable',
            'issuedAt' => '2026-12-15',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $first = $I->grabDataFromResponseByJsonPath('$.data.number')[0];
        $I->assertSame('N' . $suffix . '-2612-0002', $first);
        $invoice1 = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/invoices', [
            'counterpartyId' => $cpId,
            'kind' => 'receivable',
            'issuedAt' => '2026-12-16',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['number' => 'N' . $suffix . '-2612-0003']]);
        $invoice2 = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/invoices', [
            'number' => $first,
            'counterpartyId' => $cpId,
            'kind' => 'receivable',
            'issuedAt' => '2026-12-16',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/invoices', [
            'counterpartyId' => $cpId,
            'kind' => 'receivable',
            'issuedAt' => '2027-01-05',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['number' => 'N' . $suffix . '-2701-0002']]);
        $invoice3 = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE('/document-numbering/invoice');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['enabled' => false, 'customized' => false]]);

        $I->sendPOST('/invoices', [
            'counterpartyId' => $cpId,
            'kind' => 'receivable',
            'issuedAt' => '2027-01-06',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/invoices', [
            'number' => 'MAN-' . $suffix,
            'counterpartyId' => $cpId,
            'kind' => 'receivable',
            'issuedAt' => '2027-01-06',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoice4 = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        foreach ([$invoice1, $invoice2, $invoice3, $invoice4] as $id) {
            $I->sendDELETE('/invoices/' . $id);
        }
        $I->sendDELETE('/counterparties/' . $cpId);

        $this->login($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/document-numbering');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPUT('/document-numbering/invoice', [
            'enabled' => true,
            'template' => '{number}',
            'prefix' => '',
            'padding' => 4,
            'startNumber' => 1,
            'resetPeriod' => 'yearly',
            'separator' => '-',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->login($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/document-numbering');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/document-numbering/invoice');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->login($I, 'admin@finik.local', 'secret123');
        $I->sendDELETE('/document-numbering/invoice');
    }

    private function login(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Authorization');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);
    }
}
