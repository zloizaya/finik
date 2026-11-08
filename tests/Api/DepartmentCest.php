<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class DepartmentCest
{
    public function crudAndRestore(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/departments', [
            'name' => 'ДепТест Продажи',
            'code' => 'SALES',
            'description' => 'Отдел продаж',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = $this->id($I);
        $I->seeResponseContainsJson(['data' => [
            'name' => 'ДепТест Продажи',
            'code' => 'SALES',
            'isActive' => true,
            'parentId' => null,
        ]]);

        $I->sendGET('/departments/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id]]);

        $I->sendPATCH('/departments/' . $id, ['name' => 'ДепТест Продажи и маркетинг', 'isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => 'ДепТест Продажи и маркетинг', 'isActive' => false]]);

        $I->sendDELETE('/departments/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/departments/' . $id);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/departments/' . $id . '/restore', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'isActive' => false]]);

        $I->sendDELETE('/departments/' . $id);
    }

    public function duplicateNameAndCodeAreConflicts(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/departments', ['name' => 'ДепТест Дубль', 'code' => 'DUP']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = $this->id($I);

        $I->sendPOST('/departments', ['name' => 'дептест дубль']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/departments', ['name' => 'ДепТест Другой', 'code' => 'dup']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/departments/' . $id);
    }

    public function selfParentIsUnprocessable(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/departments', ['name' => 'ДепТест Сам']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = $this->id($I);

        $I->sendPATCH('/departments/' . $id, ['parentId' => $id]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/departments/' . $id);
    }

    public function cycleIsUnprocessable(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/departments', ['name' => 'ДепТест Цикл A']);
        $a = $this->id($I);
        $I->sendPOST('/departments', ['name' => 'ДепТест Цикл B', 'parentId' => $a]);
        $b = $this->id($I);

        $I->sendPATCH('/departments/' . $a, ['parentId' => $b]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/departments/' . $b);
        $I->sendDELETE('/departments/' . $a);
    }

    public function treeNormalizesChildrenOfDeletedParent(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/departments', ['name' => 'ДепТест Родитель']);
        $parent = $this->id($I);
        $I->sendPOST('/departments', ['name' => 'ДепТест Ребёнок', 'parentId' => $parent]);
        $child = $this->id($I);

        $I->sendGET('/departments/tree');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $child, 'parentId' => $parent]]]);

        $I->sendDELETE('/departments/' . $parent);

        $I->sendGET('/departments/tree');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $child, 'parentId' => null]]]);

        $I->sendDELETE('/departments/' . $child);
    }

    public function treeAndListFilter(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/departments', ['name' => 'ДепТест Якорь']);
        $anchor = $this->id($I);
        $I->sendPOST('/departments', ['name' => 'ДепТест Дочерний', 'parentId' => $anchor]);
        $child = $this->id($I);

        $I->sendGET('/departments?search=ДепТест&perPage=100');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $anchor], ['id' => $child]]]]);

        $I->sendGET('/departments?search=ДепТест&isActive=0');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseJsonMatchesJsonPath('$.data.items[?(@.id == ' . $anchor . ')]');

        $I->sendDELETE('/departments/' . $child);
        $I->sendDELETE('/departments/' . $anchor);
    }

    public function transactionsFilteredByDepartment(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'ДепТест Кошелёк');
        $categoryId = $this->createCategory($I, 'ДепТест Категория', 'income');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/departments', ['name' => 'ДепТест Один']);
        $first = $this->id($I);
        $I->sendPOST('/departments', ['name' => 'ДепТест Два']);
        $second = $this->id($I);

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 15_000,
            'date' => '2031-11-01',
            'categoryId' => $categoryId,
            'departmentId' => $first,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $firstTransaction = $this->id($I);
        $I->seeResponseContainsJson(['data' => ['departmentId' => $first]]);

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 25_000,
            'date' => '2031-11-02',
            'categoryId' => $categoryId,
            'departmentId' => $second,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $secondTransaction = $this->id($I);

        $I->sendGET('/transactions?departmentId=' . $first);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $firstTransaction, 'departmentId' => $first]]]]);
        $I->dontSeeResponseJsonMatchesJsonPath('$.data.items[?(@.id == ' . $secondTransaction . ')]');

        $I->sendDELETE('/transactions/' . $firstTransaction);
        $I->sendDELETE('/transactions/' . $secondTransaction);
        $I->sendDELETE('/categories/' . $categoryId);
        $I->sendDELETE('/wallets/' . $walletId);
        $I->sendDELETE('/departments/' . $first);
        $I->sendDELETE('/departments/' . $second);
    }

    public function roleBasedAccess(ApiTester $I): void
    {
        $this->login($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/departments');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/departments', ['name' => 'ДепТест Бухгалтер']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->login($I, 'manager@finik.local', 'mng123');
        $I->sendPOST('/departments', ['name' => 'ДепТест Менеджер']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = $this->id($I);
        $I->sendDELETE('/departments/' . $id);

        $this->login($I, 'admin@finik.local', 'secret123');
    }

    private function id(ApiTester $I): int
    {
        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function login(ApiTester $I, string $email, string $password): void
    {
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);
    }

    private function createWallet(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => $name, 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return $this->id($I);
    }

    private function createCategory(ApiTester $I, string $name, string $type): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => $name, 'type' => $type]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return $this->id($I);
    }
}
