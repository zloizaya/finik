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
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Assert;

use function count;
use function dirname;
use function escapeshellarg;
use function exec;
use function implode;
use function max;

/**
 * Детектор аномалий расходов: `GET /reports/anomalies` + консольный скан
 * `anomaly:scan` → событие `anomaly.detected`.
 *
 * Все сценарии работают в СОБСТВЕННОЙ категории (фильтр `categoryId` в
 * запросе) — общая БД с чужими тестами не влияет на статистику.
 */
final class AnomalyCest
{
    /** @var list<int> */
    private array $walletIds = [];

    /** @var list<int> */
    private array $categoryIds = [];

    /** @var list<int> */
    private array $ruleIds = [];

    /** @var list<int> */
    private array $notificationIds = [];

    public function _after(ApiTester $I): void
    {
        foreach ($this->notificationIds as $id) {
            $I->sendDELETE("/notifications/{$id}");
        }
        $this->notificationIds = [];

        foreach ($this->ruleIds as $id) {
            $I->sendDELETE("/notification-rules/{$id}");
        }
        $this->ruleIds = [];

        foreach ($this->walletIds as $id) {
            $this->deleteTransactions($I, $id);
            $I->sendDELETE("/wallets/{$id}");
        }
        $this->walletIds = [];

        foreach ($this->categoryIds as $id) {
            $I->sendDELETE("/categories/{$id}");
        }
        $this->categoryIds = [];
    }

    public function anomaliesDetectAmountWithExplanation(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I);
        $walletId = $this->createWallet($I);

        // baseline [today−120, today−31]: шесть одинаковых расходов →
        // mean = 10000, σ = 0, sampleSize = 6.
        foreach ([100, 95, 90, 85, 80, 75] as $daysAgo) {
            $this->createExpense($I, $walletId, $categoryId, $this->daysAgo($daysAgo), 10000);
        }
        $anomalyId = $this->createExpense($I, $walletId, $categoryId, $this->daysAgo(2), 50000);

        $I->sendGET('/reports/anomalies', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->seeResponseContainsJson([
            'data' => [
                'from' => $this->daysAgo(30),
                'to' => $this->today(),
                'k' => 3,
                'baseline' => ['from' => $this->daysAgo(120), 'to' => $this->daysAgo(31)],
                'summary' => ['checkedTransactions' => 1, 'anomalies' => 1, 'frequencyAnomalies' => 0],
            ],
        ]);

        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        Assert::assertCount(1, $items);

        $item = $items[0];
        $I->assertSame($anomalyId, $item['transactionId']);
        $I->assertSame('category', $item['scope']);
        $I->assertSame('amount_deviation', $item['reason']);
        $I->assertSame($categoryId, $item['categoryId']);
        $I->assertSame(50000, $item['amount']);
        $I->assertSame('RUB', $item['currency']);
        $I->assertSame(10000, $item['mean']);
        $I->assertSame(0, $item['stddev']);
        $I->assertNull($item['deviation']);
        $I->assertSame(6, $item['sampleSize']);

        $I->assertSame([], $I->grabDataFromResponseByJsonPath('$.data.frequency')[0]);
    }

    public function anomaliesKeepAmountWithinThreshold(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I);
        $walletId = $this->createWallet($I);

        // mean = 10000, σ = 707 → порог k·σ = 2121; 10500 попадает внутрь.
        foreach ([10000, 11000, 9000, 10500, 9500, 10000] as $i => $amount) {
            $this->createExpense($I, $walletId, $categoryId, $this->daysAgo(100 - $i * 5), $amount);
        }
        $this->createExpense($I, $walletId, $categoryId, $this->daysAgo(2), 10500);

        $I->sendGET('/reports/anomalies', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->assertSame([], $I->grabDataFromResponseByJsonPath('$.data.items')[0]);
        $I->seeResponseContainsJson([
            'data' => ['summary' => ['checkedTransactions' => 1, 'anomalies' => 0]],
        ]);
    }

    public function anomaliesDetectFrequencyBurst(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I);
        $walletId = $this->createWallet($I);

        // baseline: по одной операции в три дня из 90; в анализируемом окне
        // три операции в один день → count 3 > mean + 3σ.
        foreach ([100, 90, 80] as $daysAgo) {
            $this->createExpense($I, $walletId, $categoryId, $this->daysAgo($daysAgo), 10000);
        }
        for ($i = 0; $i < 3; $i++) {
            $this->createExpense($I, $walletId, $categoryId, $this->daysAgo(2), 10000);
        }

        $I->sendGET('/reports/anomalies', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // sampleSize baseline = 3 < 5 → суммы не проверяются вовсе.
        $I->assertSame([], $I->grabDataFromResponseByJsonPath('$.data.items')[0]);

        $frequency = $I->grabDataFromResponseByJsonPath('$.data.frequency')[0];
        Assert::assertCount(1, $frequency);

        $burst = $frequency[0];
        $I->assertSame('category', $burst['scope']);
        $I->assertSame('frequency_burst', $burst['reason']);
        $I->assertSame($categoryId, $burst['groupId']);
        $I->assertSame(3, $burst['count']);
        $I->assertSame(90, $burst['sampleSize']);
        $I->assertLessThan(1.0, $burst['meanCount'] + 3 * $burst['stddevCount']);

        $I->seeResponseContainsJson([
            'data' => ['summary' => ['anomalies' => 0, 'frequencyAnomalies' => 1]],
        ]);
    }

    public function anomaliesDefaultWindowIsLast30Days(ApiTester $I): void
    {
        $I->sendGET('/reports/anomalies');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->seeResponseContainsJson([
            'data' => [
                'from' => $this->daysAgo(30),
                'to' => $this->today(),
                'k' => 3,
                'baseline' => ['from' => $this->daysAgo(120), 'to' => $this->daysAgo(31)],
            ],
        ]);
    }

    public function anomaliesRejectInvertedPeriod(ApiTester $I): void
    {
        $I->sendGET('/reports/anomalies', ['from' => $this->today(), 'to' => $this->daysAgo(10)]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function anomaliesRejectInvalidK(ApiTester $I): void
    {
        $I->sendGET('/reports/anomalies', ['k' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/anomalies', ['k' => 11]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function anomaliesRejectLongPeriod(ApiTester $I): void
    {
        $I->sendGET('/reports/anomalies', ['from' => '2020-01-01', 'to' => '2026-01-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function anomaliesRequireAuthentication(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/reports/anomalies');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function anomaliesScanEmitsNotificationOnce(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I);
        $walletId = $this->createWallet($I);

        foreach ([100, 95, 90, 85, 80, 75] as $daysAgo) {
            $this->createExpense($I, $walletId, $categoryId, $this->daysAgo($daysAgo), 10000);
        }
        $anomalyId = $this->createExpense($I, $walletId, $categoryId, $this->daysAgo(2), 50000);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Anomaly rule ' . bin2hex(random_bytes(4)),
            'event' => 'anomaly.detected',
            'channel' => 'in_app',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->ruleIds[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $command = 'anomaly:scan --from=' . $this->daysAgo(30)
            . ' --to=' . $this->today()
            . ' --category=' . $categoryId;

        $output = $this->runConsole($command);
        $I->assertStringContainsString('amount=1 frequency=0 (checked 1).', $output);

        $items = $this->findAnomalyNotifications($I, $anomalyId);
        Assert::assertCount(1, $items, 'anomaly:scan must create a notification for the anomaly');
        $I->assertSame('amount_deviation', $items[0]['payload']['reason']);
        $I->assertSame('category', $items[0]['payload']['scope']);
        $this->notificationIds[] = (int) $items[0]['id'];

        // Повторный скан не должен дублировать уведомление (dedupe-ключ
        // anomaly:amount:{id}:{scope}).
        $this->runConsole($command);
        $I->assertCount(1, $this->findAnomalyNotifications($I, $anomalyId));
    }

    public function anomaliesAvailableToManagerAndAccountant(ApiTester $I): void
    {
        $I->sendGET('/reports/anomalies');
        $I->seeResponseCodeIs(HttpCode::OK);

        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendGET('/reports/anomalies');
        $I->seeResponseCodeIs(HttpCode::OK);

        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendGET('/reports/anomalies');
        $I->seeResponseCodeIs(HttpCode::OK);

        // Возвращаем admin-токен, чтобы _after мог чистить правила/кошельки.
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function findAnomalyNotifications(ApiTester $I, int $transactionId): array
    {
        $I->sendGET('/notifications', ['event' => 'anomaly.detected', 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $found = [];
        foreach ($items as $item) {
            if (($item['payload']['transactionId'] ?? null) === $transactionId) {
                $found[] = $item;
            }
        }

        return $found;
    }

    private function createCategory(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', [
            'name' => 'Аномалии ' . bin2hex(random_bytes(4)),
            'type' => 'expense',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->categoryIds[] = $id;

        return $id;
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'Anomaly-' . bin2hex(random_bytes(4)),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->walletIds[] = $id;

        return $id;
    }

    private function createExpense(ApiTester $I, int $walletId, int $categoryId, string $date, int $amount): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'amount' => $amount,
            'date' => $date,
            'description' => 'Аномалия ' . bin2hex(random_bytes(3)),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function deleteTransactions(ApiTester $I, int $walletId): void
    {
        $I->sendGET('/transactions', ['walletId' => $walletId, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        foreach ($items as $item) {
            $I->sendDELETE('/transactions/' . $item['id']);
        }
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    private function runConsole(string $command): string
    {
        $binary = dirname(__DIR__, 2) . '/yii';
        $output = [];
        exec('php ' . escapeshellarg($binary) . ' ' . $command . ' 2>&1', $output);

        return implode("\n", $output);
    }

    private function today(): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('Y-m-d');
    }

    private function daysAgo(int $days): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone('UTC')))
            ->modify('-' . max(0, $days) . ' days')
            ->format('Y-m-d');
    }
}
