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

/**
 * Банковские реквизиты юрлиц: несколько на юрлицо, реквизит по умолчанию и
 * выбор реквизитов в счетах/договорах/документах.
 */
final class LegalEntityRequisiteCest
{
    /** @var list<string> */
    private array $entityIds = [];

    /** @var list<string> */
    private array $invoiceIds = [];

    /** @var list<string> */
    private array $contractIds = [];

    /** @var list<string> */
    private array $documentIds = [];

    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function _after(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        foreach ($this->documentIds as $id) {
            $I->sendDELETE('/documents/' . $id);
        }
        foreach ($this->contractIds as $id) {
            $I->sendDELETE('/contracts/' . $id);
        }
        foreach ($this->invoiceIds as $id) {
            $I->sendDELETE('/invoices/' . $id);
        }
        foreach (array_reverse($this->entityIds) as $id) {
            $I->sendDELETE('/legal-entities/' . $id);
        }
    }

    public function requisitesCrudAndDefaultSwitching(ApiTester $I): void
    {
        $entityId = $this->createEntity($I);

        $first = $this->createRequisite($I, $entityId, 'Основной', '40702810900000000001', true);
        $second = $this->createRequisite($I, $entityId, 'Дополнительный', '40702810900000000002', false);

        $I->sendGET('/legal-entities/' . $entityId . '/requisites');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                ['id' => $first, 'isDefault' => true, 'bankAccount' => '40702810900000000001'],
                ['id' => $second, 'isDefault' => false, 'bankAccount' => '40702810900000000002'],
            ],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/legal-entities/' . $entityId . '/requisites/' . $second, ['isDefault' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $second, 'isDefault' => true]]);

        $I->sendGET('/legal-entities/requisites?legalEntityId=' . $entityId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame(true, (bool) $I->grabDataFromResponseByJsonPath('$.data[0].isDefault')[0]);
        $I->assertSame($second, (int) $I->grabDataFromResponseByJsonPath('$.data[0].id')[0]);

        $I->sendDELETE('/legal-entities/' . $entityId . '/requisites/' . $second);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/legal-entities/' . $entityId . '/requisites');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [['id' => $first, 'isDefault' => true]],
        ]);
    }

    public function invoiceContractAndDocumentUseSelectedRequisite(ApiTester $I): void
    {
        $entityId = $this->createEntity($I);
        $requisiteId = $this->createRequisite(
            $I,
            $entityId,
            'Выбранные реквизиты',
            '40702810900000000033',
            true,
        );

        $I->sendGET('/counterparties?perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0] ?? 0);
        if ($counterpartyId === 0) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendPOST('/counterparties', ['name' => 'Контрагент реквизитов ' . $this->suffix()]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $counterpartyId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        }

        $suffix = $this->suffix();
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'СЧ-Р-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-01-10',
            'amount' => 100000,
            'currency' => 'RUB',
            'legalEntityId' => $entityId,
            'legalEntityRequisiteId' => $requisiteId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'legalEntityId' => $entityId,
                'legalEntityRequisiteId' => $requisiteId,
            ],
        ]);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->invoiceIds[] = (string) $invoiceId;

        $I->sendGET('/invoices/' . $invoiceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['legalEntityRequisiteId' => $requisiteId]]);

        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-Р-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'validTo' => '2026-12-31',
            'amount' => 5000000,
            'currency' => 'RUB',
            'subject' => 'Поставка с реквизитами',
            'legalEntityId' => $entityId,
            'legalEntityRequisiteId' => $requisiteId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['legalEntityRequisiteId' => $requisiteId]]);
        $contractId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->contractIds[] = (string) $contractId;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/documents', [
            'kind' => 'other',
            'issued_at' => '2026-01-15',
            'title' => 'Документ с реквизитами',
            'legal_entity_id' => $entityId,
            'legal_entity_requisite_id' => $requisiteId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['legalEntityRequisiteId' => $requisiteId]]);
        $documentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->documentIds[] = (string) $documentId;
    }

    private function createEntity(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/legal-entities', [
            'name' => 'ООО Реквизиты ' . $this->suffix(),
            'inn' => (string) random_int(1000000000, 9999999999),
            'kpp' => '770101001',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->entityIds[] = (string) $id;

        return $id;
    }

    private function createRequisite(
        ApiTester $I,
        int $entityId,
        string $name,
        string $bankAccount,
        bool $isDefault,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/legal-entities/' . $entityId . '/requisites', [
            'name' => $name,
            'bankName' => 'ПАО Банк тестовый',
            'bankBik' => '044525225',
            'bankAccount' => $bankAccount,
            'bankCorrespondentAccount' => '30101810400000000225',
            'isDefault' => $isDefault,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function suffix(): string
    {
        return bin2hex(random_bytes(4));
    }
}
