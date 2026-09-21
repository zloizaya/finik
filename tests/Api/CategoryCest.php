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
use Codeception\Util\HttpCode;

final readonly class CategoryCest
{
    public function createRootCategory(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => 'Тестовая категория', 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson(
            ['status' => 'success', 'data' => ['name' => 'Тестовая категория', 'type' => 'expense', 'parentId' => null]],
        );

        $id = $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE("/categories/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createChildCategory(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => 'Родитель дочерней', 'type' => 'expense']);
        $parentId = $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/categories', [
            'name' => 'Дочерняя категория',
            'type' => 'expense',
            'parentId' => $parentId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['parentId' => $parentId]]);

        $id = $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE("/categories/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/categories/{$parentId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createCategoryValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => '', 'type' => 'bad']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createCategoryWithMissingParentFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => 'X', 'type' => 'expense', 'parentId' => 999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deleteCategoryWithChildrenFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => 'Родитель для удаления', 'type' => 'expense']);
        $parentId = $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/categories', [
            'name' => 'Ребёнок для удаления',
            'type' => 'expense',
            'parentId' => $parentId,
        ]);
        $childId = $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE("/categories/{$parentId}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/categories/{$childId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/categories/{$parentId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function moveCategoryToItselfFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => 'Для переноса', 'type' => 'expense']);
        $id = $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/categories/{$id}/move", ['parentId' => $id]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/categories/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function viewNotFound(ApiTester $I): void
    {
        $I->sendGET('/categories/999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }
}