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

/**
 * Approval: правила согласования и заявки на согласование.
 *
 * `entityType` ограничен API значениями `transaction|invoice`, поэтому правила
 * больше нельзя сделать уникальными на прогон, а `findActiveRulesFor` отдаёт ВСЕ
 * активные правила с порогом ≤ суммы. Значит любое правило, оставшееся от
 * упавшего прогона, создало бы лишние заявки и обрушило проверки «ниже порога» —
 * поэтому `createRule()` и интеграционные тесты начинают с `clearRules()`.
 */
final readonly class ApprovalCest
{
    private function entityType(): string
    {
        return random_int(0, 1) === 1 ? 'transaction' : 'invoice';
    }

    /**
     * Удаляет все правила для типа сущности — свои и оставшиеся от прошлых прогонов.
     */
    private function clearRules(ApiTester $I, string $entityType): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/approval-rules');
        $I->seeResponseCodeIs(HttpCode::OK);

        $ids = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        $types = $I->grabDataFromResponseByJsonPath('$.data.items[*].entityType');
        foreach (array_combine($ids, $types) as $id => $type) {
            if ((string) $type !== $entityType) {
                continue;
            }
            $I->sendDELETE('/approval-rules/' . (int) $id);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    private function createRule(ApiTester $I, string $entityType, int $threshold = 100000, string $role = 'admin'): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $this->clearRules($I, $entityType);
        $I->sendPOST('/approval-rules', [
            'entityType' => $entityType,
            'thresholdAmount' => $threshold,
            'role' => $role,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    public function createRuleSuccess(ApiTester $I): void
    {
        $entityType = $this->entityType();
        $this->createRule($I, $entityType, 500000);

        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'entityType' => $entityType,
                'thresholdAmount' => 500000,
                'role' => 'admin',
                'isActive' => true,
            ],
        ]);
    }

    public function createRuleWithoutThresholdFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approval-rules', [
            'entityType' => $this->entityType(),
            'role' => 'manager',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createRuleWithZeroThresholdFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approval-rules', [
            'entityType' => $this->entityType(),
            'thresholdAmount' => 0,
            'role' => 'manager',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createRuleWithoutRoleFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approval-rules', [
            'entityType' => $this->entityType(),
            'thresholdAmount' => 100000,
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function rulesListContainsCreatedRule(ApiTester $I): void
    {
        $entityType = $this->entityType();
        $this->createRule($I, $entityType, 700000);

        $I->sendGET('/approval-rules');
        $I->seeResponseCodeIs(HttpCode::OK);

        $entities = $I->grabDataFromResponseByJsonPath('$.data.items[*].entityType');
        $I->assertContains($entityType, $entities);
    }

    public function deleteRuleSuccess(ApiTester $I): void
    {
        $entityType = $this->entityType();
        $id = $this->createRule($I, $entityType);

        $I->sendDELETE("/approval-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => true]]);

        $I->sendGET('/approval-rules');
        $entities = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        $I->assertNotContains($id, array_map('intval', $entities));
    }

    public function deleteUnknownRuleReturnsNotFound(ApiTester $I): void
    {
        $I->sendDELETE('/approval-rules/99999999');

        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function createRequestWithoutRuleReturnsNoApproval(ApiTester $I): void
    {
        // Под entityType без правил согласование не требуется: data === null.
        // Тип фиксирован (не entityType()) — правила чистятся явно, иначе тест
        // зависел бы от порядка прогона и наследия общей БД.
        $entityType = 'invoice';
        $this->clearRules($I, $entityType);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approvals', [
            'entityType' => $entityType,
            'entityId' => 1,
            'amount' => 1000000,
        ]);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertNull($this->dataField($I));
    }

    public function createRequestAboveThresholdSuccess(ApiTester $I): void
    {
        $entityType = $this->entityType();
        $this->createRule($I, $entityType, 100000);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approvals', [
            'entityType' => $entityType,
            'entityId' => 42,
            'amount' => 250000,
            'requestedBy' => 1,
        ]);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'entityType' => $entityType,
                'entityId' => 42,
                'requestedBy' => 1,
                'status' => 'pending',
                'approverId' => null,
            ],
        ]);
    }

    public function createRequestBelowThresholdReturnsNoApproval(ApiTester $I): void
    {
        $entityType = $this->entityType();
        $this->createRule($I, $entityType, 1000000);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approvals', [
            'entityType' => $entityType,
            'entityId' => 7,
            'amount' => 1000,
        ]);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertNull($this->dataField($I));
    }

    public function createRequestWithoutEntityIdFails(ApiTester $I): void
    {
        $entityType = $this->entityType();
        $this->createRule($I, $entityType);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approvals', [
            'entityType' => $entityType,
            'amount' => 500000,
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createRequestWithNegativeAmountFails(ApiTester $I): void
    {
        $entityType = $this->entityType();
        $this->createRule($I, $entityType);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approvals', [
            'entityType' => $entityType,
            'entityId' => 1,
            'amount' => -5,
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function approveRequestSuccess(ApiTester $I): void
    {
        [$id] = $this->pendingRequest($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/approvals/{$id}/approve", ['approverId' => 1, 'comment' => 'Согласовано']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'id' => $id,
                'status' => 'approved',
                'approverId' => 1,
                'comment' => 'Согласовано',
            ],
        ]);
    }

    public function rejectRequestSuccess(ApiTester $I): void
    {
        [$id] = $this->pendingRequest($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/approvals/{$id}/reject", ['approverId' => 1, 'comment' => 'Отклонено']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'id' => $id,
                'status' => 'rejected',
                'comment' => 'Отклонено',
            ],
        ]);
    }

    public function decideUnknownRequestReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approvals/99999999/approve', ['approverId' => 1]);

        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function pendingListExcludesDecidedRequest(ApiTester $I): void
    {
        [$id] = $this->pendingRequest($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/approvals/{$id}/approve", ['approverId' => 1]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/approvals');
        $I->seeResponseCodeIs(HttpCode::OK);

        $ids = array_map('intval', $I->grabDataFromResponseByJsonPath('$.data.items[*].id'));
        $I->assertNotContains($id, $ids);
    }

    /**
     * Интеграция из TZ.md (L2): операция выше порога правила порождает заявку
     * на согласование автоматически, без отдельного вызова API.
     */
    public function transactionAboveThresholdCreatesRequest(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $this->clearRules($I, 'transaction');
        $I->sendPOST('/approval-rules', [
            'entityType' => 'transaction',
            'thresholdAmount' => 1000000,
            'role' => 'manager',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $ruleId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $walletId = $this->createWallet($I);
        $transactionId = $this->createTransaction($I, $walletId, 1500000);

        $I->sendGET('/approvals');
        $I->seeResponseCodeIs(HttpCode::OK);

        $entityIds = array_map('intval', $I->grabDataFromResponseByJsonPath('$.data.items[*].entityId'));
        $I->assertContains($transactionId, $entityIds);

        $types = $I->grabDataFromResponseByJsonPath('$.data.items[*].entityType');
        $I->assertContains('transaction', $types);

        $this->cleanup($I, $walletId, $ruleId);
    }

    public function transactionBelowThresholdCreatesNoRequest(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $this->clearRules($I, 'transaction');
        $I->sendPOST('/approval-rules', [
            'entityType' => 'transaction',
            'thresholdAmount' => 1000000,
            'role' => 'manager',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $ruleId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $walletId = $this->createWallet($I);
        $transactionId = $this->createTransaction($I, $walletId, 1000);

        $I->sendGET('/approvals');
        $I->seeResponseCodeIs(HttpCode::OK);

        $entityIds = array_map('intval', $I->grabDataFromResponseByJsonPath('$.data.items[*].entityId'));
        $I->assertNotContains($transactionId, $entityIds);

        $this->cleanup($I, $walletId, $ruleId);
    }

    public function invoiceAboveThresholdCreatesRequest(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $this->clearRules($I, 'invoice');
        $I->sendPOST('/approval-rules', [
            'entityType' => 'invoice',
            'thresholdAmount' => 1000000,
            'role' => 'manager',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $ruleId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $counterpartyId = $this->createCounterparty($I);
        $I->sendPOST('/invoices', [
            'number' => 'АПП-' . bin2hex(random_bytes(4)),
            'counterpartyId' => $counterpartyId,
            'kind' => 'payable',
            'issuedAt' => '2026-09-01',
            'amount' => 2000000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/approvals');
        $I->seeResponseCodeIs(HttpCode::OK);

        $entityIds = array_map('intval', $I->grabDataFromResponseByJsonPath('$.data.items[*].entityId'));
        $I->assertContains($invoiceId, $entityIds);

        $types = $I->grabDataFromResponseByJsonPath('$.data.items[*].entityType');
        $I->assertContains('invoice', $types);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/approval-rules/{$ruleId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function dataField(ApiTester $I): ?array
    {
        $decoded = json_decode($I->grabResponse(), true, 512, JSON_THROW_ON_ERROR);
        $I->assertIsArray($decoded);

        $data = $decoded['data'] ?? null;

        return is_array($data) ? $data : null;
    }

    public function createRuleWithUnknownEntityTypeFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approval-rules', [
            'entityType' => 'payment',
            'thresholdAmount' => 100000,
            'role' => 'manager',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createRequestWithUnknownEntityTypeFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approvals', [
            'entityType' => 'payment',
            'entityId' => 1,
            'amount' => 900000,
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function decideRequestTwiceReturnsConflict(ApiTester $I): void
    {
        [$id] = $this->pendingRequest($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/approvals/{$id}/approve", ['comment' => 'Согласовано']);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Повторное решение по уже решённой заявке перезаписало бы согласовавшего
        // и дату — теперь это конфликт.
        $I->sendPOST("/approvals/{$id}/reject", ['comment' => 'Нет']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function approverIdTakenFromAuthenticatedUser(ApiTester $I): void
    {
        [$id] = $this->pendingRequest($I);

        // `approverId` в теле игнорируется: согласовавший — текущий пользователь
        // токена, иначе можно было бы подставить чужой id.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/approvals/{$id}/approve", [
            'approverId' => 999999,
            'comment' => 'Согласовано',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'id' => $id,
                'status' => 'approved',
                'comment' => 'Согласовано',
            ],
        ]);
        $approverId = (int) $I->grabDataFromResponseByJsonPath('$.data.approverId')[0];
        $I->assertNotSame(999999, $approverId);
    }

    private function uniqueEmail(): string
    {
        return 'u' . bin2hex(random_bytes(6)) . '@example.com';
    }

    /**
     * Создаёт пользователя через API и возвращает его ID.
     *
     * @param array<string, mixed> $overrides
     */
    private function createUser(ApiTester $I, string $email, array $overrides = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/users', array_merge([
            'email' => $email,
            'password' => 'pass123',
            'lastName' => 'Тестов',
            'firstName' => 'Тест',
            'role' => 'manager',
        ], $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];
    }

    /**
     * Логинится под пользователем и возвращает токен.
     */
    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    /**
     * Роль согласования в правилах должна соблюдаться при решении: заявка,
     * созданная по правилу с ролью `accountant`, не может быть согласована
     * пользователем без этой роли (403); пользователь с ролью — может (200).
     */
    public function approveRespectsRuleRole(ApiTester $I): void
    {
        $entityType = 'invoice';
        $this->clearRules($I, $entityType);

        // Правило с ролью accountant
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approval-rules', [
            'entityType' => $entityType,
            'thresholdAmount' => 100000,
            'role' => 'accountant',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $ruleId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        // Заявка (admin создаёт, у него нет роли accountant)
        $I->sendPOST('/approvals', [
            'entityType' => $entityType,
            'entityId' => 1,
            'amount' => 900000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $requestId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        // Admin (роль admin, без accountant) пытается согласовать → 403
        $I->sendPOST("/approvals/{$requestId}/approve", []);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Создаём пользователя с ролью accountant и логинимся
        $email = $this->uniqueEmail();
        $this->createUser($I, $email, ['role' => 'accountant']);
        $token = $this->loginAs($I, $email, 'pass123');
        $I->amBearerAuthenticated($token);

        // Accountant согласовывает → 200
        $I->sendPOST("/approvals/{$requestId}/approve", []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved']]);

        // Возвращаем admin-токен: удаление правила и пользователя — только admin
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);

        $I->sendDELETE("/approval-rules/{$ruleId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/users');
        $I->seeResponseCodeIs(HttpCode::OK);
        $emails = $I->grabDataFromResponseByJsonPath('$.data[*].email');
        $ids = $I->grabDataFromResponseByJsonPath('$.data[*].userId');
        foreach (array_combine($ids, $emails) as $userId => $userEmail) {
            if ($userEmail === $email) {
                $I->sendDELETE('/users/' . (int) $userId);
                $I->seeResponseCodeIs(HttpCode::OK);
            }
        }
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'Согласование ' . bin2hex(random_bytes(4)),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createTransaction(ApiTester $I, int $walletId, int $amount): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => $amount,
            'date' => '2026-09-01',
            'description' => 'Платёж на согласование ' . bin2hex(random_bytes(4)),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createCounterparty(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'Согласование ' . bin2hex(random_bytes(4))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function cleanup(ApiTester $I, int $walletId, int $ruleId): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET("/transactions?walletId={$walletId}");
        foreach ($I->grabDataFromResponseByJsonPath('$.data.items[*].id') as $transactionId) {
            $I->sendDELETE('/transactions/' . (int) $transactionId);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/approval-rules/{$ruleId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /**
     * Создаёт правило и заявку, которую действительно надо согласовать.
     *
     * @return array{int, string}
     */
    private function pendingRequest(ApiTester $I, int $amount = 900000): array
    {
        $entityType = $this->entityType();
        $this->createRule($I, $entityType, 100000);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approvals', [
            'entityType' => $entityType,
            'entityId' => 1,
            'amount' => $amount,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        return [$id, $entityType];
    }
}