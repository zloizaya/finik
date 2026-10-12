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
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function mb_convert_encoding;
use function mkdir;
use function random_bytes;
use function strlen;
use function sys_get_temp_dir;
use function unlink;

use const UPLOAD_ERR_OK;

/**
 * Тесты мастера импорта (шаг 1 preview + шаг 2 commit):
 * колонки/маппинг, создание транзакций, ошибки строк, RBAC, идемпотентность.
 */
final class ImportCest
{
    /** Шапка CSV: дата, тип, сумма, контрагент, ИНН, описание (0..5). */
    private const CSV_HEADER = "Дата;Тип;Сумма;Контрагент;ИНН;Описание\n";

    /** Ожидаемый автоподхват колонок для {@see self::CSV_HEADER}. */
    private const SUGGESTED_MAPPING = [
        'date' => 0,
        'type' => 1,
        'amount' => 2,
        'counterpartyInn' => 4,
        'counterpartyName' => 3,
        'description' => 5,
    ];

    /** Маппинг колонок фикстуры (те же индексы, что в SUGGESTED_MAPPING). */
    private const FIXTURE_MAPPING = [
        'date' => 0,
        'type' => 1,
        'amount' => 2,
        'counterpartyName' => 3,
        'counterpartyInn' => 4,
        'description' => 5,
    ];

    /** Автоподхват нормализованных колонок банковских выписок (Клиент-Банк / Statement XLSX). */
    private const BANK_MAPPING = [
        'date' => 0,
        'type' => 1,
        'amount' => 2,
        'counterpartyName' => 3,
        'counterpartyInn' => 4,
        'description' => 5,
    ];

    /** @var list<string> */
    private array $tempFiles = [];

    /** @var list<string> Кошельки, созданные тестами — чистятся в `_after`. */
    private array $walletIds = [];

    /**
     * Заголовки REST-модуля живут между тестами, а сьют шуффлится: без нормализации
     * multipart-запрос уйдёт с `Content-Type: application/json` от прошлого теста.
     */
    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function _after(ApiTester $I): void
    {
        foreach ($this->tempFiles as $path) {
            unlink($path);
        }
        $this->tempFiles = [];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->deleteHeader('Idempotency-Key');

        foreach ($this->walletIds as $walletId) {
            $this->deleteWalletFully($I, $walletId);
        }
        $this->walletIds = [];

        // Сессии импорта (стейдж-файлы + журнал) в тестовой БД больше не нужны.
        exec('php ' . dirname(__DIR__, 2) . '/yii import:purge --days=0 2>&1');
        // Контрагентов из строк создаёт импорт; сиды контрагентов восстановит db:seed.
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function previewReturnsColumnsAndSuggestedMapping(ApiTester $I): void
    {
        $sessionId = $this->preview($I, self::CSV_HEADER
            . "2026-01-15;доход;1500,50;ООО Ромашка;7701234567;Оплата счёта №5\n"
            . "2026-01-16;расход;999;ИП Иванов;780123456789;Аренда офиса\n");

        $I->seeResponseContainsJson([
            'data' => [
                'sessionId' => $sessionId,
                'fileName' => 'ops.csv',
                'columns' => ['Дата', 'Тип', 'Сумма', 'Контрагент', 'ИНН', 'Описание'],
                'rowCount' => 2,
                'suggestedMapping' => self::SUGGESTED_MAPPING,
                'detectedEncoding' => 'UTF-8',
                'detectedDelimiter' => ';',
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data.sampleRows[1][0]');
    }

    public function previewDetectsWindows1251(ApiTester $I): void
    {
        $utf8 = self::CSV_HEADER . "2026-01-15;доход;100;ООО Ромашка;7701234567;Оплата\n";

        $this->preview($I, mb_convert_encoding($utf8, 'Windows-1251', 'UTF-8'), 'cp1251.csv');

        $I->seeResponseContainsJson([
            'data' => [
                'detectedEncoding' => 'Windows-1251',
                'columns' => ['Дата', 'Тип', 'Сумма', 'Контрагент', 'ИНН', 'Описание'],
            ],
        ]);
    }

    public function previewParsesClientBankExchangeFile(ApiTester $I): void
    {
        $path = dirname(__DIR__, 2) . '/files_demo/kl_to_1c.txt';

        if (!file_exists($path)) {
            codecept_debug('files_demo/kl_to_1c.txt not found — skipping.');
            return;
        }

        $this->upload($I, (string) file_get_contents($path), 'kl_to_1c.txt');
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'columns' => ['Дата', 'Тип', 'Сумма', 'Контрагент', 'ИНН контрагента', 'Назначение платежа'],
                'rowCount' => 155,
                'detectedEncoding' => 'Windows-1251',
                'suggestedMapping' => self::BANK_MAPPING,
            ],
        ]);
    }

    public function previewParsesBankStatementXlsxFile(ApiTester $I): void
    {
        $path = dirname(__DIR__, 2) . '/files_demo/Statement 40702810570010391067 01.01.2026-12.10.2026.xlsx';

        if (!file_exists($path)) {
            codecept_debug('files_demo/Statement …xlsx not found — skipping.');
            return;
        }

        $this->upload($I, (string) file_get_contents($path), 'statement.xlsx');
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'columns' => ['Дата', 'Тип', 'Сумма', 'Контрагент', 'ИНН контрагента', 'Назначение платежа'],
                'rowCount' => 155,
                'suggestedMapping' => self::BANK_MAPPING,
            ],
        ]);
    }

    public function commitClientBankExchangeCreatesTransactions(ApiTester $I): void
    {
        $path = dirname(__DIR__, 2) . '/files_demo/kl_to_1c.txt';

        if (!file_exists($path)) {
            codecept_debug('files_demo/kl_to_1c.txt not found — skipping.');
            return;
        }

        $walletId = $this->createWallet($I);
        $this->upload($I, (string) file_get_contents($path), 'kl_to_1c.txt');
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $sessionId = (int) $I->grabDataFromResponseByJsonPath('$.data.sessionId')[0];

        $this->commit($I, $sessionId, $walletId, self::BANK_MAPPING);

        // Все 155 операций файла импортированы без ошибок.
        $I->seeResponseContainsJson([
            'data' => ['imported' => 155, 'skipped' => 0],
        ]);
        $I->sendGET('/transactions', ['walletId' => $walletId, 'perPage' => 1]);
        $I->seeResponseContainsJson(['data' => ['total' => 155]]);
    }

    public function previewWithoutFileReturnsUnprocessable(ApiTester $I): void
    {
        $I->sendPOST('/imports/preview');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function previewBinaryFileReturnsUnprocessable(ApiTester $I): void
    {
        $this->upload($I, "\x00\x01\x02\xFF\xFE binary", 'blob.bin');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function previewHeaderOnlyReturnsUnprocessable(ApiTester $I): void
    {
        $this->upload($I, self::CSV_HEADER, 'empty.csv');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_message' => 'File has no data rows.']);
    }

    public function commitCreatesTransactionsAndMarksSessionCommitted(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $sessionId = $this->preview($I, self::CSV_HEADER
            . "2026-01-15;доход;1500,50;ООО Ромашка;7701234567;Оплата счёта №5\n"
            . "2026-01-16;расход;999;ИП Иванов;780123456789;Аренда офиса\n");

        $this->commit($I, $sessionId, $walletId, self::FIXTURE_MAPPING);

        $I->seeResponseContainsJson([
            'data' => ['imported' => 2, 'skipped' => 0, 'errors' => []],
        ]);

        // Обе операции реально в кошельке (кошелёк новый — счёт точный).
        $I->sendGET('/transactions', ['walletId' => $walletId, 'perPage' => 50]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);

        $I->sendGET('/imports/' . $sessionId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'committed',
                'importedCount' => 2,
                'skippedCount' => 0,
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data.committedAt');
    }

    public function commitWithBrokenRowContinuesImport(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $sessionId = $this->preview($I, self::CSV_HEADER
            . "2026-01-15;доход;100;ООО Ромашка;7701234567;Первая\n"
            . "вчера;доход;100;ООО Ромашка;7701234567;Битая дата\n"
            . "2026-01-16;расход;200;ИП Иванов;780123456789;Третья\n");

        $this->commit($I, $sessionId, $walletId, self::FIXTURE_MAPPING);

        $I->seeResponseContainsJson([
            'data' => ['imported' => 2, 'skipped' => 1],
        ]);
        $error = (string) $I->grabDataFromResponseByJsonPath('$.data.errors[0]')[0];
        // Номер строки — счётчик записей CSV (шапка = 1, битая строка = 3).
        $I->assertStringStartsWith('row 3: cannot parse date', $error);

        // Импорт не прерван: в кошельке обе валидные операции.
        $I->sendGET('/transactions', ['walletId' => $walletId, 'perPage' => 50]);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);
    }

    public function commitWithCurrencyMismatchSkipsRow(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $contents = "Дата;Тип;Сумма;Валюта\n"
            . "2026-01-15;доход;100;RUB\n"
            . "2026-01-16;доход;100;USD\n";
        $sessionId = $this->preview($I, $contents, 'currency.csv');

        $this->commit($I, $sessionId, $walletId, ['date' => 0, 'type' => 1, 'amount' => 2, 'currency' => 3]);

        $I->seeResponseContainsJson([
            'data' => ['imported' => 1, 'skipped' => 1],
        ]);
        $error = (string) $I->grabDataFromResponseByJsonPath('$.data.errors[0]')[0];
        $I->assertStringStartsWith('row 3: currency "USD" does not match wallet currency "RUB"', $error);
    }

    public function commitWithMissingRequiredMappingFieldReturnsUnprocessable(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $sessionId = $this->preview($I, self::CSV_HEADER . "2026-01-15;доход;100;ООО Ромашка;7701234567;X\n");

        $this->commit($I, $sessionId, $walletId, ['date' => 0, 'type' => 1], noAssert: true);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_message' => 'mapping must include required fields: amount.']);
    }

    public function commitWithUnknownMappingFieldReturnsUnprocessable(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $sessionId = $this->preview($I, self::CSV_HEADER . "2026-01-15;доход;100;ООО Ромашка;7701234567;X\n");

        $this->commit($I, $sessionId, $walletId, self::FIXTURE_MAPPING + ['hacker' => 0], noAssert: true);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_message' => 'Unknown mapping field "hacker".']);
    }

    public function commitWithoutWalletIdReturnsUnprocessable(ApiTester $I): void
    {
        $sessionId = $this->preview($I, self::CSV_HEADER . "2026-01-15;доход;100;ООО Ромашка;7701234567;X\n");

        $I->sendPOST('/imports/commit', [
            'sessionId' => $sessionId,
            'mapping' => self::FIXTURE_MAPPING,
            // defaults непуст (иначе сработает Required), но без walletId —
            // ловим ручную проверку контроллера, а не валидатор.
            'defaults' => ['categoryId' => null],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_message' => '"defaults.walletId" is required and must be a positive integer.']);
    }

    public function commitWithUnknownWalletReturnsNotFound(ApiTester $I): void
    {
        $sessionId = $this->preview($I, self::CSV_HEADER . "2026-01-15;доход;100;ООО Ромашка;7701234567;X\n");

        $I->sendPOST('/imports/commit', [
            'sessionId' => $sessionId,
            'mapping' => self::FIXTURE_MAPPING,
            'defaults' => ['walletId' => 99999999],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function commitWithUnknownDefaultCategoryReturnsUnprocessable(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $sessionId = $this->preview($I, self::CSV_HEADER . "2026-01-15;доход;100;ООО Ромашка;7701234567;X\n");

        $this->commit($I, $sessionId, $walletId, self::FIXTURE_MAPPING, defaults: [
            'walletId' => (int) $walletId,
            'categoryId' => 99999999,
        ], noAssert: true);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_message' => 'default category 99999999 not found.']);
    }

    public function commitUnknownSessionReturnsNotFound(ApiTester $I): void
    {
        $I->sendPOST('/imports/commit', [
            'sessionId' => 99999999,
            'mapping' => self::FIXTURE_MAPPING,
            'defaults' => ['walletId' => 1],
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function commitTwiceReturnsConflict(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $sessionId = $this->preview($I, self::CSV_HEADER . "2026-01-15;доход;100;ООО Ромашка;7701234567;X\n");

        $body = [
            'sessionId' => $sessionId,
            'mapping' => self::FIXTURE_MAPPING,
            'defaults' => ['walletId' => (int) $walletId],
        ];

        $I->sendPOST('/imports/commit', $body);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Без Idempotency-Key повтор доходит до сервиса и получает 409.
        $I->sendPOST('/imports/commit', $body);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function commitReplayWithIdempotencyKeyReturnsStoredResult(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $sessionId = $this->preview($I, self::CSV_HEADER
            . "2026-01-15;доход;100;ООО Ромашка;7701234567;X\n"
            . "2026-01-16;доход;200;ООО Ромашка;7701234567;Y\n");
        $key = 'import-' . bin2hex(random_bytes(8));

        $body = [
            'sessionId' => $sessionId,
            'mapping' => self::FIXTURE_MAPPING,
            'defaults' => ['walletId' => (int) $walletId],
        ];

        $I->haveHttpHeader('Idempotency-Key', $key);
        $I->sendPOST('/imports/commit', $body);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Idempotency-Replayed', 'false');
        $I->seeResponseContainsJson(['data' => ['imported' => 2, 'skipped' => 0]]);

        $I->sendPOST('/imports/commit', $body);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Idempotency-Replayed', 'true');
        $I->seeResponseContainsJson(['data' => ['imported' => 2, 'skipped' => 0]]);
        $I->deleteHeader('Idempotency-Key');

        // Replay не создал дублей.
        $I->sendGET('/transactions', ['walletId' => $walletId, 'perPage' => 50]);
        $I->seeResponseContainsJson(['data' => ['total' => 2]]);
    }

    public function listSessionsReturnsPaginationEnvelope(ApiTester $I): void
    {
        $this->preview($I, self::CSV_HEADER . "2026-01-15;доход;100;ООО Ромашка;7701234567;X\n");

        $I->sendGET('/imports', ['page' => 1, 'perPage' => 5]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data.items[0].id');
        $I->seeResponseJsonMatchesJsonPath('$.data.total');
        $I->seeResponseJsonMatchesJsonPath('$.data.page');
        $I->seeResponseJsonMatchesJsonPath('$.data.perPage');
        $I->seeResponseJsonMatchesJsonPath('$.data.pages');
    }

    public function viewSessionReturnsNotFoundForUnknownId(ApiTester $I): void
    {
        $I->sendGET('/imports/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function importForbiddenForAccountant(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));

        $I->sendGET('/imports');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->upload($I, self::CSV_HEADER . "2026-01-15;доход;100;ООО Ромашка;7701234567;X\n", 'forbidden.csv');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function importAllowedForManager(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));

        $this->preview($I, self::CSV_HEADER . "2026-01-15;доход;100;ООО Ромашка;7701234567;X\n");
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendGET('/imports', ['perPage' => 5]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function requestsRequireAuthentication(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');

        $I->sendGET('/imports');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    /** Загрузка файла + валидный preview (201). Возвращает sessionId. */
    private function preview(ApiTester $I, string $contents, string $name = 'ops.csv'): int
    {
        $this->upload($I, $contents, $name);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.sessionId')[0];
    }

    /**
     * Успешный commit (200) — либо `noAssert`, если ожидается ошибка валидации.
     *
     * @param array<string, int> $mapping
     * @param array<string, mixed> $defaults
     */
    private function commit(
        ApiTester $I,
        int $sessionId,
        string $walletId,
        array $mapping,
        array $defaults = [],
        bool $noAssert = false,
    ): void {
        if ($defaults === []) {
            $defaults = ['walletId' => (int) $walletId];
        }

        $I->sendPOST('/imports/commit', [
            'sessionId' => $sessionId,
            'mapping' => $mapping,
            'defaults' => $defaults,
        ]);

        if (!$noAssert) {
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    /** multipart-загрузка файла: сбрасываем JSON Content-Type ради boundary. */
    private function upload(ApiTester $I, string $contents, string $name): void
    {
        $I->deleteHeader('Content-Type');
        $I->sendPOST('/imports/preview', [], [
            'file' => $this->file($contents, $name, 'application/octet-stream'),
        ]);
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
        $directory = sys_get_temp_dir() . '/finik-imports';

        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        $path = $directory . '/' . bin2hex(random_bytes(6)) . '-' . $name;
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function createWallet(ApiTester $I): string
    {
        $I->sendPOST('/wallets', [
            'name' => 'Импорт-' . bin2hex(random_bytes(4)),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $walletId = (string) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->walletIds[] = $walletId;

        return $walletId;
    }

    /** Удалить операции кошелька, затем сам кошелёк (список непостраничный — операций мало). */
    private function deleteWalletFully(ApiTester $I, string $walletId): void
    {
        $I->sendGET('/transactions', ['walletId' => $walletId, 'perPage' => 200]);
        foreach ($I->grabDataFromResponseByJsonPath('$.data.items[*].id') as $id) {
            $I->sendDELETE('/transactions/' . $id);
        }

        $I->sendDELETE('/wallets/' . $walletId);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }
}
