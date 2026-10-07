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

use function array_merge;
use function array_unique;
use function bin2hex;
use function ctype_digit;
use function is_array;
use function is_int;
use function is_string;
use function preg_match;
use function random_bytes;
use function str_contains;
use function strrpos;
use function substr;

/**
 * Этап N3: внешнее согласование заявок по одноразовым токенам и webhook-решения
 * из мессенджеров (Telegram/MAX). Данные уникальны на прогон.
 *
 * Токен извлекается из письма-уведомления (channel=email), история токенов API
 * не отдаётся. Секреты webhook-ов задаёт Makefile (TEST_ENV): `.env` в git не
 * входит, при пустых секретах проверка отключается и тесты «неверный секрет →
 * 403» не прошли бы.
 *
 * Статусы 410 (истёкший токен) и 403 (не тот approver) через API недостижимы:
 * возврата в draft нет, токены не переиздаются, удаление пользователя даёт 404
 * (FK cascade). Они покрыты unit-тестом контроллера
 * `tests/Unit/PaymentRequest/ExternalApprovalControllerTest.php`.
 *
 * Согласованные заявки через API не удаляются (DELETE запрещён для approved),
 * поэтому два теста оставляют сирот — на детерминированность это не влияет:
 * проверки идут по своим id.
 */
final readonly class ExternalApprovalCest
{
    private const TELEGRAM_SECRET = 'finik-telegram-secret';
    private const MAX_SECRET = 'finik-max-secret';

    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        // Заголовки секретов не должны перетекать между тестами (порядок
        // случаен из-за shuffle) — иначе тест «неверный секрет» проглатывался бы.
        $I->unsetHttpHeader('X-Telegram-Bot-Api-Secret-Token');
        $I->unsetHttpHeader('X-Max-Bot-Secret');
        $this->clearApprovalRoutes($I);
    }

    public function validTokenDescribesAndApprovesRequest(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $managerId = $this->userIdByEmail($I, 'manager@finik.local');
        $routeId = $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'userId' => $managerId]]);
        ['id' => $id, 'number' => $number] = $this->createRequest($I, ['description' => 'Внешнее согласование ' . $suffix]);
        $this->submit($I, $id);
        $token = $this->tokenFor($I, $number, 'manager@finik.local');

        // Публичная HTML-страница: без аутентификации, номер заявки в заголовке.
        $I->unsetHttpHeader('Authorization');
        $I->sendGET('/approval/' . $token);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContains('<!DOCTYPE html>');
        $I->seeResponseContains($number);
        $I->seeResponseContains('data-qa="approval-approve"');

        // Решение по токену (за него ходит и страница, и кнопка «Одобрить»).
        $I->sendPOST('/approval/' . $token . '/approve', ['comment' => 'Согласовано внешне']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved']]);

        // Токен одноразовый: повторное решение — конфликт.
        $I->sendPOST('/approval/' . $token . '/approve', ['comment' => 'Ещё раз']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->adminBack($I);

        // Канал решения зафиксирован в карточке заявки.
        $I->sendGET('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved']]);
        Assert::assertSame(
            'email',
            $I->grabDataFromResponseByJsonPath('$.data.approvals[0].decidedVia')[0],
        );

        $I->sendDELETE('/approval-routes/' . $routeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        // approved-заявка остаётся сиротой (см. docblock класса).
    }

    public function validTokenRejectsRequest(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $managerId = $this->userIdByEmail($I, 'manager@finik.local');
        $routeId = $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'userId' => $managerId]]);
        ['id' => $id, 'number' => $number] = $this->createRequest($I, ['description' => 'Отклонение снаружи ' . $suffix]);
        $this->submit($I, $id);
        $token = $this->tokenFor($I, $number, 'manager@finik.local');

        $I->unsetHttpHeader('Authorization');
        $I->sendPOST('/approval/' . $token . '/reject', ['comment' => 'Нет средств']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'rejected']]);

        // Повторное решение — конфликт.
        $I->sendPOST('/approval/' . $token . '/reject');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->adminBack($I);

        $I->sendGET('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(
            'rejected',
            $I->grabDataFromResponseByJsonPath('$.data.status')[0],
        );
        Assert::assertSame(
            'email',
            $I->grabDataFromResponseByJsonPath('$.data.approvals[0].decidedVia')[0],
        );

        // Отклонённая заявка удаляется — тест не оставляет сирот.
        $I->sendDELETE('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/approval-routes/' . $routeId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function unknownTokenReturns404ForViewAndDecide(ApiTester $I): void
    {
        $fake = bin2hex(random_bytes(32));

        $I->sendGET('/approval/' . $fake);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContains('Ссылка недействительна');

        $I->sendPOST('/approval/' . $fake . '/approve', ['comment' => 'Нет токена']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/approval/' . $fake . '/reject');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function telegramWebhookApprovesWithValidSecret(ApiTester $I): void
    {
        $managerId = $this->userIdByEmail($I, 'manager@finik.local');
        $routeId = $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'userId' => $managerId]]);
        ['id' => $id, 'number' => $number] = $this->createRequest($I, ['description' => 'Решение из Telegram']);
        $this->submit($I, $id);
        $token = $this->tokenFor($I, $number, 'manager@finik.local');

        $I->haveHttpHeader('X-Telegram-Bot-Api-Secret-Token', self::TELEGRAM_SECRET);
        $I->sendPOST('/webhooks/telegram', [
            'callback_query' => ['data' => 'finik;approve|' . $token],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        // Токен уже использован — мессенджер получает ok:false (не 4xx),
        // чтобы не зациклить повторы.
        $I->sendPOST('/webhooks/telegram', [
            'callback_query' => ['data' => 'finik;approve|' . $token],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => false]);

        $I->unsetHttpHeader('X-Telegram-Bot-Api-Secret-Token');
        $I->sendGET('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(
            'telegram',
            $I->grabDataFromResponseByJsonPath('$.data.approvals[0].decidedVia')[0],
        );

        $I->sendDELETE('/approval-routes/' . $routeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        // approved-заявка остаётся сиротой (см. docblock класса).
    }

    public function telegramWebhookRejectsWithValidSecret(ApiTester $I): void
    {
        $managerId = $this->userIdByEmail($I, 'manager@finik.local');
        $routeId = $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'userId' => $managerId]]);
        ['id' => $id, 'number' => $number] = $this->createRequest($I, ['description' => 'Отклонение из Telegram']);
        $this->submit($I, $id);
        $token = $this->tokenFor($I, $number, 'manager@finik.local');

        $I->haveHttpHeader('X-Telegram-Bot-Api-Secret-Token', self::TELEGRAM_SECRET);
        $I->sendPOST('/webhooks/telegram', [
            'callback_query' => ['data' => 'finik;reject|' . $token],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        $I->unsetHttpHeader('X-Telegram-Bot-Api-Secret-Token');
        $I->sendGET('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(
            'rejected',
            $I->grabDataFromResponseByJsonPath('$.data.status')[0],
        );
        Assert::assertSame(
            'telegram',
            $I->grabDataFromResponseByJsonPath('$.data.approvals[0].decidedVia')[0],
        );

        $I->sendDELETE('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/approval-routes/' . $routeId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function webhookSecretIsRequired(ApiTester $I): void
    {
        // Неверный секрет.
        $I->haveHttpHeader('X-Telegram-Bot-Api-Secret-Token', 'wrong-secret');
        $I->sendPOST('/webhooks/telegram', ['callback_query' => ['data' => 'finik;approve|abc']]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->seeResponseContainsJson(['ok' => false, 'error' => 'invalid secret']);

        // Заголовок не передан вовсе.
        $I->unsetHttpHeader('X-Telegram-Bot-Api-Secret-Token');
        $I->sendPOST('/webhooks/telegram', ['callback_query' => ['data' => 'finik;approve|abc']]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->seeResponseContainsJson(['ok' => false, 'error' => 'invalid secret']);

        $I->haveHttpHeader('X-Max-Bot-Secret', 'wrong-secret');
        $I->sendPOST('/webhooks/max', ['message' => ['text' => 'Согласовать abc']]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->seeResponseContainsJson(['ok' => false, 'error' => 'invalid secret']);

        $I->unsetHttpHeader('X-Max-Bot-Secret');
        $I->sendPOST('/webhooks/max', ['message' => ['text' => 'Согласовать abc']]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->seeResponseContainsJson(['ok' => false, 'error' => 'invalid secret']);
    }

    public function telegramWebhookMalformedPayloads(ApiTester $I): void
    {
        $I->haveHttpHeader('X-Telegram-Bot-Api-Secret-Token', self::TELEGRAM_SECRET);

        // Нет callback_query.
        $I->sendPOST('/webhooks/telegram', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => false, 'error' => 'unsupported payload']);

        // Не наш префикс.
        $I->sendPOST('/webhooks/telegram', ['callback_query' => ['data' => 'other;approve|abc']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => false, 'error' => 'unsupported payload']);

        // Нет разделителя |<токен>.
        $I->sendPOST('/webhooks/telegram', ['callback_query' => ['data' => 'finik;approve']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => false, 'error' => 'invalid callback data']);

        // Неизвестная команда.
        $I->sendPOST('/webhooks/telegram', ['callback_query' => ['data' => 'finik;delete|abc']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => false, 'error' => 'invalid callback data']);

        $I->unsetHttpHeader('X-Telegram-Bot-Api-Secret-Token');
    }

    public function maxWebhookTwoStepApproveThenReject(ApiTester $I): void
    {
        $managerId = $this->userIdByEmail($I, 'manager@finik.local');
        $accountantId = $this->userIdByEmail($I, 'accountant@finik.local');
        $routeId = $this->createRoute($I, [
            ['order' => 1, 'mode' => 'any', 'userId' => $managerId],
            ['order' => 2, 'mode' => 'any', 'userId' => $accountantId],
        ]);
        ['id' => $id, 'number' => $number] = $this->createRequest($I, ['description' => 'Двухшаговое решение из MAX']);
        $this->submit($I, $id);

        $managerToken = $this->tokenFor($I, $number, 'manager@finik.local');
        $accountantToken = $this->tokenFor($I, $number, 'accountant@finik.local');

        $I->haveHttpHeader('X-Max-Bot-Secret', self::MAX_SECRET);

        // Шаг 1: одобрение → заявка ещё pending (ждёт второй шаг).
        $I->sendPOST('/webhooks/max', ['message' => ['text' => 'Согласовать ' . $managerToken]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        $I->sendGET('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'pending']]);
        Assert::assertSame(
            'max',
            $I->grabDataFromResponseByJsonPath('$.data.approvals[0].decidedVia')[0],
        );

        // Шаг 2: отклонение → заявка отклонена целиком.
        $I->sendPOST('/webhooks/max', ['message' => ['text' => 'Отклонить ' . $accountantToken]]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        $I->unsetHttpHeader('X-Max-Bot-Secret');

        $I->sendGET('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(
            'rejected',
            $I->grabDataFromResponseByJsonPath('$.data.status')[0],
        );
        Assert::assertSame(
            'max',
            $I->grabDataFromResponseByJsonPath('$.data.approvals[1].decidedVia')[0],
        );

        // Отклонённая заявка удаляется — тест не оставляет сирот.
        $I->sendDELETE('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/approval-routes/' . $routeId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function externalApprovalRoutesArePublicWithoutAuth(ApiTester $I): void
    {
        $fake = bin2hex(random_bytes(32));

        $I->unsetHttpHeader('Authorization');

        // Публичные маршруты отвечают на содержание, а не 401.
        $I->sendGET('/approval/' . $fake);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/approval/' . $fake . '/approve', ['comment' => 'Без токена']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/webhooks/telegram', []);
        // Секрет в TEST_ENV настроен, заголовок не передан → 403 (не 401).
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Контроль: защищённый маршрут без токена → 401.
        $I->sendGET('/payment-requests');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        $this->adminBack($I);
    }

    public function detailShowsApprovalUrlOnlyForOwnStep(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $managerId = $this->userIdByEmail($I, 'manager@finik.local');
        $routeId = $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'userId' => $managerId]]);
        ['id' => $id, 'number' => $number] = $this->createRequest($I, ['description' => 'Ссылка в карточке ' . $suffix]);
        $this->submit($I, $id);
        $token = $this->tokenFor($I, $number, 'manager@finik.local');

        // Согласующий видит свою ссылку-токен (та же, что пришла письмом).
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendGET('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $url = $I->grabDataFromResponseByJsonPath('$.data.approvals[0].approvalUrl')[0] ?? null;
        Assert::assertIsString($url);
        Assert::assertStringContainsString('/approval/' . $token, $url);

        // Чужой пользователь (не согласующий) ссылку не получает.
        $this->adminBack($I);
        $I->sendGET('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertNull($I->grabDataFromResponseByJsonPath('$.data.approvals[0].approvalUrl')[0] ?? null);

        // Тест закрывает заявку, чтобы не оставлять сироту.
        $I->unsetHttpHeader('Authorization');
        $I->sendPOST('/approval/' . $token . '/reject', ['comment' => 'Тест закрыт']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->adminBack($I);
        $I->sendDELETE('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/approval-routes/' . $routeId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function resendReissuesTokensAndInvalidatesOldOnes(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $managerId = $this->userIdByEmail($I, 'manager@finik.local');
        $routeId = $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'userId' => $managerId]]);
        ['id' => $id, 'number' => $number] = $this->createRequest($I, ['description' => 'Переотправка ' . $suffix]);
        $this->submit($I, $id);
        $oldToken = $this->tokenFor($I, $number, 'manager@finik.local');

        $I->sendPOST('/payment-requests/' . $id . '/resend-approval');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['resent' => 1]]);

        // Прежний токен аннулирован — публичная страница отвечает 404.
        $I->unsetHttpHeader('Authorization');
        $I->sendGET('/approval/' . $oldToken);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // В карточке согласующего уже новая ссылка (чужим она не видна).
        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendGET('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $url = $I->grabDataFromResponseByJsonPath('$.data.approvals[0].approvalUrl')[0] ?? null;
        Assert::assertIsString($url);
        Assert::assertStringContainsString('/approval/', $url);
        $newToken = (string) substr($url, (int) strrpos($url, '/') + 1);
        Assert::assertNotSame($oldToken, $newToken);

        // Свежий токен работает — им же заявка закрывается.
        $I->unsetHttpHeader('Authorization');
        $I->sendGET('/approval/' . $newToken);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/approval/' . $newToken . '/reject', ['comment' => 'Тест закрыт']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->adminBack($I);
        $I->sendDELETE('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/approval-routes/' . $routeId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function resendRequiresPendingStatusAndPermission(ApiTester $I): void
    {
        // Черновик нельзя переотправлять → 409.
        ['id' => $id] = $this->createRequest($I, ['description' => 'Переотправка черновика ' . $this->suffix()]);
        $I->sendPOST('/payment-requests/' . $id . '/resend-approval');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Бухгалтер не входит в состав отправителей ссылок → 403.
        $I->amBearerAuthenticated($this->loginAs($I, 'accountant@finik.local', 'acc123'));
        $I->sendPOST('/payment-requests/' . $id . '/resend-approval');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Неизвестная заявка → 404.
        $this->adminBack($I);
        $I->sendPOST('/payment-requests/99999999/resend-approval');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // Черновик удаляется — сирота не остаётся.
        $I->sendDELETE('/payment-requests/' . $id);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    // ---------------------------------------------------------------------
    // Хелперы
    // ---------------------------------------------------------------------

    private function suffix(): string
    {
        return bin2hex(random_bytes(6));
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    private function adminBack(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
    }

    /**
     * id пользователя из списка админа (без лишних перелогинов).
     */
    private function userIdByEmail(ApiTester $I, string $email): int
    {
        // GET /users возвращает data = плоский список (не постраничный).
        $I->sendGET('/users');
        $I->seeResponseCodeIs(HttpCode::OK);

        foreach ((array) $I->grabDataFromResponseByJsonPath('$.data[*]') as $item) {
            if (is_array($item) && ($item['email'] ?? null) === $email) {
                return (int) $item['userId'];
            }
        }

        throw new \RuntimeException("User {$email} not found in GET /users.");
    }

    /**
     * @param list<array<string, mixed>> $steps
     */
    private function createRoute(ApiTester $I, array $steps): int
    {
        $I->sendPOST('/approval-routes', [
            'name' => 'Внешний ' . $this->suffix(),
            'steps' => $steps,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array{id: int, number: string}
     */
    private function createRequest(ApiTester $I, array $overrides = []): array
    {
        $I->sendPOST('/payment-requests', array_merge([
            'amount' => 10000,
            'currency' => 'RUB',
            'dueDate' => '2031-10-10',
        ], $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return [
            'id' => (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0],
            'number' => (string) $I->grabDataFromResponseByJsonPath('$.data.number')[0],
        ];
    }

    private function submit(ApiTester $I, int $id): void
    {
        $I->sendPOST("/payment-requests/{$id}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'pending']]);
    }

    /**
     * Одноразовый токен из письма согласующего (ссылка вида /approval/<hex64>).
     * Письмо читаем под админом: у email-уведомления userId = null (broadcast).
     */
    private function tokenFor(ApiTester $I, string $number, string $approverEmail): string
    {
        $I->sendGET('/notifications', [
            'channel' => 'email',
            'event' => 'payment_request.pending',
            'perPage' => 200,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        foreach ((array) $I->grabDataFromResponseByJsonPath('$.data.items[*]') as $item) {
            if (!is_array($item) || ($item['recipient'] ?? null) !== $approverEmail) {
                continue;
            }

            $subject = is_string($item['subject'] ?? null) ? $item['subject'] : '';
            $body = is_string($item['body'] ?? null) ? $item['body'] : '';
            if (!str_contains($subject, $number) || !str_contains($body, $number)) {
                continue;
            }

            if (preg_match('#/approval/([0-9a-f]{64})#', $body, $matches) === 1) {
                return $matches[1];
            }
        }

        throw new \RuntimeException("Approval link for {$number} ({$approverEmail}) not found.");
    }

    /**
     * Все маршруты согласования — глобальное состояние; чистим перед каждым
     * тестом, чтобы авто-согласование и скоуп маршрутов были предсказуемы.
     */
    private function clearApprovalRoutes(ApiTester $I): void
    {
        $I->sendGET('/approval-routes?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        $ids = [];
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        foreach ((array) $matches as $match) {
            if (is_int($match) || (is_string($match) && ctype_digit($match))) {
                $ids[] = (int) $match;
            } elseif (is_array($match)) {
                foreach ($match as $id) {
                    if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                        $ids[] = (int) $id;
                    }
                }
            }
        }

        foreach (array_unique($ids) as $id) {
            $I->sendDELETE("/approval-routes/{$id}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }
}
