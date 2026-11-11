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
use PHPUnit\Framework\Assert;

use function bin2hex;
use function is_array;
use function json_decode;
use function random_bytes;

/**
 * Проводки сделки: авто-проводка по счёту, привязка deal_id и read-only API.
 */
final class DealAccountingCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $invoiceIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        foreach ($this->invoiceIds as $invoiceId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/invoices/' . $invoiceId);
        }
        $this->invoiceIds = [];

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];

        foreach ($this->counterpartyIds as $id) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/counterparties/' . $id);
        }
        $this->counterpartyIds = [];
    }

    public function invoiceCreatesPostingLinkedToDeal(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $suffix = bin2hex(random_bytes(4));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'Проводки ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $dealId = $this->createDeal($I, [
            'title' => 'Проводки сделка ' . $suffix,
            'stageId' => $pipeline['stages']['Новый лид'],
            'amount' => 500_000,
            'counterpartyId' => $counterpartyId,
        ]);
        $this->dealIds[] = $dealId;

        $I->sendGET('/deals/' . $dealId . '/postings');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => []]);

        $I->sendPOST('/invoices', [
            'number' => 'ACC-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-11-01',
            'dueAt' => '2026-11-30',
            'amount' => 500_000,
            'dealId' => $dealId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->invoiceIds[] = $invoiceId;

        $I->sendGET('/deals/' . $dealId . '/postings');
        $I->seeResponseCodeIs(HttpCode::OK);

        $decoded = json_decode($I->grabResponse(), true);
        $postings = is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        Assert::assertNotEmpty($postings);

        $entry = null;
        foreach ($postings as $posting) {
            if (($posting['eventType'] ?? '') === 'invoice.created') {
                $entry = $posting;
                break;
            }
        }

        Assert::assertIsArray($entry);
        Assert::assertSame('invoice', $entry['sourceEntityType']);
        Assert::assertSame($invoiceId, (int) $entry['sourceEntityId']);
        Assert::assertSame($dealId, (int) $entry['dealId']);
        Assert::assertSame('posted', $entry['status']);

        $debit = 0;
        $credit = 0;
        $codes = [];
        foreach ($entry['lines'] as $line) {
            $debit += (int) $line['debit'];
            $credit += (int) $line['credit'];
            $codes[] = $line['accountCode'];
            Assert::assertSame($dealId, (int) $line['dealId']);
        }

        Assert::assertSame(500_000, $debit);
        Assert::assertSame(500_000, $credit);
        Assert::assertContains('62.01', $codes);
        Assert::assertContains('90.01', $codes);

        // Правило deal.won выключено по умолчанию: перенос в успех не плодит проводку.
        $I->sendPATCH('/deals/' . $dealId, ['stageId' => $pipeline['stages']['Успешно реализовано']]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/deals/' . $dealId . '/postings');
        $decoded = json_decode($I->grabResponse(), true);
        $afterWon = is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        Assert::assertCount(count($postings), $afterWon);
    }

    public function postingsOfUnknownDealReturnNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deals/99999999/postings');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }
}
