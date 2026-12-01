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

use function array_merge;
use function bin2hex;
use function ctype_digit;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function random_bytes;
use function sort;
use function urlencode;

/**
 * Заявки на закупку: создание, согласование, отклонение, отмена, очередь
 * согласования и RBAC. Данные уникальны на прогон.
 */
final readonly class PurchaseRequestCest
{
    public function createRequestComputesTotalsAndApproval(ApiTester $I): void
    {
        $firstProduct = $this->makeProduct($I, 'Болт М8', 'шт');
        $secondProduct = $this->makeProduct($I, 'Кабель', 'м');
        $marker = 'Закупка ' . bin2hex(random_bytes(5));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-requests', [
            'priority' => 'high',
            'justification' => $marker,
            'currency' => 'RUB',
            // Эти поля не относятся к заявке и должны игнорироваться.
            'warehouseId' => 1,
            'desiredDate' => '2032-01-01',
            'supplierId' => 1,
            'items' => [
                [
                    'productId' => $firstProduct,
                    'quantity' => 2,
                    'unit' => 'шт',
                    'estimatedUnitPrice' => 12500,
                    'vatRate' => 20,
                    'note' => 'Первая позиция',
                ],
                [
                    'productId' => $secondProduct,
                    'quantity' => 1,
                    'estimatedUnitPrice' => 5000,
                ],
            ],
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'status' => 'new',
                'priority' => 'high',
                'justification' => $marker,
                'currency' => 'RUB',
                'totalAmount' => 30000,
                'approvals' => [
                    ['status' => 'pending'],
                ],
                'items' => [
                    [
                        'productId' => $firstProduct,
                        'quantity' => 2,
                        'unit' => 'шт',
                        'estimatedUnitPrice' => 12500,
                        'vatRate' => 20,
                        'totalAmount' => 25000,
                        'procuredQuantity' => 0,
                        'remainingQuantity' => 2,
                    ],
                    [
                        'productId' => $secondProduct,
                        'quantity' => 1,
                        'unit' => 'м',
                        'estimatedUnitPrice' => 5000,
                        'totalAmount' => 5000,
                    ],
                ],
            ],
        ]);

        $number = (string) $I->grabDataFromResponseByJsonPath('$.data.number')[0];
        Assert::assertMatchesRegularExpression('/^PRQ-\d{8}-\d{3}$/', $number);

        $data = $this->data($I);
        Assert::assertIsArray($data);
        Assert::assertArrayNotHasKey('warehouseId', $data);
        Assert::assertArrayNotHasKey('desiredDate', $data);
        Assert::assertArrayNotHasKey('supplierId', $data);
    }

    public function createRequestDerivesPriceAndVatFromProduct(ApiTester $I): void
    {
        $productId = $this->makeProduct($I, 'Кабель с НДС', 'м', 4321, 20);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-requests', [
            'items' => [[
                'productId' => $productId,
                'quantity' => 3,
                'note' => 'Цена и НДС из карточки товара',
            ]],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'totalAmount' => 12963,
                'items' => [[
                    'productId' => $productId,
                    'quantity' => 3,
                    'unit' => 'м',
                    'estimatedUnitPrice' => 4321,
                    'vatRate' => 20,
                    'totalAmount' => 12963,
                    'note' => 'Цена и НДС из карточки товара',
                ]],
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendPATCH('/purchase-requests/' . $id, [
            'items' => [[
                'productId' => $productId,
                'quantity' => 2,
            ]],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'totalAmount' => 8642,
                'items' => [[
                    'estimatedUnitPrice' => 4321,
                    'vatRate' => 20,
                    'totalAmount' => 8642,
                ]],
            ],
        ]);

        // Явно переданные значения старых клиентов имеют приоритет,
        // включая vatRate: null («без НДС»).
        $I->sendPATCH('/purchase-requests/' . $id, [
            'items' => [[
                'productId' => $productId,
                'quantity' => 1,
                'estimatedUnitPrice' => 9999,
                'vatRate' => null,
            ]],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'totalAmount' => 9999,
                'items' => [[
                    'estimatedUnitPrice' => 9999,
                    'vatRate' => null,
                    'totalAmount' => 9999,
                ]],
            ],
        ]);
    }

    public function createRequestSupportsIdempotencyKey(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        $payload = [
            'items' => [[
                'productId' => $productId,
                'quantity' => 1,
                'estimatedUnitPrice' => 1000,
            ]],
        ];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->haveHttpHeader('Idempotency-Key', 'prq-' . bin2hex(random_bytes(8)));
        $I->sendPOST('/purchase-requests', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $firstId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/purchase-requests', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeHttpHeader('Idempotency-Replayed', 'true');
        Assert::assertSame($firstId, (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0]);
    }

    public function createRequestValidationFails(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-requests', ['items' => []]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/purchase-requests', [
            'items' => [['productId' => $productId, 'quantity' => 0, 'estimatedUnitPrice' => 100]],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/purchase-requests', [
            'items' => [['productId' => $productId, 'quantity' => 1, 'estimatedUnitPrice' => -1]],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/purchase-requests', [
            'items' => [['productId' => $productId, 'quantity' => 1, 'estimatedUnitPrice' => 100, 'vatRate' => 150]],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/purchase-requests', [
            'priority' => 'unknown',
            'items' => [['productId' => $productId, 'quantity' => 1, 'estimatedUnitPrice' => 100]],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/purchase-requests', [
            'items' => [['productId' => 99999999, 'quantity' => 1, 'estimatedUnitPrice' => 100]],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/purchase-requests', [
            'departmentId' => 99999999,
            'items' => [['productId' => $productId, 'quantity' => 1, 'estimatedUnitPrice' => 100]],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/purchase-requests', [
            'projectId' => 99999999,
            'items' => [['productId' => $productId, 'quantity' => 1, 'estimatedUnitPrice' => 100]],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function listFiltersBySearchStatusMineAndPagination(ApiTester $I): void
    {
        $marker = 'Фильтр ' . bin2hex(random_bytes(5));
        $productId = $this->makeProduct($I);

        $first = $this->createRequest($I, $productId, ['justification' => $marker . ' A']);
        $second = $this->createRequest($I, $productId, ['justification' => $marker . ' B']);

        $I->sendGET('/purchase-requests?search=' . urlencode($marker) . '&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->assertIdsContain($I, [$first, $second]);

        $I->sendGET('/purchase-requests?status=new&search=' . urlencode($marker) . '&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->assertIdsContain($I, [$first, $second]);

        $I->sendGET('/purchase-requests?status=approved&search=' . urlencode($marker));
        $I->seeResponseCodeIs(HttpCode::OK);
        $approved = $this->data($I);
        Assert::assertIsArray($approved);
        Assert::assertSame(0, $approved['total']);

        $I->sendGET('/purchase-requests?search=' . urlencode($marker) . '&perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $page = $this->data($I);
        Assert::assertIsArray($page);
        Assert::assertSame(1, $page['perPage']);
        Assert::assertGreaterThanOrEqual(2, $page['total']);
        Assert::assertIsArray($page['items']);
        Assert::assertCount(1, $page['items']);

        // mine=1: менеджер видит свою заявку, admin — нет.
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $managerRequest = $this->createRequest($I, $productId, ['justification' => $marker . ' mine']);
        $I->sendGET('/purchase-requests?mine=1&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->assertIdsContain($I, [$managerRequest]);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->sendGET('/purchase-requests?mine=1&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertNotContains($managerRequest, $this->responseIds($I));
    }

    public function viewReturnsItemsAndApproval(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        $id = $this->createRequest($I, $productId);

        $I->sendGET('/purchase-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $id,
                'status' => 'new',
                'items' => [['productId' => $productId, 'quantity' => 5]],
                'approvals' => [['status' => 'pending']],
            ],
        ]);

        $I->sendGET('/purchase-requests/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function selfApprovalIsForbiddenAndAccountantCanApprove(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $id = $this->createRequest($I, $productId);

        // Свой автор заявки решать по ней не может.
        $I->sendPOST("/purchase-requests/{$id}/approve", ['comment' => 'Сам себе']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendGET('/purchase-requests');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/purchase-requests/{$id}/approve", ['comment' => 'Согласовано']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'approved',
                'approvals' => [['status' => 'approved', 'comment' => 'Согласовано']],
            ],
        ]);

        $decidedBy = (int) $I->grabDataFromResponseByJsonPath('$.data.approvals[0].decidedByUserId')[0];
        Assert::assertGreaterThan(0, $decidedBy);

        // Повторное решение невозможно.
        $I->sendPOST("/purchase-requests/{$id}/approve", ['comment' => 'Ещё раз']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
    }

    public function rejectRequiresCommentAndMarksApprovalRejected(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $id = $this->createRequest($I, $productId);

        $I->sendPOST("/purchase-requests/{$id}/reject", ['comment' => 'Сам себе']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendPOST("/purchase-requests/{$id}/reject", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST("/purchase-requests/{$id}/reject", ['comment' => '   ']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST("/purchase-requests/{$id}/reject", ['comment' => 'Нет бюджета']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'rejected',
                'approvals' => [['status' => 'rejected', 'comment' => 'Нет бюджета']],
            ],
        ]);

        $I->sendPOST("/purchase-requests/{$id}/approve", ['comment' => 'Поздно']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
    }

    public function cancelRequestBeforeProcurement(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $id = $this->createRequest($I, $productId);

        $I->sendPOST("/purchase-requests/{$id}/cancel");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'cancelled',
                'approvals' => [['status' => 'cancelled']],
            ],
        ]);

        $I->sendPOST("/purchase-requests/{$id}/approve", ['comment' => 'После отмены']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/purchase-requests/99999999/cancel');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
    }

    public function approvalQueueExcludesOwnRequests(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $id = $this->createRequest($I, $productId);

        $I->sendGET('/purchase-requests/approval-queue?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertNotContains($id, $this->responseIds($I));

        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendGET('/purchase-requests/approval-queue?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertContains($id, $this->responseIds($I));

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
    }

    public function rbacAllowsManagerAndAccountantPurchaseEndpoints(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendGET('/purchase-requests');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/purchase-batches');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendGET('/purchase-requests');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/purchase-batches');
        $I->seeResponseCodeIs(HttpCode::OK);
        // Права на склад бухгалтеру не выдавались.
        $I->sendGET('/products');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
    }

    public function createPersistsProjectAndDepartment(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        $departmentId = $this->makeDepartment($I);
        $projectId = $this->makeProject($I);

        $id = $this->createRequest($I, $productId, [
            'departmentId' => $departmentId,
            'projectId' => $projectId,
        ]);

        $I->sendGET('/purchase-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'departmentId' => $departmentId,
                'projectId' => $projectId,
            ],
        ]);
    }

    public function authorCanUpdateAndDeleteDraftRequest(ApiTester $I): void
    {
        $firstProduct = $this->makeProduct($I, 'Старый товар');
        $secondProduct = $this->makeProduct($I, 'Новый товар');
        $departmentId = $this->makeDepartment($I);
        $projectId = $this->makeProject($I);
        $id = $this->createRequest($I, $firstProduct);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/purchase-requests/' . $id, [
            'priority' => 'urgent',
            'justification' => 'Обновлённое обоснование',
            'departmentId' => $departmentId,
            'projectId' => $projectId,
            'items' => [[
                'productId' => $secondProduct,
                'quantity' => 3,
                'unit' => 'шт',
                'estimatedUnitPrice' => 20000,
            ]],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $id,
                'status' => 'new',
                'priority' => 'urgent',
                'justification' => 'Обновлённое обоснование',
                'departmentId' => $departmentId,
                'projectId' => $projectId,
                'totalAmount' => 60000,
                'currentApprovalStep' => 1,
                'approvalStepsTotal' => 1,
                'items' => [[
                    'productId' => $secondProduct,
                    'quantity' => 3,
                    'estimatedUnitPrice' => 20000,
                    'totalAmount' => 60000,
                ]],
            ],
        ]);

        $I->sendGET('/purchase-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['justification' => 'Обновлённое обоснование']]);

        $I->sendDELETE('/purchase-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/purchase-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function nonAuthorCannotChangeDraftButAdminCan(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        $id = $this->createRequest($I, $productId);

        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/purchase-requests/' . $id, ['justification' => 'Чужая правка']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendDELETE('/purchase-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/purchase-requests/' . $id, ['justification' => 'Правка администратора']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['justification' => 'Правка администратора']]);
        $I->sendDELETE('/purchase-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function decidedRequestCannotBeEditedOrDeleted(ApiTester $I): void
    {
        $productId = $this->makeProduct($I);
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $id = $this->createRequest($I, $productId);

        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-requests/' . $id . '/approve', ['comment' => 'Согласовано']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated($managerToken);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/purchase-requests/' . $id, ['justification' => 'После решения']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->sendDELETE('/purchase-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
    }

    public function multiStepApprovalUsesThresholdAndCompletesOnlyAfterLastStep(ApiTester $I): void
    {
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/settings/purchase.approval_threshold', ['value' => 1000]);
        $I->seeResponseCodeIs(HttpCode::OK);

        try {
            $productId = $this->makeProduct($I);
            $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
            $I->amBearerAuthenticated($managerToken);
            $id = $this->createRequest($I, $productId);

            $I->sendGET('/purchase-requests/' . $id);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson([
                'data' => [
                    'status' => 'new',
                    'currentApprovalStep' => 1,
                    'approvalStepsTotal' => 2,
                    'approvals' => [
                        ['step' => 1, 'status' => 'pending'],
                        ['step' => 2, 'status' => 'pending'],
                    ],
                ],
            ]);

            $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendPOST('/purchase-requests/' . $id . '/approve', ['comment' => 'Первый шаг']);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson([
                'data' => [
                    'status' => 'new',
                    'currentApprovalStep' => 2,
                    'approvalStepsTotal' => 2,
                    'approvals' => [
                        ['step' => 1, 'status' => 'approved'],
                        ['step' => 2, 'status' => 'pending'],
                    ],
                ],
            ]);

            $I->sendPOST('/purchase-requests/' . $id . '/approve', ['comment' => 'Второй шаг']);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson([
                'data' => [
                    'status' => 'approved',
                    'currentApprovalStep' => null,
                    'approvalStepsTotal' => 2,
                    'approvals' => [
                        ['step' => 1, 'status' => 'approved'],
                        ['step' => 2, 'status' => 'approved'],
                    ],
                ],
            ]);

            // Отклонение на первом шаге завершает маршрут и отменяет остальные.
            $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
            $secondId = $this->createRequest($I, $productId);
            $I->sendGET('/purchase-requests/' . $secondId);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->sendPOST('/purchase-requests/' . $secondId . '/reject', ['comment' => 'Не согласовано']);
            // Автор не может решать по своей заявке.
            $I->seeResponseCodeIs(HttpCode::CONFLICT);

            $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
            $I->sendPOST('/purchase-requests/' . $secondId . '/reject', ['comment' => 'Не согласовано']);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson([
                'data' => [
                    'status' => 'rejected',
                    'approvals' => [
                        ['step' => 1, 'status' => 'rejected'],
                        ['step' => 2, 'status' => 'cancelled'],
                    ],
                ],
            ]);
        } finally {
            $I->amBearerAuthenticated($adminToken);
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/settings/purchase.approval_threshold');
        }
    }

    // ------------------------------------------------------------------
    // Хелперы
    // ------------------------------------------------------------------

    private function makeDepartment(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/departments', ['name' => 'Отдел закупок ' . bin2hex(random_bytes(4))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function makeProject(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/projects', ['name' => 'Проект закупок ' . bin2hex(random_bytes(4))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function makeProduct(
        ApiTester $I,
        string $name = 'Товар',
        string $unit = 'шт',
        int $costPrice = 1000,
        ?int $vatRate = null,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/products', [
            'sku' => 'PRQ-' . bin2hex(random_bytes(6)),
            'name' => $name,
            'unit' => $unit,
            'costPrice' => $costPrice,
            'vatRate' => $vatRate,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function createRequest(ApiTester $I, int $productId, array $extra = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/purchase-requests', array_merge([
            'items' => [[
                'productId' => $productId,
                'quantity' => 5,
                'estimatedUnitPrice' => 10000,
            ]],
        ], $extra));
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
     * @param list<int> $expected
     */
    private function assertIdsContain(ApiTester $I, array $expected): void
    {
        $ids = $this->responseIds($I);
        $sorted = $ids;
        sort($sorted);

        // Стабильный порядок id ASC.
        Assert::assertSame($sorted, $ids);

        foreach ($expected as $id) {
            Assert::assertContains($id, $ids);
        }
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
