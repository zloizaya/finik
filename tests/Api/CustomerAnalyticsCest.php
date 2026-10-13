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
use function json_decode;
use function max;

/**
 * Отчёты по клиентам (этап P1): `GET /reports/customer-profitability` и
 * `GET /reports/customer-cohorts`.
 *
 * Данные создаются в СОБСТВЕННЫХ кошельках/контрагентах; проверки ищут
 * свои строки по counterpartyId — общая БД с чужими тестами не влияет на
 * точные суммы.
 */
final class CustomerAnalyticsCest
{
    /** @var list<int> */
    private array $walletIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

    public function _after(ApiTester $I): void
    {
        foreach ($this->walletIds as $id) {
            $this->deleteTransactions($I, $id);
            $I->sendDELETE("/wallets/{$id}");
        }
        $this->walletIds = [];

        foreach ($this->counterpartyIds as $id) {
            $I->sendDELETE("/counterparties/{$id}");
        }
        $this->counterpartyIds = [];
    }

    public function profitabilityReturnsRowsWithTotals(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'RUB');
        $counterpartyA = $this->createCounterparty($I, 'Клиент А');
        $counterpartyB = $this->createCounterparty($I, 'Клиент Б');

        // Все даты — сегодня: когорта гарантированно в текущем месяце,
        // а отчёт за [today−30, today] гарантированно их захватывает.
        $this->createTransaction($I, $walletId, $counterpartyA, 'income', 1110000, $this->today());
        $this->createTransaction($I, $walletId, $counterpartyA, 'expense', 500000, $this->today());
        $this->createTransaction($I, $walletId, $counterpartyB, 'income', 2220000, $this->today());

        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
            'perPage' => 200,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->seeResponseContainsJson([
            'data' => [
                'from' => $this->daysAgo(30),
                'to' => $this->today(),
                'methodology' => 'direct_costs_only',
            ],
        ]);

        $payload = json_decode($I->grabResponse(), true)['data'];
        Assert::assertArrayHasKey('totals', $payload);
        Assert::assertArrayHasKey('total', $payload);
        Assert::assertArrayHasKey('page', $payload);
        Assert::assertArrayHasKey('perPage', $payload);
        Assert::assertArrayHasKey('pages', $payload);
        Assert::assertArrayHasKey('warnings', $payload);
        Assert::assertGreaterThanOrEqual(2, $payload['totals']['customers']);

        $rowA = $this->findRow($payload['byCounterparty'], $counterpartyA);
        $I->assertSame(1110000, $rowA['income']);
        $I->assertSame(500000, $rowA['directExpense']);
        $I->assertSame(610000, $rowA['margin']);
        $I->assertSame(55, $rowA['marginPercent']);
        $I->assertSame(1, $rowA['invoiceCount']);
        $I->assertSame(1110000, $rowA['avgInvoiceAmount']);
        $I->assertSame($this->today(), $rowA['firstIncomeAt']);
        $I->assertSame($this->today(), $rowA['lastIncomeAt']);
        $I->assertSame(1, $rowA['lifetimeDays']);
        $I->assertSame('RUB', $rowA['currency']);
        $I->assertNull($rowA['warning']);

        $rowB = $this->findRow($payload['byCounterparty'], $counterpartyB);
        $I->assertSame(2220000, $rowB['income']);
        $I->assertSame(0, $rowB['directExpense']);
        $I->assertSame(2220000, $rowB['margin']);
        $I->assertSame(100, $rowB['marginPercent']);
    }

    public function profitabilityFiltersByCounterparty(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'RUB');
        $counterpartyA = $this->createCounterparty($I, 'Фильтр А');
        $counterpartyB = $this->createCounterparty($I, 'Фильтр Б');

        $this->createTransaction($I, $walletId, $counterpartyA, 'income', 700000, $this->today());
        $this->createTransaction($I, $walletId, $counterpartyB, 'income', 900000, $this->today());

        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
            'counterpartyId' => $counterpartyA,
            'perPage' => 200,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $payload = json_decode($I->grabResponse(), true)['data'];
        $I->assertSame(1, $payload['totals']['customers']);
        $I->assertCount(1, $payload['byCounterparty']);
        $I->assertSame($counterpartyA, $payload['byCounterparty'][0]['counterpartyId']);
        $I->assertSame(700000, $payload['byCounterparty'][0]['income']);
    }

    public function profitabilitySortAndValidation(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'RUB');
        $counterpartyA = $this->createCounterparty($I, 'Сорт А');
        $counterpartyB = $this->createCounterparty($I, 'Сорт Б');

        $this->createTransaction($I, $walletId, $counterpartyA, 'income', 1110000, $this->today());
        $this->createTransaction($I, $walletId, $counterpartyB, 'income', 2220000, $this->today());

        // sort=income: большие доходы раньше; порядок собственных строк
        // не зависит от данных чужих тестов.
        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
            'sort' => 'income',
            'perPage' => 200,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $payload = json_decode($I->grabResponse(), true)['data'];
        $positionB = $this->positionOf($payload['byCounterparty'], $counterpartyB);
        $positionA = $this->positionOf($payload['byCounterparty'], $counterpartyA);
        Assert::assertLessThan($positionA, $positionB, 'sort=income must put B (bigger income) first');

        // Неизвестное значение sort → 422.
        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
            'sort' => 'bogus',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Без обязательных from/to → 422.
        $I->sendGET('/reports/customer-profitability');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // from > to → 422.
        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->today(),
            'to' => $this->daysAgo(30),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Невалидная пагинация → 422.
        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
            'perPage' => 0,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function profitabilityPaginatesRows(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'RUB');
        $counterpartyA = $this->createCounterparty($I, 'Стр А');
        $counterpartyB = $this->createCounterparty($I, 'Стр Б');

        $this->createTransaction($I, $walletId, $counterpartyA, 'income', 100000, $this->today());
        $this->createTransaction($I, $walletId, $counterpartyB, 'income', 100000, $this->today());

        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
            'perPage' => 1,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $payload = json_decode($I->grabResponse(), true)['data'];
        $I->assertCount(1, $payload['byCounterparty']);
        $I->assertSame(1, $payload['perPage']);
        $I->assertSame(1, $payload['page']);
        Assert::assertGreaterThanOrEqual(2, $payload['total']);
        Assert::assertGreaterThanOrEqual(2, $payload['pages']);
        // Итоги считаются по всем контрагентам, а не по странице.
        Assert::assertGreaterThanOrEqual(2, $payload['totals']['customers']);
    }

    public function profitabilityWarnsOnMissingRate(ApiTester $I): void
    {
        // Валюта CHF в проекте нигде не используется: курсов к RUB нет,
        // сумма не пересчитывается и попадает в warnings.
        $walletId = $this->createWallet($I, 'CHF');
        $counterparty = $this->createCounterparty($I, 'Клиент CHF');

        $this->createTransaction($I, $walletId, $counterparty, 'income', 100000, $this->today());

        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
            'baseCurrency' => 'RUB',
            'perPage' => 200,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $payload = json_decode($I->grabResponse(), true)['data'];
        $row = $this->findRow($payload['byCounterparty'], $counterparty);
        $I->assertSame('currency_rate_unavailable', $row['warning']);
        $I->assertSame(0, $row['income']);
        $I->assertNull($row['marginPercent']);

        $chfWarnings = array_filter(
            $payload['warnings'],
            static fn (array $entry): bool => $entry['currency'] === 'CHF',
        );
        Assert::assertNotEmpty($chfWarnings, 'CHF conversion failure must be reported in warnings');
        $chfWarnings = array_values($chfWarnings);
        $I->assertSame('currency_rate_unavailable', $chfWarnings[0]['code']);
        $I->assertSame(100000, $chfWarnings[0]['amount']);
    }

    public function cohortsReturnMatrix(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'RUB');
        $counterpartyA = $this->createCounterparty($I, 'Когорта А');
        $counterpartyB = $this->createCounterparty($I, 'Когорта Б');

        $this->createTransaction($I, $walletId, $counterpartyA, 'income', 800000, $this->today());
        $this->createTransaction($I, $walletId, $counterpartyA, 'expense', 200000, $this->today());
        $this->createTransaction($I, $walletId, $counterpartyB, 'income', 300000, $this->today());

        $I->sendGET('/reports/customer-cohorts');
        $I->seeResponseCodeIs(HttpCode::OK);

        $payload = json_decode($I->grabResponse(), true)['data'];

        $I->assertCount(12, $payload['months']);
        $I->assertSame($this->monthsAgoStart(11), $payload['months'][0]);
        $I->assertSame($this->currentMonthStart(), $payload['months'][11]);
        $I->assertSame($this->today(), $payload['to']);
        $I->assertSame('RUB', $payload['baseCurrency']);
        Assert::assertIsArray($payload['cohorts']);

        // Контрагенты с первой оплатой в этом месяце образуют когорту
        // текущего месяца; чужие тесты могут добавить в неё клиентов,
        // поэтому проверяем нижнюю границу суммы.
        $currentMonth = $this->currentMonthStart();
        $currentMonthCells = array_filter(
            $payload['cohorts'],
            static fn (array $cell): bool => $cell['cohortMonth'] === $currentMonth
                && $cell['month'] === $currentMonth,
        );
        Assert::assertNotEmpty($currentMonthCells, 'current-month cohort must exist');

        $currentMonthCells = array_values($currentMonthCells);
        $cell = $currentMonthCells[0];
        $I->assertGreaterThanOrEqual(1100000, $cell['income']);
        $I->assertGreaterThanOrEqual(1, $cell['newCustomers']);
        $I->assertGreaterThanOrEqual(0, $cell['retentionPercent']);
        $I->assertArrayHasKey('ltv', $cell);
        $I->assertArrayHasKey('margin', $cell);
        $I->assertArrayHasKey('activeCustomers', $cell);
        $I->assertArrayHasKey('retainedCustomers', $cell);
    }

    public function cohortsValidationFails(ApiTester $I): void
    {
        foreach ([['months' => 0], ['months' => 99], ['months' => 'abc']] as $params) {
            $I->sendGET('/reports/customer-cohorts', $params);
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        }
    }

    public function reportsAvailableToManagerAndAccountant(ApiTester $I): void
    {
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/reports/customer-cohorts');
        $I->seeResponseCodeIs(HttpCode::OK);

        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/reports/customer-cohorts');
        $I->seeResponseCodeIs(HttpCode::OK);

        // Возвращаем admin-токен, чтобы _after мог чистить кошельки/контрагентов.
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
    }

    public function reportsRequireAuth(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/reports/customer-profitability', [
            'from' => $this->daysAgo(30),
            'to' => $this->today(),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        $I->sendGET('/reports/customer-cohorts');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, mixed>
     */
    private function findRow(array $rows, int $counterpartyId): array
    {
        foreach ($rows as $row) {
            if (($row['counterpartyId'] ?? null) === $counterpartyId) {
                return $row;
            }
        }

        Assert::fail("Row for counterparty {$counterpartyId} not found in report");
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function positionOf(array $rows, int $counterpartyId): int
    {
        foreach ($rows as $position => $row) {
            if (($row['counterpartyId'] ?? null) === $counterpartyId) {
                return $position;
            }
        }

        Assert::fail("Row for counterparty {$counterpartyId} not found in report");
    }

    private function createWallet(ApiTester $I, string $currency): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'CA-' . bin2hex(random_bytes(4)),
            'currency' => $currency,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->walletIds[] = $id;

        return $id;
    }

    private function createCounterparty(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => $name . '-' . bin2hex(random_bytes(4)),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->counterpartyIds[] = $id;

        return $id;
    }

    private function createTransaction(
        ApiTester $I,
        int $walletId,
        int $counterpartyId,
        string $type,
        int $amount,
        string $date,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => $type,
            'walletId' => $walletId,
            'counterpartyId' => $counterpartyId,
            'amount' => $amount,
            'date' => $date,
            'description' => 'Клиенты ' . bin2hex(random_bytes(3)),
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

    private function currentMonthStart(): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('Y-m-01');
    }

    private function monthsAgoStart(int $months): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone('UTC')))
            ->modify('first day of this month')
            ->modify('-' . $months . ' months')
            ->format('Y-m-01');
    }
}
