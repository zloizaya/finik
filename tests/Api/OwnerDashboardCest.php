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

namespace Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

/**
 * Дашборд собственника «Сколько я могу вывести» + PDF решения о дивидендах.
 *
 * Общая БД: абсолютные итоги не проверяются (кроме исторического среза
 * 1999-06-30, свободного от чужих данных) — только форма, методология и
 * дельты после собственных мутаций.
 */
final class OwnerDashboardCest
{
    /** @var list<int> */
    private array $walletIds = [];

    /** @var list<int> */
    private array $paymentRequestIds = [];

    public function _after(ApiTester $I): void
    {
        foreach ($this->walletIds as $id) {
            $this->deleteTransactions($I, $id);
            $I->sendDELETE("/wallets/{$id}");
        }
        $this->walletIds = [];

        $this->paymentRequestIds = [];
    }

    public function dashboardReturnsBasicShape(ApiTester $I): void
    {
        $I->sendGET('/reports/owner-dashboard');
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = json_decode($I->grabResponse(), true)['data'];
        $I->assertSame('free_cash_reserves', $data['methodology']);
        $I->assertSame('RUB', $data['baseCurrency']);
        Assert::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $data['asOf']);

        $I->assertArrayHasKey('total', $data['cash']);
        $I->assertIsInt($data['cash']['total']);
        $I->assertIsArray($data['cash']['byWallet']);
        $I->assertArrayHasKey('totalReserved', $data['cash']['reserved']);
        foreach (['vat', 'payroll', 'payrollPayable', 'scheduled', 'approvals', 'payables'] as $key) {
            $I->assertArrayHasKey($key, $data['cash']['reserved']);
            $I->assertIsInt($data['cash']['reserved'][$key]);
        }

        $I->assertArrayHasKey('freeCash', $data);
        $I->assertArrayHasKey('netProfit', $data['profit']);
        $I->assertArrayHasKey('ytdNetProfit', $data['profit']);
        $I->assertArrayHasKey('declared', $data['dividends']);
        $I->assertArrayHasKey('paid', $data['dividends']);
        $I->assertArrayHasKey('potential', $data['dividends']);
        $I->assertIsInt($data['dividends']['potential']);
        Assert::assertGreaterThanOrEqual(0, $data['dividends']['potential']);
        $I->assertArrayHasKey('safeRatio', $data['dividends']);
        $I->assertIsBool($data['safetyMonths'] === null || is_int($data['safetyMonths']));
        $I->assertIsArray($data['warnings']);
    }

    public function emptyHistoricPeriodGivesFullFreeCash(ApiTester $I): void
    {
        // 1999-06-30: свободный от операций/обязательств период —
        // резервов нет, свободный кэш равен сумме остатков.
        $I->sendGET('/reports/owner-dashboard', ['asOf' => '1999-06-30']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = json_decode($I->grabResponse(), true)['data'];
        $reserved = $data['cash']['reserved'];
        $I->assertSame(0, $reserved['totalReserved']);
        $I->assertSame(0, $reserved['vat']);
        $I->assertSame(0, $reserved['payroll']);
        $I->assertSame(0, $reserved['payrollPayable']);
        $I->assertSame(0, $reserved['scheduled']);
        $I->assertSame(0, $reserved['approvals']);
        $I->assertSame(0, $reserved['payables']);
        $I->assertSame($data['cash']['total'], $data['freeCash']);
        // В историческом окне расходов нет — «запас прочности» не определён.
        $I->assertNull($data['safetyMonths']);
    }

    public function approvedRequestIncreasesReserve(ApiTester $I): void
    {
        $I->sendGET('/reports/owner-dashboard');
        $I->seeResponseCodeIs(HttpCode::OK);
        $before = json_decode($I->grabResponse(), true)['data'];

        // Без маршрутов submit авто-согласовывает заявку: она становится
        // approved без linked scheduled payment и резервится в approvals.
        $this->clearApprovalRoutes($I);
        $requestId = $this->createRequest($I, ['dueDate' => $this->daysAfter(10)]);
        $I->sendPOST("/payment-requests/{$requestId}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/reports/owner-dashboard');
        $I->seeResponseCodeIs(HttpCode::OK);
        $after = json_decode($I->grabResponse(), true)['data'];

        $I->assertSame(
            $before['cash']['reserved']['approvals'] + 10000,
            $after['cash']['reserved']['approvals'],
            'Approved unpaid request must increase approvals reserve by its amount',
        );
        $I->assertSame(
            $before['cash']['reserved']['totalReserved'] + 10000,
            $after['cash']['reserved']['totalReserved'],
        );
        $I->assertSame(
            $before['freeCash'] - 10000,
            $after['freeCash'],
        );
    }

    public function warnsWithoutCurrencyRate(ApiTester $I): void
    {
        // ZZZ в проекте не используется и не встречается в сид/чужих
        // прогонах (в отличие от CHF): курса нет, остаток не
        // пересчитывается и попадает в warnings (не 422).
        $walletId = $this->createWallet($I, 'ZZZ');

        $I->sendGET('/reports/owner-dashboard', [
            'asOf' => $this->today(),
            'baseCurrency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = json_decode($I->grabResponse(), true)['data'];
        $chfWarnings = array_filter(
            $data['warnings'],
            static fn (array $entry): bool => $entry['currency'] === 'ZZZ',
        );
        Assert::assertNotEmpty($chfWarnings, 'ZZZ conversion failure must be reported in warnings');
        $chfWarnings = array_values($chfWarnings);
        $I->assertSame('currency_rate_unavailable', $chfWarnings[0]['code']);
    }

    public function validationFails(ApiTester $I): void
    {
        $I->sendGET('/reports/owner-dashboard', ['asOf' => 'not-a-date']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/owner-dashboard', ['baseCurrency' => 'RU']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function emptyAsOfMeansToday(ApiTester $I): void
    {
        // Postman шлёт `asOf=` — пустая строка должна трактоваться как «сегодня».
        $I->sendGET('/reports/owner-dashboard', ['asOf' => '']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertSame($this->today(), $I->grabDataFromResponseByJsonPath('$.data.asOf')[0]);
    }

    public function dashboardForbiddenForManagerAndAllowedForAccountant(ApiTester $I): void
    {
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendGET('/reports/owner-dashboard');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/reports/dividend-decision/pdf');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendGET('/reports/owner-dashboard');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/reports/dividend-decision/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);

        // Возвращаем admin-токен, чтобы _after мог чистить кошельки.
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
    }

    public function dashboardRequiresAuth(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/reports/owner-dashboard');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->sendGET('/reports/dividend-decision/pdf');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function pdfReturnsDocument(ApiTester $I): void
    {
        $I->sendGET('/reports/dividend-decision/pdf', ['asOf' => '1999-06-30']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        Assert::assertStringContainsString(
            'attachment',
            (string) $I->grabHttpHeader('Content-Disposition'),
            'PDF must be sent as an attachment',
        );

        $body = $I->grabResponse();
        Assert::assertStringStartsWith('%PDF', $body, 'Response must be a PDF document');
    }

    private function createWallet(ApiTester $I, string $currency): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'OwnerDash-' . bin2hex(random_bytes(4)),
            'currency' => $currency,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->walletIds[] = $id;

        return $id;
    }

    private function createRequest(ApiTester $I, array $overrides = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payment-requests', array_merge([
            'amount' => 10000,
            'currency' => 'RUB',
            'dueDate' => $this->daysAfter(10),
        ], $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->paymentRequestIds[] = $id;

        return $id;
    }

    private function clearApprovalRoutes(ApiTester $I): void
    {
        $I->sendGET('/approval-routes?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        $ids = [];
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        foreach ((array) $matches as $match) {
            $ids[] = (int) $match;
        }

        foreach ($ids as $id) {
            $I->sendDELETE("/approval-routes/{$id}");
        }
    }

    private function deleteTransactions(ApiTester $I, int $walletId): void
    {
        $I->sendGET('/transactions', ['walletId' => $walletId, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $matches = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        foreach ((array) $matches as $match) {
            $I->sendDELETE('/transactions/' . (int) $match);
        }
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
    }

    private function today(): string
    {
        return (new \DateTimeImmutable('today', new \DateTimeZone('UTC')))->format('Y-m-d');
    }

    private function daysAfter(int $days): string
    {
        return (new \DateTimeImmutable('+' . $days . ' days', new \DateTimeZone('UTC')))->format('Y-m-d');
    }
}
