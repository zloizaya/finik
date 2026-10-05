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
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Writer\Word2007 as Word2007Writer;

use function array_intersect;
use function array_map;
use function array_values;
use function bin2hex;
use function file_put_contents;
use function is_file;
use function json_decode;
use function sort;
use function strlen;
use function file_get_contents;
use function gzuncompress;
use function md5;
use function preg_match_all;
use function random_bytes;
use function str_repeat;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const UPLOAD_ERR_OK;

/**
 * Тесты модуля шаблонов документов (N): загрузка DOCX/XLSX, справочник
 * плейсхолдеров, активный шаблон и его влияние на PDF счёта.
 *
 * Файлы собираются настоящим writer'ом PhpWord — сервер проверяет пакет по
 * содержимому, «рукописный» zip с заголовками оказался бы недостаточно похож
 * на настоящий документ.
 */
final class DocumentTemplateCest
{
    /** Маркер в шаблоне: латиница, чтобы её было видно в текстовом потоке PDF. */
    private const MARKER = 'FINIK-TEMPLATE-MARKER';

    /** @var list<string> */
    private array $tempFiles = [];

    /** @var list<string> */
    private array $createdTemplateIds = [];

    /** Путь последнего сгенерированного файла: его байты сверяются с выдачей API. */
    private ?string $lastFilePath = null;

    public function _before(ApiTester $I): void
    {
        // Заголовки REST-модуля живут между тестами, а сьют шуффлится: без
        // нормализации тест наследует `Content-Type: application/json`.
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
    }

    public function createTemplateReturnsKeysAndWarnings(ApiTester $I): void
    {
        $this->upload($I,
            ['name' => 'Бланк счёта ' . $this->suffix(), 'documentType' => 'invoice'],
            ['file' => $this->wordFile('{{document.number}} / {{no.such.key}}')],
        );

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'template' => [
                    'documentType' => 'invoice',
                    'isActive' => false,
                ],
                'unknownPlaceholders' => ['no.such.key'],
                'withoutPlaceholders' => false,
            ],
        ]);
        $I->seeResponseJsonMatchesJsonPath('$.data.template.id');
        $I->seeResponseJsonMatchesJsonPath('$.data.template.downloadUrl');
        $I->seeResponseJsonMatchesJsonPath('$.data.template.mimeType');
    }

    public function uploadWithoutPlaceholdersIsReported(ApiTester $I): void
    {
        $this->upload($I,
            ['name' => 'Голый бланк ' . $this->suffix(), 'documentType' => 'act'],
            ['file' => $this->wordFile('Текст без плейсхолдеров')],
        );

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['withoutPlaceholders' => true]]);
    }

    public function uploadXlsxTemplateSucceeds(ApiTester $I): void
    {
        $this->upload($I,
            ['name' => 'Реестр ' . $this->suffix(), 'documentType' => 'invoice'],
            ['file' => $this->sheetFile('{{amount.total}}')],
        );

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'template' => [
                    'mimeType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ],
            ],
        ]);
    }

    public function uploadNonOfficeFileFails(ApiTester $I): void
    {
        $this->upload($I,
            ['name' => 'Заметка ' . $this->suffix(), 'documentType' => 'invoice'],
            ['file' => $this->file('Просто текст, а не Office-документ.', 'note.txt', 'text/plain')],
            HttpCode::UNPROCESSABLE_ENTITY,
        );

        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function uploadWithoutFileFails(ApiTester $I): void
    {
        $I->sendPOST('/document-templates', ['name' => 'Без файла', 'documentType' => 'invoice']);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function uploadWithUnknownDocumentTypeFails(ApiTester $I): void
    {
        $this->upload($I,
            ['name' => 'Непонятный ' . $this->suffix(), 'documentType' => 'invoice-order'],
            ['file' => $this->wordFile('{{document.number}}')],
            HttpCode::UNPROCESSABLE_ENTITY,
        );
    }

    public function uploadWithoutNameFails(ApiTester $I): void
    {
        $this->upload($I,
            ['documentType' => 'invoice'],
            ['file' => $this->wordFile('{{document.number}}')],
            HttpCode::UNPROCESSABLE_ENTITY,
        );
    }

    public function listIsPaginatedAndFiltered(ApiTester $I): void
    {
        // Общая БД может содержать шаблоны чужих прогонов: запоминаем их до
        // создания своих, иначе проверка фильтров ловит чужие записи.
        $foreign = $this->existingIds($I);

        $first = $this->createTemplate($I, 'invoice');
        $second = $this->createTemplate($I, 'invoice');
        $act = $this->createTemplate($I, 'act');

        $I->sendGET('/document-templates?perPage=1&page=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data.total');
        $I->seeResponseJsonMatchesJsonPath('$.data.perPage');
        $I->seeResponseJsonMatchesJsonPath('$.data.pages');

        // Счёт сверяем по своим же id: общая БД может содержать шаблоны
        // чужих прогонов, опираться на абсолютные итоги нельзя.
        $I->sendGET('/document-templates?documentType=act&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->assertIdsInResponse($I, [$act], $foreign);

        $I->sendGET('/document-templates?documentType=invoice&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->assertIdsInResponse($I, [$first, $second], $foreign);

        $I->sendGET('/document-templates?isActive=0&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->assertIdsInResponse($I, [$first, $second, $act], $foreign);

        $this->createdTemplateIds = [$first, $second, $act];
    }

    public function activateDeactivatesPrevious(ApiTester $I): void
    {
        $first = $this->createTemplate($I, 'invoice');
        $second = $this->createTemplate($I, 'invoice');

        $I->sendPATCH('/document-templates/' . $first, ['isActive' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['isActive' => true]]);

        $I->sendPATCH('/document-templates/' . $second, ['isActive' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/document-templates/' . $first);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['isActive' => false]]);

        $I->sendGET('/document-templates/' . $second);
        $I->seeResponseContainsJson(['data' => ['isActive' => true]]);

        $I->sendGET('/document-templates?isActive=1&documentType=invoice&perPage=100');
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);

        $this->createdTemplateIds = [$first, $second];
    }

    public function deactivateTemplate(ApiTester $I): void
    {
        $id = $this->createTemplate($I, 'invoice', true);

        $I->sendPATCH('/document-templates/' . $id, ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['isActive' => false]]);

        $this->createdTemplateIds = [$id];
    }

    public function renameTemplate(ApiTester $I): void
    {
        $id = $this->createTemplate($I, 'invoice');
        $name = 'Переименованный ' . $this->suffix();

        $I->sendPATCH('/document-templates/' . $id, ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => $name]]);

        $I->sendPATCH('/document-templates/' . $id, ['name' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->createdTemplateIds = [$id];
    }

    public function changeDocumentTypeDeactivatesTemplate(ApiTester $I): void
    {
        $id = $this->createTemplate($I, 'invoice', true);

        $I->sendPATCH('/document-templates/' . $id, ['documentType' => 'act']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'documentType' => 'act',
                'isActive' => false,
            ],
        ]);

        $this->createdTemplateIds = [$id];
    }

    public function replaceFileKeepsOnlyNewVersion(ApiTester $I): void
    {
        $id = $this->createTemplate($I, 'invoice', true, self::MARKER . ' v1');

        // Сверяем с байтами той версии, что реально была загружена: отдельный
        // сгенерированный файл с тем же текстом совпал бы с ней случайно.
        $oldBytes = md5((string) file_get_contents((string) $this->lastFilePath));

        $I->sendGET('/document-templates/' . $id . '/download');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(
            $oldBytes,
            md5((string) $I->grabResponse()),
            'До замены скачивается загруженный файл.',
        );

        $newFile = $this->wordFile(self::MARKER . ' v2 {{document.number}}');
        $newBytes = md5((string) file_get_contents($newFile['tmp_name']));

        $I->deleteHeader('Content-Type');
        $I->sendPOST(
            '/document-templates/' . $id . '/file',
            ['name' => 'Обновлённый ' . $this->suffix()],
            ['file' => $newFile],
        );
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->seeResponseCodeIs(HttpCode::OK);
        // Замена файла сохраняет активность (она меняется только через
        // `isActive`) и отдаёт карточку вместе с предупреждениями. Вложенный
        // объект сверяем по полям: `seeResponseContainsJson` требует полного
        // совпадения вложенных массивов.
        $card = json_decode((string) $I->grabResponse(), true)['data'] ?? [];
        Assert::assertSame($id, (string) ($card['template']['id'] ?? ''), 'Заменён именно этот шаблон.');
        Assert::assertTrue($card['template']['isActive'] ?? false, 'Активность должна сохраниться.');
        Assert::assertFalse($card['withoutPlaceholders'] ?? true, 'В шаблоне есть плейсхолдеры.');

        // Прежняя версия удалена из хранилища: её байты больше не отдаются,
        // а новая — отдаётся.
        $I->sendGET('/document-templates/' . $id . '/download');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(
            $newBytes,
            md5((string) $I->grabResponse()),
            'Скачанный файл должен быть новой версией шаблона.',
        );
        Assert::assertNotSame(
            $oldBytes,
            $newBytes,
            'Версии шаблона должны различаться, иначе проверка замены бессмысленна.',
        );

        $this->createdTemplateIds = [$id];
    }

    public function patchWithoutFieldsFails(ApiTester $I): void
    {
        $id = $this->createTemplate($I, 'invoice');

        $I->sendPATCH('/document-templates/' . $id, []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->createdTemplateIds = [$id];
    }

    public function replaceFileWithoutFileFails(ApiTester $I): void
    {
        $id = $this->createTemplate($I, 'invoice');

        $I->deleteHeader('Content-Type');
        $I->sendPOST('/document-templates/' . $id . '/file', ['name' => 'Без файла']);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->createdTemplateIds = [$id];
    }

    public function downloadReturnsUploadedBytes(ApiTester $I): void
    {
        $id = $this->createTemplate($I, 'invoice', false, self::MARKER . ' исходник');
        $uploaded = (string) $this->lastFilePath;

        $I->sendGET('/document-templates/' . $id . '/download');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        Assert::assertSame(
            md5((string) file_get_contents($uploaded)),
            md5((string) $I->grabResponse()),
            'Скачивание должно отдавать исходный файл без изменений.',
        );

        $this->createdTemplateIds = [$id];
    }

    public function deleteTemplateRemovesIt(ApiTester $I): void
    {
        $id = $this->createTemplate($I, 'invoice');

        $I->sendDELETE('/document-templates/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/document-templates/' . $id);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendGET('/document-templates/' . $id . '/download');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->createdTemplateIds = [];
    }

    public function unknownTemplateReturnsNotFound(ApiTester $I): void
    {
        $I->sendGET('/document-templates/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPATCH('/document-templates/99999999', ['name' => 'Нет такого']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/document-templates/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function placeholdersCoverAllDocumentTypes(ApiTester $I): void
    {
        $I->sendGET('/document-templates/placeholders');
        $I->seeResponseCodeIs(HttpCode::OK);

        foreach (['invoice', 'act', 'vat-invoice', 'contract'] as $documentType) {
            $I->seeResponseJsonMatchesJsonPath('$.data.' . $documentType . '[0].key');
        }
    }

    public function placeholdersForSingleDocumentType(ApiTester $I): void
    {
        $I->sendGET('/document-templates/placeholders?documentType=contract');
        $I->seeResponseCodeIs(HttpCode::OK);

        /** @var array<string, list<array{key: string}>> $data */
        $data = json_decode((string) $I->grabResponse(), true)['data'];

        Assert::assertArrayHasKey('contract', $data, 'Ответ должен содержать запрошенный тип документа.');
        Assert::assertArrayNotHasKey('invoice', $data, 'Другие типы документов фильтруются.');

        $keys = array_map(static fn(array $item): string => $item['key'], $data['contract']);

        Assert::assertContains('document.number', $keys);
        Assert::assertContains('counterparty.name', $keys);
    }

    public function placeholdersWithUnknownDocumentTypeFails(ApiTester $I): void
    {
        $I->sendGET('/document-templates/placeholders?documentType=invoice-order');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function activeTemplateIsUsedForInvoicePdf(ApiTester $I): void
    {
        $invoiceId = $this->createInvoice($I);

        // Без шаблона — встроенная форма.
        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertStringNotContainsString(
            self::MARKER,
            $this->pdfText((string) $I->grabResponse()),
            'Встроенная форма не должна содержать маркер шаблона.',
        );

        $id = $this->createTemplate($I, 'invoice', true, self::MARKER . ' {{document.number}}');

        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');
        Assert::assertStringContainsString(
            self::MARKER,
            $this->pdfText((string) $I->grabResponse()),
            'PDF должен собираться из пользовательского шаблона.',
        );

        $this->createdTemplateIds = [$id];
    }

    public function templateOfAnotherTypeIsIgnored(ApiTester $I): void
    {
        $invoiceId = $this->createInvoice($I);

        // Активный шаблон акта не применяется к счёту — иначе в счёт попали бы
        // поля акта.
        $id = $this->createTemplate($I, 'act', true, self::MARKER . ' {{document.number}}');

        $I->sendGET('/invoices/' . $invoiceId . '/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertStringNotContainsString(
            self::MARKER,
            $this->pdfText((string) $I->grabResponse()),
            'Шаблон другого типа документа применяться не должен.',
        );

        $this->createdTemplateIds = [$id];
    }

    public function actPdfUsesActTemplate(ApiTester $I): void
    {
        $invoiceId = $this->createInvoice($I);
        $id = $this->createTemplate($I, 'act', true, self::MARKER . ' {{document.number}}');

        $I->sendGET('/invoices/' . $invoiceId . '/act/pdf');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertStringContainsString(self::MARKER, $this->pdfText((string) $I->grabResponse()));

        $this->createdTemplateIds = [$id];
    }

    public function accountantCanReadButNotManageTemplates(ApiTester $I): void
    {
        $id = $this->createTemplate($I, 'invoice');

        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/document-templates');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/document-templates/placeholders?documentType=invoice');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/document-templates/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/document-templates/' . $id . '/download');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPATCH('/document-templates/' . $id, ['isActive' => true]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendDELETE('/document-templates/' . $id);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->upload($I,
            ['name' => 'Шаблон бухгалтера ' . $this->suffix(), 'documentType' => 'invoice'],
            ['file' => $this->wordFile('{{document.number}}')],
            HttpCode::FORBIDDEN,
        );

        $this->createdTemplateIds = [$id];
    }

    public function managerCanManageTemplates(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $this->upload($I,
            ['name' => 'Шаблон менеджера ' . $this->suffix(), 'documentType' => 'invoice'],
            ['file' => $this->wordFile('{{document.number}}')],
        );
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->createdTemplateIds[] = (string) $I->grabDataFromResponseByJsonPath('$.data.template.id')[0];
    }

    public function listRequiresAuthentication(ApiTester $I): void
    {
        $I->amBearerAuthenticated('invalid-token');

        $I->sendGET('/document-templates');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    /**
     * Загрузка шаблона: multipart c файлом.
     *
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

    /** @return string */
    private function createTemplate(
        ApiTester $I,
        string $documentType,
        bool $isActive = false,
        string $text = '{{document.number}}',
    ): string {
        $suffix = $this->suffix();
        $this->upload($I,
            [
                'name' => 'Шаблон ' . $documentType . ' ' . $suffix,
                'documentType' => $documentType,
                'isActive' => $isActive ? '1' : '0',
            ],
            ['file' => $this->wordFile($text)],
        );

        /** @var list<string> $id */
        $id = $I->grabDataFromResponseByJsonPath('$.data.template.id');
        $templateId = (string) $id[0];
        $this->createdTemplateIds[] = $templateId;

        return $templateId;
    }

    /**
     * Счёт для проверки PDF: минимальный, с собственным контрагентом.
     */
    private function createInvoice(ApiTester $I): string
    {
        $suffix = $this->suffix();

        $I->sendPOST('/counterparties', ['name' => 'Контрагент шаблонов ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        /** @var list<string> $counterpartyId */
        $counterpartyId = $I->grabDataFromResponseByJsonPath('$.data.id');

        $I->sendPOST('/invoices', [
            'number' => 'ШТ-' . $suffix,
            'counterpartyId' => (int) $counterpartyId[0],
            'kind' => 'receivable',
            'issuedAt' => '2026-09-05',
            'dueAt' => '2026-09-30',
            'amount' => 250000,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        /** @var list<string> $invoiceId */
        $invoiceId = $I->grabDataFromResponseByJsonPath('$.data.id');

        return (string) $invoiceId[0];
    }

    /**
     * Текст PDF: потоки сжаты, поэтому ищем маркер в распакованных потоках.
     *
     * Кириллица внутри PDF записана кодами глифов подмножества шрифта и в
     * тексте не читается — поэтому в шаблонах-тестах используется латинский
     * маркер.
     */
    private function pdfText(string $pdf): string
    {
        preg_match_all('#stream\r?\n(.*?)\r?\nendstream#s', $pdf, $matches);

        $decoded = '';

        foreach ($matches[1] as $stream) {
            $uncompressed = $this->inflate($stream);

            if ($uncompressed !== '') {
                $decoded .= $uncompressed;
            }
        }

        // Dompdf печатает текст либо литеральными строками `[(T\x00E)] TJ`,
        // либо hex-строками UTF-16BE `[<00540045>] TJ`, причём кириллица внутри
        // литеральных строк записана кодами глифов подмножества шрифта. Поэтому
        // ASCII-символы вылавливаются из обоих представлений по кодам UTF-16BE.
        if (preg_match_all('#\[((?:[^\[\]]|\\\\.)*)]\s*T[Jj]#s', $decoded, $arrays)) {
            foreach ($arrays[1] as $array) {
                if (!preg_match_all('#\(((?:\\\\.|[^()\\\\])*)\)#s', $array, $literals)) {
                    continue;
                }

                foreach ($literals[1] as $literal) {
                    $decoded .= ' ' . $this->asciiFromUtf16($this->unescapePdfString($literal));
                }
            }
        }

        if (preg_match_all('#\[([0-9A-Fa-f]+)]\s*T[Jj]#', $decoded, $hexes)) {
            foreach ($hexes[1] as $hex) {
                $bytes = hex2bin($hex);

                if ($bytes !== false) {
                    $decoded .= ' ' . $this->asciiFromUtf16($bytes);
                }
            }
        }

        return $decoded;
    }

    /**
     * Распаковка потока PDF: `gzuncompress` отвергает потоки с хвостовыми
     * байтами выравнивания, поэтому при отказе используется инкремент inflate.
     */
    private function inflate(string $stream): string
    {
        $uncompressed = @gzuncompress($stream);

        if ($uncompressed !== false) {
            return $uncompressed;
        }

        $context = inflate_init(ZLIB_ENCODING_DEFLATE);

        if ($context === false) {
            return '';
        }

        $result = @inflate_add($context, $stream, ZLIB_SYNC_FLUSH);

        return $result === false ? '' : $result;
    }

    /**
     * ASCII-символы двухбайтовых кодов UTF-16BE: нечитаемые коды глифов
     * подмножества шрифта просто пропускаются.
     */
    private function asciiFromUtf16(string $bytes): string
    {
        if (strlen($bytes) % 2 !== 0) {
            return '';
        }

        $ascii = '';

        for ($i = 0, $length = strlen($bytes); $i < $length; $i += 2) {
            $code = unpack('n', substr($bytes, $i, 2));

            if ($code[1] >= 0x20 && $code[1] <= 0x7E) {
                $ascii .= chr($code[1]);
            }
        }

        return $ascii;
    }

    /**
     * Экранирование строковых литералов PDF (`\(` → `(`, `\\n` → перевод строки).
     */
    private function unescapePdfString(string $literal): string
    {
        return (string) preg_replace_callback(
            '#\\\\(.)#s',
            static function (array $match): string {
                return match ($match[1]) {
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    default => $match[1],
                };
            },
            $literal,
        );
    }

    /**
     * Все id из ответа принадлежат ожидаемому набору: фильтры не протёрли чужие
     * записи и не потеряли наши.
     *
     * @param list<string> $expected
     * @param list<string> $foreign id шаблонов, созданных до теста
     */
    private function assertIdsInResponse(ApiTester $I, array $expected, array $foreign = []): void
    {
        /** @var list<array{id: string}> $items */
        $items = json_decode((string) $I->grabResponse(), true)['data']['items'] ?? [];
        $ids = array_map(static fn(array $item): string => (string) $item['id'], $items);
        $allowed = array_merge($expected, $foreign);

        foreach ($ids as $id) {
            Assert::assertContains(
                $id,
                $allowed,
                "В ответе есть посторонний шаблон $id.",
            );
        }

        sort($expected);
        $wanted = array_values($expected);
        $present = array_values(array_intersect($wanted, $ids));
        sort($present);

        Assert::assertSame($wanted, $present, 'Ответ не содержит все ожидаемые шаблоны.');
    }

    /**
     * Id шаблонов, созданных до теста (сироты прошлых прогонов общей БД).
     *
     * @return list<string>
     */
    private function existingIds(ApiTester $I): array
    {
        $I->sendGET('/document-templates?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        /** @var list<array{id: string}> $items */
        $items = json_decode((string) $I->grabResponse(), true)['data']['items'] ?? [];

        return array_map(static fn(array $item): string => (string) $item['id'], $items);
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->deleteHeader('Content-Type');

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    /** DOCX с одним абзацем через writer PhpWord. */
    private function wordFile(string $text): array
    {
        $phpWord = new PhpWord();
        $phpWord->addSection()->addText($text);

        $path = $this->tempPath('template.docx');
        (new Word2007Writer($phpWord))->save($path);

        return $this->file((string) file_get_contents($path), 'template.docx', 'application/msword');
    }

    /** XLSX с одним значением через writer PhpSpreadsheet. */
    private function sheetFile(string $text): array
    {
        $path = $this->tempPath('template.xlsx');
        $contents = $this->xlsxContents($text);
        file_put_contents($path, $contents);

        return $this->file($contents, 'template.xlsx', 'application/msword');
    }

    /** Минимальный XLSX-пакет (сервер проверяет структуру по содержимому). */
    private function xlsxContents(string $text): string
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->getActiveSheet()->setCellValue('A1', $text);
        $path = $this->tempPath('source.xlsx');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return (string) file_get_contents($path);
    }

    /**
     * @return array{name: string, type: string, error: int, size: int, tmp_name: string}
     */
    private function file(string $contents, string $name, string $type): array
    {
        $path = $this->tempPath($name);
        file_put_contents($path, $contents);
        $this->lastFilePath = $path;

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
        $path = tempnam(sys_get_temp_dir(), 'finik-api-template-');
        $this->tempFiles[] = $path;

        return $path;
    }

    private function suffix(): string
    {
        return bin2hex(random_bytes(4));
    }
}