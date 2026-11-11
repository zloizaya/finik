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
 * Автоматизация сделок: read-only preview авто-провала по просроченным счетам.
 */
final class DealAutomationCest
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

        $pipeline = $this->defaultDealPipeline($I);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/deal-pipelines/' . $pipeline['id'], ['autoLostStageId' => null]);
    }

    public function previewIsEmptyWithoutAutoLostStage(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/deal-pipelines/' . $pipeline['id'], ['autoLostStageId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/deals/automation/preview', [
            'pipelineId' => $pipeline['id'],
            'asOf' => '2026-11-10',
            'days' => 7,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [], 'total' => 0]]);
    }

    public function previewFindsOverdueInvoiceWithoutChangingDeal(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $lostStageId = $pipeline['stages']['Провалено'];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/deal-pipelines/' . $pipeline['id'], ['autoLostStageId' => $lostStageId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['autoLostStageId' => $lostStageId]]);

        $dealId = $this->createDeal($I, [
            'title' => 'Авто-провал ' . bin2hex(random_bytes(4)),
            'stageId' => $pipeline['stages']['Новый лид'],
            'amount' => 100_000,
        ]);
        $this->dealIds[] = $dealId;

        $I->sendPOST('/counterparties', ['name' => 'Авто-провал контрагент ' . bin2hex(random_bytes(4))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $invoiceNumber = 'AUTO-' . bin2hex(random_bytes(4));
        $I->sendPOST('/invoices', [
            'number' => $invoiceNumber,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-01-01',
            'dueAt' => '2026-01-31',
            'amount' => 100_000,
            'dealId' => $dealId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->invoiceIds[] = $invoiceId;

        $I->sendGET('/deals/automation/preview', [
            'pipelineId' => $pipeline['id'],
            'asOf' => '2026-11-10',
            'days' => 7,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $decoded = json_decode($I->grabResponse(), true);
        $items = is_array($decoded) && is_array($decoded['data']['items'] ?? null)
            ? $decoded['data']['items']
            : [];

        $match = null;
        foreach ($items as $item) {
            if ((int) ($item['dealId'] ?? 0) === $dealId) {
                $match = $item;
                break;
            }
        }

        Assert::assertIsArray($match);
        Assert::assertSame($invoiceId, (int) $match['invoiceId']);
        Assert::assertSame($invoiceNumber, $match['invoiceNumber']);
        Assert::assertSame(100_000, (int) $match['remainingAmount']);
        Assert::assertSame('RUB', $match['currency']);
        Assert::assertGreaterThan(7, (int) $match['daysOverdue']);

        // Preview ничего не записывает: сделка остаётся в работе.
        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'open', 'stageId' => $pipeline['stages']['Новый лид']]]);
    }

    public function previewValidatesQuery(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/deals/automation/preview', ['asOf' => '10.11.2026']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/deals/automation/preview', ['days' => 3651]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/deals/automation/preview', ['pipelineId' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }
}
