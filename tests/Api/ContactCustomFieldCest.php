<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function bin2hex;
use function is_array;
use function json_decode;
use function random_bytes;

/**
 * Пользовательские поля контактов: CRUD/RBAC, карточка, defaults/required,
 * архивирование и отключение модуля.
 */
final class ContactCustomFieldCest
{
    /** @var list<int> */
    private array $fieldIds = [];

    /** @var list<int> */
    private array $contactIds = [];

    public function _before(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');

        foreach ($this->contactIds as $contactId) {
            $I->sendDELETE('/contacts/' . $contactId);
        }
        foreach ($this->fieldIds as $fieldId) {
            $I->sendDELETE('/contact-custom-fields/' . $fieldId);
        }

        $this->contactIds = [];
        $this->fieldIds = [];
    }

    public function createUpdateReadDefaultsAndRequired(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $requiredCode = 'position_' . $suffix;
        $moneyCode = 'budget_' . $suffix;
        $selectCode = 'source_' . $suffix;

        $this->createField($I, [
            'code' => $requiredCode,
            'name' => 'Должность ' . $suffix,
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
        $I->sendPOST('/contacts', ['fullName' => 'Без обязательного ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $requiredCode . '"]');

        $I->sendPOST('/contacts', [
            'fullName' => 'Контакт с полями ' . $suffix,
            'customFields' => [$requiredCode => 'Директор'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'customFields' => [
                    $requiredCode => 'Директор',
                    $moneyCode => 700_00,
                    $selectCode => 'web',
                ],
            ],
        ]);
        $contactId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->contactIds[] = $contactId;

        // Список отдаёт карточки без customFields (без N+1).
        $I->sendGET('/contacts?search=' . $suffix . '&page=1&perPage=10');
        $I->seeResponseCodeIs(HttpCode::OK);
        $decoded = json_decode($I->grabResponse(), true);
        $items = is_array($decoded) && is_array($decoded['data']['items'] ?? null) ? $decoded['data']['items'] : [];
        Assert::assertNotEmpty($items);
        Assert::assertArrayNotHasKey('customFields', $items[0]);

        $I->sendGET('/contacts/' . $contactId);
        $I->seeResponseContainsJson(['data' => ['customFields' => [$requiredCode => 'Директор']]]);

        // PATCH без customFields не трогает значения.
        $I->sendPATCH('/contacts/' . $contactId, ['position' => 'Руководитель']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/contacts/' . $contactId);
        $I->seeResponseContainsJson([
            'data' => [
                'customFields' => [
                    $requiredCode => 'Директор',
                    $moneyCode => 700_00,
                    $selectCode => 'web',
                ],
            ],
        ]);

        // PATCH только одного поля сохраняет остальные.
        $I->sendPATCH('/contacts/' . $contactId, ['customFields' => [$moneyCode => 900_00]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/contacts/' . $contactId);
        $I->seeResponseContainsJson([
            'data' => [
                'customFields' => [
                    $requiredCode => 'Директор',
                    $moneyCode => 900_00,
                    $selectCode => 'web',
                ],
            ],
        ]);

        // null очищает необязательное поле.
        $I->sendPATCH('/contacts/' . $contactId, ['customFields' => [$selectCode => null]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/contacts/' . $contactId);
        $I->dontSeeResponseContainsJson(['data' => ['customFields' => [$selectCode => 'web']]]);

        // Обязательное поле нельзя очистить.
        $I->sendPATCH('/contacts/' . $contactId, ['customFields' => [$requiredCode => null]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $requiredCode . '"]');

        // Деактивированное поле недоступно для записи.
        $I->sendPATCH('/contact-custom-fields/' . $moneyFieldId, ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPATCH('/contacts/' . $contactId, ['customFields' => [$moneyCode => 1_000_00]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $moneyCode . '"]');
    }

    public function validationRejectsUnknownAndWrongTypes(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $textCode = 'text_' . $suffix;
        $this->createField($I, ['code' => $textCode, 'name' => 'Текст ' . $suffix, 'type' => 'text']);

        $I->sendPOST('/contacts', [
            'fullName' => 'Неизвестное поле ' . $suffix,
            'customFields' => ['unknown_' . $suffix => 'x'],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.unknown_' . $suffix . '"]');

        $I->sendPOST('/contacts', [
            'fullName' => 'Неверный тип ' . $suffix,
            'customFields' => [$textCode => ['not', 'a', 'string']],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $textCode . '"]');

        $I->sendPOST('/contacts', [
            'fullName' => 'Не объект ' . $suffix,
            'customFields' => 'oops',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data.customFields');
    }

    public function crudIsAdminOnlyButDefinitionReadIsAvailableToContactViewers(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $fieldId = $this->createField($I, [
            'code' => 'shared_' . $suffix,
            'name' => 'Общее поле ' . $suffix,
            'type' => 'text',
        ]);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/contact-custom-fields');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/contact-custom-fields', [
            'code' => 'accountant_' . $suffix,
            'name' => 'Поле бухгалтера',
            'type' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPATCH('/contact-custom-fields/' . $fieldId, ['name' => 'Чужое изменение']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendDELETE('/contact-custom-fields/' . $fieldId);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/contact-custom-fields');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/contact-custom-fields', [
            'code' => 'manager_' . $suffix,
            'name' => 'Поле менеджера',
            'type' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Значения пишутся через contact/update — менеджеру доступно.
        $code = 'shared_' . $suffix;
        $I->sendPOST('/contacts', [
            'fullName' => 'Менеджер с полем ' . $suffix,
            'customFields' => [$code => 'создано'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $contactId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->contactIds[] = $contactId;

        $I->sendPATCH('/contacts/' . $contactId, ['customFields' => [$code => 'изменено']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/contacts/' . $contactId);
        $I->seeResponseContainsJson(['data' => ['customFields' => [$code => 'изменено']]]);
    }

    public function reorderArchiveAndDisabledModule(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $first = $this->createField($I, ['code' => 'aaa_' . $suffix, 'name' => 'A ' . $suffix, 'type' => 'text']);
        $second = $this->createField($I, ['code' => 'bbb_' . $suffix, 'name' => 'B ' . $suffix, 'type' => 'text']);
        $third = $this->createField($I, ['code' => 'ccc_' . $suffix, 'name' => 'C ' . $suffix, 'type' => 'text']);

        $I->sendPOST('/contact-custom-fields/reorder', ['fieldIds' => [$third, $first, $second]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $third, 'sortOrder' => 0]]]);

        $I->sendPOST('/contact-custom-fields/reorder', ['fieldIds' => [999_999_999]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/contacts', [
            'fullName' => 'Архив поля ' . $suffix,
            'customFields' => ['aaa_' . $suffix => 'значение'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $contactId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->contactIds[] = $contactId;

        $I->sendDELETE('/contact-custom-fields/' . $first);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['archived' => true, 'usageCount' => 1]]);
        $I->sendGET('/contacts/' . $contactId);
        $I->seeResponseContainsJson(['data' => ['customFields' => ['aaa_' . $suffix => 'значение']]]);

        try {
            $I->sendPATCH('/modules/contact', ['enabled' => false]);
            $I->seeResponseCodeIs(HttpCode::OK);

            $I->sendGET('/contact-custom-fields');
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);

            $I->sendPOST('/contact-custom-fields', [
                'code' => 'blocked_' . $suffix,
                'name' => 'Заблокировано',
                'type' => 'text',
            ]);
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);
        } finally {
            $I->sendPATCH('/modules/contact', ['enabled' => true]);
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        // Определения и значения пережили отключение модуля.
        $I->sendGET('/contact-custom-fields?includeArchived=true');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("$.data[?(@.id == {$first})]");
        $I->sendGET('/contacts/' . $contactId);
        $I->seeResponseContainsJson(['data' => ['customFields' => ['aaa_' . $suffix => 'значение']]]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function createField(ApiTester $I, array $payload): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/contact-custom-fields', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->fieldIds[] = $id;

        return $id;
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }
}
