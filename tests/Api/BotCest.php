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

namespace Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function array_column;
use function bin2hex;
use function dirname;
use function exec;
use function is_array;
use function json_decode;
use function mb_strtolower;
use function random_bytes;

/**
 * Боты мессенджеров (этап P6): webhook создаёт операцию, привязка аккаунта,
 * защита секретом, RBAC.
 *
 * Секрет webhook'а кладётся консольной командой `bot:webhook:secret`
 * (реальный мессенджер в тестах недоступен), токен и включение — через
 * `PATCH /bot/settings`. Отправка ответа в мессенджер не выполняется: webhook
 * отвечает 200 сразу после обработки, поэтому проверяем состояние БД.
 */
final class BotCest
{
    private const SECRET = 'test-webhook-secret';

    private string $walletName = '';
    private int $walletId = 0;
    private string $categoryName = '';
    private int $categoryId = 0;
    private int $ruleId = 0;
    private int $updateSeq = 0;

    public function _before(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));

        $I->sendPOST('/wallets', ['name' => 'БотТест ' . $suffix, 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->walletId = (int) json_decode($I->grabResponse(), true)['data']['id'];
        $this->walletName = 'БотТест ' . $suffix;

        $I->sendPOST('/categories', ['name' => 'БотТест ' . $suffix, 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->categoryId = (int) json_decode($I->grabResponse(), true)['data']['id'];
        $this->categoryName = 'БотТест ' . $suffix;

        $this->enableBot($I, 'telegram');

        // Настройки бота глобальные: упавший прогон мог оставить whitelist чатов
        // или направление по умолчанию — возвращаем дефолты.
        $I->sendPATCH('/bot/settings', [
            'allowedChatIds' => [],
            'defaultDirection' => 'expense',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function _after(ApiTester $I): void
    {
        $this->disableBot($I, 'telegram');
        $this->disableBot($I, 'max');
        $I->sendPATCH('/bot/settings', ['allowedChatIds' => [], 'defaultDirection' => 'expense']);
        // Привязки накапливаются в общей БД — чистим свои (иначе ломают
        // относительные проверки количества).
        $I->sendDELETE('/bot/link');

        if ($this->ruleId > 0) {
            $I->sendDELETE('/categorization-rules/' . $this->ruleId);
        }

        $this->transactions($I);
        foreach ($this->transactions($I) as $transaction) {
            $I->sendDELETE('/transactions/' . $transaction['id']);
        }

        if ($this->walletId > 0) {
            $I->sendDELETE('/wallets/' . $this->walletId);
        }

        if ($this->categoryId > 0) {
            $I->sendDELETE('/categories/' . $this->categoryId);
        }
    }

    public function webhookCreatesExpenseTransaction(ApiTester $I): void
    {
        $this->link($I, 'telegram', 'tg-1');

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-1', '-5000 такси до офиса'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        $transaction = $this->findTransaction($I, 'такси до офиса');
        Assert::assertNotNull($transaction, 'Операция не создана');
        Assert::assertSame(500_000, $transaction['amount']);
        Assert::assertSame('expense', $transaction['type']);
    }

    public function webhookCreatesIncomeTransaction(ApiTester $I): void
    {
        $this->link($I, 'telegram', 'tg-income');

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-income', '+30000 оплата'));
        $I->seeResponseCodeIs(HttpCode::OK);

        $transaction = $this->findTransaction($I, 'оплата');
        Assert::assertNotNull($transaction, 'Операция не создана');
        Assert::assertSame(3_000_000, $transaction['amount']);
        Assert::assertSame('income', $transaction['type']);
    }

    public function webhookParsesThousandsAndSign(ApiTester $I): void
    {
        $this->link($I, 'telegram', 'tg-thousands');

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-thousands', '5к500 бензин'));
        $I->seeResponseCodeIs(HttpCode::OK);

        $transaction = $this->findTransaction($I, 'бензин');
        Assert::assertNotNull($transaction, 'Операция не создана');
        Assert::assertSame(550_000, $transaction['amount']);
    }

    public function webhookAppliesExplicitCategoryAndWallet(ApiTester $I): void
    {
        $this->link($I, 'telegram', 'tg-cat');

        $text = sprintf(
            '1200 бензин /категория %s /кошелёк %s',
            $this->categoryName,
            $this->walletName,
        );

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-cat', $text));
        $I->seeResponseCodeIs(HttpCode::OK);

        $transaction = $this->findTransaction($I, 'бензин');
        Assert::assertNotNull($transaction, 'Операция не создана');
        Assert::assertSame((string) $this->categoryId, (string) $transaction['categoryId']);
        Assert::assertSame((string) $this->walletId, (string) $transaction['walletId']);
    }

    public function webhookAppliesAutoCategorization(ApiTester $I): void
    {
        // Уникальное слово правила: общая БД хранит правила от других прогонов.
        $keyword = 'автотемп' . bin2hex(random_bytes(3));

        $I->sendPOST('/categorization-rules', [
            'priority' => 10,
            'condition' => ['field' => 'description', 'operator' => 'contains', 'value' => $keyword],
            'categoryId' => $this->categoryId,
            'isActive' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $this->ruleId = (int) json_decode($I->grabResponse(), true)['data']['id'];

        $this->link($I, 'telegram', 'tg-auto');

        $I->sendPOST(
            $this->webhook('telegram'),
            $this->telegramPayload('tg-auto', '-777 ' . $keyword),
        );
        $I->seeResponseCodeIs(HttpCode::OK);

        $transaction = $this->findTransaction($I, $keyword);
        Assert::assertNotNull($transaction, 'Операция не создана');
        // Сумма и описание не искажаются суффиксом «к» внутри слова.
        Assert::assertSame(77_700, $transaction['amount']);
        Assert::assertSame($keyword, $transaction['description']);
        Assert::assertSame((string) $this->categoryId, (string) $transaction['categoryId']);
    }

    public function webhookForMaxCreatesTransaction(ApiTester $I): void
    {
        $this->enableBot($I, 'max');
        $this->link($I, 'max', 'max-user');

        $I->sendPOST($this->webhook('max'), [
            'event_id' => 'evt-1',
            'type' => 'message.created',
            'payload' => [
                'message' => [
                    'chat' => ['id' => 1],
                    'sender' => ['user_id' => 'max-user'],
                    'text' => '-777 кофе',
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $transaction = $this->findTransaction($I, 'кофе');
        Assert::assertNotNull($transaction, 'Операция не создана');
        Assert::assertSame(77_700, $transaction['amount']);
    }

    public function repeatedUpdateIdDoesNotDuplicateTransaction(ApiTester $I): void
    {
        $this->link($I, 'telegram', 'tg-dup');

        // Мессенджер повторяет вызов, пока не получил быстрый 200: тот же
        // update_id приходит второй раз после создания операции.
        $payload = $this->telegramPayload('tg-dup', '-3210 аренда переговорной');

        $I->sendPOST($this->webhook('telegram'), $payload);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        $first = $this->findTransaction($I, 'аренда переговорной');
        Assert::assertNotNull($first, 'Операция не создана');

        $I->sendPOST($this->webhook('telegram'), $payload);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);
        Assert::assertSame(
            'Повторное обновление проигнорировано.',
            (string) json_decode($I->grabResponse(), true)['reply'],
            'Повтор update_id должен отвечать подсказкой',
        );

        Assert::assertCount(
            1,
            $this->findByDescription($I, 'аренда переговорной'),
            'Повторный вызов создал дубликат транзакции',
        );
    }

    public function invalidSecretIsRejected(ApiTester $I): void
    {
        $I->sendPOST('/bot/webhook/telegram/wrong-secret', $this->telegramPayload('tg-x', '5000 такси'));
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function unknownProviderReturnsNotFound(ApiTester $I): void
    {
        $I->sendPOST('/bot/webhook/viber/whatever', ['message' => ['text' => 'привет']]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function unlinkedUserGetsHintAndNoTransaction(ApiTester $I): void
    {
        // Без привязки операция не создаётся, но webhook отвечает 200:
        // мессенджер повторяет запрос при ошибке — ретраить нельзя.
        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-stranger', '9000 покупки'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);
        Assert::assertStringContainsString(
            'не привязан',
            mb_strtolower((string) json_decode($I->grabResponse(), true)['reply']),
        );

        Assert::assertNull($this->findTransaction($I, 'покупки'));
    }

    public function linkCodeBindsAccountAndIsSingleUse(ApiTester $I): void
    {
        $code = $this->issueLinkCode($I);

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-link', '/link ' . $code));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-link', '-1500 обед'));
        $I->seeResponseCodeIs(HttpCode::OK);

        $transaction = $this->findTransaction($I, 'обед');
        Assert::assertNotNull($transaction, 'После привязки операция должна создаваться');

        // Код одноразовый: повторное использование не привязывает новый аккаунт.
        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-link-2', '/link ' . $code));
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertStringContainsString(
            'не найден или истёк',
            (string) json_decode($I->grabResponse(), true)['reply'],
        );

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-link-2', '-2500 продукты'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);
        Assert::assertNull($this->findTransaction($I, 'продукты'));
    }

    public function unknownLinkCodeIsRejected(ApiTester $I): void
    {
        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-badcode', '/link 000000'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        $reply = (string) json_decode($I->grabResponse(), true)['reply'];
        Assert::assertStringContainsString('не найден или истёк', $reply);
    }

    public function linkWithoutCodeShowsHint(ApiTester $I): void
    {
        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-nocode', '/link'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        Assert::assertStringContainsString(
            '/link 123456',
            (string) json_decode($I->grabResponse(), true)['reply'],
        );
    }

    public function startCommandWorksWithoutLink(ApiTester $I): void
    {
        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-start', '/start'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);
    }

    public function disabledBotDoesNotCreateTransactions(ApiTester $I): void
    {
        $this->disableBot($I, 'telegram');

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-off', '4000 расход'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => false]);

        Assert::assertNull($this->findTransaction($I, 'расход'));

        $this->enableBot($I, 'telegram');
    }

    public function messageWithoutTextIsAccepted(ApiTester $I): void
    {
        // Фото/стикеры и прочие не-текстовые события — 200 без ответа.
        $I->sendPOST($this->webhook('telegram'), [
            'update_id' => 5,
            'message' => [
                'chat' => ['id' => 1],
                'from' => ['id' => 'tg-photo'],
                'photo' => [['file_id' => 'abc']],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);
    }

    public function balanceCommandWorksForLinkedUser(ApiTester $I): void
    {
        $code = $this->issueLinkCode($I);
        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-balance', '/link ' . $code));
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-balance', '/balance'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-balance', '/last 3'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);
    }

    public function unlinkRemovesAccess(ApiTester $I): void
    {
        $code = $this->issueLinkCode($I);

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-unlink', '/link ' . $code));
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-unlink', '/unlink'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-unlink', '-2500 продукты'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);
        Assert::assertStringContainsString(
            'не привязан',
            mb_strtolower((string) json_decode($I->grabResponse(), true)['reply']),
        );

        Assert::assertNull($this->findTransaction($I, 'продукты'));
    }

    public function deleteLinkEndpointRemovesAllLinks(ApiTester $I): void
    {
        $code = $this->issueLinkCode($I);
        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-api-unlink', '/link ' . $code));
        $I->seeResponseCodeIs(HttpCode::OK);

        // Общая БД хранит привязки от упавших прогонов — учитываем их, а не
        // ждём ровно одну строку.
        $I->sendGET('/bot/links');
        $I->seeResponseCodeIs(HttpCode::OK);
        $before = (int) json_decode($I->grabResponse(), true)['data']['total'];

        $I->sendDELETE('/bot/link');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['removed' => $before]]);
        Assert::assertGreaterThanOrEqual(1, $before, 'Привязка не создалась');

        $I->sendGET('/bot/links');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(0, (int) json_decode($I->grabResponse(), true)['data']['total']);

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-api-unlink', '-600 продукты'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);
        Assert::assertNull($this->findTransaction($I, 'продукты'));
    }

    public function linkCodeRequiresAuthentication(ApiTester $I): void
    {
        $token = (string) json_decode(
            (static function (ApiTester $test): string {
                $test->sendPOST('/auth/tokens', [
                    'email' => 'admin@finik.local',
                    'password' => 'secret123',
                ]);

                return $test->grabResponse();
            })($I),
            true,
        )['data']['token'];

        $I->deleteHeader('Authorization');
        $I->clearCookies();
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/bot/link-code', []);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);

        $I->amBearerAuthenticated($token);
    }

    public function linkCodeIsReplacedByNewOne(ApiTester $I): void
    {
        $first = $this->issueLinkCode($I);
        $second = $this->issueLinkCode($I);

        Assert::assertNotSame($first, $second);

        // Старый код больше не работает.
        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-old', '/link ' . $first));
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertStringContainsString(
            'не найден или истёк',
            (string) json_decode($I->grabResponse(), true)['reply'],
        );

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-new', '/link ' . $second));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);
    }

    public function linksListIsVisibleToAdmin(ApiTester $I): void
    {
        $I->sendGET('/bot/links');
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = json_decode($I->grabResponse(), true)['data'];
        Assert::assertArrayHasKey('items', $data);
        Assert::assertArrayHasKey('total', $data);
    }

    public function linksListIsForbiddenForManager(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');

        $I->sendGET('/bot/links');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function settingsAreVisibleToAdmin(ApiTester $I): void
    {
        $I->sendGET('/bot/settings');
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = json_decode($I->grabResponse(), true)['data'];
        Assert::assertArrayHasKey('providers', $data);
        Assert::assertArrayHasKey('defaultDirection', $data);
        Assert::assertArrayHasKey('allowedChatIds', $data);

        $codes = array_column($data['providers'], 'provider');
        Assert::assertContains('telegram', $codes);
        Assert::assertContains('max', $codes);

        // Токен наружу не отдаётся — только признак наличия.
        $telegram = $data['providers'][array_search('telegram', $codes, true)];
        Assert::assertArrayHasKey('tokenConfigured', $telegram);
        Assert::assertArrayNotHasKey('botToken', $telegram);
    }

    public function settingsAreForbiddenForManager(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');

        $I->sendGET('/bot/settings');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function settingsUpdateRejectsInvalidDirection(ApiTester $I): void
    {
        $I->sendPATCH('/bot/settings', ['defaultDirection' => 'sideways']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function settingsUpdateRejectsUnknownProvider(ApiTester $I): void
    {
        $I->sendPATCH('/bot/settings', ['provider' => 'viber', 'enabled' => 1]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function settingsStoreDefaultWallet(ApiTester $I): void
    {
        $I->sendPATCH('/bot/settings', ['defaultWalletId' => $this->walletId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame($this->walletId, json_decode($I->grabResponse(), true)['data']['defaultWalletId']);

        $I->sendPATCH('/bot/settings', ['defaultWalletId' => 99999999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/bot/settings', ['defaultWalletId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertNull(json_decode($I->grabResponse(), true)['data']['defaultWalletId']);
    }

    public function settingsUpdateChangesDirection(ApiTester $I): void
    {
        $I->sendPATCH('/bot/settings', ['defaultDirection' => 'income']);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame('income', json_decode($I->grabResponse(), true)['data']['defaultDirection']);

        $I->sendPATCH('/bot/settings', ['defaultDirection' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function settingsStoreAllowedChatIds(ApiTester $I): void
    {
        $I->sendPATCH('/bot/settings', ['allowedChatIds' => ['-100123']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(['-100123'], json_decode($I->grabResponse(), true)['data']['allowedChatIds']);

        $I->sendPATCH('/bot/settings', ['allowedChatIds' => []]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame([], json_decode($I->grabResponse(), true)['data']['allowedChatIds']);
    }

    public function messageFromForbiddenChatIsIgnored(ApiTester $I): void
    {
        $code = $this->issueLinkCode($I);
        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-chat', '/link ' . $code));
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPATCH('/bot/settings', ['allowedChatIds' => ['999999']]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST($this->webhook('telegram'), $this->telegramPayload('tg-chat', '-3000 запрещённый чат'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);
        Assert::assertStringContainsString(
            'не добавлен в список',
            (string) json_decode($I->grabResponse(), true)['reply'],
        );

        Assert::assertNull($this->findTransaction($I, 'запрещённый чат'));

        $I->sendPATCH('/bot/settings', ['allowedChatIds' => []]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function link(ApiTester $I, string $provider, string $externalUserId): void
    {
        $code = $this->issueLinkCode($I);
        $payload = $provider === 'max'
            ? [
                'event_id' => 'link-' . $externalUserId,
                'payload' => [
                    'message' => [
                        'chat' => ['id' => 1],
                        'sender' => ['user_id' => $externalUserId],
                        'text' => '/link ' . $code,
                    ],
                ],
            ]
            : $this->telegramPayload($externalUserId, '/link ' . $code);

        $I->sendPOST($this->webhook($provider), $payload);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['ok' => true]);

        Assert::assertStringContainsString(
            'привязан',
            mb_strtolower((string) json_decode($I->grabResponse(), true)['reply']),
        );
    }

    private function enableBot(ApiTester $I, string $provider): void
    {
        $I->sendPATCH('/bot/settings', [
            'provider' => $provider,
            'enabled' => 1,
            'defaultWalletId' => $this->walletId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Секрет webhook'а генерируется вне API (в проде — `bot:webhook:setup`,
        // для MAX — ручная регистрация в бизнес-кабинете).
        exec('php ' . dirname(__DIR__, 2) . '/yii bot:webhook:secret ' . $provider . ' ' . self::SECRET);
    }

    private function disableBot(ApiTester $I, string $provider): void
    {
        $I->sendPATCH('/bot/settings', [
            'provider' => $provider,
            'enabled' => 0,
            'botToken' => '',
            'defaultWalletId' => null,
        ]);
    }

    private function issueLinkCode(ApiTester $I): string
    {
        $I->sendPOST('/bot/link-code', []);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $data = json_decode($I->grabResponse(), true)['data'];
        Assert::assertMatchesRegularExpression('/^\d{6}$/', (string) $data['code']);
        // TTL 10 минут; допускаем погрешность в секунду на генерацию кода.
        Assert::assertGreaterThan(590, $data['expiresInSeconds']);
        Assert::assertLessThanOrEqual(600, $data['expiresInSeconds']);

        return (string) $data['code'];
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->deleteHeader('Authorization');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amBearerAuthenticated((string) json_decode($I->grabResponse(), true)['data']['token']);

        // Логин ставит httpOnly-cookie; чистим джар, иначе cookie админа
        // продолжит аутентифицировать запросы без Bearer (REPORT #19).
        $I->clearCookies();
    }

    private function webhook(string $provider): string
    {
        return '/bot/webhook/' . $provider . '/' . self::SECRET;
    }

    /**
     * @return array<string, mixed>
     */
    private function telegramPayload(string $externalUserId, string $text, ?string $updateId = null): array
    {
        // update_id должен быть уникален на каждый вызов: webhook дедуплицирует
        // повторы по (provider, update_id), а текст в тестах повторяется.
        $this->updateSeq++;

        return [
            'update_id' => $updateId ?? ('u' . $this->updateSeq),
            'message' => [
                'message_id' => crc32($text),
                'chat' => ['id' => 1],
                'from' => ['id' => $externalUserId],
                'text' => $text,
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function transactions(ApiTester $I): array
    {
        $I->sendGET('/transactions?walletId=' . $this->walletId . '&perPage=200');
        $items = json_decode($I->grabResponse(), true)['data']['items'] ?? [];

        return is_array($items) ? $items : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    /**
     * @return list<array<string, mixed>>
     */
    private function findByDescription(ApiTester $I, string $description): array
    {
        $matches = [];

        foreach ($this->transactions($I) as $transaction) {
            if (($transaction['description'] ?? null) === $description) {
                $matches[] = $transaction;
            }
        }

        return $matches;
    }

    private function findTransaction(ApiTester $I, string $description): ?array
    {
        foreach ($this->transactions($I) as $transaction) {
            if (($transaction['description'] ?? null) === $description) {
                return $transaction;
            }
        }

        return null;
    }
}