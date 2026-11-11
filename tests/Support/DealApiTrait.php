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

namespace App\Tests\Support;

use Codeception\Util\HttpCode;

use function bin2hex;
use function is_array;
use function json_decode;
use function random_bytes;

/**
 * Общие помощники API-тестов CRM-сделок: демо-воронка из `db:seed`,
 * создание/удаление сделок и переключение ролей.
 */
trait DealApiTrait
{
    /**
     * Воронка по умолчанию с картой стадий «имя → id».
     *
     * @return array{id: int, name: string, stages: array<string, int>, stageGroups: array<string, string>}
     */
    private function defaultDealPipeline(ApiTester $I): array
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deal-pipelines');
        $I->seeResponseCodeIs(HttpCode::OK);

        $decoded = json_decode($I->grabResponse(), true);
        $pipelines = is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : [];

        foreach ($pipelines as $pipeline) {
            if (($pipeline['isDefault'] ?? false) === true) {
                return $this->pipelineShape($pipeline);
            }
        }

        throw new \RuntimeException('Default deal pipeline was not seeded.');
    }

    /**
     * @return array{id: int, name: string, stages: array<string, int>, stageGroups: array<string, string>}
     */
    private function dealPipelineById(ApiTester $I, int $pipelineId): array
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deal-pipelines');
        $I->seeResponseCodeIs(HttpCode::OK);

        $decoded = json_decode($I->grabResponse(), true);
        $pipelines = is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : [];

        foreach ($pipelines as $pipeline) {
            if ((int) ($pipeline['id'] ?? 0) === $pipelineId) {
                return $this->pipelineShape($pipeline);
            }
        }

        throw new \RuntimeException('Deal pipeline ' . $pipelineId . ' was not found.');
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createDeal(ApiTester $I, array $overrides = []): int
    {
        $pipeline = $this->defaultDealPipeline($I);
        $suffix = bin2hex(random_bytes(4));

        $payload = $overrides + [
            'title' => 'Тестовая сделка ' . $suffix,
            'pipelineId' => $pipeline['id'],
            'stageId' => $pipeline['stages']['Новый лид'],
            'amount' => 1_000_000,
            'currency' => 'RUB',
        ];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deals', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function deleteDeal(ApiTester $I, int $dealId): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE('/deals/' . $dealId);
    }

    /**
     * Создаёт отдельную воронку; сервис автоматически добавляет стадию «Новая».
     *
     * @return array{id: int, newStageId: int}
     */
    private function createDealPipeline(ApiTester $I, string $name): array
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deal-pipelines', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $pipelineId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $stageId = (int) ($I->grabDataFromResponseByJsonPath('$.data.stages[0].id')[0] ?? 0);

        return ['id' => $pipelineId, 'newStageId' => $stageId];
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }

    /**
     * @param array<string, mixed> $pipeline
     *
     * @return array{id: int, name: string, stages: array<string, int>, stageGroups: array<string, string>}
     */
    private function pipelineShape(array $pipeline): array
    {
        $stages = [];
        $groups = [];
        foreach ((array) ($pipeline['stages'] ?? []) as $stage) {
            if (!is_array($stage)) {
                continue;
            }
            $name = (string) ($stage['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $stages[$name] = (int) ($stage['id'] ?? 0);
            $groups[$name] = (string) ($stage['group'] ?? '');
        }

        return [
            'id' => (int) ($pipeline['id'] ?? 0),
            'name' => (string) ($pipeline['name'] ?? ''),
            'stages' => $stages,
            'stageGroups' => $groups,
        ];
    }
}
