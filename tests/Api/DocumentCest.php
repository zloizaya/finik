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
        $id = $this->create($I, ['kind' => 'upd']);

        $I->sendGET("/documents/{$id}/pdf");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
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
