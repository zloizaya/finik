<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class DocumentAttachmentCest
{
    private const PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n";

    public function attachmentPreventsDocumentDeletion(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/documents', ['kind' => 'upd', 'issued_at' => '2026-01-01']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->deleteHeader('Content-Type');
        $I->sendPOST('/attachments', ['entityType' => 'document', 'entityId' => (string) $id], [
            'file' => [
                'name' => 'doc.pdf',
                'type' => 'application/pdf',
                'error' => UPLOAD_ERR_OK,
                'size' => strlen(self::PDF),
                'tmp_name' => $this->file(),
            ],
        ]);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $I->sendDELETE("/documents/{$id}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    private function file(): string
    {
        $path = sys_get_temp_dir() . '/finik-document-' . bin2hex(random_bytes(6)) . '.pdf';
        file_put_contents($path, self::PDF);

        return $path;
    }
}
