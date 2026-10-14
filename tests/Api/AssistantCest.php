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

use function bin2hex;
use function random_bytes;

/**
 * Ассистент-навигатор: `POST /assistant/ask` → {intent, answer, data, sourceEndpoint}.
 *
 * Фикстуры — своя категория/кошелёк/контрагент/операция с уникальным именем,
 * чтобы разбор вопроса и агрегаты не зависели от общих данных БД.
 */
final class AssistantCest
{
    private string $walletId = '';
    private string $categoryId = '';
    private string $counterpartyId = '';
    private string $transactionId = '';
    private string $categoryName = '';
    private string $counterpartyName = '';

    public function _before(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        // Не «Аренда-…»: сид-категория «Аренда» (5 000 000 коп) матчится по
        // подстроке в categoryMatches и перехватывает агрегат (общая БД сидов).
        $this->categoryName = 'OfficeCost-' . $suffix;
        $this->counterpartyName = 'Контрагент-' . $suffix;

        $I->sendPOST('/wallets', ['name' => 'Ассистент ' . $suffix, 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->walletId = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/categories', ['name' => $this->categoryName, 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->categoryId = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/counterparties', ['name' => $this->counterpartyName]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->counterpartyId = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $this->walletId,
            'categoryId' => $this->categoryId,
            'counterpartyId' => $this->counterpartyId,
            'amount' => 100000,
            'date' => $this->today(),
            'description' => 'Ассистент-аренда',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->transactionId = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    public function _after(ApiTester $I): void
    {
        if ($this->transactionId !== '') {
            $I->sendDELETE('/transactions/' . $this->transactionId);
        }
        if ($this->categoryId !== '') {
            $I->sendDELETE('/categories/' . $this->categoryId);
        }
        if ($this->walletId !== '') {
            $I->sendDELETE('/wallets/' . $this->walletId);
        }
        if ($this->counterpartyId !== '') {
            $I->sendDELETE('/counterparties/' . $this->counterpartyId);
        }

        $this->transactionId = '';
        $this->categoryId = '';
        $this->walletId = '';
        $this->counterpartyId = '';
    }

    public function askSpendByCategory(ApiTester $I): void
    {
        $I->sendPOST('/assistant/ask', [
            'question' => 'сколько потратили на ' . mb_strtolower($this->categoryName),
        ]);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'intent' => 'spend_by_category',
                'sourceEndpoint' => '/reports/income-statement',
            ],
        ]);

        $amount = $I->grabDataFromResponseByJsonPath('$.data.data.amount')[0];
        $category = $I->grabDataFromResponseByJsonPath('$.data.data.categoryName')[0];
        $answer = (string) $I->grabDataFromResponseByJsonPath('$.data.answer')[0];

        Assert::assertSame(100000, $amount);
        Assert::assertSame($this->categoryName, $category);
        Assert::assertStringContainsString($this->categoryName, $answer);
    }

    public function askSpendWithoutCategoryReturnsTotal(ApiTester $I): void
    {
        // Раньше отвечал 422 «Не понял вопрос» — категория теперь опциональна.
        $I->sendPOST('/assistant/ask', ['question' => 'сколько потратили за 30 дней']);

        $I->seeResponseCodeIs(HttpCode::OK);

        $payload = json_decode($I->grabResponse(), true);
        Assert::assertIsArray($payload);
        Assert::assertSame('success', $payload['status']);
        Assert::assertSame('spend_by_category', $payload['data']['intent']);
        Assert::assertSame('/reports/income-statement', $payload['data']['sourceEndpoint']);

        $data = $payload['data']['data'];
        Assert::assertNull($data['subject']);
        // Общий итог включает операцию фикстуры (100 000 коп.) плюс данные сидов.
        Assert::assertGreaterThanOrEqual(100000, $data['totalExpense']);
        Assert::assertNotEmpty($data['byCategory']);
        Assert::assertStringContainsString('расходы', $payload['data']['answer']);
    }

    public function askSpendThisMonthQuickChip(ApiTester $I): void
    {
        // Чип на дашборде «Финансовый ассистент».
        $I->sendPOST('/assistant/ask', ['question' => 'Сколько потратили в этом месяце?']);

        $I->seeResponseCodeIs(HttpCode::OK);

        $payload = json_decode($I->grabResponse(), true);
        Assert::assertIsArray($payload);
        Assert::assertSame('spend_by_category', $payload['data']['intent']);

        $data = $payload['data']['data'];
        Assert::assertNull($data['subject']);

        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        Assert::assertSame($today->format('Y-m-01'), $data['period']['from']);
        Assert::assertSame($today->format('Y-m-d'), $data['period']['to']);
    }

    public function askSpendLastMonthReturnsFullCalendarMonth(ApiTester $I): void
    {
        $I->sendPOST('/assistant/ask', ['question' => 'сколько потратили в прошлом месяце']);

        $I->seeResponseCodeIs(HttpCode::OK);

        $payload = json_decode($I->grabResponse(), true);
        Assert::assertIsArray($payload);

        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        Assert::assertSame($today->modify('first day of last month')->format('Y-m-d'), $payload['data']['data']['period']['from']);
        Assert::assertSame($today->modify('last day of last month')->format('Y-m-d'), $payload['data']['data']['period']['to']);
    }

    public function askReceivables(ApiTester $I): void
    {
        $I->sendPOST('/assistant/ask', ['question' => 'кто нам должен?']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['intent' => 'receivables', 'sourceEndpoint' => '/reports/receivables'],
        ]);

        $total = $I->grabDataFromResponseByJsonPath('$.data.data.total')[0];
        Assert::assertIsInt($total);
        Assert::assertGreaterThanOrEqual(0, $total);
    }

    public function askForecast(ApiTester $I): void
    {
        $I->sendPOST('/assistant/ask', ['question' => 'прогноз на месяц']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['intent' => 'forecast', 'sourceEndpoint' => '/reports/cash-flow-forecast'],
        ]);

        $horizon = $I->grabDataFromResponseByJsonPath('$.data.data.horizon')[0];
        $days = $I->grabDataFromResponseByJsonPath('$.data.data.days')[0];
        Assert::assertIsInt($horizon);
        Assert::assertGreaterThanOrEqual(1, $horizon);
        Assert::assertIsArray($days);
        Assert::assertNotEmpty($days);
    }

    public function askTopCounterparties(ApiTester $I): void
    {
        // Диапазон «сегодня..сегодня» — только наши фикстурные операции.
        $today = $this->today();
        $dateRu = implode('.', array_reverse(explode('-', $today)));

        $I->sendPOST('/assistant/ask', [
            'question' => "с {$dateRu} по {$dateRu} топ контрагентов по обороту",
        ]);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['intent' => 'top_counterparties'],
        ]);

        $items = $I->grabDataFromResponseByJsonPath('$.data.data.items')[0];
        /** @var list<array<string, mixed>> $items */

        $found = false;
        foreach ($items as $item) {
            if ((string) ($item['counterpartyId'] ?? '') === $this->counterpartyId) {
                $found = true;
                Assert::assertSame($this->counterpartyName, $item['name']);
                Assert::assertSame(100000, $item['turnover']);
            }
        }
        Assert::assertTrue($found, 'Фикстурный контрагент должен попасть в топ оборота за период');
    }

    public function askAnomalies(ApiTester $I): void
    {
        $I->sendPOST('/assistant/ask', ['question' => 'покажи аномалии за 30 дней']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['intent' => 'anomalies', 'sourceEndpoint' => '/reports/anomalies'],
        ]);

        $summary = $I->grabDataFromResponseByJsonPath('$.data.data.summary')[0];
        Assert::assertIsArray($summary);
        Assert::assertArrayHasKey('anomalies', $summary);
    }

    public function askBalances(ApiTester $I): void
    {
        $I->sendPOST('/assistant/ask', ['question' => 'остатки на кошельках']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['intent' => 'balances', 'sourceEndpoint' => '/wallets'],
        ]);

        $items = $I->grabDataFromResponseByJsonPath('$.data.data.items')[0];
        /** @var list<array<string, mixed>> $items */

        $walletIds = [];
        foreach ($items as $item) {
            $walletIds[] = (string) ($item['walletId'] ?? '');
        }
        Assert::assertContains($this->walletId, $walletIds);
    }

    public function askUnknownQuestionReturnsHintWithIntents(ApiTester $I): void
    {
        $I->sendPOST('/assistant/ask', ['question' => 'что такое инфляция']);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $message = (string) $I->grabDataFromResponseByJsonPath('$.error_message')[0];
        Assert::assertStringContainsString('spend_by_category', $message);
        Assert::assertStringContainsString('интенты', $message);
    }

    public function askMissingQuestionReturnsUnprocessable(ApiTester $I): void
    {
        $I->sendPOST('/assistant/ask', []);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function askShortQuestionReturnsUnprocessable(ApiTester $I): void
    {
        $I->sendPOST('/assistant/ask', ['question' => 'а']);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function askRequiresAuthentication(ApiTester $I): void
    {
        $I->amBearerAuthenticated('invalid-token');
        $I->sendPOST('/assistant/ask', ['question' => 'остатки на кошельках']);

        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function managerCanAsk(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($token);

        $I->sendPOST('/assistant/ask', ['question' => 'остатки на кошельках']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['intent' => 'balances']]);
    }

    public function accountantCanAsk(ApiTester $I): void
    {
        $token = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($token);

        $I->sendPOST('/assistant/ask', ['question' => 'кто нам должен']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['intent' => 'receivables']]);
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
}
