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
 * Прогноз кассовых разрывов: `GET /reports/cash-flow-forecast` + консольный
 * скан `forecast:scan` → событие `balance.forecast_risk`.
 *
 * Сценарии строятся на свежем кошельке (остаток 0, история пуста), поэтому
 * факт/средние детерминированы и не зависят от общих данных БД.
 */
final class ForecastCest
{
    /** @var list<int> */
    private array $walletIds = [];

    /** @var list<int> */
    private array $paymentIds = [];

    /** @var list<int> */
    private array $ruleIds = [];

    /** @var list<int> */
    private array $notificationIds = [];

    /** @var list<int> */
    private array $rateIds = [];

    public function _after(ApiTester $I): void
    {
        foreach ($this->paymentIds as $id) {
            $I->sendDELETE("/scheduled-payments/{$id}");
        }
        $this->paymentIds = [];

        foreach ($this->walletIds as $id) {
            $I->sendDELETE("/wallets/{$id}");
        }
        $this->walletIds = [];

        foreach ($this->notificationIds as $id) {
            $I->sendDELETE("/notifications/{$id}");
        }
        $this->notificationIds = [];

        foreach ($this->ruleIds as $id) {
            $I->sendDELETE("/notification-rules/{$id}");
        }
        $this->ruleIds = [];

        foreach ($this->rateIds as $id) {
            $I->sendDELETE("/currency/rates/{$id}");
        }
        $this->rateIds = [];
    }

    public function forecastShowsCriticalGapForScheduledPayment(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $paymentId = $this->createScheduledPayment($I, $walletId, $this->tomorrow(), 50000);

        $I->sendGET('/reports/cash-flow-forecast', ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $tomorrow = $this->tomorrow();
        $I->seeResponseContainsJson([
            'data' => [
                'walletId' => $walletId,
                'horizon' => 30,
                'from' => $this->today(),
                'firstNegativeDate' => $tomorrow,
                'minBalance' => -50000,
            ],
        ]);

        $days = $I->grabDataFromResponseByJsonPath('$.data.days')[0];
        Assert::assertCount(30, $days);
        $I->assertSame('ok', $days[0]['riskLevel']);
        $I->assertSame(0, $days[0]['closingBalance']);
        $I->assertSame('critical', $days[1]['riskLevel']);
        $I->assertSame(-50000, $days[1]['closingBalance']);

        $culprit = $I->grabDataFromResponseByJsonPath('$.data.culprits[0]')[0];
        $I->assertSame($tomorrow, $culprit['date']);
        $I->assertSame('scheduled_payment', $culprit['entityType']);
        $I->assertSame($paymentId, $culprit['entityId']);
        $I->assertSame(-50000, $culprit['amount']);
    }

    public function forecastClampsOverduePaymentToFrom(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $this->createScheduledPayment($I, $walletId, $this->yesterday(), 75000);

        $I->sendGET('/reports/cash-flow-forecast', ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->seeResponseContainsJson([
            'data' => [
                'firstNegativeDate' => $this->today(),
                'minBalance' => -75000,
            ],
        ]);

        $days = $I->grabDataFromResponseByJsonPath('$.data.days')[0];
        $I->assertSame('critical', $days[0]['riskLevel']);
        $I->assertSame(-75000, $days[0]['closingBalance']);

        $culprit = $I->grabDataFromResponseByJsonPath('$.data.culprits[0]')[0];
        $I->assertSame($this->today(), $culprit['date']);
    }

    public function forecastRespectsToOverridingHorizon(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->sendGET('/reports/cash-flow-forecast', [
            'walletId' => $walletId,
            'from' => $this->today(),
            'to' => $this->daysFromNow(6),
            'horizon' => 90,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->seeResponseContainsJson([
            'data' => [
                'from' => $this->today(),
                'to' => $this->daysFromNow(6),
                'horizon' => 7,
            ],
        ]);
        Assert::assertCount(7, $I->grabDataFromResponseByJsonPath('$.data.days')[0]);
    }

    public function forecastTotalsWithoutWallet(ApiTester $I): void
    {
        $I->sendGET('/reports/cash-flow-forecast');
        $I->seeResponseCodeIs(HttpCode::OK);

        $days = $I->grabDataFromResponseByJsonPath('$.data.days')[0];
        Assert::assertCount(30, $days);
        $I->assertSame(null, $I->grabDataFromResponseByJsonPath('$.data.walletId')[0]);
    }

    public function forecastToleratesEmptyOptionalParams(ApiTester $I): void
    {
        // Postman шлёт пустые query-параметры — они не должны превращаться
        // в walletId=0 (404) или horizon=0 (422).
        $I->sendGET('/reports/cash-flow-forecast', [
            'from' => '',
            'to' => '',
            'walletId' => '',
            'horizon' => '',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertCount(30, $I->grabDataFromResponseByJsonPath('$.data.days')[0]);
    }

    public function forecastValidatesInput(ApiTester $I): void
    {
        $I->sendGET('/reports/cash-flow-forecast', ['from' => $this->yesterday()]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContains('earlier than today');

        $I->sendGET('/reports/cash-flow-forecast', ['horizon' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/cash-flow-forecast', ['horizon' => 91]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/cash-flow-forecast', [
            'from' => $this->daysFromNow(10),
            'to' => $this->today(),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // 91 день включительно — больше допустимого горизонта.
        $I->sendGET('/reports/cash-flow-forecast', [
            'from' => $this->today(),
            'to' => $this->daysFromNow(90),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function forecastUnknownWalletReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/reports/cash-flow-forecast', ['walletId' => 999999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function forecastRequiresValidToken(ApiTester $I): void
    {
        $I->haveHttpHeader('Authorization', 'Bearer not-a-real-token');
        $I->sendGET('/reports/cash-flow-forecast');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function forecastAccessibleForManagerAndAccountant(ApiTester $I): void
    {
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');

        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendGET('/reports/cash-flow-forecast');
        $I->seeResponseCodeIs(HttpCode::OK);

        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendGET('/reports/cash-flow-forecast');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($adminToken);
    }

    public function forecastScanEmitsRiskNotification(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $this->createScheduledPayment($I, $walletId, $this->tomorrow(), 60000);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/notification-rules', [
            'name' => 'Forecast risk ' . bin2hex(random_bytes(4)),
            'event' => 'balance.forecast_risk',
            'channel' => 'in_app',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->ruleIds[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $output = $this->runConsole('forecast:scan --wallet=' . $walletId);
        $I->assertStringContainsString('Cash-flow forecast risks found: 1.', $output);

        $I->sendGET('/notifications', ['event' => 'balance.forecast_risk']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $found = null;
        foreach ($items as $item) {
            if (($item['payload']['walletId'] ?? null) === $walletId) {
                $found = $item;
                break;
            }
        }

        Assert::assertNotNull($found, 'forecast:scan must create a notification for the scanned wallet');
        $I->assertSame($this->tomorrow(), $found['payload']['firstNegativeDate']);
        $I->assertSame(-60000, $found['payload']['minBalance']);
        $this->notificationIds[] = (int) $found['id'];
    }

    public function forecastConvertsForeignCurrencyToBase(ApiTester $I): void
    {
        // Кошелёк в USD, платёж 100,00 USD; курс USD→RUB 90,00 (в минорных
        // единицах — 9000) на дату события → разрыв -9000,00 RUB = -900000 коп.
        $walletId = $this->createWallet($I, 'USD');
        // Дата курса — сегодня: upsert перекрывает демокурс сидов (та же
        // пара+дата), иначе выборка «latest ≤ завтра» возьмёт сидовые 95,00.
        $this->createRate($I, 'USD', 'RUB', 9000, $this->today());
        $this->createScheduledPayment($I, $walletId, $this->tomorrow(), 10000, 'USD');

        $I->sendGET('/reports/cash-flow-forecast', ['walletId' => $walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->seeResponseContainsJson([
            'data' => [
                'baseCurrency' => 'RUB',
                'firstNegativeDate' => $this->tomorrow(),
                'minBalance' => -900000,
                'warnings' => [],
            ],
        ]);

        $days = $I->grabDataFromResponseByJsonPath('$.data.days')[0];
        $I->assertSame(-900000, $days[1]['closingBalance']);

        $culprit = $I->grabDataFromResponseByJsonPath('$.data.culprits[0]')[0];
        $I->assertSame(-900000, $culprit['amount']);
    }

    public function forecastConvertsInvertedRate(ApiTester $I): void
    {
        // Обратный курс: в БД есть только USD→RUB 90,00, а базовая валюта
        // запроса — USD. resolve('RUB','USD') найдёт пару инверсией:
        // 1000,00 RUB / 90 = 11,11 USD = 1111 коп.
        $walletId = $this->createWallet($I);
        // Дата курса — сегодня: upsert перекрывает демокурс сидов (та же
        // пара+дата), иначе выборка «latest ≤ завтра» возьмёт сидовые 95,00.
        $this->createRate($I, 'USD', 'RUB', 9000, $this->today());
        $this->createScheduledPayment($I, $walletId, $this->tomorrow(), 100000);

        $I->sendGET('/reports/cash-flow-forecast', [
            'walletId' => $walletId,
            'baseCurrency' => 'USD',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Инверсия: amount * 100 / 9000 = 10000000 / 9000 = 1111.1… → 1111
        $I->seeResponseContainsJson([
            'data' => [
                'baseCurrency' => 'USD',
                'minBalance' => -1111,
            ],
        ]);
    }

    public function forecastWarnsWhenRateMissing(ApiTester $I): void
    {
        // Базовая валюта ZZZ не имеет курсов — суммы не пересчитываются
        // (0) и попадают в warnings, но запрос успешен (не 422).
        $walletId = $this->createWallet($I, 'USD');
        $this->createScheduledPayment($I, $walletId, $this->tomorrow(), 10000, 'USD');

        $I->sendGET('/reports/cash-flow-forecast', [
            'walletId' => $walletId,
            'baseCurrency' => 'ZZZ',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $warnings = $I->grabDataFromResponseByJsonPath('$.data.warnings')[0];
        Assert::assertNotEmpty($warnings);
        $I->assertSame('currency_rate_unavailable', $warnings[0]['code']);
        $I->assertSame('USD', $warnings[0]['currency']);
        $I->assertSame('ZZZ', $warnings[0]['baseCurrency']);
        $I->assertSame(10000, $warnings[0]['amount']);

        // Без курса платёж не влияет на баланс — разрыва нет.
        $I->assertSame(null, $I->grabDataFromResponseByJsonPath('$.data.firstNegativeDate')[0]);
    }

    public function forecastInvalidBaseCurrencyFails(ApiTester $I): void
    {
        $I->sendGET('/reports/cash-flow-forecast', ['baseCurrency' => 'RU']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    private function createWallet(ApiTester $I, string $currency = 'RUB'): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'Forecast-' . bin2hex(random_bytes(4)),
            'currency' => $currency,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->walletIds[] = $id;

        return $id;
    }

    private function createScheduledPayment(ApiTester $I, int $walletId, string $dueDate, int $amount, string $currency = 'RUB'): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/scheduled-payments', [
            'dueDate' => $dueDate,
            'amount' => $amount,
            'direction' => 'out',
            'walletId' => $walletId,
            'currency' => $currency,
            'description' => 'Разрыв ' . bin2hex(random_bytes(4)),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->paymentIds[] = $id;

        return $id;
    }

    private function createRate(ApiTester $I, string $currency, string $baseCurrency, int $rate, string $rateDate): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates', [
            'currency' => $currency,
            'baseCurrency' => $baseCurrency,
            'rate' => $rate,
            'rateDate' => $rateDate,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->rateIds[] = $id;

        return $id;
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

    private function yesterday(): string
    {
        return (new DateTimeImmutable('yesterday', new DateTimeZone('UTC')))->format('Y-m-d');
    }

    private function tomorrow(): string
    {
        return (new DateTimeImmutable('tomorrow', new DateTimeZone('UTC')))->format('Y-m-d');
    }

    private function daysFromNow(int $days): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone('UTC')))
            ->modify('+' . max(0, $days) . ' days')
            ->format('Y-m-d');
    }
}
