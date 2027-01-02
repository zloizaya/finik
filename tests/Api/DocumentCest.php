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
use function rawurlencode;

final readonly class DocumentCest
{
    public function createDocument(ApiTester $I): void
    {
        $id = $this->create($I, ['kind' => 'upd', 'number' => 'UPD-T-' . $this->suffix()]);

        $I->sendGET("/documents/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'kind' => 'upd', 'status' => 'draft']]);
    }

    public function duplicateNumberWithNullCounterpartyConflicts(ApiTester $I): void
    {
        $number = 'UPD-D-' . $this->suffix();
        $this->create($I, ['kind' => 'upd', 'number' => $number]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/documents', ['kind' => 'upd', 'number' => $number, 'issued_at' => '2026-01-01']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function deletedNumberIsNotReused(ApiTester $I): void
    {
        $first = $this->create($I, ['kind' => 'torg12']);
        $I->sendGET("/documents/{$first}");
        $number = (string) $I->grabDataFromResponseByJsonPath('$.data.number')[0];

        $I->sendDELETE("/documents/{$first}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $second = $this->create($I, ['kind' => 'torg12']);
        $I->sendGET("/documents/{$second}");
        $I->dontSeeResponseContainsJson(['data' => ['number' => $number]]);
    }

    public function generatesDocumentFromInvoice(ApiTester $I): void
    {
        $suffix = $this->suffix();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'Контрагент УПД-' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/invoices', [
            'number' => 'СЧ-УПД-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-09-01',
            'amount' => 500000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/documents/generate', [
            'kind' => 'upd',
            'source_entity_type' => 'invoice',
            'source_entity_id' => $invoiceId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'kind' => 'upd',
                'sourceEntityType' => 'invoice',
                'sourceEntityId' => $invoiceId,
                'invoiceId' => $invoiceId,
            ],
        ]);
        $documentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE('/documents/' . $documentId);
        $I->sendDELETE('/invoices/' . $invoiceId);
        $I->sendDELETE('/counterparties/' . $counterpartyId);
    }

    public function registryFiltersByInvoiceId(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'Контрагент Фильтр-' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/invoices', [
            'number' => 'СЧ-Ф-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-12-10',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/documents/generate', [
            'kind' => 'upd',
            'source_entity_type' => 'invoice',
            'source_entity_id' => $invoiceId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $documentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/documents?q=&invoiceId=' . $invoiceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $documentId, 'invoiceId' => $invoiceId]]]]);

        $I->sendDELETE('/documents/' . $documentId);
        $I->sendDELETE('/invoices/' . $invoiceId);
        $I->sendDELETE('/counterparties/' . $counterpartyId);
    }

    public function generatedInvoiceDocumentDoesNotConsumeInvoiceNumbering(ApiTester $I): void
    {
        $suffix = $this->suffix();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE('/document-numbering/invoice');
        $I->sendPUT('/document-numbering/invoice', [
            'enabled' => true,
            'template' => 'N' . $suffix . '-{yy}{month}-{number}',
            'padding' => 4,
            'startNumber' => 1,
            'resetPeriod' => 'monthly',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/counterparties', ['name' => 'Нумерация счёта-' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/invoices', [
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-12-15',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $firstNumber = 'N' . $suffix . '-2612-0001';
        $I->seeResponseContainsJson(['data' => ['number' => $firstNumber]]);

        $I->sendPOST('/documents/generate', [
            'kind' => 'invoice',
            'source_entity_type' => 'invoice',
            'source_entity_id' => $invoiceId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'kind' => 'invoice',
                'invoiceId' => $invoiceId,
                'title' => 'Документ по счёту ' . $firstNumber,
            ],
        ]);
        $documentNumber = (string) $I->grabDataFromResponseByJsonPath('$.data.number')[0];
        $I->assertTrue(preg_match('/^INV-2026-\d{4}$/', $documentNumber) === 1);
        $I->assertNotSame($firstNumber, $documentNumber);
        $documentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/invoices', [
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-12-16',
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $secondInvoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => ['number' => 'N' . $suffix . '-2612-0002']]);

        $I->sendDELETE('/documents/' . $documentId);
        $I->sendDELETE('/invoices/' . $secondInvoiceId);
        $I->sendDELETE('/invoices/' . $invoiceId);
        $I->sendDELETE('/counterparties/' . $counterpartyId);
        $I->sendDELETE('/document-numbering/invoice');
    }

    public function exportUsesSharedFormatter(ApiTester $I): void
    {
        $this->create($I, ['kind' => 'act', 'number' => 'DOC-EXP-' . $this->suffix()]);

        $I->sendGET('/documents/export?format=csv');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertStringContainsString('id;number;kind;status', (string) $I->grabResponse());

        $I->sendGET('/documents/export?format=json');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertStringStartsWith('[', trim((string) $I->grabResponse()));

        $I->sendGET('/documents/export?format=xml');
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
    }

    public function completenessReportsMissingFields(ApiTester $I): void
    {
        $id = $this->create($I, ['kind' => 'ttn']);

        $I->sendGET("/documents/{$id}/completeness");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['complete' => false]]);
        $I->seeResponseJsonMatchesJsonPath('$.data.missing');
    }

    public function archiveAndUnarchive(ApiTester $I): void
    {
        $id = $this->create($I, ['kind' => 'act']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/documents/{$id}/archive", ['reason' => 'Сдан в архив']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'archived', 'archiveReason' => 'Сдан в архив']]);

        $I->sendPOST("/documents/{$id}/unarchive");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'draft']]);
    }

    public function updateUsesArrayKeyExists(ApiTester $I): void
    {
        $id = $this->create($I, ['kind' => 'other', 'title' => 'Старый']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/documents/{$id}", ['title' => 'Новый']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['title' => 'Новый', 'kind' => 'other']]);
    }

    public function pdfReturnsBinary(ApiTester $I): void
    {
        $number = 'UPD-PDF-' . $this->suffix();
        $id = $this->create($I, ['kind' => 'upd', 'number' => $number, 'issued_at' => '2026-01-15']);

        $I->sendGET("/documents/{$id}/pdf");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        $display = 'УПД ' . $number . ' от 15.01.2026.pdf';
        $I->seeHttpHeader(
            'Content-Disposition',
            'attachment; filename="document_upd_' . $number . '_2026-01-15.pdf"; filename*=UTF-8\'\'' . rawurlencode($display),
        );
        $I->assertStringStartsWith('%PDF-', (string) $I->grabResponse());
    }

    public function registryFiltersAndControls(ApiTester $I): void
    {
        $id = $this->create($I, ['kind' => 'act', 'title' => 'Уникальный']);

        $I->sendGET('/documents?kind=act&q=Уникальный');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $id]]]]);

        $I->sendGET('/documents/controls/incomplete');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data.items');

        $I->sendGET('/documents/controls/duplicates');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/documents/controls/stale-drafts');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /** @param array<string, mixed> $overrides */
    private function create(ApiTester $I, array $overrides): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/documents', $overrides + [
            'kind' => 'other',
            'issued_at' => '2026-01-15',
            'title' => 'Тестовый документ',
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function suffix(): string
    {
        return bin2hex(random_bytes(4));
    }
}
