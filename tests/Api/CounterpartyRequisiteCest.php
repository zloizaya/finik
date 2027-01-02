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
 * Банковские реквизиты контрагента: несколько на карточку, default-инварианты,
 * строгая валидация, legacy-совместимость и выбор реквизита в документах.
 */
final class CounterpartyRequisiteCest
{
    /** @var list<int> */
    private array $counterpartyIds = [];

    /** @var list<int> */
    private array $invoiceIds = [];

    /** @var list<int> */
    private array $documentIds = [];

    /** @var list<int> */
    private array $legalEntityIds = [];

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
        foreach ($this->invoiceIds as $id) {
            $I->sendDELETE('/invoices/' . $id);
        }
        foreach (array_reverse($this->counterpartyIds) as $id) {
            $I->sendDELETE('/counterparties/' . $id);
        }
        foreach (array_reverse($this->legalEntityIds) as $id) {
            $I->sendDELETE('/legal-entities/' . $id);
        }
    }

    public function requisitesCrudValidationAndDirectorBasis(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I, [
            'directorStatus' => 'Директор',
            'directorBasis' => 'Устава',
        ]);

        $I->sendGET('/counterparties/' . $counterpartyId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'directorStatus' => 'Директор',
                'directorBasis' => 'Устава',
            ],
        ]);

        $I->sendPATCH('/counterparties/' . $counterpartyId, ['directorBasis' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['directorBasis' => null]]);

        $first = $this->createRequisite($I, $counterpartyId, 'Основной', '40702810000000000001', false);
        $I->sendGET('/counterparties/' . $counterpartyId . '/requisites');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                ['id' => $first, 'isDefault' => true, 'bankAccount' => '40702810000000000001'],
            ],
        ]);

        $second = $this->createRequisite($I, $counterpartyId, 'Дополнительный', '40702810000000000002', true);
        $I->sendGET('/counterparties/' . $counterpartyId . '/requisites');
        $I->seeResponseContainsJson([
            'data' => [
                ['id' => $second, 'isDefault' => true],
                ['id' => $first, 'isDefault' => false],
            ],
        ]);

        $I->sendGET('/counterparties/requisites?counterpartyId=' . $counterpartyId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $second, 'isDefault' => true]]]);

        foreach ([
            ['bankBik' => '12345678'],
            ['bankBik' => '12345678a'],
            ['bankAccount' => '4070281000000000000'],
            ['bankCorrespondentAccount' => '3010181000000000022'],
            ['bankName' => ''],
        ] as $invalid) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendPOST('/counterparties/' . $counterpartyId . '/requisites', array_merge([
                'name' => 'Некорректный',
                'bankName' => 'ПАО Банк',
                'bankBik' => '044525225',
                'bankAccount' => '40702810000000000003',
                'bankCorrespondentAccount' => '30101810400000000225',
            ], $invalid));
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        }

        $I->sendPATCH('/counterparties/' . $counterpartyId . '/requisites/' . $second, ['isDefault' => false]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/counterparties/' . $counterpartyId . '/requisites/' . $second);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/counterparties/' . $counterpartyId . '/requisites');
        $I->seeResponseContainsJson([
            'data' => [['id' => $first, 'isDefault' => true]],
        ]);

        $otherId = $this->createCounterparty($I);
        $I->sendPATCH('/counterparties/' . $otherId . '/requisites/' . $first, ['name' => 'Чужой']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function legacyBankFieldsCreateDefaultRequisite(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I, [
            'accountNumber' => '40702810000000000011',
            'bankName' => 'ПАО Легаси',
            'bik' => '044525225',
            'correspondentAccount' => '30101810400000000225',
        ]);

        $I->sendGET('/counterparties/' . $counterpartyId . '/requisites');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                [
                    'isDefault' => true,
                    'bankName' => 'ПАО Легаси',
                    'bankBik' => '044525225',
                    'bankAccount' => '40702810000000000011',
                    'bankCorrespondentAccount' => '30101810400000000225',
                ],
            ],
        ]);
    }

    public function invoiceAndDocumentUseSelectedCounterpartyRequisite(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);
        $requisiteId = $this->createRequisite(
            $I,
            $counterpartyId,
            'Для документов',
            '40702810000000000044',
            true,
        );
        $legalEntityId = $this->createLegalEntity($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'СЧ-КР-' . $this->suffix(),
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-01-10',
            'amount' => 100000,
            'currency' => 'RUB',
            'legalEntityId' => $legalEntityId,
            'counterpartyRequisiteId' => $requisiteId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'counterpartyId' => $counterpartyId,
                'counterpartyRequisiteId' => $requisiteId,
            ],
        ]);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->invoiceIds[] = $invoiceId;

        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/documents', [
            'kind' => 'other',
            'issued_at' => '2026-01-15',
            'title' => 'Документ с реквизитами контрагента',
            'counterparty_id' => $counterpartyId,
            'counterparty_requisite_id' => $requisiteId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['counterpartyRequisiteId' => $requisiteId]]);
        $documentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->documentIds[] = $documentId;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE('/counterparties/' . $counterpartyId . '/requisites/' . $requisiteId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/invoices/' . $invoiceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['counterpartyRequisiteId' => null]]);

        $I->sendGET('/documents/' . $documentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['counterpartyRequisiteId' => null]]);
    }

    /** @param array<string, mixed> $overrides */
    private function createCounterparty(ApiTester $I, array $overrides = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', array_merge([
            'name' => 'Контрагент реквизитов ' . $this->suffix(),
            'inn' => (string) random_int(1000000000, 9999999999),
        ], $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->counterpartyIds[] = $id;

        return $id;
    }

    private function createLegalEntity(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/legal-entities', [
            'name' => 'ООО Реквизиты ' . $this->suffix(),
            'inn' => (string) random_int(1000000000, 9999999999),
            'kpp' => '770101001',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->legalEntityIds[] = $id;

        return $id;
    }

    private function createRequisite(
        ApiTester $I,
        int $counterpartyId,
        string $name,
        string $bankAccount,
        bool $isDefault,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties/' . $counterpartyId . '/requisites', [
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
