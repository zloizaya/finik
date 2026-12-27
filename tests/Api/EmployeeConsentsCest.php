<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class EmployeeConsentsCest
{
    public function managesConsentsAndContacts(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $employeeId = $this->makeEmployee($I);

        $I->sendPOST("/employees/{$employeeId}/consents", [
            'type' => 'personal_data',
            'signedAt' => '2026-01-10',
            'expiresAt' => '2027-01-10',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $consentId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendGET("/employees/{$employeeId}/consents");
        $I->seeResponseContainsJson(['data' => [['id' => $consentId, 'type' => 'personal_data', 'revokedAt' => null]]]);

        $I->sendPOST("/employees/{$employeeId}/consents/{$consentId}/revoke");
        $I->seeResponseCodeIs(HttpCode::OK);
        $revokedAt = (string) ($I->grabDataFromResponseByJsonPath('$.data.revokedAt')[0] ?? '');
        $I->assertNotSame('', $revokedAt);
        $I->sendPOST("/employees/{$employeeId}/consents", ['type' => 'bad', 'signedAt' => '2026-01-10']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST("/employees/{$employeeId}/contacts", [
            'type' => 'emergency',
            'name' => 'Иванов Иван',
            'relation' => 'Брат',
            'phone' => '+79991234567',
            'email' => 'ivan@example.com',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $contactId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendPOST("/employees/{$employeeId}/contacts", [
            'type' => 'family',
            'name' => 'Плохой телефон',
            'phone' => '8 999',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPATCH("/employees/{$employeeId}/contacts/{$contactId}", ['email' => 'new@example.com']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $accountant = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountant);
        $I->sendGET("/employees/{$employeeId}/consents");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/employees/{$employeeId}/contacts");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST("/employees/{$employeeId}/contacts", ['type' => 'emergency', 'name' => 'Нельзя', 'phone' => '+79990000000']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($admin);
        $I->sendDELETE("/employees/{$employeeId}/contacts/{$contactId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/employees/{$employeeId}/consents/{$consentId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function managesPrimaryContact(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $token = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($token);
        $employeeId = $this->makeEmployee($I);

        $I->sendPOST("/employees/{$employeeId}/contacts", [
            'type' => 'emergency',
            'name' => 'Иванов Иван',
            'phone' => '+79991234567',
            'isPrimary' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['isPrimary' => true]]);
        $contact1Id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/employees/{$employeeId}/contacts", [
            'type' => 'family',
            'name' => 'Петров Пётр',
            'phone' => '+79990000001',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['isPrimary' => false]]);
        $contact2Id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/employees/{$employeeId}/contacts", [
            'type' => 'family',
            'name' => 'Неверный флаг',
            'phone' => '+79990000002',
            'isPrimary' => 'yes',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Назначение второго контакта основным снимает признак с первого.
        $I->sendPATCH("/employees/{$employeeId}/contacts/{$contact2Id}", [
            'isPrimary' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $contact2Id, 'isPrimary' => true]]);

        $I->sendGET("/employees/{$employeeId}/contacts");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [
            ['id' => $contact1Id, 'isPrimary' => false],
            ['id' => $contact2Id, 'isPrimary' => true],
        ]]);

        $I->sendDELETE("/employees/{$employeeId}/contacts/{$contact1Id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/employees/{$employeeId}/contacts/{$contact2Id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function makeEmployee(ApiTester $I): int
    {
        $I->sendPOST('/employees', ['fullName' => 'Согласия ' . bin2hex(random_bytes(3)), 'position' => 'Специалист', 'hireDate' => '2026-01-01', 'salary' => 100000]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
