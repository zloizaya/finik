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

/**
 * Этап E1: единый контракт постраничных списков.
 *
 * Конверт: `data = {items: list, total: int, page: int, perPage: int, pages: int}`,
 * `page` — с 1, `perPage` — 1..200 (по умолчанию 50).
 */
final readonly class PaginationCest
{
    private const PER_PAGE_DEFAULT = 50;
    private const PER_PAGE_MAX = 200;

    /**
     * Конверт ответа: набор ключей, значения и соответствие `pages`/`total`.
     *
     * @return array{items: list<mixed>, total: int, page: int, perPage: int, pages: int}
     */
    private function assertPage(ApiTester $I, string $url, int $page, int $perPage): array
    {
        $separator = str_contains($url, '?') ? '&' : '?';
        $I->sendGET($url . $separator . 'page=' . $page . '&perPage=' . $perPage);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseIsJson();
        $I->seeResponseContainsJson(['status' => 'success']);

        $data = $this->pageData($I);
        $I->assertSame($page, $data['page']);
        $I->assertSame($perPage, $data['perPage']);
        $I->assertGreaterThanOrEqual(0, $data['total']);
        $I->assertLessThanOrEqual($perPage, count($data['items']));
        $I->assertSame(
            $data['total'] === 0 ? 0 : (int) ceil($data['total'] / $perPage),
            $data['pages'],
        );
        if ($data['total'] > 0) {
            $I->assertNotEmpty($data['items']);
        }

        return $data;
    }

    /**
     * @return array{items: list<mixed>, total: int, page: int, perPage: int, pages: int}
     */
    private function pageData(ApiTester $I): array
    {
        $I->seeResponseJsonMatchesJsonPath('$.data.items');
        $I->seeResponseJsonMatchesJsonPath('$.data.total');
        $I->seeResponseJsonMatchesJsonPath('$.data.page');
        $I->seeResponseJsonMatchesJsonPath('$.data.perPage');
        $I->seeResponseJsonMatchesJsonPath('$.data.pages');

        /** @var list<mixed> $items */
        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0] ?? [];
        $I->assertIsArray($items);

        return [
            'items' => $items,
            'total' => (int) $I->grabDataFromResponseByJsonPath('$.data.total')[0],
            'page' => (int) $I->grabDataFromResponseByJsonPath('$.data.page')[0],
            'perPage' => (int) $I->grabDataFromResponseByJsonPath('$.data.perPage')[0],
            'pages' => (int) $I->grabDataFromResponseByJsonPath('$.data.pages')[0],
        ];
    }

    /**
     * Дефолт `perPage` = 50, страница за пределами выборки — пустые `items` с валидным `total`.
     */
    private function assertDefaultsAndBounds(ApiTester $I, string $endpoint): void
    {
        $I->sendGET($endpoint);
        $I->seeResponseCodeIs(HttpCode::OK);
        $defaultPage = $this->pageData($I);
        $I->assertSame(1, $defaultPage['page']);
        $I->assertSame(self::PER_PAGE_DEFAULT, $defaultPage['perPage']);
        $I->assertLessThanOrEqual(self::PER_PAGE_DEFAULT, count($defaultPage['items']));

        $I->sendGET($endpoint . '?perPage=' . self::PER_PAGE_MAX);
        $I->seeResponseCodeIs(HttpCode::OK);
        $maxPage = $this->pageData($I);
        $I->assertSame(self::PER_PAGE_MAX, $maxPage['perPage']);

        // Номер страницы считаем для того же perPage, иначе «за последней» может
        // оказаться валидная страница (perPage=1 даёт в 200 раз больше страниц).
        $I->sendGET($endpoint . '?page=' . ($maxPage['pages'] + 10) . '&perPage=' . self::PER_PAGE_MAX);
        $I->seeResponseCodeIs(HttpCode::OK);
        $empty = $this->pageData($I);
        $I->assertSame([], $empty['items']);
        $I->assertSame($maxPage['total'], $empty['total']);
    }

    /**
     * Границы валидации: page/perPage вне диапазона и нечисловые значения → 422.
     */
    private function assertInvalidPagination(ApiTester $I, string $endpoint, string $extraQuery = ''): void
    {
        $prefix = $extraQuery === '' ? '?' : '?' . $extraQuery . '&';

        foreach (['page=0', 'page=-1', 'page=abc', 'perPage=0', 'perPage=201', 'perPage=abc'] as $query) {
            $I->sendGET($endpoint . $prefix . $query);
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
            $I->seeResponseContainsJson(['status' => 'failed']);
        }
    }

    // ---------------------------------------------------------------- wallets

    public function walletsListReturnsPage(ApiTester $I): void
    {
        $this->assertPage($I, '/wallets', 1, 1);
        $this->assertDefaultsAndBounds($I, '/wallets');
    }

    public function walletsListRejectsInvalidPagination(ApiTester $I): void
    {
        $this->assertInvalidPagination($I, '/wallets');
    }

    public function walletsListSlicesPages(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/wallets?perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $before = $this->pageData($I)['total'];

        $ids = [];
        foreach (range(1, 3) as $index) {
            $I->sendPOST('/wallets', ['name' => 'PG-' . $index . '-' . bin2hex(random_bytes(4)), 'currency' => 'RUB']);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $ids[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        }

        $first = $this->assertPage($I, '/wallets', 1, 2);
        $I->assertSame($before + 3, $first['total']);
        $I->assertSame(2, count($first['items']));

        $second = $this->assertPage($I, '/wallets', 2, 2);
        $I->assertSame($first['total'], $second['total']);
        $I->assertSame(
            [],
            array_intersect(
                array_column($first['items'], 'id'),
                array_column($second['items'], 'id'),
            ),
        );

        foreach ($ids as $id) {
            $I->sendDELETE('/wallets/' . $id);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    // ------------------------------------------------------------- categories

    public function categoriesListReturnsPage(ApiTester $I): void
    {
        $this->assertPage($I, '/categories', 1, 2);
        $this->assertDefaultsAndBounds($I, '/categories');
    }

    public function categoriesListRejectsInvalidPagination(ApiTester $I): void
    {
        $this->assertInvalidPagination($I, '/categories');
    }

    public function categoriesListSlicesPages(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $ids = [];
        foreach (range(1, 3) as $index) {
            $I->sendPOST('/categories', [
                'name' => 'PG-cat-' . $index . '-' . bin2hex(random_bytes(4)),
                'type' => 'expense',
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $ids[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        }

        $first = $this->assertPage($I, '/categories?type=expense', 1, 2);
        $I->assertSame(2, count($first['items']));
        foreach ($first['items'] as $item) {
            $I->assertSame('expense', $item['type']);
        }

        $second = $this->assertPage($I, '/categories?type=expense', 2, 2);
        $I->assertSame($first['total'], $second['total']);
        $I->assertSame(
            [],
            array_intersect(array_column($first['items'], 'id'), array_column($second['items'], 'id')),
        );

        foreach ($ids as $id) {
            $I->sendDELETE('/categories/' . $id);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    // ---------------------------------------------------------------- budgets

    public function budgetsListReturnsPage(ApiTester $I): void
    {
        $this->assertPage($I, '/budgets', 1, 1);
        $this->assertDefaultsAndBounds($I, '/budgets');
    }

    public function budgetsListRejectsInvalidPagination(ApiTester $I): void
    {
        $this->assertInvalidPagination($I, '/budgets');
    }

    // ---------------------------------------------------------- counterparties

    public function counterpartiesListReturnsPage(ApiTester $I): void
    {
        $this->assertPage($I, '/counterparties', 1, 2);
        $this->assertDefaultsAndBounds($I, '/counterparties');
    }

    public function counterpartiesListRejectsInvalidPagination(ApiTester $I): void
    {
        $this->assertInvalidPagination($I, '/counterparties');
    }

    public function counterpartiesListSlicesPages(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $suffix = bin2hex(random_bytes(4));
        $ids = [];
        foreach (range(1, 3) as $index) {
            $I->sendPOST('/counterparties', ['name' => 'PG-' . $index . '-' . $suffix]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $ids[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        }

        $filtered = $this->assertPage($I, '/counterparties?search=' . $suffix, 1, 2);
        $I->assertSame(3, $filtered['total']);
        $I->assertSame(2, count($filtered['items']));

        $second = $this->assertPage($I, '/counterparties?search=' . $suffix, 2, 2);
        $I->assertSame(3, $second['total']);
        $I->assertCount(1, $second['items']);

        foreach ($ids as $id) {
            $I->sendDELETE('/counterparties/' . $id);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    // --------------------------------------------------------------- contracts

    public function contractsListReturnsPage(ApiTester $I): void
    {
        $this->assertPage($I, '/contracts', 1, 1);
        $this->assertDefaultsAndBounds($I, '/contracts');
    }

    public function contractsListRejectsInvalidPagination(ApiTester $I): void
    {
        $this->assertInvalidPagination($I, '/contracts');
        $this->assertInvalidPagination($I, '/contracts', 'status=draft');
    }

    // ---------------------------------------------------------------- invoices

    public function invoicesListReturnsPage(ApiTester $I): void
    {
        $this->assertPage($I, '/invoices', 1, 1);
        $this->assertDefaultsAndBounds($I, '/invoices');
    }

    public function invoicesListRejectsInvalidPagination(ApiTester $I): void
    {
        $this->assertInvalidPagination($I, '/invoices');
    }

    // ------------------------------------------------------------ transactions

    public function transactionsListReturnsPage(ApiTester $I): void
    {
        $this->assertPage($I, '/transactions', 1, 1);
        $this->assertDefaultsAndBounds($I, '/transactions');
    }

    public function transactionsListRejectsInvalidPagination(ApiTester $I): void
    {
        $this->assertInvalidPagination($I, '/transactions');
    }

    public function transactionsListSlicesPages(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $walletId = $this->createWallet($I);

        $ids = [];
        foreach (range(1, 3) as $index) {
            $I->sendPOST('/transactions', [
                'type' => 'expense',
                'amount' => 1000 * $index,
                'date' => '2026-09-2' . $index,
                'walletId' => $walletId,
                'description' => 'PG-' . $index,
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $ids[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        }

        $first = $this->assertPage($I, '/transactions?walletId=' . $walletId, 1, 2);
        $I->assertSame(3, $first['total']);
        $I->assertSame(2, count($first['items']));

        $second = $this->assertPage($I, '/transactions?walletId=' . $walletId, 2, 2);
        $I->assertSame(3, $second['total']);
        $I->assertCount(1, $second['items']);

        $typed = $this->assertPage($I, '/transactions?walletId=' . $walletId . '&type=income', 1, 2);
        $I->assertSame(0, $typed['total']);
        $I->assertSame([], $typed['items']);

        foreach ($ids as $id) {
            $I->sendDELETE('/transactions/' . $id);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
        $I->sendDELETE('/wallets/' . $walletId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    // ------------------------------------------------------------------ audit

    public function auditListReturnsPage(ApiTester $I): void
    {
        $this->assertPage($I, '/audit', 1, 2);
        $this->assertDefaultsAndBounds($I, '/audit');
    }

    public function auditListRejectsInvalidPagination(ApiTester $I): void
    {
        $this->assertInvalidPagination($I, '/audit');
        $this->assertInvalidPagination($I, '/audit', 'action=create');
    }

    public function auditListSlicesPages(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $walletId = $this->createWallet($I);

        $page = $this->assertPage($I, '/audit?entityType=wallet&entityId=' . $walletId, 1, 1);
        $I->assertGreaterThanOrEqual(1, $page['total']);
        $I->assertCount(1, $page['items']);
        $I->assertSame((string) $walletId, (string) $page['items'][0]['entityId']);

        $I->sendDELETE('/wallets/' . $walletId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function createWallet(ApiTester $I): int
    {
        $I->sendPOST('/wallets', [
            'name' => 'PG-' . bin2hex(random_bytes(4)),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }
}
