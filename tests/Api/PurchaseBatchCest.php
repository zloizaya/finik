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

use function bin2hex;
use function ctype_digit;
use function dirname;
use function exec;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function random_bytes;
use function sort;
use function strlen;
use function urlencode;

/**
 * Партии закупок: частичное включение позиций, запрет over-procurement,
 * автоматический склад при единственном складе, опциональный поставщик.
 *
 * Перед каждым тестом чистим товары/склады: проверка «единственный склад
 * подставляется автоматически» требует предсказуемого количества складов.
 */
final readonly class PurchaseBatchCest
{
    public function partialBatchUpdatesProcuredQuantityAndClosesRequest(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        $warehouseId = $this->makeWarehouse($I);
        [$requestId, $itemId] = $this->createRequest($I, $productId, 10);
        $this->approveAsManager($I, $requestId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'warehouseId' => $warehouseId,
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 4]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'draft',
                'kind' => 'purchase',
                'warehouseId' => $warehouseId,
                'supplierId' => null,
                'totalAmount' => 50000,
                'items' => [[
                    'purchaseRequestItemId' => $itemId,
                    'productId' => $productId,
                    'quantity' => 4,
                    'unit' => 'шт',
                    'estimatedUnitPrice' => 12500,
                    'totalAmount' => 50000,
                ]],
                'requests' => [['purchaseRequestId' => $requestId]],
            ],
        ]);

        $I->sendGET('/purchase-requests/' . $requestId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'in_procurement',
                'items' => [[
                    'id' => $itemId,
                    'procuredQuantity' => 4,
                    'remainingQuantity' => 6,
                ]],
            ],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 6]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/purchase-requests/' . $requestId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'closed',
                'items' => [[
                    'id' => $itemId,
                    'procuredQuantity' => 10,
                    'remainingQuantity' => 0,
                ]],
            ],
        ]);
    }

    public function overProcurementIsRejected(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        [$requestId, $itemId] = $this->createRequest($I, $productId, 10);
        $this->approveAsManager($I, $requestId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 11]],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendPOST('/purchase-batches', [
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 6]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        // Остаток 4: ещё 5 закупить нельзя.
        $I->sendPOST('/purchase-batches', [
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 5]],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/purchase-requests/' . $requestId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'in_procurement',
                'items' => [['procuredQuantity' => 6, 'remainingQuantity' => 4]],
            ],
        ]);
    }

    public function unapprovedRequestCannotBeProcured(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        [, $itemId] = $this->createRequest($I, $productId, 5);

        $this->loginAsManager($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 1]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function soleWarehouseIsSelectedAutomatically(ApiTester $I): void
    {
        // Ровно один склад в БД — обязательное условие автоподстановки.
        $this->clearInventory();

        $productId = $this->makeProduct($I);
        $warehouseId = $this->makeWarehouse($I);
        [$requestId, $itemId] = $this->createRequest($I, $productId, 5);
        $this->approveAsManager($I, $requestId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 1]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['warehouseId' => $warehouseId]]);
    }

    public function supplierIsOptionalAndDoesNotBlockCreation(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        [$supplierId, $supplierName] = $this->makeCounterparty($I);
        [$requestId, $itemId] = $this->createRequest($I, $productId, 6);
        $this->approveAsManager($I, $requestId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'supplierId' => $supplierId,
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 2]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'supplierId' => $supplierId,
                'supplierName' => $supplierName,
            ],
        ]);

        $I->sendPOST('/purchase-batches', [
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 2]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['supplierId' => null, 'supplierName' => null]]);
    }

    public function rfqKindAndDesiredDateAreStored(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        [$requestId, $itemId] = $this->createRequest($I, $productId, 3);
        $this->approveAsManager($I, $requestId);
        $marker = 'Запрос ' . bin2hex(random_bytes(5));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'kind' => 'rfq',
            'desiredDate' => '2032-05-01',
            'notes' => $marker,
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 1]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'kind' => 'rfq',
                'status' => 'draft',
                'desiredDate' => '2032-05-01',
                'notes' => $marker,
                'pdfGeneratedAt' => null,
                'sentAt' => null,
            ],
        ]);
    }

    public function listBatchesFiltersAndStableOrder(ApiTester $I): void
    {
        $marker = 'Партии ' . bin2hex(random_bytes(5));
        $productId = $this->makeProduct($I);
        [$requestId, $itemId] = $this->createRequest($I, $productId, 10);
        $this->approveAsManager($I, $requestId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'notes' => $marker . ' A',
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 2]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $first = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/purchase-batches', [
            'notes' => $marker . ' B',
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 3]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $second = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/purchase-batches?search=' . urlencode($marker) . '&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $ids = $this->responseIds($I);
        $sorted = $ids;
        sort($sorted);
        Assert::assertSame($sorted, $ids);
        Assert::assertContains($first, $ids);
        Assert::assertContains($second, $ids);

        $I->sendGET('/purchase-batches?status=draft&search=' . urlencode($marker));
        $I->seeResponseCodeIs(HttpCode::OK);
        $draft = $this->data($I);
        Assert::assertIsArray($draft);
        Assert::assertSame(2, $draft['total']);

        $I->sendGET('/purchase-batches?status=sent&search=' . urlencode($marker));
        $I->seeResponseCodeIs(HttpCode::OK);
        $sent = $this->data($I);
        Assert::assertIsArray($sent);
        Assert::assertSame(0, $sent['total']);
    }

    public function duplicateOrUnknownRequestItemFails(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        [$requestId, $itemId] = $this->createRequest($I, $productId, 5);
        $this->approveAsManager($I, $requestId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'items' => [
                ['purchaseRequestItemId' => $itemId, 'quantity' => 1],
                ['purchaseRequestItemId' => $itemId, 'quantity' => 1],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/purchase-batches', [
            'items' => [['purchaseRequestItemId' => 99999999, 'quantity' => 1]],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function unknownWarehouseOrSupplierReturnsNotFound(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        [$requestId, $itemId] = $this->createRequest($I, $productId, 5);
        $this->approveAsManager($I, $requestId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'warehouseId' => 99999999,
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 1]],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/purchase-batches', [
            'supplierId' => 99999999,
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 1]],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function pdfGeneratedWithoutSupplierUpdatesBatchStatus(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I);
        [$batchId, $number] = $this->createApprovedBatch($I, $warehouseId);

        $I->sendGET('/purchase-batches/' . $batchId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        $I->seeHttpHeader(
            'Content-Disposition',
            'attachment; filename="purchase-batch-' . $number . '.pdf"',
        );

        $body = (string) $I->grabResponse();
        $I->assertStringStartsWith('%PDF-', $body);
        $I->assertGreaterThan(1000, strlen($body));

        $I->sendGET('/purchase-batches/' . $batchId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $batchId,
                'number' => $number,
                'status' => 'pdf_generated',
                'supplierId' => null,
                'supplierName' => null,
            ],
        ]);
        $pdfGeneratedAt = $I->grabDataFromResponseByJsonPath('$.data.pdfGeneratedAt')[0];
        Assert::assertIsString($pdfGeneratedAt);
        Assert::assertNotSame('', $pdfGeneratedAt);

        // Из pdf_generated партия отмечается отправленной без повторной печати.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches/' . $batchId . '/mark-sent');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'sent']]);
        $sentAt = $I->grabDataFromResponseByJsonPath('$.data.sentAt')[0];
        Assert::assertIsString($sentAt);
        Assert::assertNotSame('', $sentAt);
    }

    public function pdfForUnknownBatchReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/purchase-batches/99999999/pdf');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function markSentIsIdempotentWithKeyAndConflictsOnRepeat(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I);
        [$batchId] = $this->createApprovedBatch($I, $warehouseId);

        $key = 'pb-sent-' . bin2hex(random_bytes(8));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', $key);

        $I->sendPOST('/purchase-batches/' . $batchId . '/mark-sent');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'sent']]);

        $I->sendPOST('/purchase-batches/' . $batchId . '/mark-sent');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Idempotency-Replayed', 'true');
        $I->seeResponseContainsJson(['data' => ['status' => 'sent']]);

        $I->deleteHeader('Idempotency-Key');
        $I->sendPOST('/purchase-batches/' . $batchId . '/mark-sent');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function markSentWritesAuditEntry(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I);
        [$batchId] = $this->createApprovedBatch($I, $warehouseId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches/' . $batchId . '/mark-sent');
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->loginAsAdmin($I);
        $I->sendGET('/audit/entities/purchase_batch/' . $batchId . '/history');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [[
                'entityType' => 'purchase_batch',
                'entityId' => (string) $batchId,
                'action' => 'update',
            ]],
        ]);
        $I->seeResponseContains('purchase-batch.mark-sent');
    }

    public function emailSendsPdfWithoutMarkingSent(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I);
        [$batchId] = $this->createApprovedBatch($I, $warehouseId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches/' . $batchId . '/email', ['recipient' => 'supplier@example.com']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $batchId,
                'status' => 'pdf_generated',
                'sentAt' => null,
                'emailRecipient' => 'supplier@example.com',
            ],
        ]);

        $this->loginAsAdmin($I);
        $I->sendGET('/audit/entities/purchase_batch/' . $batchId . '/history');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContains('purchase-batch.email');
        $I->seeResponseContains('supplier@example.com');
    }

    public function emailUsesSupplierAddressAndRequiresValidRecipient(ApiTester $I): void
    {
        $warehouseId = $this->makeWarehouse($I);
        [$batchId] = $this->createApprovedBatch($I, $warehouseId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches/' . $batchId . '/email', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/purchase-batches/' . $batchId . '/email', ['recipient' => 'not-an-email']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->loginAsAdmin($I);
        $supplierEmail = 'supplier-' . bin2hex(random_bytes(4)) . '@example.com';
        [$supplierId] = $this->makeCounterparty($I, $supplierEmail);
        $productId = $this->makeProduct($I);
        [$requestId, $itemId] = $this->createRequest($I, $productId, 4);
        $this->approveAsManager($I, $requestId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'warehouseId' => $warehouseId,
            'supplierId' => $supplierId,
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 1]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $supplierBatchId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/purchase-batches/' . $supplierBatchId . '/email', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'supplierEmail' => $supplierEmail,
                'emailRecipient' => $supplierEmail,
            ],
        ]);
    }

    // ------------------------------------------------------------------
    // Хелперы
    // ------------------------------------------------------------------

    private function clearInventory(): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii inventory:clear 2>&1');
    }

    private function makeProduct(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', [
            'sku' => 'PB-' . bin2hex(random_bytes(6)),
            'name' => 'Товар партии',
            'unit' => 'шт',
            'costPrice' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function makeWarehouse(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/warehouses', ['name' => 'Склад партии ' . bin2hex(random_bytes(4))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * @return array{0: int, 1: string} counterparty id and name
     */
    private function makeCounterparty(ApiTester $I, ?string $email = null): array
    {
        $name = 'Поставщик ' . bin2hex(random_bytes(5));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', array_filter(
            ['name' => $name, 'email' => $email],
            static fn(mixed $value): bool => $value !== null,
        ));
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        return [$id, $name];
    }

    /**
     * @return array{0: int, 1: int} request id and first item id
     */
    private function createRequest(ApiTester $I, int $productId, int $quantity): array
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-requests', [
            'items' => [[
                'productId' => $productId,
                'quantity' => $quantity,
                'estimatedUnitPrice' => 12500,
            ]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $requestId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $itemId = (int) $I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0];

        return [$requestId, $itemId];
    }

    private function approveAsManager(ApiTester $I, int $requestId): void
    {
        $this->loginAsManager($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/purchase-requests/{$requestId}/approve", ['comment' => 'Согласовано']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved']]);
    }

    private function loginAsManager(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');
    }

    private function loginAsAdmin(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }

    /**
     * @return array{0: int, 1: string} batch id and number
     */
    private function createApprovedBatch(ApiTester $I, int $warehouseId): array
    {
        $productId = $this->makeProduct($I);
        [$requestId, $itemId] = $this->createRequest($I, $productId, 10);
        $this->approveAsManager($I, $requestId);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-batches', [
            'warehouseId' => $warehouseId,
            'items' => [['purchaseRequestItemId' => $itemId, 'quantity' => 2]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return [
            (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0],
            (string) $I->grabDataFromResponseByJsonPath('$.data.number')[0],
        ];
    }

    /**
     * @return list<int>
     */
    private function responseIds(ApiTester $I): array
    {
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');

        $ids = [];
        foreach ($matches as $match) {
            if (is_array($match)) {
                foreach ($match as $value) {
                    if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                        $ids[] = (int) $value;
                    }
                }
                continue;
            }

            if (is_int($match) || (is_string($match) && ctype_digit($match))) {
                $ids[] = (int) $match;
            }
        }

        return $ids;
    }

    /**
     * @return mixed
     */
    private function data(ApiTester $I)
    {
        $decoded = json_decode($I->grabResponse(), true);
        Assert::assertIsArray($decoded);

        return $decoded['data'] ?? null;
    }
}
