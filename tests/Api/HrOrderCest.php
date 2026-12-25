<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Writer\Word2007 as Word2007Writer;

use const UPLOAD_ERR_OK;

final class HrOrderCest
{
    /** @var list<string> */
    private array $templates = [];

    /** @var list<string> */
    private array $tmpFiles = [];

    public function orderLifecycleAndPdfTemplate(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $employeeId = $this->makeEmployee($I, $admin);

        $I->sendPOST('/hr-orders', ['type' => 'bad']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/hr-orders', [
            'type' => 'hire',
            'number' => 'ПР-ПР-1',
            'date' => '2026-01-15',
            'employeeId' => $employeeId,
            'payload' => ['newPosition' => 'Ведущий специалист', 'newSalary' => 12000000],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['type' => 'hire', 'status' => 'draft', 'employeeId' => $employeeId]]);
        $orderId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/hr-orders?type=hire&employeeId=' . $employeeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $orderId, 'number' => 'ПР-ПР-1']]]]);

        $I->sendPATCH("/hr-orders/{$orderId}", ['number' => 'ПР-ПР-1А']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST("/hr-orders/{$orderId}/sign");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'signed']]);
        $I->sendPATCH("/hr-orders/{$orderId}", ['number' => 'Нельзя']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendDELETE("/hr-orders/{$orderId}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendGET("/hr-orders/{$orderId}/pdf");
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_data' => [
            'code' => 'document_template_missing',
            'documentType' => 'hr-order-hire',
        ]]);

        $templateId = $this->createTemplate($I, 'hr-order-hire', true);
        $inactiveId = $this->createTemplate($I, 'hr-order-hire', false);

        $I->sendGET("/hr-orders/{$orderId}/pdf?templateId={$templateId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        $I->assertStringStartsWith('%PDF', (string) $I->grabResponse());

        $I->sendGET("/hr-orders/{$orderId}/pdf?templateId={$inactiveId}");
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_data' => [
            'code' => 'document_template_not_selectable',
            'documentType' => 'hr-order-hire',
        ]]);

        $I->sendGET("/hr-orders/{$orderId}");
        $I->seeResponseContainsJson(['data' => ['pdfAttachmentId' => $I->grabDataFromResponseByJsonPath('$.data.pdfAttachmentId')[0]]]);

        $I->amBearerAuthenticated($admin);
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function rbacAndDraftCrud(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $employeeId = $this->makeEmployee($I, $admin);

        $I->sendPOST('/hr-orders', [
            'type' => 'vacation',
            'number' => 'ПР-ОТ-1',
            'date' => '2026-06-01',
            'employeeId' => $employeeId,
            'payload' => ['startDate' => '2026-06-10', 'endDate' => '2026-06-24'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $orderId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE("/hr-orders/{$orderId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/hr-orders/{$orderId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/hr-orders', [
            'type' => 'promotion',
            'number' => 'ПР-ПВ-1',
            'date' => '2026-06-02',
            'employeeId' => $employeeId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $accountant = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountant);
        $I->sendGET('/hr-orders?perPage=5');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/hr-orders/{$orderId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->sendPOST('/hr-orders', ['type' => 'hire']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $manager = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($manager);
        $I->sendPOST('/hr-orders', [
            'type' => 'transfer',
            'number' => 'ПР-ПЕР-1',
            'date' => '2026-06-03',
            'employeeId' => $employeeId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->amBearerAuthenticated($admin);
        $I->sendDELETE("/employees/{$employeeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function _after(ApiTester $I): void
    {
        $admin = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($admin);
        foreach ($this->templates as $id) {
            $I->sendDELETE('/document-templates/' . $id);
        }
        $this->templates = [];
        foreach ($this->tmpFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->tmpFiles = [];
    }

    private function createTemplate(ApiTester $I, string $documentType, bool $active): int
    {
        $phpWord = new PhpWord();
        $phpWord->addSection()->addText('Приказ {{document.number}} — {{employee.full_name}}, должность {{order.new_position}}');
        $path = tempnam(sys_get_temp_dir(), 'finik-hr-tpl-');
        $this->tmpFiles[] = $path;
        (new Word2007Writer($phpWord))->save($path);

        $I->deleteHeader('Content-Type');
        $I->sendPOST('/document-templates', [
            'name' => 'Шаблон приказа ' . bin2hex(random_bytes(3)),
            'documentType' => $documentType,
            'isActive' => $active ? '1' : '0',
        ], [
            'file' => [
                'name' => 'template.docx',
                'type' => 'application/msword',
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($path),
                'tmp_name' => $path,
            ],
        ]);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.template.id')[0];
        $this->templates[] = (string) $id;

        return $id;
    }

    private function makeEmployee(ApiTester $I, string $token): int
    {
        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/employees', [
            'fullName' => 'Приказ Тест ' . bin2hex(random_bytes(3)),
            'position' => 'Специалист',
            'hireDate' => '2026-01-01',
            'salary' => 10000000,
            'currency' => 'RUB',
        ]);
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
