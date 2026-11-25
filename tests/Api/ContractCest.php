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

use function bin2hex;
use function dirname;
use function exec;
use function is_array;
use function random_bytes;

/**
 * Тесты модуля Contract (договоры).
 */
final readonly class ContractCest
{
    public function _after(ApiTester $I): void
    {
        $this->cleanup();
    }

    public function createContract(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Договор-' . $suffix);

        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'validTo' => '2026-12-31',
            'amount' => 5000000,
            'currency' => 'RUB',
            'subject' => 'Поставка оборудования',
            'description' => 'Основной договор',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'number' => 'ДОГ-' . $suffix,
                'counterpartyId' => $counterpartyId,
                'status' => 'draft',
                'amount' => 5000000,
                'validTo' => '2026-12-31',
            ],
        ]);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->assertGreaterThan(0, $id);
    }

    public function createContactOnlyContract(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $contactId = $this->createContact($I, 'Контакт Договор-' . $suffix);

        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-К-' . $suffix,
            'contactId' => $contactId,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'subject' => 'Поставка',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'number' => 'ДОГ-К-' . $suffix,
                'counterpartyId' => null,
                'contactId' => $contactId,
                'contactName' => 'Контакт Договор-' . $suffix,
            ],
        ]);
    }

    public function moduleRulesChooseRecipient(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Модули-' . $suffix);
        $contactId = $this->createContact($I, 'Контакт Модули-' . $suffix);

        try {
            $I->sendPATCH('/modules/counterparty', ['enabled' => false]);
            $I->seeResponseCodeIs(HttpCode::OK);

            $I->sendPOST('/contracts', [
                'number' => 'ДОГ-МК-' . $suffix,
                'contactId' => $contactId,
                'signedAt' => '2026-01-10',
                'validFrom' => '2026-01-10',
                'subject' => 'Поставка',
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);

            $I->sendPOST('/contracts', [
                'number' => 'ДОГ-МКК-' . $suffix,
                'counterpartyId' => $counterpartyId,
                'signedAt' => '2026-01-10',
                'validFrom' => '2026-01-10',
                'subject' => 'Поставка',
            ]);
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

            $I->sendPATCH('/modules/contact', ['enabled' => false]);
            $I->seeResponseCodeIs(HttpCode::OK);

            $I->sendPOST('/contracts', [
                'number' => 'ДОГ-МБ-' . $suffix,
                'contactId' => $contactId,
                'signedAt' => '2026-01-10',
                'validFrom' => '2026-01-10',
                'subject' => 'Поставка',
            ]);
            $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        } finally {
            $I->sendPATCH('/modules/counterparty', ['enabled' => true]);
            $I->sendPATCH('/modules/contact', ['enabled' => true]);
        }
    }

    public function createContractWithoutRecipientFails(ApiTester $I): void
    {
        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-Б-' . bin2hex(random_bytes(4)),
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'subject' => 'Поставка',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function createContractRequiresCounterparty(ApiTester $I): void
    {
        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-1',
            'counterpartyId' => 99999999,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'subject' => 'Поставка',
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function createContractInvalidValidFromFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Период-' . $suffix);

        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-П-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-12-31',
            'validTo' => '2026-01-10',
            'subject' => 'Поставка',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createContractDuplicateNumberFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Дубль-' . $suffix);

        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-Д-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'subject' => 'Поставка',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-Д-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'subject' => 'Поставка',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function createContractInvalidInputFails(ApiTester $I): void
    {
        $I->sendPOST('/contracts', [
            'number' => '',
            'counterpartyId' => 'abc',
            'signedAt' => 'не-дата',
            'validFrom' => '2026-01-10',
            'amount' => -5,
            'subject' => '',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function viewReturnsContract(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Просмотр-' . $suffix);

        $id = $this->createContractViaApi($I, $suffix, $counterpartyId);

        $I->sendGET("/contracts/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $id,
                'counterpartyId' => $counterpartyId,
                'counterpartyName' => 'Контрагент Просмотр-' . $suffix,
            ],
        ]);

        $I->sendGET('/contracts/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function updateContractChangesDetails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Изменение-' . $suffix);

        $id = $this->createContractViaApi($I, $suffix, $counterpartyId);

        $I->sendPATCH("/contracts/{$id}", [
            'amount' => 9900000,
            'validTo' => '2027-06-30',
            'description' => 'Обновлённый',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/contracts/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $id,
                'amount' => 9900000,
                'validTo' => '2027-06-30',
                'description' => 'Обновлённый',
            ],
        ]);
    }

    public function updateContractEmptyBodyFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Пусто-' . $suffix);

        $id = $this->createContractViaApi($I, $suffix, $counterpartyId);

        $I->sendPATCH("/contracts/{$id}", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function activateChangesStatus(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Активация-' . $suffix);

        $id = $this->createContractViaApi($I, $suffix, $counterpartyId);

        $I->sendPOST("/contracts/{$id}/activate");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'active']]);
    }

    public function terminateChangesStatus(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Росторже-' . $suffix);

        $id = $this->createContractViaApi($I, $suffix, $counterpartyId);

        $I->sendPOST("/contracts/{$id}/activate");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/contracts/{$id}/terminate");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'terminated']]);
    }

    public function terminateDraftFails(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Росторже2-' . $suffix);

        $id = $this->createContractViaApi($I, $suffix, $counterpartyId);

        $I->sendPOST("/contracts/{$id}/terminate");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function deleteContractRemovesIt(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Удаление-' . $suffix);

        $id = $this->createContractViaApi($I, $suffix, $counterpartyId);

        $I->sendDELETE("/contracts/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/contracts/{$id}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/contracts/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function listSupportsFilters(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Список-' . $suffix);

        $first = $this->createContractViaApi($I, $suffix, $counterpartyId);
        $second = $this->createContractViaApi($I, $suffix . 'b', $counterpartyId);

        $I->sendGET('/contracts?counterpartyId=' . $counterpartyId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $ids = array_map(static fn(array $row): int => (int) $row['id'], $this->responseData($I));
        $I->assertContains($first, $ids);
        $I->assertContains($second, $ids);

        $I->sendGET('/contracts?status=draft');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertContains($first, array_map(static fn(array $row): int => (int) $row['id'], $this->responseData($I)));

        $I->sendGET('/contracts?status=bogus');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/contracts?counterpartyId=99999999');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertCount(0, $this->responseData($I));
    }

    public function listByExpiringDays(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент Истек-' . $suffix);

        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-И-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'validTo' => (new \DateTimeImmutable('today'))->modify('+15 days')->format('Y-m-d'),
            'subject' => 'Истекающий',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->sendPOST("/contracts/{$I->grabDataFromResponseByJsonPath('$.data.id')[0]}/activate");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/contracts?expiringDays=30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertNotEmpty($this->responseData($I));
    }

    public function counterpartyContractsEndpoint(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $counterpartyId = $this->createCounterparty($I, 'Контрагент ЭП-' . $suffix);

        $id = $this->createContractViaApi($I, $suffix, $counterpartyId);

        $I->sendGET("/counterparties/{$counterpartyId}/contracts");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $id]]]);

        $I->sendGET('/counterparties/99999999/contracts');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    /**
     * @return array<int, mixed>
     */
    private function responseData(ApiTester $I): array
    {
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items');
        return is_array($matches[0] ?? null) ? $matches[0] : [];
    }

    private function createCounterparty(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function createContact(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contacts', ['fullName' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function createContractViaApi(ApiTester $I, string $suffix, int $counterpartyId): int
    {
        $I->sendPOST('/contracts', [
            'number' => 'ДОГ-' . $suffix,
            'counterpartyId' => $counterpartyId,
            'signedAt' => '2026-01-10',
            'validFrom' => '2026-01-10',
            'validTo' => '2026-12-31',
            'amount' => 1000000,
            'currency' => 'RUB',
            'subject' => 'Поставка',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function cleanup(): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }
}