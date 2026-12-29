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
use PHPUnit\Framework\Assert;

use function array_column;
use function array_map;
use function array_merge;
use function base64_decode;
use function bin2hex;
use function dirname;
use function exec;
use function file_put_contents;
use function http_build_query;
use function in_array;
use function is_dir;
use function is_file;
use function json_decode;
use function json_encode;
use function mkdir;
use function random_bytes;
use function str_repeat;
use function strlen;
use function sys_get_temp_dir;
use function unlink;

use const JSON_UNESCAPED_UNICODE;
use const UPLOAD_ERR_OK;

/**
 * Приёмки товаров на склад: CRUD, проведение, нумерация, экспорт, вложения и RBAC.
 */
final class StockReceiptCest
{
    private const PDF_CONTENT = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    private const LARGE_FILE_SIZE = 11_534_336;

    /** @var list<string> */
    private array $tempFiles = [];

    public function _after(ApiTester $I): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        $this->tempFiles = [];

        // Вложения не каскадируются с приёмкой — удаляем до очистки складов.
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->sendGET('/attachments', ['entityType' => 'stock-receipt', 'perPage' => 200]);
        foreach ($I->grabDataFromResponseByJsonPath('$.data.items[*].id') as $id) {
            $I->sendDELETE('/attachments/' . $id);
        }

        exec('php ' . dirname(__DIR__, 2) . '/yii inventory:clear 2>&1');
    }

    public function draftCreateUpdateViewListAndDelete(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I);
        $product1 = $this->makeProduct($I, ['costPrice' => 9999]);
        $product2 = $this->makeProduct($I, ['costPrice' => 8888]);
        $number = 'ПР-D-' . strtoupper(bin2hex(random_bytes(4)));

        $created = $this->createReceipt($I, $warehouseId, [
            [
                'productId' => $product1,
                'quantity' => 2,
                'unitCost' => 10000,
                'vatRate' => 20,
                'series' => 'S-1',
                'expiresAt' => '2028-12-31',
            ],
            [
                'productId' => $product2,
                'quantity' => 3,
                'unitCost' => 5000,
                'vatRate' => 10,
            ],
        ], [
            'number' => $number,
            'date' => '2027-01-10',
            'comment' => 'Первичный комментарий',
        ]);

        Assert::assertSame($number, $created['number']);
        Assert::assertSame('draft', $created['status']);
        Assert::assertSame('2027-01-10', $created['date']);
        Assert::assertSame($warehouseId, (int) $created['warehouseId']);
        Assert::assertSame('Первичный комментарий', $created['comment']);
        Assert::assertSame(5, $created['totalQuantity']);
        Assert::assertSame(35000, $created['totalAmount']);
        Assert::assertSame(5500, $created['totalVat']);
        Assert::assertCount(2, $created['items']);

        $firstItem = $created['items'][0];
        Assert::assertSame($product1, (int) $firstItem['productId']);
        Assert::assertSame(2, $firstItem['quantity']);
        Assert::assertSame(10000, $firstItem['unitCost']);
        Assert::assertSame(20, $firstItem['vatRate']);
        Assert::assertSame(20000, $firstItem['amount']);
        Assert::assertSame(4000, $firstItem['vatAmount']);
        Assert::assertSame('S-1', $firstItem['series']);
        Assert::assertSame('2028-12-31', $firstItem['expiresAt']);

        $secondItem = $created['items'][1];
        Assert::assertSame($product2, (int) $secondItem['productId']);
        Assert::assertSame(15000, $secondItem['amount']);
        Assert::assertSame(1500, $secondItem['vatAmount']);

        $id = (int) $created['id'];

        $I->sendGET('/stock/receipts/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $view = $this->data($I);
        Assert::assertIsArray($view);
        Assert::assertSame($number, $view['number']);
        Assert::assertSame('draft', $view['status']);
        Assert::assertCount(2, $view['items']);

        // Обновление комментария и состава позиций пересчитывает итоги.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/stock/receipts/' . $id, [
            'comment' => 'Обновлённый комментарий',
            'items' => [[
                'productId' => $product1,
                'quantity' => 4,
                'unitCost' => 1250,
                'vatRate' => 20,
            ]],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $updated = $this->data($I);
        Assert::assertIsArray($updated);
        Assert::assertSame('Обновлённый комментарий', $updated['comment']);
        Assert::assertSame(4, $updated['totalQuantity']);
        Assert::assertSame(5000, $updated['totalAmount']);
        Assert::assertSame(1000, $updated['totalVat']);
        Assert::assertCount(1, $updated['items']);
        Assert::assertSame(4, $updated['items'][0]['quantity']);
        Assert::assertSame(1250, $updated['items'][0]['unitCost']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/stock/receipts/' . $id, []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/stock/receipts?' . http_build_query([
            'q' => $number,
            'status' => 'draft',
            'warehouseId' => $warehouseId,
            'sort' => 'number',
            'order' => 'desc',
            'page' => 1,
            'perPage' => 10,
        ]));
        $I->seeResponseCodeIs(HttpCode::OK);
        $list = $this->data($I);
        Assert::assertIsArray($list);
        Assert::assertSame(1, $list['total']);
        Assert::assertSame($id, (int) $list['items'][0]['id']);

        foreach ([
            'status=wrong',
            'dateFrom=bad',
            'dateFrom=2027-02-01&dateTo=2027-01-01',
            'page=0',
            'perPage=500',
            'sort=bad',
            'order=up',
        ] as $query) {
            $I->sendGET('/stock/receipts?' . $query);
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
            $I->seeResponseContainsJson(['status' => 'failed']);
        }

        // Дубликат номера, отсутствующие товар/склад и невалидный состав.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/receipts', [
            'number' => $number,
            'date' => '2027-01-10',
            'warehouseId' => $warehouseId,
            'items' => [['productId' => $product1, 'quantity' => 1, 'unitCost' => 1000]],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/stock/receipts', [
            'date' => '2027-01-10',
            'warehouseId' => $warehouseId,
            'items' => [],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/stock/receipts', [
            'number' => 'ПР-NW-' . strtoupper(bin2hex(random_bytes(4))),
            'date' => '2027-01-10',
            'warehouseId' => 99999999,
            'items' => [['productId' => $product1, 'quantity' => 1, 'unitCost' => 1000]],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/stock/receipts', [
            'number' => 'ПР-NP-' . strtoupper(bin2hex(random_bytes(4))),
            'date' => '2027-01-10',
            'warehouseId' => $warehouseId,
            'items' => [['productId' => 99999999, 'quantity' => 1, 'unitCost' => 1000]],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $draft = $this->createReceipt($I, $warehouseId, [
            ['productId' => $product1, 'quantity' => 1, 'unitCost' => 1000],
        ], [
            'number' => $number . '-DEL',
            'date' => '2027-01-11',
        ]);
        $draftId = (int) $draft['id'];

        $I->sendDELETE('/stock/receipts/' . $draftId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['deleted' => true]]);

        $I->sendGET('/stock/receipts/' . $draftId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/stock/receipts/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function postingCreatesInMovementsBalancesAndIsIdempotent(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I);
        $product1 = $this->makeProduct($I, ['costPrice' => 11111]);
        $product2 = $this->makeProduct($I, ['costPrice' => 1000]);
        $number = 'ПР-P-' . strtoupper(bin2hex(random_bytes(4)));

        $created = $this->createReceipt($I, $warehouseId, [
            ['productId' => $product1, 'quantity' => 10, 'unitCost' => 25000, 'vatRate' => 20],
            ['productId' => $product2, 'quantity' => 4, 'unitCost' => 5000, 'vatRate' => null],
        ], [
            'number' => $number,
            'date' => '2027-02-05',
        ]);

        Assert::assertSame(14, $created['totalQuantity']);
        Assert::assertSame(270000, $created['totalAmount']);
        Assert::assertSame(50000, $created['totalVat']);
        $id = (int) $created['id'];

        $key = 'receipt-post-' . bin2hex(random_bytes(6));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', $key);
        $I->sendPOST('/stock/receipts/' . $id . '/post');
        $I->seeResponseCodeIs(HttpCode::OK);
        $posted = $this->data($I);
        Assert::assertIsArray($posted);
        Assert::assertSame('posted', $posted['status']);
        Assert::assertIsString($posted['postedAt']);
        Assert::assertSame(14, $posted['totalQuantity']);
        Assert::assertSame(270000, $posted['totalAmount']);
        Assert::assertSame(50000, $posted['totalVat']);

        // Проведение создаёт приходные движения с номером и ссылкой на приёмку.
        $I->sendGET('/stock-movements?' . http_build_query([
            'warehouseId' => $warehouseId,
            'type' => 'in',
            'perPage' => 50,
        ]));
        $I->seeResponseCodeIs(HttpCode::OK);
        $movements = $this->data($I);
        Assert::assertIsArray($movements);
        Assert::assertSame(2, $movements['total']);
        $movementsByProduct = [];
        foreach ($movements['items'] as $movement) {
            $movementsByProduct[(int) $movement['productId']] = $movement;
        }
        Assert::assertSame('in', $movementsByProduct[$product1]['type']);
        Assert::assertSame(10, $movementsByProduct[$product1]['quantity']);
        Assert::assertSame(25000, $movementsByProduct[$product1]['unitCost']);
        Assert::assertSame('2027-02-05', $movementsByProduct[$product1]['date']);
        Assert::assertSame($number, $movementsByProduct[$product1]['documentNumber']);
        Assert::assertNull($movementsByProduct[$product1]['documentId']);
        Assert::assertSame($id, (int) $movementsByProduct[$product1]['stockReceiptId']);
        Assert::assertSame(4, $movementsByProduct[$product2]['quantity']);
        Assert::assertSame(5000, $movementsByProduct[$product2]['unitCost']);
        Assert::assertSame($number, $movementsByProduct[$product2]['documentNumber']);
        Assert::assertSame($id, (int) $movementsByProduct[$product2]['stockReceiptId']);

        // Остатки и оценка используют явную себестоимость приёмки (без НДС).
        $I->sendGET('/stock/balances?warehouseId=' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $balances = $this->data($I);
        Assert::assertIsArray($balances);
        $balancesByProduct = [];
        foreach ($balances as $balance) {
            $balancesByProduct[(int) $balance['productId']] = $balance;
        }
        Assert::assertSame(10, $balancesByProduct[$product1]['quantity']);
        Assert::assertSame(25000, $balancesByProduct[$product1]['averageUnitCost']);
        Assert::assertSame(250000, $balancesByProduct[$product1]['totalValue']);
        Assert::assertTrue($balancesByProduct[$product1]['valuationAvailable']);
        Assert::assertSame(4, $balancesByProduct[$product2]['quantity']);
        Assert::assertSame(5000, $balancesByProduct[$product2]['averageUnitCost']);
        Assert::assertSame(20000, $balancesByProduct[$product2]['totalValue']);
        Assert::assertTrue($balancesByProduct[$product2]['valuationAvailable']);

        // Повтор с тем же Idempotency-Key — реплей сохранённого ответа.
        $I->haveHttpHeader('Idempotency-Key', $key);
        $I->sendPOST('/stock/receipts/' . $id . '/post');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Idempotency-Replayed', 'true');
        $I->seeResponseContainsJson(['data' => ['status' => 'posted', 'totalAmount' => 270000]]);

        // Повтор без ключа идемпотентен на уровне сервиса: движений не прибавилось.
        $I->deleteHeader('Idempotency-Key');
        $I->sendPOST('/stock/receipts/' . $id . '/post');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'posted', 'totalQuantity' => 14]]);

        $I->sendGET('/stock-movements?warehouseId=' . $warehouseId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $afterRepeat = $this->data($I);
        Assert::assertIsArray($afterRepeat);
        Assert::assertSame(2, $afterRepeat['total']);

        // Проведённая приёмка read-only.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/stock/receipts/' . $id, ['comment' => 'Нельзя менять']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPATCH('/stock/receipts/' . $id, [
            'items' => [['productId' => $product1, 'quantity' => 1, 'unitCost' => 1000]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/stock/receipts/' . $id);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function numberingPreviewListFiltersAndExport(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I);
        $productId = $this->makeProduct($I);

        // Сбрасываем возможную кастомизацию, чтобы проверить дефолтный шаблон.
        $I->sendDELETE('/document-numbering/stock-receipt');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/stock/receipts/next-number?date=2027-03-01');
        $I->seeResponseCodeIs(HttpCode::OK);
        $preview = $this->data($I);
        Assert::assertIsArray($preview);
        Assert::assertIsString($preview['number']);
        Assert::assertMatchesRegularExpression('/^ПР-2027-\d{4,}$/u', $preview['number']);

        $I->sendGET('/stock/receipts/next-number?date=2027-03-01');
        $I->seeResponseCodeIs(HttpCode::OK);
        $previewAgain = $this->data($I);
        Assert::assertIsArray($previewAgain);
        Assert::assertSame($preview['number'], $previewAgain['number']);

        $I->sendGET('/stock/receipts/next-number?date=not-a-date');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Создание без номера берёт предпросмотренный номер и расходует счётчик.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/receipts', [
            'date' => '2027-03-01',
            'warehouseId' => $warehouseId,
            'items' => [[
                'productId' => $productId,
                'quantity' => 1,
                'unitCost' => 1000,
                'vatRate' => 20,
            ]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $auto = $this->data($I);
        Assert::assertIsArray($auto);
        Assert::assertSame($preview['number'], $auto['number']);

        $I->sendGET('/stock/receipts/next-number?date=2027-03-01');
        $I->seeResponseCodeIs(HttpCode::OK);
        $next = $this->data($I);
        Assert::assertIsArray($next);
        Assert::assertMatchesRegularExpression('/^ПР-2027-\d{4,}$/u', $next['number']);
        Assert::assertNotSame($preview['number'], $next['number']);

        $manualNumber = 'ПР-M-' . strtoupper(bin2hex(random_bytes(4)));
        $draft = $this->createReceipt($I, $warehouseId, [[
            'productId' => $productId,
            'quantity' => 2,
            'unitCost' => 1500,
            'vatRate' => 10,
        ]], [
            'number' => $manualNumber,
            'date' => '2027-03-02',
            'comment' => 'Экспортная приёмка ' . $manualNumber,
        ]);
        $postedId = (int) $draft['id'];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/receipts/' . $postedId . '/post');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/stock/receipts?' . http_build_query([
            'status' => 'posted',
            'warehouseId' => $warehouseId,
            'dateFrom' => '2027-03-01',
            'dateTo' => '2027-03-31',
            'sort' => 'number',
            'order' => 'desc',
            'perPage' => 10,
        ]));
        $I->seeResponseCodeIs(HttpCode::OK);
        $list = $this->data($I);
        Assert::assertIsArray($list);
        Assert::assertSame(1, $list['total']);
        Assert::assertSame($manualNumber, $list['items'][0]['number']);
        Assert::assertSame('posted', $list['items'][0]['status']);

        $I->sendGET('/stock/receipts?' . http_build_query(['q' => $manualNumber]));
        $I->seeResponseCodeIs(HttpCode::OK);
        $search = $this->data($I);
        Assert::assertIsArray($search);
        Assert::assertSame(1, $search['total']);
        Assert::assertSame($postedId, (int) $search['items'][0]['id']);

        $I->sendGET('/stock/receipts/export?' . http_build_query([
            'status' => 'posted',
            'warehouseId' => $warehouseId,
            'dateFrom' => '2027-03-01',
            'dateTo' => '2027-03-31',
        ]));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'text/csv; charset=utf-8');
        $csv = (string) $I->grabResponse();
        Assert::assertStringContainsString($manualNumber, $csv);
        Assert::assertStringContainsString('posted', $csv);

        $I->sendGET('/stock/receipts/export?dateFrom=bad');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function attachmentsForStockReceiptTypesMetaAndValidation(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I);
        $productId = $this->makeProduct($I);
        $number = 'ПР-A-' . strtoupper(bin2hex(random_bytes(4)));
        $receipt = $this->createReceipt($I, $warehouseId, [[
            'productId' => $productId,
            'quantity' => 1,
            'unitCost' => 1000,
        ]], [
            'number' => $number,
            'date' => '2027-04-01',
        ]);
        $receiptId = (string) $receipt['id'];

        // PDF с метаданными documentType разрешён.
        $this->upload($I, [
            'entityType' => 'stock-receipt',
            'entityId' => $receiptId,
            'meta' => (string) json_encode(['documentType' => 'invoice'], JSON_UNESCAPED_UNICODE),
        ], [
            'file' => $this->file(self::PDF_CONTENT, 'Приёмка.pdf', 'application/pdf'),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $pdf = $this->data($I);
        Assert::assertIsArray($pdf);
        Assert::assertSame('stock-receipt', $pdf['entityType']);
        Assert::assertSame($receiptId, $pdf['entityId']);
        Assert::assertSame('application/pdf', $pdf['mimeType']);
        Assert::assertSame('invoice', $pdf['meta']['documentType']);
        $pdfId = (string) $pdf['id'];

        // PNG тоже входит в разрешённый список.
        $this->upload($I, [
            'entityType' => 'stock-receipt',
            'entityId' => $receiptId,
        ], [
            'file' => $this->file(
                (string) base64_decode(self::PNG_BASE64),
                'скан.png',
                'image/png',
            ),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['mimeType' => 'image/png']]);

        // TXT отклоняется, хотя в целом вложениям разрешён.
        $this->upload($I, [
            'entityType' => 'stock-receipt',
            'entityId' => $receiptId,
        ], [
            'file' => $this->file("plain text document\n", 'notes.txt', 'text/plain'),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        // Файл больше 10 МБ.
        $this->upload($I, [
            'entityType' => 'stock-receipt',
            'entityId' => $receiptId,
        ], [
            'file' => $this->file(str_repeat('a', self::LARGE_FILE_SIZE), 'large.pdf', 'application/pdf'),
        ]);
        $I->seeResponseCodeIs(HttpCode::REQUEST_ENTITY_TOO_LARGE);
        $I->seeResponseContainsJson(['status' => 'failed']);

        // Невалидный documentType в meta при загрузке и невалидный JSON.
        $this->upload($I, [
            'entityType' => 'stock-receipt',
            'entityId' => $receiptId,
            'meta' => (string) json_encode(['documentType' => 'bogus']),
        ], [
            'file' => $this->file(self::PDF_CONTENT, 'bad-meta.pdf', 'application/pdf'),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->upload($I, [
            'entityType' => 'stock-receipt',
            'entityId' => $receiptId,
            'meta' => 'not-json',
        ], [
            'file' => $this->file(self::PDF_CONTENT, 'bad-json.pdf', 'application/pdf'),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->upload($I, [
            'entityType' => 'stock-receipt',
            'entityId' => '99999999',
        ], [
            'file' => $this->file(self::PDF_CONTENT, 'unknown.pdf', 'application/pdf'),
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // PATCH метаданных: meta-объект, верхнеуровневый documentType и валидация.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/attachments/' . $pdfId, [
            'meta' => ['documentType' => 'invoice', 'documentId' => 123],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $patched = $this->data($I);
        Assert::assertIsArray($patched);
        Assert::assertSame('invoice', $patched['meta']['documentType']);
        Assert::assertSame(123, $patched['meta']['documentId']);

        $I->sendPATCH('/attachments/' . $pdfId, ['documentType' => 'upd']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $patchedTopLevel = $this->data($I);
        Assert::assertIsArray($patchedTopLevel);
        Assert::assertSame('upd', $patchedTopLevel['meta']['documentType']);
        Assert::assertSame(123, $patchedTopLevel['meta']['documentId']);

        $I->sendPATCH('/attachments/' . $pdfId, ['meta' => ['documentType' => 'wrong']]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/attachments/' . $pdfId, ['documentType' => 'wrong']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/attachments/' . $pdfId, ['meta' => 'not-json']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/attachments/' . $pdfId, []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/attachments/99999999', ['meta' => ['documentType' => 'receipt']]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // Список вложений приёмки и скачивание PDF.
        $I->sendGET('/attachments', ['entityType' => 'stock-receipt', 'entityId' => $receiptId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $list = $this->data($I);
        Assert::assertIsArray($list);
        Assert::assertSame(2, $list['total']);

        $I->sendGET('/attachments/' . $pdfId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        Assert::assertStringStartsWith('%PDF-', (string) $I->grabResponse());
    }

    public function rbacAccountantReadOnlyAndManagerCanCreateAndPost(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I);
        $productId = $this->makeProduct($I, ['costPrice' => 7000]);
        $number = 'ПР-R-' . strtoupper(bin2hex(random_bytes(4)));

        $receipt = $this->createReceipt($I, $warehouseId, [[
            'productId' => $productId,
            'quantity' => 3,
            'unitCost' => 7000,
            'vatRate' => 20,
        ]], [
            'number' => $number,
            'date' => '2027-05-01',
        ]);
        $receiptId = (int) $receipt['id'];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/receipts/' . $receiptId . '/post');
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->upload($I, [
            'entityType' => 'stock-receipt',
            'entityId' => (string) $receiptId,
            'meta' => (string) json_encode(['documentType' => 'receipt']),
        ], [
            'file' => $this->file(self::PDF_CONTENT, 'receipt.pdf', 'application/pdf'),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $attachment = $this->data($I);
        Assert::assertIsArray($attachment);
        $attachmentId = (string) $attachment['id'];

        // Бухгалтер: чтение списка/карточки/экспорта/скачивания вложений.
        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/stock/receipts');
        $I->seeResponseCodeIs(HttpCode::OK);
        $list = $this->data($I);
        Assert::assertIsArray($list);
        Assert::assertContains($receiptId, array_map('intval', array_column($list['items'], 'id')));

        $I->sendGET('/stock/receipts/' . $receiptId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['number' => $number, 'status' => 'posted']]);

        $I->sendGET('/stock/receipts/export');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'text/csv; charset=utf-8');
        Assert::assertStringContainsString($number, (string) $I->grabResponse());

        $I->sendGET('/attachments/' . $attachmentId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        Assert::assertStringStartsWith('%PDF-', (string) $I->grabResponse());

        $I->sendGET('/attachments', ['entityType' => 'stock-receipt', 'entityId' => (string) $receiptId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);

        // Мутации приёмок и старые складские движения бухгалтеру запрещены.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/receipts', [
            'number' => 'ПР-ACC-' . strtoupper(bin2hex(random_bytes(4))),
            'date' => '2027-05-02',
            'warehouseId' => $warehouseId,
            'items' => [['productId' => $productId, 'quantity' => 1, 'unitCost' => 7000]],
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendPATCH('/stock/receipts/' . $receiptId, ['comment' => 'Нельзя']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendDELETE('/stock/receipts/' . $receiptId);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendPOST('/stock/receipts/' . $receiptId . '/post');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendPOST('/stock-movements', [
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'type' => 'in',
            'quantity' => 1,
            'unitCost' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Менеджер: создаёт и проводит приёмку.
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->haveHttpHeader('Content-Type', 'application/json');

        $managerNumber = 'ПР-MGR-' . strtoupper(bin2hex(random_bytes(4)));
        $I->sendPOST('/stock/receipts', [
            'number' => $managerNumber,
            'date' => '2027-05-03',
            'warehouseId' => $warehouseId,
            'comment' => 'Создано менеджером',
            'items' => [[
                'productId' => $productId,
                'quantity' => 2,
                'unitCost' => 3000,
                'vatRate' => 20,
            ]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $managerReceipt = $this->data($I);
        Assert::assertIsArray($managerReceipt);
        Assert::assertSame('draft', $managerReceipt['status']);
        Assert::assertSame(6000, $managerReceipt['totalAmount']);
        $managerId = (int) $managerReceipt['id'];

        $I->haveHttpHeader('Idempotency-Key', 'mgr-post-' . bin2hex(random_bytes(6)));
        $I->sendPOST('/stock/receipts/' . $managerId . '/post');
        $I->seeResponseCodeIs(HttpCode::OK);
        $posted = $this->data($I);
        Assert::assertIsArray($posted);
        Assert::assertSame('posted', $posted['status']);
        $I->deleteHeader('Idempotency-Key');

        $I->sendGET('/stock-movements?' . http_build_query([
            'productId' => $productId,
            'warehouseId' => $warehouseId,
            'type' => 'in',
        ]));
        $I->seeResponseCodeIs(HttpCode::OK);
        $movements = $this->data($I);
        Assert::assertIsArray($movements);
        Assert::assertSame(2, $movements['total']);
        Assert::assertTrue(in_array(
            $managerId,
            array_map('intval', array_column($movements['items'], 'stockReceiptId')),
            true,
        ));

        $this->loginAs($I, 'admin@finik.local', 'secret123');
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function createReceipt(ApiTester $I, int $warehouseId, array $items, array $extra = []): array
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/stock/receipts', array_merge([
            'date' => '2027-01-15',
            'warehouseId' => $warehouseId,
            'items' => $items,
        ], $extra));
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $data = $this->data($I);
        Assert::assertIsArray($data);

        return $data;
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function makeWarehouse(ApiTester $I, ?string $name = null): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/warehouses', ['name' => $name ?? 'Склад ' . bin2hex(random_bytes(5))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function makeProduct(ApiTester $I, array $extra = []): int
    {
        $suffix = bin2hex(random_bytes(5));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', array_merge([
            'sku' => 'SR-' . $suffix,
            'name' => 'Товар приёмки ' . $suffix,
            'unit' => 'шт',
        ], $extra));
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Authorization');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);

        return $token;
    }

    /**
     * multipart-загрузка: сбрасываем Content-Type, чтобы клиент собрал boundary,
     * и возвращаем JSON-заголовок для следующих запросов.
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

    /**
     * @return array{name: string, type: string, error: int, size: int, tmp_name: string}
     */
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
        $directory = sys_get_temp_dir() . '/finik-stock-receipts';

        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        $path = $directory . '/' . bin2hex(random_bytes(6)) . '-' . $name;
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }

    /**
     * @return mixed
     */
    private function data(ApiTester $I)
    {
        $decoded = json_decode((string) $I->grabResponse(), true);
        Assert::assertIsArray($decoded);

        return $decoded['data'] ?? null;
    }
}
