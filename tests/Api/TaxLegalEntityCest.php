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
use function json_decode;
use function random_bytes;
use function random_int;

/**
 * Этап N4: налоговый расчёт в контексте юрлиц — привязка профиля к юрлицу,
 * скоупированный расчёт и консолидированный отчёт. Периоды и данные
 * уникальны на прогон; всё созданное подчищается в `_after`.
 */
final class TaxLegalEntityCest
{
    private const PERIOD = 'from=2026-06-01&to=2026-06-30';

    /** @var list<int> */
    private array $createdEntities = [];

    /** @var list<int> */
    private array $createdWallets = [];

    /** @var list<int> */
    private array $createdTransactions = [];

    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $this->createdEntities = [];
        $this->createdWallets = [];
        $this->createdTransactions = [];
    }

    public function _after(ApiTester $I): void
    {
        foreach ($this->createdTransactions as $id) {
            $I->sendDELETE('/transactions/' . $id);
        }
        foreach ($this->createdWallets as $id) {
            $I->sendDELETE('/wallets/' . $id);
        }
        foreach ($this->createdEntities as $id) {
            // Неактивный профиль юрлица (если остался) — не мешает: он не активен.
            $I->sendDELETE('/legal-entities/' . $id);
        }
    }

    public function calculationWithUnknownLegalEntityReturns404(ApiTester $I): void
    {
        $I->sendGET('/tax/calculation?' . self::PERIOD . '&legalEntityId=999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendGET('/tax/calculation/consolidated?' . self::PERIOD . '&legalEntityId=999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // Без фильтра расчёт работает (профиль не обязателен).
        $I->sendGET('/tax/calculation?' . self::PERIOD);
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = $I->grabDataFromResponseByJsonPath('$.data')[0];
        foreach (['regime', 'rate', 'taxBase', 'taxAmount', 'contributions', 'totalToPay', 'dueDates'] as $key) {
            Assert::assertArrayHasKey($key, $data);
        }
    }

    public function entityProfileDrivesScopedCalculation(ApiTester $I): void
    {
        $entityId = $this->createEntity($I, ['taxRegime' => 'usn_income', 'taxRate' => 6]);

        // Профиля у свежего юрлица ещё нет.
        $I->sendGET('/tax/profile?legalEntityId=' . $entityId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // Профиль юрлица (ОСНО, 20%) — не трогает глобальный профиль.
        $I->sendPOST('/tax/profile', [
            'regime' => 'osno',
            'rate' => 20,
            'legalEntityId' => $entityId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['regime' => 'osno', 'rate' => 20, 'legalEntityId' => $entityId, 'isActive' => true],
        ]);

        $I->sendGET('/tax/profile?legalEntityId=' . $entityId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['regime' => 'osno', 'legalEntityId' => $entityId]]);

        $walletId = $this->createWallet($I, ['legalEntityId' => $entityId]);
        $income = 100000;
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => $income,
            'date' => '2026-06-15',
            'description' => 'N4 tax ' . $this->suffix(),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->createdTransactions[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        // Скоупированный расчёт: режим/ставка профиля юрлица, база — его доходы.
        $I->sendGET('/tax/calculation?' . self::PERIOD . '&legalEntityId=' . $entityId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'regime' => 'osno',
                'rate' => 20,
                'taxBase' => $income,
                'taxAmount' => 20000,
                'contributions' => 0,
                'totalToPay' => 20000,
            ],
        ]);

        // Деактивация: isActive:false убирает активный профиль области.
        $I->sendPOST('/tax/profile', [
            'regime' => 'osno',
            'rate' => 20,
            'legalEntityId' => $entityId,
            'isActive' => false,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['isActive' => false]]);

        $I->sendGET('/tax/profile?legalEntityId=' . $entityId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function consolidatedReturnsTotalsAndByEntity(ApiTester $I): void
    {
        $entityId = $this->createEntity($I, ['taxRegime' => 'usn_income', 'taxRate' => 6]);
        $walletId = $this->createWallet($I, ['legalEntityId' => $entityId]);
        $income = 50000;

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => $income,
            'date' => '2026-06-10',
            'description' => 'N4 tax consolidated ' . $this->suffix(),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->createdTransactions[] = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/tax/calculation/consolidated?' . self::PERIOD);
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = $I->grabDataFromResponseByJsonPath('$.data')[0];
        foreach (['from', 'to', 'total', 'byEntity'] as $key) {
            Assert::assertArrayHasKey($key, $data);
        }
        foreach (['taxBase', 'taxAmount', 'contributions', 'totalToPay'] as $key) {
            Assert::assertArrayHasKey($key, $data['total']);
        }
        Assert::assertNotEmpty($data['byEntity']);
        $I->seeResponseContainsJson([
            'data' => ['byEntity' => [[
                'legalEntityId' => $entityId,
                'regime' => 'usn_income',
                'rate' => 6,
                'taxBase' => $income,
                'taxAmount' => 3000,
            ]]],
        ]);

        // Фильтр одним юрлицом — ровно одна строка.
        $I->sendGET('/tax/calculation/consolidated?' . self::PERIOD . '&legalEntityId=' . $entityId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $rows = $I->grabDataFromResponseByJsonPath('$.data.byEntity')[0];
        Assert::assertCount(1, $rows);
        Assert::assertSame($entityId, $rows[0]['legalEntityId']);
        Assert::assertSame($income, $rows[0]['taxBase']);
        Assert::assertSame(3000, $rows[0]['taxAmount']);
    }

    public function profileRequiresExistingLegalEntity(ApiTester $I): void
    {
        $I->sendPOST('/tax/profile', [
            'regime' => 'usn_income',
            'rate' => 6,
            'legalEntityId' => 999999,
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendGET('/tax/profile?legalEntityId=999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // Без legalEntityId — глобальный профиль (проверка контура без юрлица).
        $I->sendPOST('/tax/profile', ['regime' => 'usn_income', 'rate' => 6]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['legalEntityId' => null, 'regime' => 'usn_income']]);

        // Возврат к исходному состоянию: глобальный профиль деактивируется.
        $I->sendPOST('/tax/profile', ['regime' => 'usn_income', 'rate' => 6, 'isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/tax/profile');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    private function suffix(): string
    {
        return bin2hex(random_bytes(4));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createEntity(ApiTester $I, array $overrides = []): int
    {
        $I->sendPOST('/legal-entities', array_merge([
            'name' => 'LE-' . $this->suffix(),
            'inn' => (string) random_int(1_000_000_000, 9_999_999_999),
        ], $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->createdEntities[] = $id;

        return $id;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createWallet(ApiTester $I, array $overrides = []): int
    {
        $I->sendPOST('/wallets', array_merge([
            'name' => 'LE-W-' . $this->suffix(),
            'currency' => 'RUB',
        ], $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->createdWallets[] = $id;

        return $id;
    }
}
