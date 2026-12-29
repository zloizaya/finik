<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function array_filter;
use function array_values;
use function bin2hex;
use function escapeshellarg;
use function exec;
use function file_put_contents;
use function is_file;
use function json_decode;
use function random_bytes;
use function random_int;
use function strlen;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const UPLOAD_ERR_OK;

/**
 * HTML-шаблоны документов: встроенные бланки счёта/акта, загрузка и
 * активация пользовательского HTML, проверка безопасности и рендер PDF.
 */
final class DocumentTemplateHtmlCest
{
    /** @var list<string> */
    private array $tempFiles = [];

    /** @var list<string> */
    private array $createdTemplateIds = [];

    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function _after(ApiTester $I): void
    {
        foreach ($this->createdTemplateIds as $id) {
            $I->deleteHeader('Content-Type');
            $I->sendDELETE('/document-templates/' . $id);
            $I->haveHttpHeader('Content-Type', 'application/json');
        }
        $this->createdTemplateIds = [];

        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->tempFiles = [];

        $this->restoreBuiltinDefaults($I);
    }

    public function builtInHtmlDefaultsAreActiveAndRenderInvoiceQrAndActPdf(ApiTester $I): void
    {
        $invoiceTemplateId = $this->ensureBuiltinActive($I, 'invoice', 'invoice-qr.html');
        $actTemplateId = $this->ensureBuiltinActive($I, 'act', 'act.html');

        $I->sendGET('/document-templates/' . $invoiceTemplateId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'documentType' => 'invoice',
                'fileName' => 'invoice-qr.html',
                'mimeType' => 'text/html',
                'isActive' => true,
            ],
        ]);

        $I->sendGET('/document-templates/' . $actTemplateId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'documentType' => 'act',
                'fileName' => 'act.html',
                'mimeType' => 'text/html',
                'isActive' => true,
            ],
        ]);

        $invoiceId = $this->createInvoiceWithItem($I);

        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        $pdf = (string) $I->grabResponse();
        Assert::assertStringStartsWith('%PDF-', $pdf);
        Assert::assertGreaterThan(1000, strlen($pdf));
        Assert::assertStringContainsString('/Subtype /Image', $pdf, 'Встроенный счёт должен содержать QR-изображение.');

        $I->sendGET('/invoices/' . $invoiceId . '/act/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        $actPdf = (string) $I->grabResponse();
        Assert::assertStringStartsWith('%PDF-', $actPdf);
        Assert::assertGreaterThan(1000, strlen($actPdf));
    }

    public function uploadHtmlActivateRenderAndDeactivatePreviousWithoutDeleting(ApiTester $I): void
    {
        $builtinId = $this->ensureBuiltinActive($I, 'invoice', 'invoice-qr.html');

        $html = '<!doctype html><html><head><meta charset="utf-8">'
            . '<style>body { font-family: dejavusans; } table { width: 100%; }</style></head><body>'
            . '<h1>HTML-счёт {{document.number}}</h1>'
            . '{{#forPDF}}<div>PDF {{legal_entity.name}} / {{counterparty.name}}</div>{{/forPDF}}'
            . '{{^forPRINT}}<div>Не для печати</div>{{/forPRINT}}'
            . '{{#forPRINT}}<div>PRINT</div>{{/forPRINT}}'
            . '<div class="qr"><img src="{{invoice.qr_code}}" width="80" height="80" alt="QR"></div>'
            . '{{invoice.items_table_extended}}'
            . '<div>{{amount.total}} / {{amount.vat}} / {{tax.vat_title}} / {{tax.vat_label}}</div>'
            . '<div>{{#legal_entity.inn}}ИНН {{legal_entity.inn}}{{/legal_entity.inn}}</div>'
            . '</body></html>';

        $this->upload($I,
            ['name' => 'HTML счёт ' . $this->suffix(), 'documentType' => 'invoice', 'isActive' => '1'],
            ['file' => $this->file($html, 'invoice.html', 'text/html')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'template' => [
                    'documentType' => 'invoice',
                    'mimeType' => 'text/html',
                    'isActive' => true,
                ],
                'unknownPlaceholders' => [],
                'withoutPlaceholders' => false,
            ],
        ]);
        $customId = (string) $I->grabDataFromResponseByJsonPath('$.data.template.id')[0];
        $this->createdTemplateIds[] = $customId;

        // Прежний активный (встроенный) шаблон деактивирован, но не удалён.
        $I->sendGET('/document-templates/' . $builtinId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['isActive' => false]]);

        $invoiceId = $this->createInvoiceWithItem($I);
        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $body = (string) $I->grabResponse();
        Assert::assertStringStartsWith('%PDF-', $body);
        Assert::assertGreaterThan(1000, strlen($body));

        // Явный выбор неактивного встроенного шаблона даёт 422.
        $I->sendGET('/invoices/' . $invoiceId . '/pdf?templateId=' . $builtinId);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson([
            'error_data' => [
                'code' => 'document_template_not_selectable',
                'documentType' => 'invoice',
            ],
        ]);
    }

    public function uploadHtmlRejectsUnsafeMarkupAndReportsUnknownPlaceholders(ApiTester $I): void
    {
        $unsafeCases = [
            '<html><body><script>alert(1)</script></body></html>',
            '<html><body><div onclick="alert(1)">x</div></body></html>',
            '<html><body><img src="https://evil.test/a.png"></body></html>',
            '<html><body><iframe src="https://evil.test"></iframe></body></html>',
            '<html><head><style>@import url("https://evil.test/a.css");</style></head><body></body></html>',
        ];

        foreach ($unsafeCases as $index => $html) {
            $this->upload($I,
                ['name' => 'Опасный HTML ' . $index . ' ' . $this->suffix(), 'documentType' => 'invoice'],
                ['file' => $this->file($html, 'bad.html', 'text/html')],
                HttpCode::UNPROCESSABLE_ENTITY,
            );
            $I->seeResponseContainsJson(['status' => 'failed']);
        }

        $unknownHtml = '<html><body>{{no.such.key}}{{#forPDF}}ok{{/forPDF}}</body></html>';
        $this->upload($I,
            ['name' => 'HTML с неизвестным ключом ' . $this->suffix(), 'documentType' => 'invoice'],
            ['file' => $this->file($unknownHtml, 'invoice.htm', 'text/html')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'template' => ['mimeType' => 'text/html'],
                'unknownPlaceholders' => ['no.such.key'],
                'withoutPlaceholders' => false,
            ],
        ]);
        $id = (string) $I->grabDataFromResponseByJsonPath('$.data.template.id')[0];
        $this->createdTemplateIds[] = $id;
    }

    public function htmlPdfMissingAndMultipleActiveTemplatesReturn422(ApiTester $I): void
    {
        $invoiceId = $this->createInvoiceWithItem($I);

        // Нет активного шаблона -> document_template_missing.
        $this->deactivateActiveTemplates($I, 'invoice');
        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson([
            'error_data' => [
                'code' => 'document_template_missing',
                'documentType' => 'invoice',
            ],
        ]);

        // Два активных шаблона (нарушение инварианта в БД) -> document_template_ambiguous.
        $firstId = $this->ensureBuiltinActive($I, 'invoice', 'invoice-qr.html');
        $secondId = $this->createInactiveHtmlTemplate($I, 'invoice');
        $this->setActiveInDatabase($I, (int) $secondId, true);

        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson([
            'error_data' => [
                'code' => 'document_template_ambiguous',
                'documentType' => 'invoice',
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.error_data.availableTemplates');

        // Возвращаем инвариант: активация первого гасит второй.
        $I->sendPATCH('/document-templates/' . $firstId, ['isActive' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/document-templates/' . $secondId);
        $I->seeResponseContainsJson(['data' => ['isActive' => false]]);
    }

    public function docxTemplateRegressionStillRendersInvoicePdf(ApiTester $I): void
    {
        $phpWord = new \PhpOffice\PhpWord\PhpWord();
        $phpWord->addSection()->addText('DOCX {{document.number}}');
        $path = $this->tempPath('template.docx');
        (new \PhpOffice\PhpWord\Writer\Word2007($phpWord))->save($path);
        $contents = (string) file_get_contents($path);

        $this->upload($I,
            ['name' => 'DOCX регресс ' . $this->suffix(), 'documentType' => 'invoice', 'isActive' => '1'],
            ['file' => $this->file($contents, 'template.docx', 'application/msword')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $docxId = (string) $I->grabDataFromResponseByJsonPath('$.data.template.id')[0];
        $this->createdTemplateIds[] = $docxId;

        $invoiceId = $this->createInvoiceWithItem($I);
        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $body = (string) $I->grabResponse();
        Assert::assertStringStartsWith('%PDF-', $body);
    }

    private function ensureBuiltinActive(ApiTester $I, string $documentType, string $fileName): string
    {
        $id = $this->findBuiltinId($I, $documentType, $fileName);
        Assert::assertNotNull($id, "Встроенный шаблон {$fileName} не найден в БД/API.");

        $I->sendGET('/document-templates/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $card = json_decode((string) $I->grabResponse(), true)['data'] ?? [];
        if (!($card['isActive'] ?? false)) {
            $I->sendPATCH('/document-templates/' . $id, ['isActive' => true]);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
        $I->haveHttpHeader('Content-Type', 'application/json');

        return (string) $id;
    }

    private function restoreBuiltinDefaults(ApiTester $I): void
    {
        foreach ([['invoice', 'invoice-qr.html'], ['act', 'act.html']] as [$type, $fileName]) {
            $id = $this->findBuiltinId($I, $type, $fileName);
            if ($id === null) {
                continue;
            }
            $I->sendPATCH('/document-templates/' . $id, ['isActive' => true]);
            $I->haveHttpHeader('Content-Type', 'application/json');
        }
    }

    private function findBuiltinId(ApiTester $I, string $documentType, string $fileName): ?string
    {
        $I->sendGET('/document-templates?documentType=' . $documentType . '&perPage=200');
        $items = json_decode((string) $I->grabResponse(), true)['data']['items'] ?? [];
        $I->haveHttpHeader('Content-Type', 'application/json');

        foreach ($items as $item) {
            if (($item['fileName'] ?? '') === $fileName && ($item['mimeType'] ?? '') === 'text/html') {
                return (string) $item['id'];
            }
        }

        return null;
    }

    private function deactivateActiveTemplates(ApiTester $I, string $documentType): void
    {
        $I->sendGET('/document-templates?documentType=' . $documentType . '&isActive=1&perPage=200');
        $items = json_decode((string) $I->grabResponse(), true)['data']['items'] ?? [];
        foreach ($items as $item) {
            $I->sendPATCH('/document-templates/' . $item['id'], ['isActive' => false]);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    private function createInactiveHtmlTemplate(ApiTester $I, string $documentType): string
    {
        $this->upload($I,
            [
                'name' => 'HTML доп. ' . $this->suffix(),
                'documentType' => $documentType,
                'isActive' => '0',
            ],
            ['file' => $this->file('<html><body>{{document.number}}</body></html>', 'extra.html', 'text/html')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (string) $I->grabDataFromResponseByJsonPath('$.data.template.id')[0];
        $this->createdTemplateIds[] = $id;

        return $id;
    }

    private function setActiveInDatabase(ApiTester $I, int $templateId, bool $active): void
    {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            (string) (getenv('DB_HOST') ?: 'db'),
            (string) (getenv('DB_PORT') ?: '5432'),
            (string) (getenv('POSTGRES_DB') ?: 'finance_test'),
        );
        $user = (string) (getenv('POSTGRES_USER') ?: 'finance');
        $password = (string) (getenv('POSTGRES_PASSWORD') ?: 'finance');

        $code = 'require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';'
            . '$pdo = new PDO(' . var_export($dsn, true) . ', ' . var_export($user, true) . ', ' . var_export($password, true) . ');'
            . '$st = $pdo->prepare("UPDATE document_templates SET is_active = :a WHERE id = :id");'
            . '$st->execute(["a" => ' . ($active ? 'true' : 'false') . ', "id" => ' . $templateId . ']);';
        $output = [];
        $exitCode = 0;
        exec('php -r ' . escapeshellarg($code), $output, $exitCode);
        Assert::assertSame(0, $exitCode, 'Не удалось изменить активность шаблона в БД: ' . implode("\n", $output));
    }

    private function createInvoiceWithItem(ApiTester $I): string
    {
        $suffix = $this->suffix();
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

        $I->sendPOST('/counterparties', [
            'name' => 'Контрагент HTML-' . $suffix,
            'inn' => $inn,
            'kpp' => '770101001',
            'directorName' => 'Петров П.П.',
            'directorStatus' => 'Директор',
            'directorBasis' => 'Устава',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'directorName' => 'Петров П.П.',
                'directorStatus' => 'Директор',
                'directorBasis' => 'Устава',
            ],
        ]);
        $counterpartyId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/invoices', [
            'number' => 'HTML-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-09-05',
            'dueAt' => '2026-09-30',
            'amount' => 250000,
            'description' => 'Услуги по договору',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/invoices/' . $invoiceId . '/items', [
            'name' => 'Товар HTML',
            'quantity' => '2',
            'price' => 125000,
            'unit' => 'шт',
            'vatRate' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (string) $invoiceId;
    }

    /**
     * @param array<string, string> $data
     * @param array<string, array<string, string|int>> $files
     */
    private function upload(ApiTester $I, array $data, array $files, int $code = HttpCode::CREATED): void
    {
        $I->deleteHeader('Content-Type');
        $I->sendPOST('/document-templates', $data, $files);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->seeResponseCodeIs($code);
    }

    /**
     * @return array{name: string, type: string, error: int, size: int, tmp_name: string}
     */
    private function file(string $contents, string $name, string $type): array
    {
        $path = $this->tempPath($name);
        file_put_contents($path, $contents);

        return [
            'name' => $name,
            'type' => $type,
            'error' => UPLOAD_ERR_OK,
            'size' => strlen($contents),
            'tmp_name' => $path,
        ];
    }

    private function tempPath(string $name): string
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-api-html-template-');
        $this->tempFiles[] = $path;

        return $path;
    }

    private function suffix(): string
    {
        return bin2hex(random_bytes(4));
    }
}
