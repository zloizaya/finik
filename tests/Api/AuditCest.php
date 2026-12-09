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

use function bin2hex;
use function is_array;
use function random_bytes;

/**
 * Тесты журнала аудита (модуль Audit, доступ — только admin).
 */
final readonly class AuditCest
{
    public function listContainsCreatedWallet(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->sendGET('/audit?entityType=wallet&entityId=' . $walletId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    [
                        'entityType' => 'wallet',
                        'entityId' => (string) $walletId,
                        'action' => 'create',
                        'changes' => [],
                    ],
                ],
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data.items[0].id');
        $I->seeResponseJsonMatchesJsonPath('$.data.items[0].userId');
        $I->seeResponseJsonMatchesJsonPath('$.data.items[0].userName');
        $I->seeResponseJsonMatchesJsonPath('$.data.items[0].userEmail');
        $I->seeResponseJsonMatchesJsonPath('$.data.items[0].createdAt');

        $this->deleteWallet($I, $walletId);
    }

    public function listResolvesAuthorNameAndEmail(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->sendGET('/audit?entityType=wallet&entityId=' . $walletId . '&action=create');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $userId = (string) ($I->grabDataFromResponseByJsonPath('$.data.userId')[0] ?? '');
        $I->sendGET('/audit?entityType=wallet&entityId=' . $walletId . '&action=create');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    [
                        'userId' => $userId,
                        'userName' => 'Абрамов Алексей Викторович',
                        'userEmail' => 'admin@finik.local',
                    ],
                ],
            ],
        ]);

        $this->deleteWallet($I, $walletId);
    }

    public function listSortsByCreatedAt(ApiTester $I): void
    {
        $firstId = $this->createWallet($I);
        $secondId = $this->createWallet($I);

        $I->sendGET('/audit?entityType=wallet&action=create&sort=createdAt&order=asc&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $ascending = $this->walletCreateIds($I, [$firstId, $secondId]);
        $I->assertSame([$firstId, $secondId], $ascending);

        $I->sendGET('/audit?entityType=wallet&action=create&sort=createdAt&order=desc&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $descending = $this->walletCreateIds($I, [$firstId, $secondId]);
        $I->assertSame([$secondId, $firstId], $descending);

        $this->deleteWallet($I, $firstId);
        $this->deleteWallet($I, $secondId);
    }

    public function listSortsByUserAndKeepsAuthorFields(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $userId = (string) ($I->grabDataFromResponseByJsonPath('$.data.userId')[0] ?? '');

        $I->sendGET(
            '/audit?entityType=wallet&action=create&userId=' . $userId . '&sort=user&order=asc&perPage=200',
        );
        $I->seeResponseCodeIs(HttpCode::OK);
        $rows = $this->pageItems($I);
        $I->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $I->assertSame($userId, $row['userId']);
            $I->assertSame('admin@finik.local', $row['userEmail']);
            $I->assertNotEmpty($row['userName']);
        }

        $this->deleteWallet($I, $walletId);
    }

    public function listRejectsInvalidSortAndOrder(ApiTester $I): void
    {
        $I->sendGET('/audit?sort=name');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/audit?order=up');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function updateLogsDiffOfChangedFields(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/wallets/' . $walletId, ['name' => 'Переименован-' . $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/audit/entities/wallet/' . $walletId . '/history');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data[0].changes.name.old');
        $I->seeResponseJsonMatchesJsonPath('$.data[0].changes.name.new');
        $I->seeResponseContainsJson([
            'data' => [
                [
                    'action' => 'update',
                    'entityId' => (string) $walletId,
                    'changes' => ['name' => ['new' => 'Переименован-' . $walletId]],
                ],
            ],
        ]);

        $this->deleteWallet($I, $walletId);
    }

    public function deleteAndRestoreAreLogged(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->sendDELETE('/wallets/' . $walletId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/wallets/' . $walletId . '/restore');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/audit/entities/wallet/' . $walletId . '/history');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                ['action' => 'restore', 'entityType' => 'wallet', 'entityId' => (string) $walletId],
                ['action' => 'delete', 'entityType' => 'wallet', 'entityId' => (string) $walletId],
            ],
        ]);

        $this->deleteWallet($I, $walletId);
    }

    public function historyIsScopedToEntity(ApiTester $I): void
    {
        $walletA = $this->createWallet($I);
        $walletB = $this->createWallet($I);

        $I->sendGET('/audit/entities/wallet/' . $walletA . '/history');
        $I->seeResponseCodeIs(HttpCode::OK);
        $rows = $this->responseData($I);
        $I->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $I->assertSame((string) $walletA, $row['entityId']);
            $I->assertNotSame((string) $walletB, $row['entityId']);
        }

        $this->deleteWallet($I, $walletA);
        $this->deleteWallet($I, $walletB);
    }

    public function historyIsEmptyForUnknownEntity(ApiTester $I): void
    {
        // Вложенный список истории не постраничный, здесь — простой массив.
        $I->sendGET('/audit/entities/wallet/999999999/history');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => []]);
    }

    public function getByIdReturnsRecord(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->sendGET('/audit?entityType=wallet&entityId=' . $walletId . '&action=create');
        $I->seeResponseCodeIs(HttpCode::OK);
        $auditId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0] ?? 0);
        $I->assertGreaterThan(0, $auditId);

        $I->sendGET('/audit/' . $auditId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['id' => $auditId, 'entityType' => 'wallet', 'entityId' => (string) $walletId, 'action' => 'create'],
        ]);

        $this->deleteWallet($I, $walletId);
    }

    public function getByIdReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/audit/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function listFiltersByAction(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $I->sendPATCH('/wallets/' . $walletId, ['name' => 'Акция-' . $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/audit?entityType=wallet&entityId=' . $walletId . '&action=update');
        $I->seeResponseCodeIs(HttpCode::OK);
        $rows = $this->pageItems($I);
        $I->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $I->assertSame('update', $row['action']);
        }

        $I->sendGET('/audit?entityType=wallet&entityId=' . $walletId . '&action=create');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertCount(1, $this->pageItems($I));

        $this->deleteWallet($I, $walletId);
    }

    public function listFiltersByDateRange(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->sendGET('/audit?entityType=wallet&entityId=' . $walletId . '&from=2000-01-01&to=2100-01-01');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['entityId' => (string) $walletId]]]]);

        $I->sendGET('/audit?entityType=wallet&entityId=' . $walletId . '&from=2000-01-01&to=2000-01-02');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => []]);

        $this->deleteWallet($I, $walletId);
    }

    public function requiresAuthentication(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/audit');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function isForbiddenForManager(ApiTester $I): void
    {
        $email = 'auditmgr' . bin2hex(random_bytes(4)) . '@example.com';
        $I->sendPOST('/users', [
            'email' => $email,
            'password' => 'pass123',
            'role' => 'manager',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $userId = (int) ($I->grabDataFromResponseByJsonPath('$.data.userId')[0] ?? 0);

        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => 'pass123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
        $I->amBearerAuthenticated($token);

        $I->sendGET('/audit');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/audit/entities/wallet/1/history');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // возврат под admin для очистки созданного пользователя
        $I->sendPOST('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);
        $I->sendDELETE('/users/' . $userId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function listAllowsEmptyFilters(ApiTester $I): void
    {
        $I->sendGET('/audit');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data.items[*]');
        $I->seeResponseJsonMatchesJsonPath('$.data.total');
        $I->seeResponseJsonMatchesJsonPath('$.data.pages');
        $I->seeResponseContainsJson(['status' => 'success']);
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $suffix = bin2hex(random_bytes(4));
        $I->sendPOST('/wallets', [
            'name' => 'WS-' . $suffix,
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function deleteWallet(ApiTester $I, int $walletId): void
    {
        $I->sendDELETE('/wallets/' . $walletId);
    }

    /**
     * Id кошельков из текущей страницы журнала в порядке ответа.
     *
     * @param list<int> $walletIds
     * @return list<int>
     */
    private function walletCreateIds(ApiTester $I, array $walletIds): array
    {
        $expected = [];
        foreach ($walletIds as $walletId) {
            $expected[(string) $walletId] = true;
        }

        $result = [];
        foreach ($this->pageItems($I) as $row) {
            $entityId = (string) ($row['entityId'] ?? '');
            if (!isset($expected[$entityId])) {
                continue;
            }
            $result[] = (int) $entityId;
        }

        return $result;
    }

    /**
     * Список из вложенного эндпоинта истории (плоский массив в `data`).
     *
     * @return array<int, mixed>
     */
    private function responseData(ApiTester $I): array
    {
        $matches = $I->grabDataFromResponseByJsonPath('$.data');
        return is_array($matches[0] ?? null) ? $matches[0] : [];
    }

    /**
     * Страница корневого списка `/audit` (`data.items`).
     *
     * @return array<int, mixed>
     */
    private function pageItems(ApiTester $I): array
    {
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items');
        return is_array($matches[0] ?? null) ? $matches[0] : [];
    }
}