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

use function array_map;
use function bin2hex;
use function escapeshellarg;
use function exec;
use function implode;
use function random_bytes;

/**
 * Уведомления и правила.
 *
 * Правила адресуются конкретному пользователю (admin), а не broadcast'у: у
 * broadcast-записей `read_at` общий, и соседние тесты влияли бы друг на друга.
 * Ответы «в моём inbox» фильтруются по `userId` + `payload.budgetId`, поэтому
 * результат не зависит от данных, оставшихся в общей dev-БД.
 *
 * Уборка выполняется в `_after` (LIFO), чтобы упавший тест не оставлял правил
 * и бюджетов: иначе следующий прогон получает дубли уведомлений (ключ
 * подавления включает id правила).
 */
final class NotificationCest
{
    /** @var list<callable(ApiTester): void> */
    private array $cleanup = [];

    public function _after(ApiTester $I): void
    {
        foreach (array_reverse($this->cleanup) as $callback) {
            $callback($I);
        }

        $this->cleanup = [];
    }

    private function defer(callable $callback): void
    {
        $this->cleanup[] = $callback;
    }

    /**
     * @param array<string, scalar> $conditions
     */
    private function createBudgetRule(ApiTester $I, array $conditions = []): int
    {
        $userId = $this->meUserId($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Порог ' . bin2hex(random_bytes(4)),
            'event' => 'budget.threshold',
            'channel' => 'in_app',
            'conditions' => $conditions,
            'recipients' => [$userId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->defer(
            static function (ApiTester $I) use ($id): void {
                $I->haveHttpHeader('Content-Type', 'application/json');
                $I->sendDELETE("/notification-rules/{$id}");
            },
        );

        return $id;
    }

    private function meUserId(ApiTester $I): string
    {
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];
    }

    /**
     * Бюджет с расходом сверх порога (расход 60 ₽ при лимите 100 ₽ и пороге 50%).
     *
     * @return array{int, int, int}
     */
    private function createExceededBudget(ApiTester $I): array
    {
        $suffix = bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/categories', ['name' => 'Расходы ' . $suffix, 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $categoryId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->deferDelete($I, '/categories/' . $categoryId);

        $I->sendPOST('/wallets', ['name' => 'Кошелёк ' . $suffix, 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/budgets', [
            'limit' => 10000,
            'periodStart' => '2026-01-01',
            'periodEnd' => '2026-12-31',
            'thresholdPercent' => 50,
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'amount' => 6000,
            'date' => '2026-06-01',
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'description' => 'Расход ' . $suffix,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $transactionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->defer(
            static function (ApiTester $I) use ($budgetId, $walletId, $transactionId): void {
                $I->haveHttpHeader('Content-Type', 'application/json');
                $I->sendDELETE('/transactions/' . $transactionId);
                $I->sendDELETE("/budgets/{$budgetId}");
                $I->sendDELETE("/wallets/{$walletId}");
            },
        );

        return [$budgetId, $categoryId, $walletId];
    }

    private function deferDelete(ApiTester $I, string $path): void
    {
        $this->defer(
            static function (ApiTester $I) use ($path): void {
                $I->haveHttpHeader('Content-Type', 'application/json');
                $I->sendDELETE($path);
            },
        );
    }

    /**
     * Позиции адресных уведомлений текущего пользователя по событию порога
     * бюджета в ответе `GET /notifications?event=budget.threshold`.
     *
     * Поля читаются по позиции (`fieldAt`), а не разбором вложенного массива:
     * `grabDataFromResponseByJsonPath` отдаёт объекты, и обращение по ключу
     * молча даёт null.
     *
     * @return list<int>
     */
    private function notificationPositions(ApiTester $I, int $budgetId): array
    {
        $userId = (int) $this->meUserId($I);

        $I->sendGET('/notifications?event=budget.threshold&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        $owners = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].userId');
        $budgets = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].payload.budgetId');

        $positions = [];
        foreach ($owners as $index => $owner) {
            if ((int) $owner === $userId && (int) ($budgets[$index] ?? 0) === $budgetId) {
                $positions[] = (int) $index;
            }
        }

        return $positions;
    }

    /**
     * Скалярное поле ответа (`grabDataFromResponseByJsonPath` отдаёт даже
     * скаляр в одноэлементном массиве).
     */
    private function responseField(ApiTester $I, string $jsonPath): mixed
    {
        $value = $I->grabDataFromResponseByJsonPath($jsonPath);

        return is_array($value) && count($value) === 1 ? reset($value) : $value;
    }

    /**
     * JsonPath отдаёт даже скаляр в одноэлементном массиве — разворачиваем.
     */
    private function fieldAt(ApiTester $I, int $position, string $field): mixed
    {
        $value = $I->grabDataFromResponseByJsonPath('$.data.items[' . $position . '].' . $field);

        return is_array($value) && count($value) === 1 ? reset($value) : $value;
    }

    public function createRule(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Правило ' . bin2hex(random_bytes(4)),
            'event' => 'balance.low',
            'channel' => 'in_app',
            'conditions' => ['balanceBelow' => 5000, 'currency' => 'RUB'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'event' => 'balance.low',
                'channel' => 'in_app',
                'subject' => null,
                'isActive' => true,
                'recipients' => [],
            ],
        ]);
        $I->grabDataFromResponseByJsonPath('$.data.conditions.balanceBelow');

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->deferDelete($I, "/notification-rules/{$id}");
    }

    public function createRuleWithSubjectTemplate(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'С шаблоном ' . bin2hex(random_bytes(4)),
            'event' => 'invoice.overdue',
            'channel' => 'email',
            'recipients' => ['ops@finik.local'],
            'subject' => 'Счёт {invoiceNumber} просрочен',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'subject' => 'Счёт {invoiceNumber} просрочен',
                'recipients' => ['ops@finik.local'],
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->deferDelete($I, "/notification-rules/{$id}");
    }

    public function externalChannelRequiresRecipients(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Email без адресата ' . bin2hex(random_bytes(4)),
            'event' => 'budget.threshold',
            'channel' => 'email',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function webhookRuleWithPrivateIpFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Webhook loopback ' . bin2hex(random_bytes(4)),
            'event' => 'budget.threshold',
            'channel' => 'webhook',
            'recipients' => ['http://127.0.0.1/hook'],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function webhookRuleWithMetadataIpFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Webhook metadata ' . bin2hex(random_bytes(4)),
            'event' => 'budget.threshold',
            'channel' => 'webhook',
            'recipients' => ['http://169.254.169.254/latest/meta-data'],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createRuleUnknownEventFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Неизвестное событие ' . bin2hex(random_bytes(4)),
            'event' => 'nope.happened',
            'channel' => 'in_app',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createRuleWithoutEventFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Без события',
            'channel' => 'in_app',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createRuleNestedConditionsFail(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Вложенные условия ' . bin2hex(random_bytes(4)),
            'event' => 'budget.threshold',
            'channel' => 'in_app',
            'conditions' => ['nested' => ['a' => 1]],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createRuleWithoutNameFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'event' => 'budget.threshold',
            'channel' => 'in_app',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function listAndUpdateRule(ApiTester $I): void
    {
        $id = $this->createBudgetRule($I, ['percentAtLeast' => 10]);

        $I->sendGET('/notification-rules?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/notification-rules/{$id}", [
            'name' => 'Переименовано',
            'isActive' => false,
            'subject' => 'Порог {percent}%',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'Переименовано',
                'isActive' => false,
                'subject' => 'Порог {percent}%',
            ],
        ]);
    }

    public function updateRuleClearsSubjectWithNull(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'С темой ' . bin2hex(random_bytes(4)),
            'event' => 'budget.threshold',
            'channel' => 'in_app',
            'subject' => 'Порог {percent}%',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->deferDelete($I, "/notification-rules/{$id}");

        $I->sendPATCH("/notification-rules/{$id}", ['subject' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['subject' => null]]);
    }

    public function updateUnknownRuleReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/notification-rules/99999999', ['name' => 'Нет такого']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deleteRule(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'На удаление ' . bin2hex(random_bytes(4)),
            'event' => 'balance.low',
            'channel' => 'in_app',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE("/notification-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => true]]);

        $I->sendGET("/notification-rules/{$id}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function rulesAreAdminOnly(ApiTester $I): void
    {
        $I->sendGET('/notification-rules');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $I->sendGET('/notification-rules');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendPOST('/notification-rules', [
            'name' => 'Менеджерское',
            'event' => 'budget.threshold',
            'channel' => 'in_app',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function rulesRequireAuthentication(ApiTester $I): void
    {
        $I->amBearerAuthenticated('not-a-token');
        $I->sendGET('/notification-rules');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function inboxAvailableToManager(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $I->sendGET('/notifications?perPage=5');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/notifications/unread-count');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->grabDataFromResponseByJsonPath('$.data.unread');
    }

    public function inboxRequiresAuthentication(ApiTester $I): void
    {
        $I->amBearerAuthenticated('not-a-token');
        $I->sendGET('/notifications');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function eventCreatesNotificationForUser(ApiTester $I): void
    {
        [$budgetId] = $this->createExceededBudget($I);
        $this->createBudgetRule($I, ['percentAtLeast' => 50]);

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['thresholdExceeded' => true]]);

        $positions = $this->notificationPositions($I, $budgetId);
        $I->assertCount(1, $positions, 'Событие порога создаёт ровно одно уведомление');
        $I->assertSame('sent', $this->fieldAt($I, $positions[0], 'status'));
        $I->assertFalse((bool) $this->fieldAt($I, $positions[0], 'read'));
        $I->assertStringContainsString('порог', (string) $this->fieldAt($I, $positions[0], 'subject'));
        $I->assertSame(60, $this->fieldAt($I, $positions[0], 'payload.percent'));
    }

    public function throttlingPreventsDuplicates(ApiTester $I): void
    {
        [$budgetId] = $this->createExceededBudget($I);
        $this->createBudgetRule($I);

        for ($i = 0; $i < 3; ++$i) {
            $I->sendGET("/budgets/{$budgetId}/usage");
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        $I->assertCount(1, $this->notificationPositions($I, $budgetId), 'Троттлинг гасит повторы');
    }

    public function thresholdConditionFiltersEvent(ApiTester $I): void
    {
        [$budgetId] = $this->createExceededBudget($I);
        // Порог 90% не достигнут (расход 60%) — уведомления быть не должно.
        $this->createBudgetRule($I, ['percentAtLeast' => 90]);

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->assertCount(0, $this->notificationPositions($I, $budgetId));
    }

    public function exactConditionMismatchFiltersEvent(ApiTester $I): void
    {
        [$budgetId] = $this->createExceededBudget($I);
        $this->createBudgetRule($I, ['budgetId' => $budgetId + 1000]);

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->assertCount(0, $this->notificationPositions($I, $budgetId));
    }

    public function inactiveRuleDoesNotFire(ApiTester $I): void
    {
        [$budgetId] = $this->createExceededBudget($I);
        $id = $this->createBudgetRule($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/notification-rules/{$id}", ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->assertCount(0, $this->notificationPositions($I, $budgetId));
    }

    public function readAndUnreadCount(ApiTester $I): void
    {
        [$budgetId] = $this->createExceededBudget($I);
        $this->createBudgetRule($I);

        $I->sendGET('/notifications/unread-count');
        $before = (int) $I->grabDataFromResponseByJsonPath('$.data.unread')[0];

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/notifications/unread-count');
        $I->seeResponseCodeIs(HttpCode::OK);
        $after = (int) $I->grabDataFromResponseByJsonPath('$.data.unread')[0];
        $I->assertGreaterThan($before, $after);

        $positions = $this->notificationPositions($I, $budgetId);
        $I->assertCount(1, $positions);
        $id = (int) $this->fieldAt($I, $positions[0], 'id');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/notifications/{$id}/read");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'read' => true]]);

        $I->sendGET('/notifications/unread-count');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame($after - 1, (int) $I->grabDataFromResponseByJsonPath('$.data.unread')[0]);
    }

    public function viewAndReadUnknownNotification(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/notifications/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/notifications/99999999/read');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/notifications/99999999/retry');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function retryOfSentNotificationFails(ApiTester $I): void
    {
        [$budgetId] = $this->createExceededBudget($I);
        $this->createBudgetRule($I);

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);

        $positions = $this->notificationPositions($I, $budgetId);
        $I->assertCount(1, $positions);
        $I->assertSame('sent', $this->fieldAt($I, $positions[0], 'status'));
        $id = (int) $this->fieldAt($I, $positions[0], 'id');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/notifications/{$id}/retry");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function readAllMarksNotifications(ApiTester $I): void
    {
        [$budgetId] = $this->createExceededBudget($I);
        $this->createBudgetRule($I);

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertCount(1, $this->notificationPositions($I, $budgetId));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notifications/read-all');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->grabDataFromResponseByJsonPath('$.data.marked');

        $I->sendGET('/notifications/unread-count');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame(0, (int) $I->grabDataFromResponseByJsonPath('$.data.unread')[0]);
    }

    /**
     * Broadcast-запись читается каждым пользователем независимо: прочтение
     * админом не выключает её из непрочитанных у manager (per-user состояние).
     */
    public function broadcastReadStateIsPerUser(ApiTester $I): void
    {
        [$budgetId] = $this->createExceededBudget($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Broadcast ' . bin2hex(random_bytes(4)),
            'event' => 'budget.threshold',
            'channel' => 'in_app',
            'conditions' => [],
            'recipients' => [],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $ruleId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->deferDelete($I, "/notification-rules/{$ruleId}");

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);

        // broadcast: запись с userId=null и matching payload.budgetId
        $I->sendGET('/notifications?event=budget.threshold&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $owners = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].userId');
        $budgets = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].payload.budgetId');
        $ids = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].id');

        $position = null;
        foreach ($owners as $index => $owner) {
            if ($owner === null && (int) ($budgets[$index] ?? 0) === $budgetId) {
                $position = $index;

                break;
            }
        }

        $I->assertNotNull($position, 'broadcast-уведомление должно появиться в inbox после срабатывания события');
        $notificationId = (int) $ids[$position];

        // admin отмечает прочтённым
        $I->sendPOST("/notifications/{$notificationId}/read");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/notifications/{$notificationId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertTrue((bool) $I->grabDataFromResponseByJsonPath('$.data.read')[0]);

        // для manager эта же broadcast-запись остаётся непрочитанной
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $I->sendGET("/notifications/{$notificationId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['read' => false, 'userId' => null]]);

        $I->sendGET('/notifications?event=budget.threshold&unread=1&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $unreadIds = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        $I->assertContains($notificationId, array_map('intval', $unreadIds), 'для manager broadcast должен быть в непрочитанных');

        // manager отмечает прочтённым — состояние у админа не изменится
        $I->sendPOST("/notifications/{$notificationId}/read");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->sendGET("/notifications/{$notificationId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertTrue((bool) $I->grabDataFromResponseByJsonPath('$.data.read')[0]);
    }

    public function filterByStatusAndUnread(ApiTester $I): void
    {
        $I->sendGET('/notifications?status=sent&unread=0&perPage=5');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/notifications?status=nope');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/notifications?event=budget.threshold&perPage=5');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function foreignNotificationIsHidden(ApiTester $I): void
    {
        [$budgetId] = $this->createExceededBudget($I);
        $userId = $this->meUserId($I);
        $this->createBudgetRule($I);

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);
        $positions = $this->notificationPositions($I, $budgetId);
        $I->assertCount(1, $positions);
        $notificationId = (int) $this->fieldAt($I, $positions[0], 'id');

        // Адресное уведомление не должно быть видно другому пользователю.
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendGET("/notifications/{$notificationId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->sendPOST("/notifications/{$notificationId}/read");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->sendGET("/notifications/{$notificationId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame($userId, (string) $I->grabDataFromResponseByJsonPath('$.data.userId')[0]);
    }

    /**
     * Фильтры status/channel/event принимают перечисление через запятую
     * (так задокументировано в OpenAPI), а неизвестное значение даёт 422.
     */
    public function filterAcceptsCommaSeparatedValues(ApiTester $I): void
    {
        $I->sendGET('/notifications?status=pending,sent&channel=in_app&perPage=5');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/notifications?status=sent,failed&unread=0&perPage=5');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/notifications?status=sent,nope');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/notification-rules?event=budget.threshold,invoice.overdue&perPage=5');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/notification-rules?channel=in_app,email&perPage=5');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/notification-rules?event=budget.threshold,nope.nope');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    /**
     * Внешний канал: недоставленное уведомление становится failed после
     * `notification:process`, а владелец может вернуть его в очередь.
     */
    public function failedDeliveryCanBeRetriedByOwner(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        // Публичный хост, на котором POST завершится HTTP-ошибкой (или сетевым
        // отказом) — доставка webhook гарантированно падает, а UrlGuard
        // пропускает такие адреса.
        $endpoint = 'http://example.com/finik-delivery-test-' . $suffix;
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Webhook ' . $suffix,
            'event' => 'budget.threshold',
            'channel' => 'webhook',
            'recipients' => [$endpoint],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $ruleId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->deferDelete($I, "/notification-rules/{$ruleId}");

        [$budgetId] = $this->createExceededBudget($I);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/notification-rules/{$ruleId}", ['conditions' => ['budgetId' => $budgetId]]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);

        // До обработки уведомление в очереди.
        $I->sendGET('/notifications?event=budget.threshold&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $positions = $this->channelPositions($I, $budgetId, $endpoint);
        $I->assertCount(1, $positions);
        $notificationId = (int) $this->fieldAt($I, $positions[0], 'id');
        $I->assertSame('pending', $this->fieldAt($I, $positions[0], 'status'));

        $this->runConsole('notification:process --limit=200');

        $I->sendGET("/notifications/{$notificationId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame('failed', $this->responseField($I, '$.data.status'));
        $I->assertNotEmpty($this->responseField($I, '$.data.error'));

        // Повтор возвращает в очередь; второй раз — конфликт.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/notifications/{$notificationId}/retry");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame('pending', $this->responseField($I, '$.data.status'));

        $I->sendPOST("/notifications/{$notificationId}/retry");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    /**
     * Позиции уведомлений по событию, id бюджета и адресу доставки.
     *
     * У внешних каналов `userId` не заполняется (адресат хранится в
     * `recipient`), поэтому ищем по адресу, а не по владельцу.
     *
     * @return list<int>
     */
    private function channelPositions(ApiTester $I, int $budgetId, string $recipient): array
    {
        $budgets = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].payload.budgetId');
        $recipients = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].recipient');
        $channels = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].channel');

        $positions = [];
        foreach ($recipients as $index => $value) {
            if (
                (int) ($budgets[$index] ?? 0) === $budgetId
                && ($value ?? '') === $recipient
                && ($channels[$index] ?? '') === 'webhook'
            ) {
                $positions[] = (int) $index;
            }
        }

        return $positions;
    }

    /**
     * Просроченный счёт порождает `invoice.overdue`: детекция просрочки
     * выполняется на `GET /invoices?overdue=true`.
     */
    public function overdueInvoiceCreatesNotification(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/counterparties', ['name' => 'Контрагент Уведомления ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->deferDelete($I, '/counterparties/' . $counterpartyId);

        $I->sendPOST('/invoices', [
            'number' => 'УВ-СЧ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-01-10',
            'dueAt' => '2026-02-01',
            'amount' => 150000,
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->deferDelete($I, '/invoices/' . $invoiceId);

        $I->sendPOST("/invoices/{$invoiceId}/send");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->createEventRule($I, 'invoice.overdue', ['invoiceId' => $invoiceId]);

        $I->sendGET('/invoices?overdue=true&perPage=5');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame('overdue', $this->responseField($I, '$.data.status'));

        $I->sendGET('/notifications?event=invoice.overdue&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $invoiceIds = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].payload.invoiceId');
        $I->assertContains($invoiceId, array_map('intval', $invoiceIds));
    }

    /**
     * Просроченный плановый платёж порождает `scheduled.due`: детекция
     * просрочки выполняется при чтении списка платежей.
     */
    public function overdueScheduledPaymentCreatesNotification(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-01-15',
            'amount' => 42000,
            'direction' => 'out',
            'description' => 'Плановый платёж ' . $suffix,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $paymentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->deferDelete($I, '/scheduled-payments/' . $paymentId);

        $this->createEventRule($I, 'scheduled.due', ['paymentId' => $paymentId]);

        $I->sendGET('/scheduled-payments?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/scheduled-payments/{$paymentId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame('overdue', $this->responseField($I, '$.data.status'));

        $I->sendGET('/notifications?event=scheduled.due&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $paymentIds = (array) $I->grabDataFromResponseByJsonPath('$.data.items[*].payload.paymentId');
        $I->assertContains($paymentId, array_map('intval', $paymentIds));
    }

    /**
     * Правило под конкретное событие, адресованное текущему пользователю.
     *
     * @param array<string, scalar> $conditions
     */
    private function createEventRule(ApiTester $I, string $event, array $conditions = []): int
    {
        $userId = $this->meUserId($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Правило ' . $event . ' ' . bin2hex(random_bytes(4)),
            'event' => $event,
            'channel' => 'in_app',
            'conditions' => $conditions,
            'recipients' => [$userId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->deferDelete($I, "/notification-rules/{$id}");

        return $id;
    }

    /**
     * Прогон консольной команды приложения (тесты выполняются в контейнере).
     */
    private function runConsole(string $command): string
    {
        $binary = dirname(__DIR__, 2) . '/yii';
        $output = [];
        exec('php ' . escapeshellarg($binary) . ' ' . $command . ' 2>&1', $output);

        return implode("\n", $output);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
    }
}
