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
use function json_decode;
use const JSON_THROW_ON_ERROR;
use function random_bytes;
use function substr;

/**
 * Тесты идемпотентности POST-запросов (заголовок `Idempotency-Key`).
 *
 * Проверяется: повтор с тем же ключом и телом отдаёт сохранённый ответ и не
 * создаёт вторую запись; другое тело с тем же ключом — 409; ошибка >= 400
 * освобождает ключ; валидация ключа; асинхронная синхронизация выписки.
 *
 * @group bank
 */
final readonly class IdempotencyCest
{
    private const DATE = '2026-09-01';

    public function keyIsBoundToUser(ApiTester $I): void
    {
        // Два разных менеджера используют одну и ту же строку Idempotency-Key:
        // ключ уникален в паре с пользователем, конфликта быть не должно.
        $emailA = 'idem-a-' . bin2hex(random_bytes(6)) . '@test.local';
        $emailB = 'idem-b-' . bin2hex(random_bytes(6)) . '@test.local';
        $userIdA = $this->createUser($I, $emailA);
        $userIdB = $this->createUser($I, $emailB);

        $tokenA = $this->loginAs($I, $emailA, 'pass123');
        $tokenB = $this->loginAs($I, $emailB, 'pass123');

        $key = $this->uniqueKey();
        $walletId = $this->createWallet($I);

        // Пользователь A создаёт операцию с ключом.
        $I->amBearerAuthenticated($tokenA);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', $key);
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 10000,
            'date' => self::DATE,
            'description' => 'Идемпотентность A',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'false');
        $idA = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        // Пользователь B с тем же ключом и тем же телом — своя операция, без replay.
        $I->amBearerAuthenticated($tokenB);
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 10000,
            'date' => self::DATE,
            'description' => 'Идемпотентность A',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'false');
        $idB = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->assertNotSame($idA, $idB);

        // Повтор пользователя A — его собственный сохранённый ответ, не ответ B.
        $I->amBearerAuthenticated($tokenA);
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 10000,
            'date' => self::DATE,
            'description' => 'Идемпотентность A',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'true');
        $I->assertSame($idA, (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0]);

        $I->deleteHeader('Idempotency-Key');
        // Возврат admin-токена Auth-хелпера для подчистки.
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $this->deleteWallet($I, $walletId);
        $this->deleteUser($I, $userIdA);
        $this->deleteUser($I, $userIdB);
    }

    public function replayReturnsSavedResponse(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $key = $this->uniqueKey();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', $key);
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 123400,
            'date' => self::DATE,
            'description' => 'Идемпотентность',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'false');
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        // Повтор: тот же ключ, то же тело.
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 123400,
            'date' => self::DATE,
            'description' => 'Идемпотентность',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'true');
        $I->assertSame($id, (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0]);

        // Вторая операция не создана.
        $I->deleteHeader('Idempotency-Key');
        $I->sendGET("/transactions?walletId={$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame(1, (int) $I->grabDataFromResponseByJsonPath('$.data.total')[0]);

        $this->deleteWallet($I, $walletId);
    }

    public function resourceCreationRouteIsCovered(ApiTester $I): void
    {
        $key = $this->uniqueKey();
        $name = 'Идемпотентная категория ' . bin2hex(random_bytes(4));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', $key);
        $I->sendPOST('/categories', ['name' => $name, 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'false');
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/categories', ['name' => $name, 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'true');
        $I->assertSame($id, (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0]);

        $I->deleteHeader('Idempotency-Key');
        $I->sendDELETE("/categories/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function sameKeyWithDifferentBodyConflicts(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $key = $this->uniqueKey();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', $key);
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 1000,
            'date' => self::DATE,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 2000,
            'date' => self::DATE,
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson([
            'status' => 'failed',
            'error_message' => 'Idempotency key has already been used with a different request body.',
        ]);

        $this->deleteWallet($I, $walletId);
    }

    public function errorResponseReleasesKey(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $key = $this->uniqueKey();

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', $key);

        // Невалидное тело: ответ >= 400 не запоминается, ключ освобождается.
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 0,
            'date' => '01-09-2026',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Тот же ключ теперь принимается.
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 5000,
            'date' => self::DATE,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'false');

        $this->deleteWallet($I, $walletId);
    }

    public function shortKeyIsRejected(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', 'short');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => 1,
            'amount' => 100,
            'date' => self::DATE,
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function keyWithInvalidCharactersIsRejected(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', 'ключ с пробелом');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => 1,
            'amount' => 100,
            'date' => self::DATE,
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function requestWithoutKeyCreatesTwoOperations(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Idempotency-Key');
        $payload = [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 700,
            'date' => self::DATE,
        ];

        $I->sendPOST('/transactions', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $first = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $second = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->assertNotSame($first, $second);
        $I->dontSeeHttpHeader('Idempotency-Replayed');

        $this->deleteWallet($I, $walletId);
    }

    public function transferIsNotDuplicated(ApiTester $I): void
    {
        $fromWalletId = $this->createWallet($I);
        $toWalletId = $this->createWallet($I);
        $key = $this->uniqueKey();

        $payload = [
            'fromWalletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
            'amount' => 15000,
            'date' => self::DATE,
        ];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', $key);
        $I->sendPOST('/transactions/transfer', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'false');
        $first = (int) $I->grabDataFromResponseByJsonPath('$.data[0].transferGroupId')[0];

        $I->sendPOST('/transactions/transfer', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'true');
        $I->assertSame($first, (int) $I->grabDataFromResponseByJsonPath('$.data[0].transferGroupId')[0]);

        // Баланс источника уменьшен один раз.
        $I->deleteHeader('Idempotency-Key');
        $I->sendGET("/wallets/{$fromWalletId}/balance");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame(-15000, (int) $I->grabDataFromResponseByJsonPath('$.data.balance')[0]);

        $this->deleteWallet($I, $fromWalletId);
        $this->deleteWallet($I, $toWalletId);
    }

    public function invoiceIsNotDuplicated(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);
        $key = $this->uniqueKey();

        $payload = [
            'number' => $this->uniqueNumber('J3-IDEM'),
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => self::DATE,
            'dueAt' => '2026-09-30',
            'amount' => 45000,
            'currency' => 'RUB',
        ];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', $key);
        $I->sendPOST('/invoices', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'false');
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/invoices', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'true');
        $I->assertSame($invoiceId, (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0]);

        // Список счетов контрагента непостраничный: в нём ровно один счёт.
        $I->deleteHeader('Idempotency-Key');
        $I->sendGET("/counterparties/{$counterpartyId}/invoices");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $invoiceId]]]);
        $invoices = json_decode((string) $I->grabResponse(), true, 512, JSON_THROW_ON_ERROR);
        $I->assertCount(1, $invoices['data']);

        $I->sendDELETE("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/counterparties/{$counterpartyId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function asyncStatementSyncEnqueuesSingleJob(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $connectionId = $this->createBankConnection($I, $walletId);
        $key = $this->uniqueKey();

        $payload = [
            'connectionId' => $connectionId,
            'from' => '2026-09-10',
            'to' => '2026-09-10',
            'async' => true,
        ];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', $key);
        $I->sendPOST('/bank/statements/sync', $payload);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $I->seeHttpHeader('Idempotency-Replayed', 'false');
        $jobId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/bank/statements/sync', $payload);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $I->seeHttpHeader('Idempotency-Replayed', 'true');
        $I->assertSame($jobId, (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0]);

        $I->deleteHeader('Idempotency-Key');
        $I->sendGET("/jobs/{$jobId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['id' => $jobId, 'type' => 'bank:statement:sync']);

        $I->sendDELETE("/bank/connections/{$connectionId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->deleteWallet($I, $walletId);
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Idempotency wallet', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * Кошелёк с операциями удалить нельзя (409), поэтому сначала удаляем операции.
     */
    private function deleteWallet(ApiTester $I, int $walletId): void
    {
        $I->sendGET("/transactions?walletId={$walletId}&perPage=200");
        $I->seeResponseCodeIs(HttpCode::OK);
        foreach ((array) $I->grabDataFromResponseByJsonPath('$.data.items[*].id') as $id) {
            $I->sendDELETE('/transactions/' . (int) $id);
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function createCounterparty(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'ООО Идемпотентность ' . $this->uniqueKey()]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createBankConnection(ApiTester $I, int $walletId): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/connections', [
            'providerCode' => 'sber',
            'walletId' => $walletId,
            'externalAccountNumber' => substr(bin2hex(random_bytes(10)), 0, 20),
            'displayName' => 'Счёт для проверки идемпотентности',
            'isActive' => true,
            'credentials' => [
                'client_id' => 'stub-client-id',
                'client_secret' => 'stub-client-secret',
                'refresh_token' => 'stub-refresh-token',
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function uniqueKey(): string
    {
        return 'idem-' . bin2hex(random_bytes(8));
    }

    private function createUser(ApiTester $I, string $email): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/users', [
            'email' => $email,
            'password' => 'pass123',
            'role' => 'manager',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    private function deleteUser(ApiTester $I, int $userId): void
    {
        $I->sendDELETE('/users/' . $userId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function uniqueNumber(string $prefix): string
    {
        return $prefix . '-' . substr(bin2hex(random_bytes(5)), 0, 10);
    }
}
