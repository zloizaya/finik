<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use App\Tests\Support\DealApiTrait;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function bin2hex;
use function is_array;
use function json_decode;
use function random_bytes;

/**
 * Пользовательские поля сделок: CRUD, RBAC, архив, сделки и CRM-модуль.
 */
final class DealCustomFieldCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $fieldIds = [];

    /** @var list<int> */
    private array $dealIds = [];

    public function _before(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        foreach ($this->fieldIds as $fieldId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/deal-custom-fields/' . $fieldId);
        }
        $this->dealIds = [];
        $this->fieldIds = [];
    }

    public function createUpdateArchiveAndUsage(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $code = 'field_' . $suffix;
        $name = 'Поле ' . $suffix;

        $fieldId = $this->createField($I, [
            'code' => $code,
            'name' => $name,
            'type' => 'text',
            'description' => 'Описание поля',
            'showInCard' => true,
            'showInForm' => true,
        ]);
        $this->seeField($I, $fieldId, ['code' => $code, 'name' => $name, 'type' => 'text', 'usageCount' => 0, 'isActive' => true]);

        $I->sendPOST('/deal-custom-fields', [
            'code' => $code,
            'name' => 'Другое имя ' . $suffix,
            'type' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/deal-custom-fields', [
            'code' => 'other_' . $suffix,
            'name' => $name,
            'type' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPATCH('/deal-custom-fields/' . $fieldId, [
            'name' => $name . ' (изменено)',
            'isActive' => false,
            'showInCard' => false,
            'sortOrder' => 5,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $fieldId,
                'name' => $name . ' (изменено)',
                'isActive' => false,
                'showInCard' => false,
                'sortOrder' => 5,
            ],
        ]);

        $I->sendPATCH('/deal-custom-fields/' . $fieldId, ['code' => 'renamed_' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Вернём поле в активное состояние и используем в сделке.
        $I->sendPATCH('/deal-custom-fields/' . $fieldId, ['isActive' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $dealId = $this->createDeal($I, [
            'customFields' => [$code => 'значение'],
        ]);
        $this->dealIds[] = $dealId;

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['customFields' => [$code => 'значение']]]);

        $this->seeField($I, $fieldId, ['usageCount' => 1]);

        $I->sendPATCH('/deal-custom-fields/' . $fieldId, ['type' => 'textarea']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/deal-custom-fields/' . $fieldId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['archived' => true, 'usageCount' => 1]]);

        $I->sendGET('/deal-custom-fields');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseJsonMatchesJsonPath("\$.data[?(@.id == {$fieldId})]");

        $I->sendGET('/deal-custom-fields?includeArchived=true');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("\$.data[?(@.id == {$fieldId})]");

        // Значения архивного поля не потеряны и видны в карточке сделки.
        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['customFields' => [$code => 'значение']]]);
    }

    public function allFieldTypesPersistThroughDealApi(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));

        $I->sendGET('/users');
        $I->seeResponseCodeIs(HttpCode::OK);
        $userId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].userId')[0] ?? 0);
        Assert::assertGreaterThan(0, $userId);

        $codes = [
            'text' => 'text_' . $suffix,
            'textarea' => 'textarea_' . $suffix,
            'integer' => 'integer_' . $suffix,
            'money' => 'money_' . $suffix,
            'number' => 'number_' . $suffix,
            'boolean' => 'boolean_' . $suffix,
            'date' => 'date_' . $suffix,
            'datetime' => 'datetime_' . $suffix,
            'select' => 'select_' . $suffix,
            'multiselect' => 'multiselect_' . $suffix,
            'reference' => 'reference_' . $suffix,
        ];

        $this->createField($I, ['code' => $codes['text'], 'name' => 'Текст ' . $suffix, 'type' => 'text']);
        $this->createField($I, ['code' => $codes['textarea'], 'name' => 'Многострочный ' . $suffix, 'type' => 'textarea']);
        $this->createField($I, ['code' => $codes['integer'], 'name' => 'Целое ' . $suffix, 'type' => 'integer']);
        $this->createField($I, ['code' => $codes['money'], 'name' => 'Деньги ' . $suffix, 'type' => 'money']);
        $this->createField($I, ['code' => $codes['number'], 'name' => 'Число ' . $suffix, 'type' => 'number']);
        $this->createField($I, ['code' => $codes['boolean'], 'name' => 'Флаг ' . $suffix, 'type' => 'boolean']);
        $this->createField($I, ['code' => $codes['date'], 'name' => 'Дата ' . $suffix, 'type' => 'date']);
        $this->createField($I, ['code' => $codes['datetime'], 'name' => 'Дата-время ' . $suffix, 'type' => 'datetime']);
        $this->createField($I, [
            'code' => $codes['select'],
            'name' => 'Селект ' . $suffix,
            'type' => 'select',
            'options' => ['one', 'two'],
        ]);
        $this->createField($I, [
            'code' => $codes['multiselect'],
            'name' => 'Мультиселект ' . $suffix,
            'type' => 'multiselect',
            'options' => ['one', 'two'],
        ]);
        $this->createField($I, [
            'code' => $codes['reference'],
            'name' => 'Пользователь ' . $suffix,
            'type' => 'reference',
            'options' => ['target' => 'user'],
        ]);

        $dealId = $this->createDeal($I, [
            'customFields' => [
                $codes['text'] => 'hello',
                $codes['textarea'] => 'line 1',
                $codes['integer'] => -5,
                $codes['money'] => 12_345,
                $codes['number'] => 123.456789,
                $codes['boolean'] => true,
                $codes['date'] => '2026-12-02',
                $codes['datetime'] => '2026-12-02T10:30:00+03:00',
                $codes['select'] => 'two',
                $codes['multiselect'] => ['one', 'two'],
                $codes['reference'] => $userId,
            ],
        ]);
        $this->dealIds[] = $dealId;

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $decoded = json_decode($I->grabResponse(), true);
        $customFields = is_array($decoded) && is_array($decoded['data']['customFields'] ?? null)
            ? $decoded['data']['customFields']
            : [];

        Assert::assertSame('hello', $customFields[$codes['text']] ?? null);
        Assert::assertSame('line 1', $customFields[$codes['textarea']] ?? null);
        Assert::assertSame(-5, $customFields[$codes['integer']] ?? null);
        Assert::assertSame(12_345, $customFields[$codes['money']] ?? null);
        Assert::assertSame(123.456789, $customFields[$codes['number']] ?? null);
        Assert::assertTrue($customFields[$codes['boolean']] ?? null);
        Assert::assertSame('2026-12-02', $customFields[$codes['date']] ?? null);
        Assert::assertSame(
            (new \DateTimeImmutable('2026-12-02T10:30:00+03:00'))->getTimestamp(),
            (new \DateTimeImmutable((string) ($customFields[$codes['datetime']] ?? '')))->getTimestamp(),
        );
        Assert::assertSame('two', $customFields[$codes['select']] ?? null);
        Assert::assertSame(['one', 'two'], $customFields[$codes['multiselect']] ?? null);
        Assert::assertSame($userId, $customFields[$codes['reference']] ?? null);
    }

    public function crudIsAdminOnlyButReadIsAvailableToDealViewers(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $fieldId = $this->createField($I, [
            'code' => 'shared_' . $suffix,
            'name' => 'Общее поле ' . $suffix,
            'type' => 'text',
        ]);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/deal-custom-fields');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/deal-custom-fields', [
            'code' => 'accountant_' . $suffix,
            'name' => 'Поле бухгалтера',
            'type' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPATCH('/deal-custom-fields/' . $fieldId, ['name' => 'Чужое изменение']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendDELETE('/deal-custom-fields/' . $fieldId);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/deal-custom-fields');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/deal-custom-fields', [
            'code' => 'manager_' . $suffix,
            'name' => 'Поле менеджера',
            'type' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // includeArchived игнорируется для не-admin.
        $I->sendDELETE('/deal-custom-fields/' . $fieldId);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function validationAndDealCustomFields(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));

        $I->sendPOST('/deal-custom-fields', ['code' => 'Bad Code', 'name' => 'x', 'type' => 'text']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deal-custom-fields', ['code' => 'ok_' . $suffix, 'name' => '', 'type' => 'text']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deal-custom-fields', [
            'code' => 'select_' . $suffix,
            'name' => 'Селект',
            'type' => 'select',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deal-custom-fields', [
            'code' => 'select_' . $suffix,
            'name' => 'Селект',
            'type' => 'select',
            'options' => ['a'],
            'defaultValue' => 'b',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/deal-custom-fields', [
            'code' => 'ref_' . $suffix,
            'name' => 'Ссылка',
            'type' => 'reference',
            'options' => ['target' => 'wallet'],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $textCode = 'text_' . $suffix;
        $this->createField($I, ['code' => $textCode, 'name' => 'Текст ' . $suffix, 'type' => 'text']);

        $I->sendPOST('/deals', [
            'title' => 'Сделка с неизвестным полем ' . $suffix,
            'pipelineId' => $this->defaultDealPipeline($I)['id'],
            'customFields' => ['unknown_' . $suffix => 'x'],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.unknown_' . $suffix . '"]');

        $I->sendPOST('/deals', [
            'title' => 'Сделка с неверным типом ' . $suffix,
            'pipelineId' => $this->defaultDealPipeline($I)['id'],
            'customFields' => [$textCode => ['not', 'a', 'string']],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $textCode . '"]');
    }

    public function dealCreateAppliesDefaultsAndUpdatePreservesOmittedValues(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $requiredCode = 'required_' . $suffix;
        $moneyCode = 'money_' . $suffix;
        $selectCode = 'select_' . $suffix;

        $this->createField($I, [
            'code' => $requiredCode,
            'name' => 'Обязательное ' . $suffix,
            'type' => 'text',
            'isRequired' => true,
        ]);
        $moneyFieldId = $this->createField($I, [
            'code' => $moneyCode,
            'name' => 'Бюджет ' . $suffix,
            'type' => 'money',
            'defaultValue' => 700_00,
        ]);
        $this->createField($I, [
            'code' => $selectCode,
            'name' => 'Источник ' . $suffix,
            'type' => 'select',
            'options' => [
                ['value' => 'web', 'label' => 'Сайт'],
                ['value' => 'call', 'label' => 'Звонок'],
            ],
            'defaultValue' => 'web',
        ]);

        // Без обязательного поля — 422 с путём customFields.<code>.
        $I->sendPOST('/deals', [
            'title' => 'Без обязательного ' . $suffix,
            'pipelineId' => $this->defaultDealPipeline($I)['id'],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $requiredCode . '"]');

        $dealId = $this->createDeal($I, [
            'customFields' => [$requiredCode => 'Заполнено'],
        ]);
        $this->dealIds[] = $dealId;

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'customFields' => [
                    $requiredCode => 'Заполнено',
                    $moneyCode => 700_00,
                    $selectCode => 'web',
                ],
            ],
        ]);

        // PATCH без customFields не трогает значения.
        $I->sendPATCH('/deals/' . $dealId, ['title' => 'Переименовано ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson(['data' => ['customFields' => [$requiredCode => 'Заполнено', $moneyCode => 700_00]]]);

        // PATCH только одного поля сохраняет остальные.
        $I->sendPATCH('/deals/' . $dealId, ['customFields' => [$moneyCode => 900_00]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseContainsJson([
            'data' => [
                'customFields' => [
                    $requiredCode => 'Заполнено',
                    $moneyCode => 900_00,
                    $selectCode => 'web',
                ],
            ],
        ]);

        // null очищает необязательное поле.
        $I->sendPATCH('/deals/' . $dealId, ['customFields' => [$selectCode => null]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/deals/' . $dealId);
        $I->dontSeeResponseContainsJson(['data' => ['customFields' => [$selectCode => 'web']]]);

        // Обязательное поле нельзя очистить.
        $I->sendPATCH('/deals/' . $dealId, ['customFields' => [$requiredCode => null]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $requiredCode . '"]');

        // Деактивированное поле недоступно для записи.
        $I->sendPATCH('/deal-custom-fields/' . $moneyFieldId, ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPATCH('/deals/' . $dealId, ['customFields' => [$moneyCode => 1_000_00]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $moneyCode . '"]');
    }

    public function reorderAndDisabledDealModule(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $first = $this->createField($I, ['code' => 'aaa_' . $suffix, 'name' => 'A ' . $suffix, 'type' => 'text']);
        $second = $this->createField($I, ['code' => 'bbb_' . $suffix, 'name' => 'B ' . $suffix, 'type' => 'text']);
        $third = $this->createField($I, ['code' => 'ccc_' . $suffix, 'name' => 'C ' . $suffix, 'type' => 'text']);

        $I->sendPOST('/deal-custom-fields/reorder', ['fieldIds' => [$third, $first, $second]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $third, 'sortOrder' => 0]]]);

        $I->sendGET('/deal-custom-fields');
        $decoded = json_decode($I->grabResponse(), true);
        $items = is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $byId = [];
        foreach ($items as $item) {
            $byId[(int) $item['id']] = (int) $item['sortOrder'];
        }
        Assert::assertTrue($byId[$third] < $byId[$first]);
        Assert::assertTrue($byId[$first] < $byId[$second]);

        $I->sendPOST('/deal-custom-fields/reorder', ['fieldIds' => [999_999_999]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        try {
            $I->sendPATCH('/modules/deal', ['enabled' => false]);
            $I->seeResponseCodeIs(HttpCode::OK);

            $I->sendGET('/deal-custom-fields');
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);

            $I->sendPOST('/deal-custom-fields', [
                'code' => 'blocked_' . $suffix,
                'name' => 'Заблокировано',
                'type' => 'text',
            ]);
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);
        } finally {
            $I->sendPATCH('/modules/deal', ['enabled' => true]);
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        $I->sendGET('/deal-custom-fields');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function createField(ApiTester $I, array $payload): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deal-custom-fields', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->fieldIds[] = $id;

        return $id;
    }

    /**
     * @param array<string, mixed> $expected
     */
    private function seeField(ApiTester $I, int $id, array $expected): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/deal-custom-fields?includeArchived=true');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $id] + $expected]]);
    }
}
