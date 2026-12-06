<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\DealApiTrait;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function bin2hex;
use function date;
use function is_array;
use function json_decode;
use function random_bytes;
use function strtotime;

/**
 * Настройка «менеджеры видят только свои сделки» и фильтры
 * `fresh`/`mine`/`responsibleUserId` для списка, канбана и карточки.
 */
final class DealVisibilityCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $pipelineIds = [];

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE('/settings/crm.managers_see_only_own_deals');

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];

        foreach ($this->pipelineIds as $pipelineId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/deal-pipelines/' . $pipelineId);
        }
        $this->pipelineIds = [];
    }

    public function managerScopeFiltersListKanbanAndView(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $adminId = $this->currentUserId($I);
        $managerId = $this->loginAndUserId($I, 'manager@finik.local', 'mng123');
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        $pipeline = $this->createDealPipeline($I, 'Видимость ' . bin2hex(random_bytes(4)));
        $this->pipelineIds[] = $pipeline['id'];
        $prefix = 'Видимость ' . bin2hex(random_bytes(3));

        $ownId = $this->createDeal($I, [
            'title' => $prefix . ' своя',
            'pipelineId' => $pipeline['id'],
            'stageId' => $pipeline['newStageId'],
            'responsibleId' => $managerId,
            'amount' => 1_000,
        ]);
        $otherId = $this->createDeal($I, [
            'title' => $prefix . ' чужая',
            'pipelineId' => $pipeline['id'],
            'stageId' => $pipeline['newStageId'],
            'responsibleId' => $adminId,
            'amount' => 2_000,
        ]);
        $this->dealIds[] = $ownId;
        $this->dealIds[] = $otherId;

        // По умолчанию настройка выключена: менеджер видит обе сделки,
        // а `mine=1` остаётся обычным пользовательским фильтром.
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/deals', ['search' => $prefix, 'perPage' => 50]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);

        $I->sendGET('/deals', ['search' => $prefix, 'mine' => '1', 'perPage' => 50]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [['id' => $ownId]]]]);

        $I->sendGET('/deals/' . $otherId);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Включаем ограничение как admin.
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/crm.managers_see_only_own_deals', ['value' => '1']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['value' => '1']]);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/deals', ['search' => $prefix, 'perPage' => 50]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [['id' => $ownId]]]]);

        // Явный чужой responsibleUserId не обходит ограничение.
        $I->sendGET('/deals', [
            'search' => $prefix,
            'responsibleUserId' => $adminId,
            'perPage' => 50,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [['id' => $ownId]]]]);

        // Постадийная страница канбана использует тот же scope.
        $I->sendGET('/deals', [
            'pipelineId' => $pipeline['id'],
            'stageId' => $pipeline['newStageId'],
            'mine' => '1',
            'page' => 1,
            'perPage' => 50,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [['id' => $ownId]]]]);

        $I->sendGET('/deals/' . $ownId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/deals/' . $otherId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPATCH('/deals/' . $otherId, ['amount' => 3_000]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/deals/' . $otherId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $managerKanban = $this->kanban($I, $pipeline['id']);
        Assert::assertSame(1, $this->stageTotal($managerKanban, $pipeline['newStageId']));
        Assert::assertSame([$ownId], $this->stageDealIds($managerKanban, $pipeline['newStageId']));

        // Admin видит всё независимо от настройки.
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/deals', ['search' => $prefix, 'perPage' => 50]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);

        $I->sendGET('/deals/' . $otherId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $adminKanban = $this->kanban($I, $pipeline['id']);
        Assert::assertSame(2, $this->stageTotal($adminKanban, $pipeline['newStageId']));
    }

    public function freshFilterUsesUpdatedAtInListAndKanban(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        $pipeline = $this->createDealPipeline($I, 'Свежие ' . bin2hex(random_bytes(4)));
        $this->pipelineIds[] = $pipeline['id'];
        $prefix = 'Свежие ' . bin2hex(random_bytes(3));

        $freshId = $this->createDeal($I, [
            'title' => $prefix . ' обновлённая',
            'pipelineId' => $pipeline['id'],
            'stageId' => $pipeline['newStageId'],
        ]);
        $neverTouchedId = $this->createDeal($I, [
            'title' => $prefix . ' новая',
            'pipelineId' => $pipeline['id'],
            'stageId' => $pipeline['newStageId'],
        ]);
        $this->dealIds[] = $freshId;
        $this->dealIds[] = $neverTouchedId;

        // PATCH проставляет updated_at; только что созданная сделка его ещё не имеет.
        $I->sendPATCH('/deals/' . $freshId, ['amount' => 1_500]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/deals', ['search' => $prefix, 'fresh' => '1', 'perPage' => 50]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [['id' => $freshId]]]]);

        $I->sendGET('/deals', [
            'search' => $prefix,
            'updatedFrom' => date('Y-m-d', strtotime('-1 day')),
            'perPage' => 50,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [['id' => $freshId]]]]);

        $I->sendGET('/deals', ['search' => $prefix, 'perPage' => 50]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);

        // Постадийная страница канбана с fresh=1.
        $I->sendGET('/deals', [
            'pipelineId' => $pipeline['id'],
            'stageId' => $pipeline['newStageId'],
            'fresh' => '1',
            'page' => 1,
            'perPage' => 50,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1, 'items' => [['id' => $freshId]]]]);

        $kanban = $this->kanban($I, $pipeline['id'], ['fresh' => '1']);
        Assert::assertSame(1, $this->stageTotal($kanban, $pipeline['newStageId']));
        Assert::assertSame([$freshId], $this->stageDealIds($kanban, $pipeline['newStageId']));
    }

    private function currentUserId(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.userId')[0] ?? 0);
    }

    private function loginAndUserId(ApiTester $I, string $email, string $password): int
    {
        $this->loginAs($I, $email, $password);

        return $this->currentUserId($I);
    }

    /**
     * @param array<string, string> $extra
     *
     * @return array<string, mixed>
     */
    private function kanban(ApiTester $I, int $pipelineId, array $extra = []): array
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deals/kanban', ['pipelineId' => $pipelineId] + $extra);
        $I->seeResponseCodeIs(HttpCode::OK);

        $decoded = json_decode($I->grabResponse(), true);

        return is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
    }

    /**
     * @param array<string, mixed> $kanban
     */
    private function stageTotal(array $kanban, int $stageId): int
    {
        foreach ((array) ($kanban['stages'] ?? []) as $column) {
            if ((int) ($column['stage']['id'] ?? 0) === $stageId) {
                return (int) ($column['total'] ?? 0);
            }
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $kanban
     *
     * @return list<int>
     */
    private function stageDealIds(array $kanban, int $stageId): array
    {
        foreach ((array) ($kanban['stages'] ?? []) as $column) {
            if ((int) ($column['stage']['id'] ?? 0) !== $stageId) {
                continue;
            }

            $ids = [];
            foreach ((array) ($column['deals'] ?? []) as $deal) {
                $ids[] = (int) ($deal['id'] ?? 0);
            }

            return $ids;
        }

        return [];
    }
}
