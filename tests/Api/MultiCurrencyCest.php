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
use App\Tests\Support\Helper\DemoRateBaseline;
use Codeception\Util\HttpCode;

use function array_column;
use function array_values;
use function dirname;
use function exec;
use function is_array;
use function json_decode;
use function sort;

/**
 * Мультивалютность: переводы между кошельками разных валют
 * (toAmount/toCurrency/rate в обеих ногах) и отчёты с конвертацией в базовую
 * валюту, включая обратный курс и курсовую разницу балансового отчёта.
 * Агрегаты отчётов глобальные, поэтому всё созданное подчищается в `_after`
 * (включая случай обрыва теста) — иначе сироты ломают точные итоги соседних
 * прогонов на общей БД.
 */
final class MultiCurrencyCest
{
    /** @var list<int> */
    private array $createdWallets = [];

    /** @var list<int> */
    private array $createdTransactions = [];

    public function _before(ApiTester $I): void
    {
        // Codeception переиспользует инстанс Cest — обнуляем трекинг каждого теста.
        $this->createdWallets = [];
        $this->createdTransactions = [];
        // Чистая таблица курсов + восстановление демобазы: валютная транзакция
        // сидов иначе остаётся без курса и чужие отчёты (LegalEntity) падают
        // на warnings — независимо от порядка цестов.
        $this->clearRates();
        DemoRateBaseline::restore($I);
    }

    public function _after(ApiTester $I): void
    {
        // Без ассертов: повторные удаления возвращают 404, после успешного
        // сценария очистка уже сделана в теле теста.
        foreach ($this->createdTransactions as $id) {
            $I->sendDELETE('/transactions/' . $id);
        }
        foreach ($this->createdWallets as $id) {
            $I->sendDELETE('/wallets/' . $id);
        }
        $this->createdWallets = [];
        $this->createdTransactions = [];
        $this->clearRates();
        DemoRateBaseline::restore($I);
    }

    public function transferBetweenCurrenciesStoresBothLegs(ApiTester $I): void
    {
        $this->createRate($I, 'USD', 'RUB', 9250, '2026-09-20');
        $usdWalletId = $this->createWallet($I, 'Кошелёк USD F2', 'USD');
        $rubWalletId = $this->createWallet($I, 'Кошелёк RUB F2', 'RUB');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $usdWalletId,
            'amount' => 20000,
            'date' => '2026-09-05',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $incomeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->createdTransactions[] = $incomeId;

        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $usdWalletId,
            'toWalletId' => $rubWalletId,
            'amount' => 10000,
            'toAmount' => 925000,
            'rate' => 9250,
            'date' => '2026-09-10',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                [
                    'walletId' => $usdWalletId,
                    'currency' => 'USD',
                    'amount' => -10000,
                    'toAmount' => 925000,
                    'toCurrency' => 'RUB',
                    'rate' => 9250,
                ],
                [
                    'walletId' => $rubWalletId,
                    'currency' => 'RUB',
                    'amount' => 925000,
                    'toAmount' => -10000,
                    'toCurrency' => 'USD',
                    'rate' => 9250,
                ],
            ],
        ]);

        $outgoingId = (int) $I->grabDataFromResponseByJsonPath('$.data[0].id')[0];
        $incomingId = (int) $I->grabDataFromResponseByJsonPath('$.data[1].id')[0];
        $this->createdTransactions[] = $outgoingId;
        $this->createdTransactions[] = $incomingId;
        $transferGroupId = (int) $I->grabDataFromResponseByJsonPath('$.data[0].transferGroupId')[0];
        $I->assertSame(
            $transferGroupId,
            (int) $I->grabDataFromResponseByJsonPath('$.data[1].transferGroupId')[0],
        );

        $I->sendGET("/wallets/{$usdWalletId}/balance");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['balance' => 10000]]);

        $I->sendGET("/wallets/{$rubWalletId}/balance");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['balance' => 925000]]);

        $I->sendDELETE("/transactions/{$outgoingId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/transactions/{$incomingId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE("/transactions/{$incomeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->cleanupWallet($I, $usdWalletId);
        $this->cleanupWallet($I, $rubWalletId);
    }

    public function transferBetweenCurrenciesRequiresConversionData(ApiTester $I): void
    {
        $usdWalletId = $this->createWallet($I, 'Кошелёк USD без курса', 'USD');
        $rubWalletId = $this->createWallet($I, 'Кошелёк RUB без курса', 'RUB');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $usdWalletId,
            'toWalletId' => $rubWalletId,
            'amount' => 10000,
            'date' => '2026-09-10',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/transactions?walletId=' . $usdWalletId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [], 'total' => 0]]);

        $this->cleanupWallet($I, $usdWalletId);
        $this->cleanupWallet($I, $rubWalletId);
    }

    public function transferBetweenCurrenciesRejectsInconsistentRate(ApiTester $I): void
    {
        $usdWalletId = $this->createWallet($I, 'Кошелёк USD неверный курс', 'USD');
        $rubWalletId = $this->createWallet($I, 'Кошелёк RUB неверный курс', 'RUB');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $usdWalletId,
            'toWalletId' => $rubWalletId,
            'amount' => 10000,
            'toAmount' => 925000,
            'rate' => 10000,
            'date' => '2026-09-10',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/transactions?walletId=' . $usdWalletId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [], 'total' => 0]]);

        $this->cleanupWallet($I, $usdWalletId);
        $this->cleanupWallet($I, $rubWalletId);
    }

    public function transferWithinSameCurrencyRejectsConversionData(ApiTester $I): void
    {
        $fromWalletId = $this->createWallet($I, 'Кошелёк RUB исходящий F2', 'RUB');
        $toWalletId = $this->createWallet($I, 'Кошелёк RUB получающий F2', 'RUB');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
            'amount' => 10000,
            'toAmount' => 10000,
            'rate' => 100,
            'date' => '2026-09-10',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/transactions?walletId=' . $fromWalletId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [], 'total' => 0]]);

        $this->cleanupWallet($I, $fromWalletId);
        $this->cleanupWallet($I, $toWalletId);
    }

    public function incomeStatementConvertsToBaseCurrency(ApiTester $I): void
    {
        // Период 2031-03 свободен от операций других сценариев (балансовый отчёт
        // использует 2031-02, чтобы упавший тест не ломал соседний): агрегаты отчёта
        // глобальные, а курс операции берётся на дату операции, поэтому курс
        // должен быть не позже самой ранней операции периода.
        $this->createRate($I, 'USD', 'RUB', 9250, '2031-03-01');
        $usdWalletId = $this->createWallet($I, 'Кошелёк USD P&L F2', 'USD');
        $rubWalletId = $this->createWallet($I, 'Кошелёк RUB P&L F2', 'RUB');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $usdWalletId,
            'amount' => 20000,
            'date' => '2031-03-05',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $usdIncomeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->createdTransactions[] = $usdIncomeId;

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $rubWalletId,
            'amount' => 1850000,
            'date' => '2031-03-06',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $rubIncomeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->createdTransactions[] = $rubIncomeId;

        $I->sendGET('/reports/income-statement?from=2031-03-01&to=2031-03-31&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'baseCurrency' => 'RUB',
                'income' => 3700000,
                'expense' => 0,
                'profit' => 3700000,
            ],
        ]);

        $I->sendGET('/reports/income-statement?from=2031-03-01&to=2031-03-31&baseCurrency=USD');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'baseCurrency' => 'USD',
                'income' => 40000,
                'profit' => 40000,
            ],
        ]);

        $I->sendGET('/reports/cash-flow?from=2031-03-01&to=2031-03-31&baseCurrency=USD');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'baseCurrency' => 'USD',
                'netChange' => 40000,
            ],
        ]);

        $I->sendDELETE("/transactions/{$usdIncomeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/transactions/{$rubIncomeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->cleanupWallet($I, $usdWalletId);
        $this->cleanupWallet($I, $rubWalletId);
    }

    public function balanceSheetReportsExchangeDifference(ApiTester $I): void
    {
        // Период 2031-02 свободен от чужих операций, а курсы датированы так, чтобы
        // покрыть и дату операции, и дату отчёта.
        $this->createRate($I, 'USD', 'RUB', 9250, '2031-02-01');
        $usdWalletId = $this->createWallet($I, 'Кошелёк USD баланс F2', 'USD');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $usdWalletId,
            'amount' => 20000,
            'date' => '2031-02-05',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $incomeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->createdTransactions[] = $incomeId;

        $rubWalletId = $this->createWallet($I, 'Кошелёк RUB баланс F2', 'RUB');
        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $usdWalletId,
            'toWalletId' => $rubWalletId,
            'amount' => 10000,
            'toAmount' => 925000,
            'rate' => 9250,
            'date' => '2031-02-10',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $outgoingId = (int) $I->grabDataFromResponseByJsonPath('$.data[0].id')[0];
        $this->createdTransactions[] = $outgoingId;

        $rateId = $this->createRate($I, 'USD', 'RUB', 9500, '2031-02-20');

        $I->sendGET('/reports/balance-sheet?asOf=2031-02-28');
        $I->seeResponseCodeIs(HttpCode::OK);

        // Отчёт агрегирует ВСЕ кошельки, поэтому точные суммы зависят от чужих
        // данных: проверяем кошелёк сценария и самосогласованность отчёта.
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'asOf' => '2031-02-28',
                'baseCurrency' => 'RUB',
                'wallets' => [
                    [
                        'id' => $usdWalletId,
                        'currency' => 'USD',
                        'balance' => 10000,
                        'balanceBase' => 950000,
                        'rate' => 9500,
                        'historicalCost' => 925000,
                    ],
                    ['id' => $rubWalletId, 'currency' => 'RUB', 'balance' => 925000],
                ],
            ],
        ]);

        $data = json_decode((string) $I->grabResponse(), true);
        $I->assertIsArray($data);
        $assets = (int) $data['data']['assets'];
        $equity = (int) $data['data']['equity'];
        $exchangeDifference = (int) $data['data']['exchangeDifference'];
        $balanceBaseSum = 0;
        $historicalCostSum = 0;
        $byCurrency = [];
        foreach ($data['data']['wallets'] as $wallet) {
            $balanceBaseSum += (int) $wallet['balanceBase'];
            $historicalCostSum += (int) $wallet['historicalCost'];
            $currency = (string) $wallet['currency'];
            $byCurrency[$currency] = ($byCurrency[$currency] ?? 0) + (int) $wallet['balance'];
        }

        // assets = Σ balanceBase; equity = assets (обязательств нет);
        // exchangeDifference = assets − Σ historicalCost.
        $I->assertSame($balanceBaseSum, $assets);
        $I->assertSame($assets, $equity);
        $I->assertSame($assets - $historicalCostSum, $exchangeDifference);

        // assetsByCurrency совпадает с суммой остатков кошельков по валютам.
        $reported = [];
        foreach ($data['data']['assetsByCurrency'] as $row) {
            $reported[(string) $row['currency']] = (int) $row['amount'];
        }
        foreach ($byCurrency as $currency => $amount) {
            $I->assertSame($amount, $reported[$currency] ?? null, 'assetsByCurrency.' . $currency);
        }
        // Курсовая разница кошелька сценария (10 000 USD по 95,00 против
        // исторических 92,50) уже проверена полями balanceBase/historicalCost выше;
        // глобальный exchangeDifference дополнительно включает чужие кошельки,
        // поэтому он проверяется только на самосогласованность выше.

        $I->sendDELETE("/transactions/{$outgoingId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/transactions/{$incomeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/currency/rates/{$rateId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->cleanupWallet($I, $usdWalletId);
        $this->cleanupWallet($I, $rubWalletId);
    }

    public function reportWarnsWhenRateUnavailable(ApiTester $I): void
    {
        // Период 2020-01: раньше любой демобазы (курсы сидов датированы 2026+),
        // поэтому «отсутствие курса» здесь не зависит от восстановленной базы.
        $usdWalletId = $this->createWallet($I, 'Кошелёк USD без курса P&L', 'USD');
        $rubWalletId = $this->createWallet($I, 'Кошелёк RUB P&L без курса', 'RUB');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $usdWalletId,
            'amount' => 20000,
            'date' => '2020-01-05',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $incomeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->createdTransactions[] = $incomeId;

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $rubWalletId,
            'amount' => 50000,
            'date' => '2020-01-06',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $rubIncomeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->createdTransactions[] = $rubIncomeId;

        // Отчёт считается по доступным курсам: непересчитанная сумма не входит
        // в итог, но перечислена в warnings.
        $I->sendGET('/reports/income-statement?from=2020-01-01&to=2020-01-31&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'baseCurrency' => 'RUB',
                'income' => 50000,
                'profit' => 50000,
            ],
        ]);
        $I->assertSame(
            [
                [
                    'code' => 'currency_rate_unavailable',
                    'currency' => 'USD',
                    'baseCurrency' => 'RUB',
                    'date' => '2020-01-05',
                    'amount' => 20000,
                    'itemsCount' => 1,
                    'truncated' => false,
                ],
            ],
            $this->warnings($I),
        );

        $I->sendGET('/reports/cash-flow?from=2020-01-01&to=2020-01-31&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['netChange' => 50000]]);
        $I->assertSame('USD', $this->warnings($I)[0]['currency'] ?? null);

        // Балансовый отчёт: остаток кошелька в базовой валюте нулевой, курсовая
        // разница не считается (null), пропуск — в warnings.
        $I->sendGET('/reports/balance-sheet?asOf=2020-01-31&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = json_decode($I->grabResponse(), true);
        $I->assertIsArray($data);
        $I->assertNull($data['data']['exchangeDifference']);
        $I->assertSame(
            ['balance' => 20000, 'balanceBase' => 0],
            $this->walletRow($I, $usdWalletId),
        );
        $I->assertNotEmpty($this->warnings($I));

        // Базовая валюта в корректном формате, но курсов к ней нет: отчёт 200
        // с предупреждениями по каждой незакрытой паре, а не 422.
        $I->sendGET('/reports/income-statement?from=2020-01-01&to=2020-01-31&baseCurrency=ZZZ');
        $I->seeResponseCodeIs(HttpCode::OK);
        $currencies = array_column($this->warnings($I), 'currency');
        sort($currencies);
        $I->assertSame(['RUB', 'USD'], $currencies);

        // С курсом предупреждений нет, сумма попадает в итог.
        $this->createRate($I, 'USD', 'RUB', 9250, '2020-01-01');
        $I->sendGET('/reports/income-statement?from=2020-01-01&to=2020-01-31&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['income' => 1900000, 'profit' => 1900000, 'warnings' => []],
        ]);

        $I->sendGET('/reports/balance-sheet?asOf=2020-01-31&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = json_decode($I->grabResponse(), true);
        $I->assertIsArray($data);
        $I->assertIsInt($data['data']['exchangeDifference']);
        $I->assertSame(1850000, $this->walletRow($I, $usdWalletId)['balanceBase'] ?? null);
        $I->assertSame([], $this->warnings($I));

        $I->sendDELETE("/transactions/{$incomeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/transactions/{$rubIncomeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->cleanupWallet($I, $usdWalletId);
        $this->cleanupWallet($I, $rubWalletId);
    }

    /**
     * Строка кошелька в последнем балансовом отчёте: остаток в исходной валюте
     * и в базовой.
     *
     * @return array{balance: int, balanceBase: int}
     */
    private function walletRow(ApiTester $I, int $walletId): array
    {
        $decoded = json_decode($I->grabResponse(), true);
        foreach (is_array($decoded) ? ($decoded['data']['wallets'] ?? []) : [] as $wallet) {
            if ((int) $wallet['id'] === $walletId) {
                return ['balance' => (int) $wallet['balance'], 'balanceBase' => (int) $wallet['balanceBase']];
            }
        }

        return ['balance' => -1, 'balanceBase' => -1];
    }

    /**
     * Предупреждения текущего ответа: список `warnings` из `data`.
     *
     * @return list<array{code: string, currency: string, baseCurrency: string, date: string, amount: int, itemsCount: int, truncated: bool}>
     */
    private function warnings(ApiTester $I): array
    {
        $decoded = json_decode($I->grabResponse(), true);
        if (!is_array($decoded) || !isset($decoded['data']['warnings'])) {
            return [];
        }

        /** @var list<array{code: string, currency: string, baseCurrency: string, date: string, amount: int, itemsCount: int, truncated: bool}> $warnings */
        $warnings = array_values($decoded['data']['warnings']);

        return $warnings;
    }

    private function createWallet(ApiTester $I, string $name, string $currency): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => $name, 'currency' => $currency]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->createdWallets[] = $walletId;

        return $walletId;
    }

    private function createRate(
        ApiTester $I,
        string $currency,
        string $baseCurrency,
        int $rate,
        string $rateDate,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/currency/rates', [
            'currency' => $currency,
            'baseCurrency' => $baseCurrency,
            'rate' => $rate,
            'rateDate' => $rateDate,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function cleanupWallet(ApiTester $I, int $walletId): void
    {
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function clearRates(): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii currency:rates:clear 2>&1');
    }
}
