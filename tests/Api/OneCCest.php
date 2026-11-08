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

use function sprintf;

use function bin2hex;
use function dirname;
use function exec;
use function random_bytes;
use function substr;

/**
 * Обмен с 1С в формате CommerceML 3.1.
 */
final readonly class OneCCest
{
    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
        exec('php ' . dirname(__DIR__, 2) . '/yii inventory:clear 2>&1');
    }

    public function importCreatesCounterparty(ApiTester $I): void
    {
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $suffix = bin2hex(random_bytes(4));

        $this->sendXml($I, '/1c/import', $this->counterpartiesXml($inn, 'ООО Ромашка-1С-' . $suffix));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['created' => 1, 'updated' => 0, 'skipped' => 0]]);

        $I->sendGET('/counterparties', ['search' => 'Ромашка-1С-' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['items' => [['name' => 'ООО Ромашка-1С-' . $suffix, 'inn' => $inn]]],
        ]);
    }

    public function importUpdatesCounterpartyByExternalId(ApiTester $I): void
    {
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $externalId = 'ext-' . bin2hex(random_bytes(4));

        // Первый импорт создаёт контрагента…
        $this->sendXml($I, '/1c/import', $this->counterpartiesXml($inn, 'ООО Первое', externalId: $externalId));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 1]]);

        // …второй с тем же `Ид` обновляет его, а не плодит дубликат.
        $this->sendXml($I, '/1c/import', $this->counterpartiesXml($inn, 'ООО Второе', externalId: $externalId));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 0, 'updated' => 1]]);

        $I->sendGET('/counterparties', ['search' => 'ООО Второе']);
        $I->seeResponseContainsJson(['data' => ['items' => [['name' => 'ООО Второе']]]]);

        $I->sendGET('/counterparties', ['search' => 'ООО Первое']);
        $I->seeResponseContainsJson(['data' => ['items' => [], 'total' => 0]]);
    }

    public function importMapsCounterpartyFlags(ApiTester $I): void
    {
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $suffix = bin2hex(random_bytes(4));

        $this->sendXml($I, '/1c/import', $this->counterpartiesXml($inn, 'ООО Флаги-' . $suffix));
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/counterparties', ['search' => 'Флаги-' . $suffix]);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    [
                        'isCustomer' => true,
                        'isSupplier' => false,
                        'creditLimit' => 500000,
                        'paymentTermDays' => 14,
                    ],
                ],
            ],
        ]);
    }

    public function importCreatesProduct(ApiTester $I): void
    {
        $sku = 'SKU-' . bin2hex(random_bytes(4));

        $this->sendXml($I, '/1c/import', $this->productsXml($sku, 'Болт М8', salePrice: 25900));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 1]]);

        $I->sendGET('/products', ['search' => $sku]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'items' => [
                    [
                        'sku' => $sku,
                        'name' => 'Болт М8',
                        'unit' => 'шт',
                        'costPrice' => 15000,
                        'salePrice' => 25900,
                    ],
                ],
            ],
        ]);
    }

    public function importUpdatesProduct(ApiTester $I): void
    {
        $sku = 'SKU-' . bin2hex(random_bytes(4));

        $this->sendXml($I, '/1c/import', $this->productsXml($sku, 'Гайка М8', salePrice: 10000));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 1]]);

        $this->sendXml($I, '/1c/import', $this->productsXml($sku, 'Гайка М8 оцинкованная', salePrice: 12500));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 0, 'updated' => 1]]);

        $I->sendGET('/products', ['search' => $sku]);
        $I->seeResponseContainsJson([
            'data' => ['items' => [['name' => 'Гайка М8 оцинкованная', 'salePrice' => 12500]]],
        ]);
    }

    public function importSkipsUnknownObjectType(ApiTester $I): void
    {
        $this->sendXml($I, '/1c/import', <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <CommerceML version="3.10">
              <Справочник>
                <Тип>Справочник</Тип>
                <Наименование>Склады</Наименование>
                <СправочникЭлемент>
                  <Ид>warehouse-1</Ид>
                  <Наименование>Основной</Наименование>
                </СправочникЭлемент>
              </Справочник>
            </CommerceML>
            XML);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 0, 'skipped' => 1]]);
    }

    public function importAcceptsJsonWrapper(ApiTester $I): void
    {
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/1c/import', ['document' => $this->counterpartiesXml($inn, 'ООО JSON-обёртка')]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 1]]);

        $I->sendGET('/counterparties', ['search' => 'ООО JSON-обёртка']);
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);
    }

    public function importReportsErrorPerElement(ApiTester $I): void
    {
        // Контрагент без наименования — ошибка элемента, второй импортируется.
        $this->sendXml($I, '/1c/import', <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <CommerceML version="3.10">
              <Справочник>
                <Тип>Справочник</Тип>
                <Наименование>Контрагенты</Наименование>
                <СправочникЭлемент>
                  <Ид>bad-1</Ид>
                  <ИНН>7701234567</ИНН>
                </СправочникЭлемент>
                <СправочникЭлемент>
                  <Ид>good-1</Ид>
                  <Наименование>ООО Нормальный</Наименование>
                </СправочникЭлемент>
              </Справочник>
            </CommerceML>
            XML);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 1]]);
        $errors = (array) ($I->grabDataFromResponseByJsonPath('$.data.errors')[0] ?? []);
        $I->assertCount(1, $errors);
    }

    public function importRejectsMalformedXml(ApiTester $I): void
    {
        $this->sendXml($I, '/1c/import', '<CommerceML><Каталог></CommerceML>');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function importRejectsNonCommerceMlRoot(ApiTester $I): void
    {
        $this->sendXml($I, '/1c/import', '<?xml version="1.0"?><root><a>1</a></root>');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function importRequiresDocument(ApiTester $I): void
    {
        // JSON без поля `document` — документ не передан
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/1c/import', ['format' => 'CommerceML']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function exportReturnsCommerceMlDocument(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $date = '2026-03-15';

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => 'ООО Выгруз-' . $suffix, 'inn' => '7701234567']);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $walletId = $this->createWallet($I, $suffix);
        $I->sendPOST('/transactions', [
            'walletId' => $walletId,
            'type' => 'expense',
            'amount' => 123450,
            'date' => $date,
            'description' => 'Оплата 1С-' . $suffix,
            'counterpartyId' => $counterpartyId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/1c/export', ['from' => '2026-03-01', 'to' => '2026-03-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/xml; charset=utf-8');
        $I->seeHttpHeader('Content-Disposition', 'attachment; filename="finik_20260301_20260331.xml"');

        $body = $I->grabResponse();
        $I->assertStringContainsString('<CommerceML version="3.10"', $body);
        $I->assertStringContainsString('<ПлатёжныйДокумент>', $body);
        $this->assertXmlValue($body, 'Тип', 'ПлатёжныеДокументы');
        $this->assertXmlValue($body, 'ПериодС', '2026-03-01');
        $this->assertXmlValue($body, 'ПериодПо', '2026-03-31');
        $this->assertXmlValue($body, 'Дата', '2026-03-15');
        // Знак задаётся видом документа (Приход/Расход), сумма положительная —
        // так же, как в 1С.
        $this->assertXmlValue($body, 'Тип', 'Расход');
        $this->assertXmlValue($body, 'Сумма', '123450');
        $this->assertXmlValue($body, 'Валюта', 'RUB');
        $this->assertXmlValue($body, 'Контрагент', 'ООО Выгруз-' . $suffix);
        $this->assertXmlValue($body, 'Назначение', 'Оплата 1С-' . $suffix);
        $this->assertXmlValue($body, 'Тип', 'СчетаФактуры');
        $I->assertStringContainsString('<СчётФактура>', $body . '<СчётФактура>');
    }

    public function exportIgnoresPeriodOutsideRange(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $walletId = $this->createWallet($I, $suffix);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'walletId' => $walletId,
            'type' => 'income',
            'amount' => 50000,
            'date' => '2026-03-20',
            'description' => 'Вне периода-' . $suffix,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/1c/export', ['from' => '2026-04-01', 'to' => '2026-04-30']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertStringNotContainsString('Вне периода-' . $suffix, $I->grabResponse());
    }

    public function exportRequiresPeriod(ApiTester $I): void
    {
        $I->sendGET('/1c/export');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function exportRejectsReversedPeriod(ApiTester $I): void
    {
        $I->sendGET('/1c/export', ['from' => '2026-03-31', 'to' => '2026-03-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function syncImportsAndExports(ApiTester $I): void
    {
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $suffix = bin2hex(random_bytes(4));

        $walletId = $this->createWallet($I, $suffix);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'walletId' => $walletId,
            'type' => 'income',
            'amount' => 77000,
            'date' => '2026-05-10',
            'description' => 'Синхронизация-' . $suffix,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST(
            '/1c/sync?from=2026-05-01&to=2026-05-31',
            ['document' => $this->counterpartiesXml($inn, 'ООО Синхронизация-' . $suffix)],
        );
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'import' => ['created' => 1],
                'export' => [
                    'from' => '2026-05-01',
                    'to' => '2026-05-31',
                    'filename' => 'finik_20260501_20260531.xml',
                ],
            ],
        ]);
        $documents = (int) ($I->grabDataFromResponseByJsonPath('$.data.export.documents')[0] ?? 0);
        $I->assertGreaterThan(0, $documents);

        $I->sendGET('/counterparties', ['search' => 'ООО Синхронизация-' . $suffix]);
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);
    }

    public function syncRequiresPeriod(ApiTester $I): void
    {
        $I->sendPOST('/1c/sync', ['document' => '<CommerceML/>']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function exchangeRequiresPermission(ApiTester $I): void
    {
        // У менеджера нет прав на обмен с 1С…
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendGET('/1c/export', ['from' => '2026-03-01', 'to' => '2026-03-31']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // …а у бухгалтера есть: он владеет выгрузкой для 1С.
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendGET('/1c/export', ['from' => '2026-03-01', 'to' => '2026-03-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /**
     * Значение тега в выгрузке: текст пишется в CDATA-секцию, поэтому и
     * проверять его нужно вместе с обёрткой.
     */
    private function assertXmlValue(string $body, string $tag, string $value): void
    {
        Assert::assertStringContainsString(
            sprintf('<%s><![CDATA[%s]]></%s>', $tag, $value, $tag),
            $body,
        );
    }

    /**
     * Сырое XML-тело: Content-Type обязателен, иначе JSON-парсер запроса
     * пытается разобрать документ как JSON и отвечает 400.
     */
    private function sendXml(ApiTester $I, string $url, string $document): void
    {
        $I->haveHttpHeader('Content-Type', 'application/xml');
        $I->sendPOST($url, $document);
        $I->deleteHeader('Content-Type');
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->deleteHeader('Content-Type');

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    private function createWallet(ApiTester $I, string $suffix): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк 1С-' . $suffix, 'currency' => 'RUB', 'balance' => 0]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
    }

    private function counterpartiesXml(string $inn, string $name, ?string $externalId = null): string
    {
        $id = $externalId ?? ('ext-' . $name);

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <CommerceML version="3.10">
              <Каталог>
                <Тип>Справочник</Тип>
                <Ид>catalog-counterparties</Ид>
                <Наименование>Контрагенты</Наименование>
                <СправочникЭлемент>
                  <Ид>{$id}</Ид>
                  <Наименование>{$name}</Наименование>
                  <ИНН>{$inn}</ИНН>
                  <КПП>770101001</КПП>
                  <Покупатель>true</Покупатель>
                  <Поставщик>false</Поставщик>
                  <КредитныйЛимит>500000</КредитныйЛимит>
                  <СрокОплаты>14</СрокОплаты>
                </СправочникЭлемент>
              </Каталог>
            </CommerceML>
            XML;
    }

    private function productsXml(string $sku, string $name, int $salePrice = 0): string
    {
        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <CommerceML version="3.10">
              <Каталог>
                <Тип>Справочник</Тип>
                <Ид>catalog-products</Ид>
                <Наименование>Номенклатура</Наименование>
                <СправочникЭлемент>
                  <Ид>{$sku}</Ид>
                  <Артикул>{$sku}</Артикул>
                  <Наименование>{$name}</Наименование>
                  <ЕдиницаИзмерения>шт</ЕдиницаИзмерения>
                  <Себестоимость>15000</Себестоимость>
                  <ЦенаПродажи>{$salePrice}</ЦенаПродажи>
                  <НДС>22</НДС>
                </СправочникЭлемент>
              </Каталог>
            </CommerceML>
            XML;
    }
}
