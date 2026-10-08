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

use function base64_decode;
use function bin2hex;
use function dirname;
use function exec;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function random_bytes;
use function str_repeat;
use function strlen;
use function sys_get_temp_dir;
use function unlink;

use const UPLOAD_ERR_OK;

/**
 * Тесты вложений (H1): загрузка, скачивание, список, удаление.
 */
final class AttachmentCest
{
    /** Минимальный валидный PDF-заголовок + тело. */
    private const PDF_CONTENT = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    /** PNG 1×1 (прозрачный). */
    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private const LARGE_FILE_SIZE = 11_534_336;

    /** @var list<string> */
    private array $tempFiles = [];

    /**
     * Заголовки REST-модуля живут между тестами, а сьют шуффлится: без нормализации
     * тест наследует `Content-Type: application/json` от любого прошлого JSON-теста,
     * и multipart-тело уходит с JSON-заголовком (сервер его не разбирает).
     */
    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function uploadPdfToCounterpartySucceeds(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);

        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => $counterpartyId],
            ['file' => $this->file(self::PDF_CONTENT, 'Договор.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'entityType' => 'counterparty',
                'entityId' => $counterpartyId,
                'fileName' => 'Договор.pdf',
                'mimeType' => 'application/pdf',
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data.size');
        $I->seeResponseJsonMatchesJsonPath('$.data.downloadUrl');
    }

    public function uploadPngToCounterpartySucceeds(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);

        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => $counterpartyId],
            ['file' => $this->file((string) base64_decode(self::PNG_BASE64), 'logo.png', 'image/png')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'entityType' => 'counterparty',
                'entityId' => $counterpartyId,
                'fileName' => 'logo.png',
                'mimeType' => 'image/png',
            ],
        ]);
    }

    public function uploadFileToTransactionSucceeds(ApiTester $I): void
    {
        $transactionId = $this->createTransaction($I);

        $this->upload($I,
            ['entityType' => 'transaction', 'entityId' => $transactionId],
            ['file' => $this->file(self::PDF_CONTENT, 'чек.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'entityType' => 'transaction',
                'entityId' => $transactionId,
                'fileName' => 'чек.pdf',
            ],
        ]);
    }

    public function uploadForUnknownEntityReturnsNotFound(ApiTester $I): void
    {
        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => '99999999'],
            ['file' => $this->file(self::PDF_CONTENT, 'doc.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function uploadWithUnknownEntityTypeFails(ApiTester $I): void
    {
        $this->upload($I,
            ['entityType' => 'wallet', 'entityId' => '1'],
            ['file' => $this->file(self::PDF_CONTENT, 'doc.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function uploadWithoutFileFails(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);

        $I->sendPOST('/attachments', ['entityType' => 'counterparty', 'entityId' => $counterpartyId]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function uploadUnsupportedTypeFails(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);

        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => $counterpartyId],
            ['file' => $this->file("\x4d\x5a\x90\x00payload", 'virus.exe', 'application/octet-stream')],
        );
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function uploadTooLargeFileFails(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);

        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => $counterpartyId],
            ['file' => $this->createTempFile('large.txt', str_repeat('a', self::LARGE_FILE_SIZE))],
        );
        $I->seeResponseCodeIs(HttpCode::REQUEST_ENTITY_TOO_LARGE);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function listForEntityReturnsOnlyItsAttachments(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);
        $otherCounterpartyId = $this->createCounterparty($I);

        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => $counterpartyId],
            ['file' => $this->file(self::PDF_CONTENT, 'first.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => $otherCounterpartyId],
            ['file' => $this->file(self::PDF_CONTENT, 'second.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/attachments?entityType=counterparty&entityId=' . $counterpartyId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data.total');
        $I->seeResponseJsonMatchesJsonPath('$.data.items[0].entityId');
        $I->dontSeeResponseContainsJson(['fileName' => 'second.pdf']);
    }

    public function listReturnsPaginationEnvelope(ApiTester $I): void
    {
        $I->sendGET('/attachments?page=1&perPage=5');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data.items');
        $I->seeResponseJsonMatchesJsonPath('$.data.total');
        $I->seeResponseJsonMatchesJsonPath('$.data.page');
        $I->seeResponseJsonMatchesJsonPath('$.data.perPage');
        $I->seeResponseJsonMatchesJsonPath('$.data.pages');
    }

    public function listWithInvalidPaginationFails(ApiTester $I): void
    {
        $I->sendGET('/attachments?page=0&perPage=500');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function downloadReturnsFileContent(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);

        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => $counterpartyId],
            ['file' => $this->file(self::PDF_CONTENT, 'скачанный.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/attachments/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        // `filename*` по RFC 6266 percent-экранируется, поэтому кириллица приходит
        // закодированной (`rawurlencode`), а ASCII-вариант `filename` — как есть.
        $I->seeHttpHeader('Content-Disposition', 'attachment; filename="скачанный.pdf"; filename*=UTF-8\'\'' . rawurlencode('скачанный.pdf'));
        $I->assertStringStartsWith('%PDF-', (string) $I->grabResponse());
    }

    public function downloadUnknownAttachmentReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/attachments/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function deleteRemovesAttachment(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);

        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => $counterpartyId],
            ['file' => $this->file(self::PDF_CONTENT, 'temp.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE('/attachments/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => true]]);

        $I->sendGET('/attachments/' . $id);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function deleteUnknownAttachmentReturnsNotFound(ApiTester $I): void
    {
        $I->sendDELETE('/attachments/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function deleteCounterpartyCascadesAttachments(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);
        $attachmentId = $this->uploadPdf($I, 'counterparty', $counterpartyId);

        $I->sendDELETE('/counterparties/' . $counterpartyId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->assertAttachmentsRemoved($I, 'counterparty', $counterpartyId, $attachmentId);
    }

    public function deleteTransactionCascadesAttachments(ApiTester $I): void
    {
        $transactionId = $this->createTransaction($I);
        $attachmentId = $this->uploadPdf($I, 'transaction', $transactionId);

        $I->sendDELETE('/transactions/' . $transactionId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->assertAttachmentsRemoved($I, 'transaction', $transactionId, $attachmentId);
    }

    public function deleteContractCascadesAttachments(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);
        $contractId = $this->createContract($I, $counterpartyId);
        $attachmentId = $this->uploadPdf($I, 'contract', $contractId);

        $I->sendDELETE('/contracts/' . $contractId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->assertAttachmentsRemoved($I, 'contract', $contractId, $attachmentId);
    }

    public function deleteInvoiceCascadesAttachments(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);
        $invoiceId = $this->createInvoice($I, $counterpartyId);
        $attachmentId = $this->uploadPdf($I, 'invoice', $invoiceId);

        $I->sendDELETE('/invoices/' . $invoiceId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->assertAttachmentsRemoved($I, 'invoice', $invoiceId, $attachmentId);
    }

    public function deleteVatInvoiceCascadesAttachments(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I);
        $vatInvoiceId = $this->createVatInvoice($I, $counterpartyId);
        $attachmentId = $this->uploadPdf($I, 'vat-invoice', $vatInvoiceId);

        $I->sendDELETE('/vat-invoices/' . $vatInvoiceId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->assertAttachmentsRemoved($I, 'vat-invoice', $vatInvoiceId, $attachmentId);
    }

    public function uploadForbiddenForAccountant(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));

        $I->sendGET('/attachments');
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => '1'],
            ['file' => $this->file(self::PDF_CONTENT, 'doc.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function uploadAllowedForManager(ApiTester $I): void
    {
        // `counterparty/create` доступно только admin, поэтому контрагента заводим
        // до переключения на менеджера (иначе фикстура упала бы с 403).
        $counterpartyId = $this->createCounterparty($I);
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $this->upload($I,
            ['entityType' => 'counterparty', 'entityId' => $counterpartyId],
            ['file' => $this->file(self::PDF_CONTENT, 'manager.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
    }

    public function _after(ApiTester $I): void
    {
        foreach ($this->tempFiles as $path) {
            unlink($path);
        }
        $this->tempFiles = [];

        $this->clearAttachments($I);
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    /** Каскад: после удаления владельца список вложений пуст, файл недоступен. */
    private function assertAttachmentsRemoved(ApiTester $I, string $entityType, string $entityId, string $attachmentId): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/attachments', ['entityType' => $entityType, 'entityId' => $entityId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['items' => [], 'total' => 0]]);

        $I->sendGET('/attachments/' . $attachmentId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    private function uploadPdf(ApiTester $I, string $entityType, string $entityId): string
    {
        $this->upload($I,
            ['entityType' => $entityType, 'entityId' => $entityId],
            ['file' => $this->file(self::PDF_CONTENT, 'doc-' . $entityType . '.pdf', 'application/pdf')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createContract(ApiTester $I, string $counterpartyId): string
    {
        $suffix = bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'validTo' => '2026-12-31',
            'amount' => 5000000,
            'currency' => 'RUB',
            'subject' => 'Поставка оборудования',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createInvoice(ApiTester $I, string $counterpartyId): string
    {
        $suffix = bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => 'СЧ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'receivable',
            'issuedAt' => '2026-01-10',
            'amount' => 100000,
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createVatInvoice(ApiTester $I, string $counterpartyId): string
    {
        $suffix = bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/vat-invoices', [
            'number' => 'СФ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'kind' => 'sale',
            'issuedAt' => '2026-09-05',
            'netAmount' => 10000,
            'vatRate' => 22,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /** Удалить все вложения, оставшиеся в общей БД (в т.ч. от упавших сценариев). */
    private function clearAttachments(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/attachments', ['perPage' => 200]);
        foreach ($I->grabDataFromResponseByJsonPath('$.data.items[*].id') as $id) {
            $I->sendDELETE('/attachments/' . $id);
        }
        $I->deleteHeader('Content-Type');
    }

    /**
     * @return array{name: string, type: string, error: int, size: int, tmp_name: string}
     */
    /**
     * multipart-загрузка файла: сбрасываем `Content-Type`, чтобы клиент собрал
     * запрос с boundary, и возвращаем JSON-заголовок для следующих запросов.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $files
     */
    private function upload(ApiTester $I, array $data, array $files): void
    {
        $I->deleteHeader('Content-Type');
        $I->sendPOST('/attachments', $data, $files);
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    private function file(string $contents, string $name, string $type): array
    {
        $path = $this->createTempFile($name, $contents);

        return [
            'name' => $name,
            'type' => $type,
            'error' => UPLOAD_ERR_OK,
            'size' => strlen($contents),
            'tmp_name' => $path,
        ];
    }

    private function createTempFile(string $name, string $contents): string
    {
        $directory = sys_get_temp_dir() . '/finik-attachments';

        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        $path = $directory . '/' . bin2hex(random_bytes(6)) . '-' . $name;
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function createCounterparty(ApiTester $I): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'Контрагент вложений-' . bin2hex(random_bytes(4))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->deleteHeader('Content-Type');

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createTransaction(ApiTester $I): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк вложений-' . bin2hex(random_bytes(4)), 'currency' => 'RUB']);
        $walletId = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/categories?type=income&perPage=1');
        $categoryId = (string) $I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'amount' => 10000,
            'date' => '2026-09-01',
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'description' => 'Тест вложений',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->deleteHeader('Content-Type');

        return (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->deleteHeader('Content-Type');

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
