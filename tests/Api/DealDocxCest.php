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
use App\Tests\Support\DealApiTrait;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Writer\Word2007 as Word2007Writer;
use ZipArchive;

use function bin2hex;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function random_bytes;
use function strlen;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const UPLOAD_ERR_OK;

/**
 * Документы сделки: создание из DOCX-шаблона, скачивание рендера и проверки
 * принадлежности/типа шаблона (security).
 */
final class DealDocxCest
{
    use DealApiTrait;

    private const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $templateIds = [];

    /** @var list<int> */
    private array $documentIds = [];

    /** @var list<string> */
    private array $tempFiles = [];

    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');

        foreach ($this->documentIds as $documentId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/documents/' . $documentId);
        }
        $this->documentIds = [];

        foreach ($this->templateIds as $templateId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/document-templates/' . $templateId);
        }
        $this->templateIds = [];

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        $this->dealIds = [];

        foreach ($this->tempFiles as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }
        $this->tempFiles = [];
    }

    public function generateAndDownloadDocx(ApiTester $I): void
    {
        $dealId = $this->createDeal($I, [
            'title' => 'DOCX сделка ' . bin2hex(random_bytes(4)),
            'amount' => 1_234_500,
        ]);
        $this->dealIds[] = $dealId;

        $templateId = $this->createTemplate(
            $I,
            'contract',
            'Сделка {{deal.title}} / {{deal.amount}} / {{deal.currency}}',
        );

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deals/' . $dealId . '/documents', [
            'documentType' => 'contract',
            'templateId' => $templateId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'kind' => 'contract',
                'sourceEntityType' => 'deal',
                'sourceEntityId' => $dealId,
                'amount' => 1_234_500,
                'currency' => 'RUB',
            ],
        ]);
        $documentId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->documentIds[] = $documentId;

        $I->deleteHeader('Content-Type');
        $I->sendGET('/deals/' . $dealId . '/documents/' . $documentId . '/docx');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', self::DOCX_MIME);
        $disposition = (string) $I->grabHttpHeader('Content-Disposition');
        Assert::assertStringEndsWith('.docx"', $disposition);

        $contents = (string) $I->grabResponse();
        Assert::assertStringStartsWith('PK', $contents);
        Assert::assertGreaterThan(1_000, strlen($contents));
    }

    public function dealItemsAreRenderedIntoDocxTable(ApiTester $I): void
    {
        $dealId = $this->createDeal($I, [
            'title' => 'DOCX items ' . bin2hex(random_bytes(4)),
            'amount' => 0,
        ]);
        $this->dealIds[] = $dealId;

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deals/' . $dealId . '/items', [
            'name' => 'Товар для документа A',
            'quantity' => '2',
            'price' => 10000,
            'unit' => 'шт',
            'vatRate' => 20,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->sendPOST('/deals/' . $dealId . '/items', [
            'name' => 'Товар для документа B',
            'quantity' => '1',
            'price' => 5000,
            'unit' => 'шт',
            'vatRate' => null,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $templateId = $this->createTableTemplate($I);

        $I->sendPOST('/deals/' . $dealId . '/documents', [
            'documentType' => 'contract',
            'templateId' => $templateId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $documentId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->documentIds[] = $documentId;

        $I->deleteHeader('Content-Type');
        $I->sendGET('/deals/' . $dealId . '/documents/' . $documentId . '/docx');
        $I->seeResponseCodeIs(HttpCode::OK);
        $contents = (string) $I->grabResponse();

        $xml = $this->docxDocumentXml($contents);
        Assert::assertStringContainsString('Товар для документа A', $xml);
        Assert::assertStringContainsString('Товар для документа B', $xml);
        Assert::assertStringContainsString('200,00', $xml);
        Assert::assertStringContainsString('50,00', $xml);
        Assert::assertStringNotContainsString('${item.', $xml);
    }

    public function documentOfAnotherDealIsRejected(ApiTester $I): void
    {
        $dealId = $this->createDeal($I, ['title' => 'DOCX A ' . bin2hex(random_bytes(3))]);
        $otherDealId = $this->createDeal($I, ['title' => 'DOCX B ' . bin2hex(random_bytes(3))]);
        $this->dealIds[] = $dealId;
        $this->dealIds[] = $otherDealId;

        $templateId = $this->createTemplate($I, 'contract', '{{deal.title}}');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deals/' . $dealId . '/documents', [
            'documentType' => 'contract',
            'templateId' => $templateId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $documentId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->documentIds[] = $documentId;

        $I->sendGET('/deals/' . $otherDealId . '/documents/' . $documentId . '/docx');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/deals/' . $dealId . '/documents/99999999/docx');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function nonDocxTemplateIsRejected(ApiTester $I): void
    {
        $dealId = $this->createDeal($I, ['title' => 'DOCX XLSX ' . bin2hex(random_bytes(3))]);
        $this->dealIds[] = $dealId;

        $templateId = $this->createXlsxTemplate($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deals/' . $dealId . '/documents', [
            'documentType' => 'contract',
            'templateId' => $templateId,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function unknownPlaceholderIsRejectedOnDownload(ApiTester $I): void
    {
        $dealId = $this->createDeal($I, ['title' => 'DOCX unknown ' . bin2hex(random_bytes(3))]);
        $this->dealIds[] = $dealId;

        $templateId = $this->createTemplate($I, 'contract', '{{unknown.deal.key}}');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deals/' . $dealId . '/documents', [
            'documentType' => 'contract',
            'templateId' => $templateId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $documentId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->documentIds[] = $documentId;

        $I->sendGET('/deals/' . $dealId . '/documents/' . $documentId . '/docx');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    private function createTemplate(ApiTester $I, string $documentType, string $text): int
    {
        $contents = $this->docxContents($text);
        $path = $this->tempPath('template.docx');
        file_put_contents($path, $contents);

        $I->deleteHeader('Content-Type');
        $I->sendPOST('/document-templates', [
            'name' => 'Шаблон сделки ' . bin2hex(random_bytes(4)),
            'documentType' => $documentType,
        ], [
            'file' => [
                'name' => 'template.docx',
                'type' => 'application/msword',
                'error' => UPLOAD_ERR_OK,
                'size' => strlen($contents),
                'tmp_name' => $path,
            ],
        ]);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $templateId = (int) ($I->grabDataFromResponseByJsonPath('$.data.template.id')[0] ?? 0);
        $this->templateIds[] = $templateId;

        return $templateId;
    }

    private function createTableTemplate(ApiTester $I): int
    {
        $phpWord = new PhpWord();
        $section = $phpWord->addSection();
        $section->addText('Позиций: {{items_count}}');
        $table = $section->addTable();
        $table->addRow();
        $table->addCell(2000)->addText('${item.name}');
        $table->addCell(1000)->addText('${item.quantity}');
        $table->addCell(1500)->addText('${item.unit}');
        $table->addCell(1500)->addText('${item.price}');
        $table->addCell(1500)->addText('${item.amount}');

        $path = $this->tempPath('table.docx');
        (new Word2007Writer($phpWord))->save($path);
        $contents = (string) file_get_contents($path);

        $I->deleteHeader('Content-Type');
        $I->sendPOST('/document-templates', [
            'name' => 'Табличный шаблон сделки ' . bin2hex(random_bytes(4)),
            'documentType' => 'contract',
        ], [
            'file' => [
                'name' => 'template.docx',
                'type' => 'application/msword',
                'error' => UPLOAD_ERR_OK,
                'size' => strlen($contents),
                'tmp_name' => $path,
            ],
        ]);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $templateId = (int) ($I->grabDataFromResponseByJsonPath('$.data.template.id')[0] ?? 0);
        $this->templateIds[] = $templateId;

        return $templateId;
    }

    private function docxDocumentXml(string $contents): string
    {
        $path = $this->tempPath('rendered.docx');
        file_put_contents($path, $contents);
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Cannot open rendered DOCX.');
        }
        try {
            return (string) $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }
    }

    private function createXlsxTemplate(ApiTester $I): int
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->setCellValue('A1', '{{deal.title}}');

        $path = $this->tempPath('template.xlsx');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        $contents = (string) file_get_contents($path);

        $I->deleteHeader('Content-Type');
        $I->sendPOST('/document-templates', [
            'name' => 'XLSX шаблон сделки ' . bin2hex(random_bytes(4)),
            'documentType' => 'contract',
        ], [
            'file' => [
                'name' => 'template.xlsx',
                'type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'error' => UPLOAD_ERR_OK,
                'size' => strlen($contents),
                'tmp_name' => $path,
            ],
        ]);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $templateId = (int) ($I->grabDataFromResponseByJsonPath('$.data.template.id')[0] ?? 0);
        $this->templateIds[] = $templateId;

        return $templateId;
    }

    private function docxContents(string $text): string
    {
        $phpWord = new PhpWord();
        $phpWord->addSection()->addText($text);

        $path = $this->tempPath('source.docx');
        (new Word2007Writer($phpWord))->save($path);

        return (string) file_get_contents($path);
    }

    private function tempPath(string $name): string
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-deal-docx-');
        if ($path === false) {
            throw new \RuntimeException('Unable to create a temporary file.');
        }
        $this->tempFiles[] = $path;

        return $path;
    }
}
