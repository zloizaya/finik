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
 * Пользовательские поля контрагентов: CRUD/RBAC, карточка, defaults/required,
 * архивирование и отключение модуля.
 */
final class CounterpartyCustomFieldCest
{
    /** @var list<int> */
    private array $fieldIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

    public function _before(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');

        foreach ($this->counterpartyIds as $counterpartyId) {
            $I->sendDELETE('/counterparties/' . $counterpartyId);
        }
        foreach ($this->fieldIds as $fieldId) {
            $I->sendDELETE('/counterparty-custom-fields/' . $fieldId);
        }

        $this->counterpartyIds = [];
        $this->fieldIds = [];
    }

    public function createUpdateReadDefaultsAndRequired(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $requiredCode = 'segment_' . $suffix;
        $moneyCode = 'limit_' . $suffix;
        $selectCode = 'channel_' . $suffix;

        $this->createField($I, [
            'code' => $requiredCode,
            'name' => 'Сегмент ' . $suffix,
            'type' => 'text',
            'isRequired' => true,
        ]);
        $this->createField($I, [
            'code' => $moneyCode,
            'name' => 'Лимит ' . $suffix,
            'type' => 'money',
            'defaultValue' => 500_00,
        ]);
        $this->createField($I, [
            'code' => $selectCode,
            'name' => 'Канал ' . $suffix,
            'type' => 'select',
            'options' => [
                ['value' => 'email', 'label' => 'Email'],
                ['value' => 'phone', 'label' => 'Телефон'],
            ],
            'defaultValue' => 'email',
        ]);

        $I->sendPOST('/counterparties', ['name' => 'Без обязательного ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $requiredCode . '"]');

        $I->sendPOST('/counterparties', [
            'name' => 'Контрагент с полями ' . $suffix,
            'customFields' => [$requiredCode => 'ключевой'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'customFields' => [
                    $requiredCode => 'ключевой',
                    $moneyCode => 500_00,
                    $selectCode => 'email',
                ],
            ],
        ]);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendGET('/counterparties?search=' . $suffix . '&page=1&perPage=10');
        $I->seeResponseCodeIs(HttpCode::OK);
        $decoded = json_decode($I->grabResponse(), true);
        $items = is_array($decoded) && is_array($decoded['data']['items'] ?? null) ? $decoded['data']['items'] : [];
        Assert::assertNotEmpty($items);
        Assert::assertArrayNotHasKey('customFields', $items[0]);

        $I->sendGET('/counterparties/' . $counterpartyId);
        $I->seeResponseContainsJson(['data' => ['customFields' => [$requiredCode => 'ключевой']]]);

        $I->sendPATCH('/counterparties/' . $counterpartyId, ['notes' => 'Без изменения полей']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/counterparties/' . $counterpartyId);
        $I->seeResponseContainsJson([
            'data' => [
                'customFields' => [
                    $requiredCode => 'ключевой',
                    $moneyCode => 500_00,
                    $selectCode => 'email',
                ],
            ],
        ]);

        $I->sendPATCH('/counterparties/' . $counterpartyId, ['customFields' => [$moneyCode => 800_00]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/counterparties/' . $counterpartyId);
        $I->seeResponseContainsJson([
            'data' => [
                'customFields' => [
                    $requiredCode => 'ключевой',
                    $moneyCode => 800_00,
                    $selectCode => 'email',
                ],
            ],
        ]);

        $I->sendPATCH('/counterparties/' . $counterpartyId, ['customFields' => [$selectCode => null]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/counterparties/' . $counterpartyId);
        $I->dontSeeResponseContainsJson(['data' => ['customFields' => [$selectCode => 'email']]]);

        $I->sendPATCH('/counterparties/' . $counterpartyId, ['customFields' => [$requiredCode => null]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $requiredCode . '"]');
    }

    public function validationRejectsUnknownAndWrongTypes(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $textCode = 'text_' . $suffix;
        $this->createField($I, ['code' => $textCode, 'name' => 'Текст ' . $suffix, 'type' => 'text']);

        $I->sendPOST('/counterparties', [
            'name' => 'Неизвестное поле ' . $suffix,
            'customFields' => ['unknown_' . $suffix => 'x'],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.unknown_' . $suffix . '"]');

        $I->sendPOST('/counterparties', [
            'name' => 'Неверный тип ' . $suffix,
            'customFields' => [$textCode => ['not', 'a', 'string']],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $textCode . '"]');
    }

    public function crudIsAdminOnlyButDefinitionReadIsAvailableToCounterpartyViewers(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $fieldId = $this->createField($I, [
            'code' => 'shared_' . $suffix,
            'name' => 'Общее поле ' . $suffix,
            'type' => 'text',
        ]);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/counterparty-custom-fields');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/counterparty-custom-fields', [
            'code' => 'accountant_' . $suffix,
            'name' => 'Поле бухгалтера',
            'type' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPATCH('/counterparty-custom-fields/' . $fieldId, ['name' => 'Чужое изменение']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/counterparty-custom-fields');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/counterparty-custom-fields/' . $fieldId);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function reorderArchiveAndDisabledModule(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $first = $this->createField($I, ['code' => 'aaa_' . $suffix, 'name' => 'A ' . $suffix, 'type' => 'text']);
        $second = $this->createField($I, ['code' => 'bbb_' . $suffix, 'name' => 'B ' . $suffix, 'type' => 'text']);

        $I->sendPOST('/counterparty-custom-fields/reorder', ['fieldIds' => [$second, $first]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $second, 'sortOrder' => 0]]]);

        $I->sendPOST('/counterparties', [
            'name' => 'Архив поля ' . $suffix,
            'customFields' => ['aaa_' . $suffix => 'значение'],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $counterpartyId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $counterpartyId;

        $I->sendDELETE('/counterparty-custom-fields/' . $first);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['archived' => true, 'usageCount' => 1]]);
        $I->sendGET('/counterparties/' . $counterpartyId);
        $I->seeResponseContainsJson(['data' => ['customFields' => ['aaa_' . $suffix => 'значение']]]);

        try {
            $I->sendPATCH('/modules/counterparty', ['enabled' => false]);
            $I->seeResponseCodeIs(HttpCode::OK);

            $I->sendGET('/counterparty-custom-fields');
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);

            $I->sendPOST('/counterparty-custom-fields', [
                'code' => 'blocked_' . $suffix,
                'name' => 'Заблокировано',
                'type' => 'text',
            ]);
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);
        } finally {
            $I->sendPATCH('/modules/counterparty', ['enabled' => true]);
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        $I->sendGET('/counterparty-custom-fields?includeArchived=true');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/counterparties/' . $counterpartyId);
        $I->seeResponseContainsJson(['data' => ['customFields' => ['aaa_' . $suffix => 'значение']]]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function createField(ApiTester $I, array $payload): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparty-custom-fields', $payload);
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
