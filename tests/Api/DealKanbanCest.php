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

use function count;
use function is_array;
use function json_decode;

/**
 * Kanban сделок: стадии/группы, суммы по валютам и конвертация.
 */
final class DealKanbanCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $dealIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];
    }

    public function defaultPipelineHasSevenStagesAndTotals(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deals/kanban');
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = $this->kanbanData($I);
        Assert::assertTrue($data['pipeline']['isDefault']);
        Assert::assertCount(7, $data['stages']);

        $groups = [];
        foreach ($data['stages'] as $column) {
            $groups[] = $column['stage']['group'];
            Assert::assertMatchesRegularExpression('/^#[0-9A-Fa-f]{6}$/', $column['stage']['color']);
            Assert::assertIsArray($column['totals']);
            Assert::assertIsInt($column['convertedTotal']);
            Assert::assertIsBool($column['conversionComplete']);
            Assert::assertIsArray($column['missingRates']);
        }

        Assert::assertSame(5, count(array_keys($groups, 'open', true)));
        Assert::assertSame(1, count(array_keys($groups, 'won', true)));
        Assert::assertSame(1, count(array_keys($groups, 'lost', true)));

        Assert::assertIsInt($data['convertedTotal']);
        Assert::assertTrue($data['conversionComplete']);
        Assert::assertSame([], $data['missingRates']);
    }

    public function kanbanTotalsGrowByCurrency(ApiTester $I): void
    {
        $pipeline = $this->defaultDealPipeline($I);
        $stageId = $pipeline['stages']['Согласование'];

        $before = $this->stageUsdTotal($this->kanbanData($I, $pipeline['id']), $stageId);

        $dealId = $this->createDeal($I, [
            'title' => 'Kanban USD ' . bin2hex(random_bytes(3)),
            'stageId' => $stageId,
            'amount' => 777,
            'currency' => 'USD',
        ]);
        $this->dealIds[] = $dealId;

        $after = $this->stageUsdTotal($this->kanbanData($I, $pipeline['id']), $stageId);
        Assert::assertSame($before['amount'] + 777, $after['amount']);
        Assert::assertSame($before['count'] + 1, $after['count']);
    }

    public function includeDealsFalseReturnsMetadataOnly(ApiTester $I): void
    {
        $data = $this->kanbanData($I, null, ['includeDeals' => 'false']);
        Assert::assertNotEmpty($data['stages']);
        foreach ($data['stages'] as $column) {
            Assert::assertSame([], $column['deals']);
            Assert::assertIsInt($column['total']);
            Assert::assertGreaterThanOrEqual(0, $column['total']);
        }
    }

    public function unknownPipelineReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/deals/kanban', ['pipelineId' => 99_999_999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendGET('/deals/kanban', ['pipelineId' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    /**
     * @param array<string, string> $extraQuery
     *
     * @return array{
     *     pipeline: array<string, mixed>,
     *     stages: list<array<string, mixed>>,
     *     totals: list<array<string, mixed>>,
     *     convertedTotal: int,
     *     conversionComplete: bool,
     *     missingRates: list<string>
     * }
     */
    private function kanbanData(ApiTester $I, ?int $pipelineId = null, array $extraQuery = []): array
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $query = $extraQuery;
        if ($pipelineId !== null) {
            $query['pipelineId'] = $pipelineId;
        }
        $I->sendGET('/deals/kanban', $query);
        $I->seeResponseCodeIs(HttpCode::OK);

        $decoded = json_decode($I->grabResponse(), true);
        if (!is_array($decoded) || !is_array($decoded['data'] ?? null)) {
            throw new \RuntimeException('Unexpected kanban response.');
        }

        return $decoded['data'];
    }

    /**
     * @param array<string, mixed> $kanban
     *
     * @return array{amount: int, count: int}
     */
    private function stageUsdTotal(array $kanban, int $stageId): array
    {
        foreach ($kanban['stages'] as $column) {
            if ((int) $column['stage']['id'] !== $stageId) {
                continue;
            }

            foreach ($column['totals'] as $total) {
                if (($total['currency'] ?? '') === 'USD') {
                    return ['amount' => (int) $total['amount'], 'count' => (int) $total['count']];
                }
            }
        }

        return ['amount' => 0, 'count' => 0];
    }
}
