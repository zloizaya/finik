<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\DealApiTrait;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function bin2hex;
use function dirname;
use function exec;
use function implode;
use function random_bytes;

/**
 * Обобщающая миграция пользовательских полей: down/up сохраняет
 * существующие определения и значения сделок.
 */
final class CustomFieldMigrationCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $fieldIds = [];

    /** @var list<int> */
    private array $dealIds = [];

    public function _before(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');

        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        foreach ($this->fieldIds as $fieldId) {
            $I->sendDELETE('/deal-custom-fields/' . $fieldId);
        }

        $this->dealIds = [];
        $this->fieldIds = [];
    }

    public function rollbackKeepsExistingDealDefinitionsAndValues(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $code = 'migration_' . $suffix;

        $I->sendPOST('/deal-custom-fields', [
            'code' => $code,
            'name' => 'Поле миграции ' . $suffix,
            'type' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $fieldId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->fieldIds[] = $fieldId;

        $dealId = $this->createDeal($I, ['customFields' => [$code => 'до миграции']]);
        $this->dealIds[] = $dealId;

        $yii = dirname(__DIR__, 2) . '/yii';
        exec($yii . ' migrate:down --no-interaction 2>&1', $downOutput, $downCode);
        Assert::assertSame(0, $downCode, implode("\n", $downOutput));

        try {
            exec($yii . ' migrate:up --no-interaction 2>&1', $upOutput, $upCode);
            Assert::assertSame(0, $upCode, implode("\n", $upOutput));
            $upApplied = true;
        } finally {
            if (!isset($upApplied)) {
                exec($yii . ' migrate:up --no-interaction 2>&1');
            }
        }

        $I->sendGET('/deal-custom-fields?includeArchived=true');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("$.data[?(@.id == {$fieldId})]");

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['customFields' => [$code => 'до миграции']]]);
    }
}
