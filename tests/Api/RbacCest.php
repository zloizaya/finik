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
use PHPUnit\Framework\Assert;

use function array_keys;
use function array_unique;
use function bin2hex;
use function count;
use function implode;
use function random_bytes;
use function sprintf;

final readonly class RbacCest
{
    public function indexListsDefaultRoles(ApiTester $I): void
    {
        $I->sendGET('/rbac/roles');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);

        $I->seeResponseContainsJson([
            'data' => [
                ['name' => 'admin', 'description' => 'Full access to all resources.'],
                ['name' => 'accountant', 'description' => 'Access to 1C export and reports.'],
                ['name' => 'manager', 'description' => 'Access to wallets, transactions, budgets and categories.'],
            ],
        ]);
    }

    public function indexListsEachRoleNameExactlyOnce(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles', [
            'name' => 'unique-check',
            'description' => 'Regression: system roles must not be duplicated.',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/rbac/roles');
        $I->seeResponseCodeIs(HttpCode::OK);

        $names = $I->grabDataFromResponseByJsonPath('$.data[*].name');
        Assert::assertIsArray($names);
        Assert::assertSame(
            count($names),
            count(array_unique($names)),
            'Role names must be unique, got: ' . implode(', ', $names),
        );

        foreach (['admin', 'accountant', 'manager', 'buyer', 'unique-check'] as $roleName) {
            Assert::assertSame(
                1,
                count(array_keys($names, $roleName, true)),
                sprintf('Role "%s" must be listed exactly once.', $roleName),
            );
        }

        $I->sendDELETE('/rbac/roles/unique-check');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function viewRoleWithPermissions(ApiTester $I): void
    {
        $I->sendGET('/rbac/roles/accountant');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'accountant',
                'permissions' => ['export/export', 'report/balance-sheet', 'report/cash-flow', 'report/income-statement'],
            ],
        ]);
    }

    public function managerKeepsIncomeStatementAccess(ApiTester $I): void
    {
        $I->sendGET('/rbac/roles/manager');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'manager',
                'permissions' => ['report/income-statement'],
            ],
        ]);
    }

    public function buyerRoleHasProcurementActionsWithoutApproval(ApiTester $I): void
    {
        $I->sendGET('/rbac/roles/buyer');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'buyer',
                'permissions' => [
                    'purchase-request/index',
                    'purchase-request/view',
                    'purchase-batch/index',
                    'purchase-batch/view',
                    'purchase-batch/create',
                    'purchase-batch/pdf',
                    'purchase-batch/email',
                    'purchase-batch/mark-sent',
                    'counterparty/index',
                ],
            ],
        ]);

        $permissions = $I->grabDataFromResponseByJsonPath('$.data.permissions')[0];
        Assert::assertIsArray($permissions);
        Assert::assertNotContains('purchase-request/approve', $permissions);
        Assert::assertNotContains('purchase-request/reject', $permissions);
    }

    public function viewUnknownRoleReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/rbac/roles/unknown-role');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function assignAndRevokeRole(ApiTester $I): void
    {
        $userId = 'rbac-test-user';

        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles/manager/assign', ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['userId' => $userId, 'roles' => ['manager']],
        ]);

        $I->sendPOST('/rbac/roles/manager/assign', ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['userId' => $userId, 'roles' => ['manager']],
        ]);

        $I->sendPOST('/rbac/roles/manager/revoke', ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['userId' => $userId, 'roles' => []],
        ]);

        $I->sendPOST('/rbac/roles/manager/revoke', ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function assignReplacesExistingRole(ApiTester $I): void
    {
        $userId = 'rbac-replace-test-user';

        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles/manager/assign', ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['userId' => $userId, 'roles' => ['manager']],
        ]);

        $I->sendPOST('/rbac/roles/accountant/assign', ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['userId' => $userId, 'roles' => ['accountant']],
        ]);

        $I->sendPOST('/rbac/roles/accountant/revoke', ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['userId' => $userId, 'roles' => []],
        ]);
    }

    public function assignWithoutUserIdReturnsUnprocessable(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles/manager/assign', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function assignToUnknownRoleReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles/non-existent/assign', ['userId' => 'someone']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function getRoleReturnsUserCount(ApiTester $I): void
    {
        $I->sendGET('/rbac/roles/admin');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'admin',
                'system' => true,
            ],
        ]);
        $I->seeResponseMatchesJsonType([
            'data' => [
                'userCount' => 'integer:>0',
            ],
        ]);
    }

    public function createRole(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles', [
            'name' => 'auditor',
            'description' => 'Read-only access to reports.',
            'permissions' => ['report/income-statement', 'report/balance-sheet'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'auditor',
                'description' => 'Read-only access to reports.',
                'permissions' => ['report/balance-sheet', 'report/income-statement'],
                'userCount' => 0,
                'system' => false,
            ],
        ]);

        $I->sendGET('/rbac/roles');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                ['name' => 'auditor', 'description' => 'Read-only access to reports.', 'userCount' => 0, 'system' => false],
            ],
        ]);

        $I->sendDELETE('/rbac/roles/auditor');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createDuplicateRoleFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles', [
            'name' => 'accountant',
            'description' => 'Duplicate.',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createRoleInvalidNameFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles', [
            'name' => 'Bad Role!',
            'description' => 'Invalid name.',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createRoleMissingDescriptionFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles', ['name' => 'auditor']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function updateRole(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles', [
            'name' => 'treasurer',
            'description' => 'Initial description.',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPATCH('/rbac/roles/treasurer', [
            'description' => 'Updated description.',
            'permissions' => ['wallet/view', 'wallet/index'],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'treasurer',
                'description' => 'Updated description.',
                'permissions' => ['wallet/index', 'wallet/view'],
            ],
        ]);

        $I->sendDELETE('/rbac/roles/treasurer');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateUnknownRoleReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPATCH('/rbac/roles/non-existent', ['description' => 'Nope.']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function updateRoleWithoutFieldsReturnsUnprocessable(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPATCH('/rbac/roles/accountant', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function updateRoleEmptyDescriptionFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPATCH('/rbac/roles/accountant', ['description' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function deleteRoleWithAssignmentsFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $userId = 'rbac-delete-test-user';

        $I->sendPOST('/rbac/roles', [
            'name' => 'clerk',
            'description' => 'Assigned role.',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST('/rbac/roles/clerk/assign', ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE('/rbac/roles/clerk');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendPOST('/rbac/roles/clerk/revoke', ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/rbac/roles/clerk');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function deleteSystemRoleFails(ApiTester $I): void
    {
        $I->sendDELETE('/rbac/roles/admin');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/rbac/roles/manager');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function deleteUnknownRoleReturnsNotFound(ApiTester $I): void
    {
        $I->sendDELETE('/rbac/roles/non-existent');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function permissionsIndexListsAllRoutes(ApiTester $I): void
    {
        $I->sendGET('/rbac/permissions');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);
        $I->seeResponseContainsJson(['data' => ['permissions' => ['wallet/index']]]);
        $I->seeResponseContainsJson(['data' => ['permissionModules' => ['wallet/index' => 'wallet']]]);
        $I->seeResponseContainsJson(['data' => ['modules' => [['key' => 'wallet']]]]);
    }

    public function syncIsIdempotent(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/sync');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 0]]);
    }

    public function createRoleWithObjectScopes(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $walletId = $this->createWallet($I);
        $budgetId = $this->createBudget($I, $walletId);

        $I->sendPOST('/rbac/roles', [
            'name' => 'wali',
            'description' => 'Scoped to a single wallet and budget.',
            'permissions' => ['wallet/view', 'wallet/index', 'budget/view'],
            'walletIds' => [$walletId],
            'budgetIds' => [$budgetId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'wali',
                'walletIds' => [$walletId],
                'budgetIds' => [$budgetId],
            ],
        ]);

        $I->sendGET('/rbac/roles/wali');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['walletIds' => [$walletId], 'budgetIds' => [$budgetId]],
        ]);

        $I->sendDELETE('/rbac/roles/wali');
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->deleteWallet($I, $walletId);
    }

    public function updateRoleObjectScopes(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $walletId = $this->createWallet($I);

        $I->sendPOST('/rbac/roles', [
            'name' => 'treasurer2',
            'description' => 'Initial.',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPATCH('/rbac/roles/treasurer2', ['walletIds' => [$walletId]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['walletIds' => [$walletId]]]);

        $I->sendPATCH('/rbac/roles/treasurer2', ['walletIds' => []]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['walletIds' => []]]);

        $I->sendDELETE('/rbac/roles/treasurer2');
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->deleteWallet($I, $walletId);
    }

    public function createRoleInvalidWalletIdsFail(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/rbac/roles', [
            'name' => 'badscope',
            'description' => 'Invalid scopes.',
            'walletIds' => [0, 'abc'],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function objectScopesRestrictWalletAccess(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $walletA = $this->createWallet($I);
        $walletB = $this->createWallet($I);

        $I->sendPOST('/rbac/roles', [
            'name' => 'wonly',
            'description' => 'Only wallet A.',
            'permissions' => ['wallet/view', 'wallet/index', 'wallet/balance'],
            'walletIds' => [$walletA],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $email = 'wonly' . bin2hex(random_bytes(4)) . '@example.com';
        $I->sendPOST('/users', [
            'email' => $email,
            'password' => 'pass123',
            'role' => 'wonly',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $userId = (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];

        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => 'pass123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];

        $I->amBearerAuthenticated($token);

        $I->sendGET('/wallets/' . $walletA);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $walletA]]);

        $I->sendGET('/wallets/' . $walletB);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/wallets');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data.items[0].id');
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $walletA]]]]);
        $I->dontSeeResponseJsonMatchesJsonPath('$.data.items[?(@.id==' . $walletB . ')]');

        $I->sendGET('/wallets/' . $walletB . '/balance');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // возвращаемся под admin — роли/юзер/кошельки для очистки
        $I->sendPOST('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);
        $I->sendDELETE('/users/' . $userId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE('/rbac/roles/wonly');
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->deleteWallet($I, $walletA);
        $this->deleteWallet($I, $walletB);
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'WS-' . bin2hex(random_bytes(4)),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function deleteWallet(ApiTester $I, int $walletId): void
    {
        $I->sendDELETE('/wallets/' . $walletId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function createBudget(ApiTester $I, int $walletId): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 100000,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-09-30',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }
}