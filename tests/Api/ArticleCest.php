<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class ArticleCest
{
    public function crudFiltersAndRestore(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/articles', [
            'name' => 'АртТест Аренда',
            'type' => 'expense',
            'description' => 'Ежемесячная аренда',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => [
            'name' => 'АртТест Аренда',
            'type' => 'expense',
            'isActive' => true,
            'categoryId' => null,
        ]]);

        $I->sendGET('/articles/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id]]);

        $I->sendGET('/articles?search=АртТест Аренда&type=expense&isActive=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $id, 'name' => 'АртТест Аренда']]]]);

        $I->sendPATCH('/articles/' . $id, ['name' => 'АртТест Аренда офиса', 'isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => 'АртТест Аренда офиса', 'isActive' => false]]);

        $I->sendGET('/articles?search=АртТест Аренда&isActive=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseJsonMatchesJsonPath('$.data.items[?(@.id == ' . $id . ')]');

        $I->sendDELETE('/articles/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/articles/' . $id);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/articles/' . $id . '/restore', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'isActive' => false]]);

        $I->sendDELETE('/articles/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function duplicateNameWithinTypeIsConflict(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/articles', ['name' => 'АртТест Дубль', 'type' => 'income']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/articles', ['name' => 'арттест дубль', 'type' => 'income']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Имя уникально в разрезе типа: расход с тем же именем допустим.
        $I->sendPOST('/articles', ['name' => 'АртТест Дубль', 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $expenseId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE('/articles/' . $id);
        $I->sendDELETE('/articles/' . $expenseId);
    }

    public function categoryTypeMismatchIsUnprocessable(ApiTester $I): void
    {
        $categoryId = $this->createCategory($I, 'АртТест Категория Доход', 'income');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/articles', [
            'name' => 'АртТест Несовпадение',
            'type' => 'expense',
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/articles', [
            'name' => 'АртТест Несуществующая Категория',
            'type' => 'expense',
            'categoryId' => 999_999,
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->deleteCategory($I, $categoryId);
    }

    public function transactionAnalyticsAndIncomeStatementByArticle(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'АртТест Кошелёк');
        $categoryId = $this->createCategory($I, 'АртТест Категория Выручки', 'income');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/articles', [
            'name' => 'АртТест Выручка',
            'type' => 'income',
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $articleId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 70_000,
            'date' => '2031-09-15',
            'categoryId' => $categoryId,
            'articleId' => $articleId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $transactionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => [
            'articleId' => $articleId,
            'articleName' => 'АртТест Выручка',
            'productId' => null,
            'employeeId' => null,
        ]]);

        $I->sendGET('/reports/income-statement?from=2031-09-01&to=2031-09-30&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $found = null;
        foreach ($data['incomeByArticle'] as $row) {
            if ($row['articleId'] === $articleId) {
                $found = $row;
            }
        }
        $I->assertNotNull($found);
        $I->assertSame('АртТест Выручка', $found['articleName']);
        $I->assertSame(70_000, $found['amount']);
        $I->assertArrayHasKey('incomeByCategory', $data);
        $I->assertArrayHasKey('expenseByCategory', $data);

        $I->sendPATCH('/transactions/' . $transactionId, ['articleId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['articleId' => null, 'articleName' => null]]);

        $I->sendDELETE('/transactions/' . $transactionId);
        $I->sendDELETE('/articles/' . $articleId);
        $this->deleteCategory($I, $categoryId);
        $I->sendDELETE('/wallets/' . $walletId);
    }

    public function transactionAnalyticsMismatchIsUnprocessable(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'АртТест Кошелёк Ошибки');
        $incomeCategoryId = $this->createCategory($I, 'АртТест Категория Ошибки', 'income');
        $expenseCategoryId = $this->createCategory($I, 'АртТест Категория Расхода', 'expense');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/articles', [
            'name' => 'АртТест Расходная Статья',
            'type' => 'expense',
            'categoryId' => $expenseCategoryId,
        ]);
        $articleId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 10_000,
            'date' => '2031-10-01',
            'categoryId' => $incomeCategoryId,
            'articleId' => $articleId,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 10_000,
            'date' => '2031-10-01',
            'categoryId' => $incomeCategoryId,
            'articleId' => 999_999,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/articles/' . $articleId);
        $this->deleteCategory($I, $incomeCategoryId);
        $this->deleteCategory($I, $expenseCategoryId);
        $I->sendDELETE('/wallets/' . $walletId);
    }

    public function accountantForbidden(ApiTester $I): void
    {
        $I->sendPOST('/auth/tokens', ['email' => 'accountant@finik.local', 'password' => 'acc123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);

        $I->sendGET('/articles');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendPOST('/auth/tokens', ['email' => 'admin@finik.local', 'password' => 'secret123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);
    }

    private function createWallet(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => $name, 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createCategory(ApiTester $I, string $name, string $type): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => $name, 'type' => $type]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function deleteCategory(ApiTester $I, int $id): void
    {
        $I->sendDELETE('/categories/' . $id);
    }
}
