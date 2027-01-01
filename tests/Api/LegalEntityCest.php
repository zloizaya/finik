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

use function array_merge;
use function bin2hex;
use function json_decode;
use function random_bytes;
use function random_int;

/**
 * Справочник юрлиц, доступ пользователей, консолидированные отчёты
 * и сквозной фильтр legalEntityId. Данные уникальны на прогон; всё созданное
 * подчищается в `_after` (включая случай обрыва теста).
 */
final class LegalEntityCest
{
    /** @var list<int> */
    private array $createdEntities = [];

    /** @var list<int> */
    private array $createdWallets = [];

    /** @var list<int> */
    private array $createdTransactions = [];

    /** @var list<string> */
    private array $createdUsers = [];

    /** @var list<array{entityId: int, userId: int}> */
    private array $createdGrants = [];

    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        // Codeception переиспользует инстанс Cest — обнуляем трекинг каждого теста.
        $this->createdEntities = [];
        $this->createdWallets = [];
        $this->createdTransactions = [];
        $this->createdUsers = [];
        $this->createdGrants = [];
    }

    public function _after(ApiTester $I): void
    {
        // Тест мог оставить сессию под не-admin — возвращаем токен админа.
        $this->loginAdmin($I);

        foreach ($this->createdTransactions as $id) {
            $I->sendDELETE('/transactions/' . $id);
        }
        foreach ($this->createdWallets as $id) {
            $I->sendDELETE('/wallets/' . $id);
        }
        foreach ($this->createdGrants as $grant) {
            $I->sendDELETE('/legal-entities/' . $grant['entityId'] . '/access/' . $grant['userId']);
        }
        foreach ($this->createdUsers as $userId) {
            $I->sendDELETE('/users/' . $userId);
        }
        foreach ($this->createdEntities as $id) {
            $I->sendDELETE('/legal-entities/' . $id);
        }
    }

    public function createViewUpdateDeleteLifecycle(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $inn = (string) random_int(1_000_000_000, 9_999_999_999);

        $I->sendPOST('/legal-entities', [
            'name' => 'LE-' . $suffix,
            'inn' => $inn,
            'kpp' => '770101001',
            'ogrn' => '1027700000001',
            'taxRegime' => 'usn_income_expense',
            'taxRate' => 15,
            'region' => '77',
            'currency' => 'RUB',
            'isActive' => true,
            'bankCorrespondentAccount' => '30101810400000000225',
            'directorName' => 'Иванов И.И.',
            'directorStatus' => 'Генеральный директор',
            'directorBasis' => 'Устава',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'LE-' . $suffix,
                'inn' => $inn,
                'taxRegime' => 'usn_income_expense',
                'taxRegimeLabel' => 'УСН «Доходы минус расходы»',
                'taxRate' => 15,
                'currency' => 'RUB',
                'isActive' => true,
                'bankCorrespondentAccount' => '30101810400000000225',
                'directorName' => 'Иванов И.И.',
                'directorStatus' => 'Генеральный директор',
                'directorBasis' => 'Устава',
            ],
        ]);
        $id = $this->grabId($I);
        $this->createdEntities[] = $id;

        $I->sendGET('/legal-entities/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'name' => 'LE-' . $suffix]]);

        $I->sendPATCH('/legal-entities/' . $id, [
            'taxRate' => 10,
            'taxRegime' => 'osno',
            'directorBasis' => 'Доверенности №1',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'taxRate' => 10,
            'taxRegime' => 'osno',
            'directorBasis' => 'Доверенности №1',
        ]]);

        $I->sendDELETE('/legal-entities/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/legal-entities/' . $id);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function createRejectsMissingNameDuplicatesAndBadRegime(ApiTester $I): void
    {
        $I->sendPOST('/legal-entities', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // «Основное» сидится миграцией — дубль имени даёт 409, не 500.
        $I->sendPOST('/legal-entities', ['name' => 'Основное']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendPOST('/legal-entities', [
            'name' => 'LE-' . $this->suffix(),
            'taxRegime' => 'not-a-regime',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listIsPaginatedAndFilterableByStatus(ApiTester $I): void
    {
        $activeId = $this->createEntity($I);
        $inactiveId = $this->createEntity($I, ['isActive' => false]);

        $I->sendGET('/legal-entities?page=1&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = $I->grabDataFromResponseByJsonPath('$.data')[0];
        foreach (['items', 'total', 'page', 'perPage', 'pages'] as $key) {
            Assert::assertArrayHasKey($key, $data);
        }
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $activeId]]]]);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $inactiveId]]]]);

        $I->sendGET('/legal-entities?status=inactive&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $inactiveId]]]]);
        $I->dontSeeResponseJsonMatchesJsonPath('$.data.items[?(@.id==' . $activeId . ')]');

        $I->sendGET('/legal-entities?status=active&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $activeId]]]]);

        $I->sendGET('/legal-entities?status=unknown');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function searchAndBatchNamesByIds(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $alphaInn = '77' . random_int(10000000, 99999999);
        $betaInn = '78' . random_int(10000000, 99999999);
        $alpha = $this->createEntity($I, [
            'name' => 'Альфа ' . $suffix,
            'inn' => $alphaInn,
        ]);
        $beta = $this->createEntity($I, [
            'name' => 'Бета ' . $suffix,
            'inn' => $betaInn,
        ]);

        $I->sendGET('/legal-entities', ['search' => 'Альфа ' . $suffix, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$alpha})]");
        $I->dontSeeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$beta})]");

        $I->sendGET('/legal-entities', ['search' => $betaInn, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$beta})]");

        $I->sendGET('/legal-entities/names', ['ids' => "{$alpha},{$beta},9999999"]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $names = $I->grabDataFromResponseByJsonPath('$.data')[0];
        Assert::assertCount(2, $names);
        $I->seeResponseContainsJson([
            'data' => [
                ['id' => $alpha, 'name' => 'Альфа ' . $suffix],
                ['id' => $beta, 'name' => 'Бета ' . $suffix],
            ],
        ]);

        $I->sendGET('/legal-entities/names', ['ids' => '1,,2']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function updateRejectsUnknownEmptyAndDuplicates(ApiTester $I): void
    {
        $id = $this->createEntity($I);

        $I->sendPATCH('/legal-entities/' . $id, []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/legal-entities/' . $id, ['name' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/legal-entities/' . $id, ['name' => 'Основное']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPATCH('/legal-entities/999999', ['taxRate' => 5]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPATCH('/legal-entities/' . $id, ['taxRate' => 3, 'region' => '78']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['taxRate' => 3, 'region' => '78']]);
    }

    public function consolidatedReportValidatesPeriodAndEntity(ApiTester $I): void
    {
        $I->sendGET('/legal-entities/consolidated-report');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/legal-entities/consolidated-report?from=2026-06-30&to=2026-06-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/legal-entities/consolidated-report?from=2026-06-01&to=2026-06-30&legalEntityId=abc');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/legal-entities/consolidated-report?from=2026-06-01&to=2026-06-30&legalEntityId=999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendGET('/legal-entities/999999/consolidated-report?from=2026-06-01&to=2026-06-30');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function consolidatedReportAggregatesByLegalEntity(ApiTester $I): void
    {
        $entityId = $this->createEntity($I);
        $walletId = $this->createWallet($I, ['legalEntityId' => $entityId]);
        $income = 123456;

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => $income,
            'date' => '2026-06-15',
            'description' => 'N4 income ' . $this->suffix(),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->createdTransactions[] = $this->grabId($I);

        // Отчёт одного юрлица: строка ровно одна и суммы только его операций.
        $I->sendGET('/legal-entities/' . $entityId . '/consolidated-report?from=2026-06-01&to=2026-06-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $rows = $I->grabDataFromResponseByJsonPath('$.data.entities')[0];
        Assert::assertCount(1, $rows);
        Assert::assertSame($entityId, $rows[0]['legalEntityId']);
        Assert::assertSame($income, $rows[0]['income']);
        Assert::assertSame(0, $rows[0]['expense']);

        // Консолидированный отчёт содержит строку юрлица и полную структуру.
        $I->sendGET('/legal-entities/consolidated-report?from=2026-06-01&to=2026-06-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['entities' => [['legalEntityId' => $entityId, 'income' => $income]]],
        ]);
        $data = $I->grabDataFromResponseByJsonPath('$.data')[0];
        foreach (['from', 'to', 'baseCurrency', 'entities', 'byRegime', 'totals', 'warnings'] as $key) {
            Assert::assertArrayHasKey($key, $data);
        }
        Assert::assertSame('RUB', $data['baseCurrency']);
        Assert::assertNotEmpty($data['byRegime']);
        Assert::assertSame([], $data['warnings']);
    }

    public function transactionsAreFilteredByLegalEntity(ApiTester $I): void
    {
        $entityA = $this->createEntity($I);
        $entityB = $this->createEntity($I);
        $walletId = $this->createWallet($I, ['legalEntityId' => $entityA]);

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 50000,
            'date' => '2026-06-20',
            'description' => 'N4 scoped ' . $this->suffix(),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $txId = $this->grabId($I);
        $this->createdTransactions[] = $txId;

        $I->sendGET('/transactions?legalEntityId=' . $entityA . '&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $txId]]]]);

        // Чужое юрлицо (пустое) не показывает мою операцию.
        $I->sendGET('/transactions?legalEntityId=' . $entityB . '&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseJsonMatchesJsonPath('$.data.items[?(@.id==' . $txId . ')]');
        $I->seeResponseContainsJson(['data' => ['total' => 0]]);

        // Без фильтра admin видит всё.
        $I->sendGET('/transactions?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $txId]]]]);
    }

    public function walletBindsAndUnbindsLegalEntity(ApiTester $I): void
    {
        $entityId = $this->createEntity($I);

        $I->sendPOST('/wallets', [
            'name' => 'LE-W-' . $this->suffix(),
            'currency' => 'RUB',
            'legalEntityId' => $entityId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['legalEntityId' => $entityId]]);
        $walletId = $this->grabId($I);
        $this->createdWallets[] = $walletId;

        $I->sendPATCH('/wallets/' . $walletId, ['legalEntityId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['legalEntityId' => null]]);

        $I->sendPOST('/wallets', [
            'name' => 'LE-W-' . $this->suffix(),
            'currency' => 'RUB',
            'legalEntityId' => 999999,
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function accessLifecycleGrantListRevoke(ApiTester $I): void
    {
        $entityId = $this->createEntity($I);
        $userId = $this->createUser($I, 'le-acc-' . $this->suffix() . '@example.com', 'accountant');
        $userIdInt = (int) $userId;
        $this->createdGrants[] = ['entityId' => $entityId, 'userId' => $userIdInt];

        $I->sendPOST('/legal-entities/' . $entityId . '/access', ['userId' => $userIdInt]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => ['legalEntityId' => $entityId, 'userId' => $userId],
        ]);

        $I->sendGET('/legal-entities/' . $entityId . '/access');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['userId' => $userId]]]);

        $I->sendPOST('/legal-entities/' . $entityId . '/access', ['userId' => $userIdInt]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/legal-entities/' . $entityId . '/access', ['userId' => 999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/legal-entities/999999/access', ['userId' => $userIdInt]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/legal-entities/' . $entityId . '/access', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/legal-entities/' . $entityId . '/access/' . $userIdInt);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/legal-entities/' . $entityId . '/access');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame([], json_decode($I->grabResponse(), true)['data'] ?? null);

        $I->sendDELETE('/legal-entities/' . $entityId . '/access/' . $userIdInt);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/legal-entities/' . $entityId . '/access/abc');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function restrictedManagerSeesOnlyGrantedEntities(ApiTester $I): void
    {
        $entityA = $this->createEntity($I);
        $entityB = $this->createEntity($I);

        // id юрлица «Основное» (сид миграции) — restricted-пользователь его не видит.
        $I->sendGET('/legal-entities?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $mainId = null;
        foreach (json_decode($I->grabResponse(), true)['data']['items'] as $item) {
            if (($item['name'] ?? null) === 'Основное') {
                $mainId = (int) $item['id'];
            }
        }
        Assert::assertNotNull($mainId, 'Юрлицо «Основное» должно существовать после миграций.');

        $managerEmail = 'le-mgr-' . $this->suffix() . '@example.com';
        $userId = $this->createUser($I, $managerEmail, 'manager');
        $userIdInt = (int) $userId;
        $this->createdGrants[] = ['entityId' => $entityA, 'userId' => $userIdInt];

        $I->sendPOST('/legal-entities/' . $entityA . '/access', ['userId' => $userIdInt]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $this->loginAs($I, $managerEmail, 'pass123');

        // Список: только выданное юрлицо, чужое и «Основное» скрыты.
        $I->sendGET('/legal-entities?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $entityA]]]]);
        $I->dontSeeResponseJsonMatchesJsonPath('$.data.items[?(@.id==' . $entityB . ')]');
        $I->dontSeeResponseJsonMatchesJsonPath('$.data.items[?(@.id==' . $mainId . ')]');

        // Batch-имена не раскрывают юрлица вне области доступа.
        $I->sendGET('/legal-entities/names', ['ids' => $entityA . ',' . $entityB . ',' . $mainId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data[?(@.id==' . $entityA . ')]');
        $I->dontSeeResponseJsonMatchesJsonPath('$.data[?(@.id==' . $entityB . ')]');
        $I->dontSeeResponseJsonMatchesJsonPath('$.data[?(@.id==' . $mainId . ')]');

        $I->sendGET('/legal-entities?legalEntityId=' . $entityB);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/legal-entities?legalEntityId=' . $entityA);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/legal-entities/' . $entityA);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/legal-entities/' . $entityB);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Мутации и консолидированная отчётность менеджеру закрыты (RBAC).
        $I->sendPOST('/legal-entities', ['name' => 'LE-forbidden-' . $this->suffix()]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendPATCH('/legal-entities/' . $entityA, ['taxRate' => 5]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendGET('/legal-entities/' . $entityA . '/consolidated-report?from=2026-06-01&to=2026-06-30');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Возврат под admin: `_after` удалит пользователя/доступ/юрлица.
        $this->loginAdmin($I);
    }

    public function imagesAreStoredValidatedAndCleared(ApiTester $I): void
    {
        $signature = 'data:image/png;base64,iVBORw0KGgo=';
        $stamp = 'data:image/jpeg;base64,/9j/4AAQSkZJRg==';
        $id = $this->createEntity($I, [
            'signature' => $signature,
            'stamp' => $stamp,
        ]);

        $I->sendGET('/legal-entities/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'signature' => $signature,
            'stamp' => $stamp,
        ]]);

        $updatedSignature = 'data:image/png;base64,AAAA';
        $updatedStamp = 'data:image/png;base64,BBBB';
        $I->sendPATCH('/legal-entities/' . $id, [
            'signature' => $updatedSignature,
            'stamp' => $updatedStamp,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'signature' => $updatedSignature,
            'stamp' => $updatedStamp,
        ]]);

        $I->sendPATCH('/legal-entities/' . $id, ['signature' => 'https://evil.test/signature.png']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPATCH('/legal-entities/' . $id, ['stamp' => 'data:image/svg+xml;base64,PHN2Zz4=']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/legal-entities/' . $id, ['signature' => null, 'stamp' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'signature' => null,
            'stamp' => null,
        ]]);
    }

    private function suffix(): string
    {
        return bin2hex(random_bytes(4));
    }

    private function grabId(ApiTester $I): int
    {
        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function loginAdmin(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);
    }

    /**
     * @return string userId в API — строка.
     */
    private function createUser(ApiTester $I, string $email, string $role): string
    {
        $I->sendPOST('/users', [
            'email' => $email,
            'password' => 'pass123',
            'role' => $role,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $userId = (string) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];
        // Обязательно в трекинг: пользователь с ролью иначе навсегда остаётся
        // в БД и расширяет role-шаги маршрутов согласования (PaymentRequestCest).
        $this->createdUsers[] = $userId;

        return $userId;
    }

    private function createEntity(ApiTester $I, array $overrides = []): int
    {
        $I->sendPOST('/legal-entities', array_merge([
            'name' => 'LE-' . $this->suffix(),
        ], $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = $this->grabId($I);
        $this->createdEntities[] = $id;

        return $id;
    }

    private function createWallet(ApiTester $I, array $overrides = []): int
    {
        $I->sendPOST('/wallets', array_merge([
            'name' => 'LE-W-' . $this->suffix(),
            'currency' => 'RUB',
        ], $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = $this->grabId($I);
        $this->createdWallets[] = $id;

        return $id;
    }
}
