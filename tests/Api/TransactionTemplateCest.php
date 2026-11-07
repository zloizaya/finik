<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class TransactionTemplateCest
{
    public function crudAndDuplicateName(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Кошелёк шаблонов CRUD');
        $categoryId = $this->createCategory($I, 'Категория шаблона CRUD', 'expense');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transaction-templates', [
            'name' => 'Шаблон CRUD',
            'type' => 'expense',
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'amount' => 12_500,
            'description' => 'Ежемесячный платёж',
            'isShared' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $templateId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/transaction-templates/' . $templateId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            'id' => $templateId,
            'name' => 'Шаблон CRUD',
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 12_500,
            'isShared' => true,
            'vatIncluded' => true,
        ]]);

        $I->sendPATCH('/transaction-templates/' . $templateId, ['name' => 'Шаблон CRUD обновлён']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => 'Шаблон CRUD обновлён']]);

        $I->sendPOST('/transaction-templates', [
            'name' => 'Шаблон CRUD обновлён',
            'type' => 'expense',
            'walletId' => $walletId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/transaction-templates/' . $templateId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/transaction-templates/' . $templateId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->cleanup($I, [], [$categoryId], $walletId);
    }

    public function applyIncomeWithOverrides(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Кошелёк шаблона дохода');
        $categoryId = $this->createCategory($I, 'Категория шаблона дохода', 'income');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transaction-templates', [
            'name' => 'Шаблон дохода',
            'type' => 'income',
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'amount' => 30_000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $templateId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transaction-templates/' . $templateId . '/apply', [
            'amount' => 45_000,
            'date' => '2031-08-12',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $transactionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => [
            'type' => 'income',
            'amount' => 45_000,
            'date' => '2031-08-12',
            'walletId' => $walletId,
        ]]);

        $I->sendDELETE('/transaction-templates/' . $templateId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->cleanup($I, [$transactionId], [$categoryId], $walletId);
    }

    public function applyExpenseUsesTemplateDefaults(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Кошелёк шаблона расхода');
        $categoryId = $this->createCategory($I, 'Категория шаблона расхода', 'expense');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transaction-templates', [
            'name' => 'Шаблон расхода',
            'type' => 'expense',
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'amount' => 8_000,
            'description' => 'Из шаблона',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $templateId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transaction-templates/' . $templateId . '/apply', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $transactionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => [
            'type' => 'expense',
            'amount' => 8_000,
            'description' => 'Из шаблона',
        ]]);

        $I->sendDELETE('/transaction-templates/' . $templateId);
        $this->cleanup($I, [$transactionId], [$categoryId], $walletId);
    }

    public function applyTransfer(ApiTester $I): void
    {
        $fromWalletId = $this->createWallet($I, 'Кошелёк перевода A');
        $toWalletId = $this->createWallet($I, 'Кошелёк перевода B');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transaction-templates', [
            'name' => 'Шаблон перевода',
            'type' => 'transfer',
            'walletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
            'amount' => 20_000,
            'categoryId' => null,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $templateId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transaction-templates/' . $templateId . '/apply', ['date' => '2031-08-20', 'categoryId' => 999]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['type' => 'transfer', 'amount' => -20_000, 'date' => '2031-08-20']]);

        $I->sendDELETE('/transaction-templates/' . $templateId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function invalidTransferAndDeletedTemplate(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Кошелёк невалидного шаблона');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transaction-templates', [
            'name' => 'Плохой перевод',
            'type' => 'transfer',
            'walletId' => $walletId,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/transaction-templates', [
            'name' => 'Удаляемый шаблон',
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $templateId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendDELETE('/transaction-templates/' . $templateId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/transaction-templates/' . $templateId . '/apply', []);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->cleanup($I, [], [], $walletId);
    }

    public function accountantForbidden(ApiTester $I): void
    {
        $I->sendPOST('/auth/tokens', ['email' => 'accountant@finik.local', 'password' => 'acc123']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);

        $I->sendGET('/transaction-templates');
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

    /**
     * @param list<int> $transactionIds
     * @param list<int> $categoryIds
     */
    private function cleanup(ApiTester $I, array $transactionIds, array $categoryIds, int ...$walletIds): void
    {
        foreach ($transactionIds as $id) {
            $I->sendDELETE('/transactions/' . $id);
        }
        foreach ($categoryIds as $id) {
            $I->sendDELETE('/categories/' . $id);
        }
        foreach ($walletIds as $id) {
            $I->sendDELETE('/wallets/' . $id);
        }
    }
}
